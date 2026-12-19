<?php

declare(strict_types=1);

/*
 * This file is part of SolidWorx Platform project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace SolidWorx\Platform\NotificationBundle\Remote;

use DateTimeImmutable;
use DateTimeZone;
use SolidWorx\Platform\NotificationBundle\Enum\Audience;
use SolidWorx\Platform\NotificationBundle\Enum\Level;
use SolidWorx\Platform\PlatformBundle\Security\SignedPayloadVerifier;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function array_is_list;
use function array_map;
use function array_values;
use function date_default_timezone_get;
use function filter_var;
use function is_array;
use function is_int;
use function is_string;
use function mb_strlen;
use function preg_match;
use function rtrim;
use function str_contains;
use function strlen;
use function trim;

/**
 * Fetches the signed notification feed. The response is untrusted network input: it is only used after the
 * signature, app and install checks pass, and every entry is validated on its own.
 */
final readonly class FeedClient
{
    private const float TIMEOUT = 5.0;

    private const int MAX_BODY_BYTES = 1048576;

    private const string TOO_LARGE = 'Notification feed response is too large.';

    private const int MAX_TIMESTAMP = 4102444800; // year 2100

    private const string VERSION = '/^[0-9A-Za-z.+-]{1,32}\z/';

    // https only, and nothing that could end the markdown link the URL is put into.
    private const string RELEASE_URL = '/^https:\/\/[^\s\x00-\x1f\x7f()<>\[\]\\\\]{1,2040}\z/';

    public function __construct(
        private HttpClientInterface $httpClient,
        private SignedPayloadVerifier $verifier,
        private string $url,
        private string $appId,
        private string $installId,
    ) {
    }

    /**
     * @param array<string, string>                                            $installFacts
     * @param list<array{tenant_id: string, facts: array<string, string>}> $tenants
     * @param int|null                                                       $since the `iat` of the last accepted feed; null on the first sync
     */
    public function fetch(array $installFacts, array $tenants, ?int $since = null): FeedResponse
    {
        $options = [
            'timeout' => self::TIMEOUT,
            'max_duration' => self::TIMEOUT, // timeout is idle-only; this is the hard cap
            'max_redirects' => 0,
            // Set explicitly so an app-wide http_client default can't turn certificate checks off.
            'verify_peer' => true,
            'verify_host' => true,
            // Abort the transfer once the cap is passed, so a huge body is never buffered whole.
            'on_progress' => static function (int $dlNow): void {
                if ($dlNow > self::MAX_BODY_BYTES) {
                    throw new FeedException(self::TOO_LARGE);
                }
            },
            'json' => [
                'app_id' => $this->appId,
                'install_id' => $this->installId,
                'facts' => (object) $installFacts,
            ],
        ];

        if ($since !== null) {
            $options['json']['since'] = $since;
        }

        // Single-tenant installs send no tenants list at all.
        if ($tenants !== []) {
            $options['json']['tenants'] = array_map(static fn (array $t): array => [
                'tenant_id' => $t['tenant_id'],
                'facts' => (object) $t['facts'],
            ], $tenants);
        }

        try {
            $response = $this->httpClient->request('POST', rtrim($this->url, '/') . '/v1/feed', $options);
            $status = $response->getStatusCode();
            $length = $response->getHeaders(throw: false)['content-length'][0] ?? null;
            if ($length !== null && (int) $length > self::MAX_BODY_BYTES) {
                throw new FeedException(self::TOO_LARGE);
            }

            $content = $response->getContent(throw: false);
        } catch (ExceptionInterface $exception) {
            // on_progress aborts surface as transport errors wrapping our own exception.
            throw $exception->getPrevious() instanceof FeedException ? $exception->getPrevious() : new FeedException('Notification feed is unreachable.', 0, $exception);
        }

        if ($status !== 200) {
            throw new FeedException('Notification feed returned HTTP ' . $status . '.');
        }

        if (strlen($content) > self::MAX_BODY_BYTES) {
            throw new FeedException(self::TOO_LARGE);
        }

        $payload = $this->verifier->verify(trim($content));
        if ($payload === null) {
            throw new FeedException('Notification feed signature is invalid.');
        }

        if (($payload['app'] ?? null) !== $this->appId || ($payload['ins'] ?? null) !== $this->installId) {
            throw new FeedException('Notification feed is not for this installation.');
        }

        if (! is_int($payload['iat'] ?? null)) {
            throw new FeedException('Notification feed is missing its issue time.');
        }

        $notifications = [];
        foreach (is_array($payload['notifications'] ?? null) ? $payload['notifications'] : [] as $entry) {
            $notification = is_array($entry) ? $this->parse($entry) : null;
            if ($notification instanceof RemoteNotification) {
                $notifications[] = $notification;
            }
        }

        $revoked = [];
        foreach (is_array($payload['revoked'] ?? null) ? $payload['revoked'] : [] as $id) {
            if (is_string($id)) {
                $revoked[] = $id;
            }
        }

        $version = $payload['latest_version'] ?? null;
        $url = $payload['latest_version_url'] ?? null;

        return new FeedResponse(
            $payload['iat'],
            $notifications,
            $revoked,
            is_string($version) && preg_match(self::VERSION, $version) === 1 ? $version : null,
            is_string($url) && preg_match(self::RELEASE_URL, $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null,
        );
    }

    /**
     * @param array<mixed> $e
     */
    private function parse(array $e): ?RemoteNotification
    {
        $id = $e['id'] ?? null;
        $title = $e['title'] ?? null;
        $body = $e['body'] ?? null;
        $published = $e['published_at'] ?? null;
        $expires = $e['expires_at'] ?? null;
        $tenantIds = $this->tenantIds($e['tenant_ids'] ?? null);

        if (
            ! is_string($id) || $id === '' || strlen($id) > 255 || str_contains($id, "\0")
            || ! is_string($title) || trim($title) === '' || mb_strlen($title) > 120 || str_contains($title, "\0")
            || ! is_string($body) || strlen($body) > 4096 || str_contains($body, "\0")
            || ! is_int($published) || $published < 0 || $published > self::MAX_TIMESTAMP
            || ($expires !== null && (! is_int($expires) || $expires < 0 || $expires > self::MAX_TIMESTAMP))
            || $tenantIds === null
        ) {
            return null;
        }

        $level = is_string($e['level'] ?? null) ? Level::tryFrom($e['level']) : null;
        $audience = is_string($e['audience'] ?? null) ? Audience::tryFrom($e['audience']) : null;
        if ($level === null || $audience === null) {
            return null;
        }

        return new RemoteNotification(
            $id,
            $level,
            $audience,
            $tenantIds,
            $this->kind($e['kind'] ?? null),
            $title,
            $body,
            $this->date($published),
            $expires === null ? null : $this->date($expires),
        );
    }

    /**
     * Null rejects the entry: a tenant list that is malformed, or names no valid tenant at all, must never
     * fall back to install-wide. Absent, null or empty means install-wide.
     *
     * @return list<Ulid>|null
     */
    private function tenantIds(mixed $ids): ?array
    {
        if ($ids === null || $ids === []) {
            return [];
        }

        if (! is_array($ids) || ! array_is_list($ids)) {
            return null;
        }

        $valid = [];
        foreach ($ids as $id) {
            if (is_string($id) && Ulid::isValid($id, Ulid::FORMAT_BASE_32)) {
                $valid[(string) Ulid::fromString($id)] = Ulid::fromString($id);
            }
        }

        return $valid === [] ? null : array_values($valid);
    }

    private function kind(mixed $kind): ?string
    {
        return is_string($kind) && strlen($kind) <= 64 && ! str_contains($kind, "\0") ? $kind : null;
    }

    private function date(int $timestamp): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $timestamp)->setTimezone(new DateTimeZone(date_default_timezone_get()));
    }
}
