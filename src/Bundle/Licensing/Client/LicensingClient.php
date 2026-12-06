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

namespace SolidWorx\Platform\LicensingBundle\Client;

use const JSON_THROW_ON_ERROR;
use InvalidArgumentException;
use JsonException;
use SensitiveParameter;
use SolidWorx\Platform\LicensingBundle\Client\Exception\InvalidRequest;
use SolidWorx\Platform\LicensingBundle\Client\Exception\LicensingException;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotFound;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotPaid;
use SolidWorx\Platform\LicensingBundle\Client\Exception\NotReady;
use SolidWorx\Platform\LicensingBundle\Client\Exception\ProviderError;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use function array_filter;
use function array_values;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function preg_match;
use function rawurlencode;
use function rtrim;
use function sprintf;

/**
 * Client for the SolidWorx licensing service (SPEC.md Part 1). */
final readonly class LicensingClient
{
    private const float TIMEOUT = 5.0;

    public function __construct(
        private HttpClientInterface $httpClient,
        private string $serviceUrl,
        private string $appId,
        private string $installId,
    ) {
    }

    /**
     * What the app sells, with current prices. Malformed entries are skipped.
     *
     * @return list<ProductOffer>
     */
    public function products(float $timeout = self::TIMEOUT): array
    {
        $data = $this->request('GET', sprintf('/v1/apps/%s/products', rawurlencode($this->appId)), body: null, timeout: $timeout);
        $products = $data['products'] ?? null;

        if (! is_array($products)) {
            throw new ProviderError('Licensing service response is missing a required field.');
        }

        $offers = [];
        foreach ($products as $p) {
            if (
                ! is_array($p)
                || ! is_string($p['product'] ?? null) || $p['product'] === ''
                || ! is_string($p['entitlement'] ?? null) || $p['entitlement'] === ''
                || ! is_int($p['price'] ?? null) || $p['price'] < 0
                || ! is_string($p['currency'] ?? null) || preg_match('/^[A-Z]{3}$/', $p['currency']) !== 1
            ) {
                continue;
            }

            $interval = $p['interval'] ?? null;
            $regular = $p['regular_price'] ?? null;
            $count = $p['interval_count'] ?? 1;

            $offers[] = new ProductOffer(
                $p['product'],
                $p['entitlement'],
                is_string($p['name'] ?? null) ? $p['name'] : '',
                $p['price'],
                is_int($regular) && $regular > $p['price'] ? $regular : null,
                $p['currency'],
                in_array($interval, ['day', 'week', 'month', 'year'], strict: true) ? $interval : null,
                is_int($count) && $count > 0 ? $count : 1,
            );
        }

        return $offers;
    }

    public function startCheckout(string $entitlement, ?string $product, ?string $email, string $returnUrl, ?string $subject = null): CheckoutSession
    {
        $data = $this->post('/v1/checkouts', [
            'app_id' => $this->appId,
            'install_id' => $this->installId,
            'entitlement' => $entitlement,
            'product' => $product,
            'email' => $email,
            'return_url' => $returnUrl,
            'subject' => $subject === '' ? null : $subject,
        ]);

        return new CheckoutSession(
            $this->string($data, 'session_id'),
            $this->string($data, 'claim_secret'),
            $this->string($data, 'checkout_url'),
        );
    }

    public function claim(string $sessionId, #[SensitiveParameter] string $claimSecret): LicenseResponse
    {
        return $this->licenseResponse($this->post(
            sprintf('/v1/checkouts/%s/claim', rawurlencode($sessionId)),
            [
                'claim_secret' => $claimSecret,
                'install_id' => $this->installId,
            ],
        ));
    }

    /**
     * @param list<string> $keys
     */
    public function verify(#[SensitiveParameter] array $keys, ?string $name, float $timeout = self::TIMEOUT, ?string $subject = null): LicenseResponse
    {
        $body = [
            'app_id' => $this->appId,
            'install_id' => $this->installId,
            'license_keys' => $keys,
        ];

        if ($name !== null) {
            $body['name'] = $name;
        }

        if ($subject !== null && $subject !== '') {
            $body['subject'] = $subject;
        }

        return $this->licenseResponse($this->post('/v1/licenses/verify', $body, $timeout));
    }

    public function deactivate(#[SensitiveParameter] string $key): void
    {
        $this->post('/v1/licenses/deactivate', [
            'license_key' => $key,
            'install_id' => $this->installId,
        ], expectBody: false);
    }

    public function portalUrl(#[SensitiveParameter] string $key): string
    {
        return $this->string($this->post('/v1/licenses/portal', [
            'license_key' => $key,
            'install_id' => $this->installId,
        ]), 'url');
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    private function post(string $path, #[SensitiveParameter] array $body, float $timeout = self::TIMEOUT, bool $expectBody = true): array
    {
        return $this->request('POST', $path, array_filter($body, static fn (mixed $v): bool => $v !== null), $timeout, $expectBody);
    }

    /**
     * @param array<mixed>|null $body
     *
     * @return array<mixed>
     */
    private function request(string $method, string $path, #[SensitiveParameter] ?array $body, float $timeout = self::TIMEOUT, bool $expectBody = true): array
    {
        $options = [
            'timeout' => $timeout,
            'max_duration' => $timeout, // timeout is idle-only; this is the hard cap
            'max_redirects' => 0, // never re-POST secrets to a redirect target
            // Set explicitly so an app-wide http_client default can't turn certificate checks off.
            'verify_peer' => true,
            'verify_host' => true,
        ];

        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $this->httpClient->request($method, rtrim($this->serviceUrl, '/') . $path, $options);
            $status = $response->getStatusCode();
            $content = $response->getContent(throw: false);
        } catch (InvalidArgumentException) {
            throw new InvalidRequest('Licensing request could not be encoded.');
        } catch (ExceptionInterface) {
            throw new ProviderError('Licensing service is unreachable.');
        }

        if ($status < 200 || $status >= 300) {
            throw $this->error($status, $content);
        }

        if (! $expectBody) {
            return [];
        }

        return $this->decode($content, sprintf('Licensing service returned an unreadable response (HTTP %d).', $status));
    }

    private function error(int $status, string $content): LicensingException
    {
        $code = null;

        try {
            $data = json_decode($content, associative: true, depth: 8, flags: JSON_THROW_ON_ERROR);
            $code = is_array($data) && is_string($data['error'] ?? null) && preg_match('/^[a-z_]{1,64}$/', $data['error']) === 1 ? $data['error'] : null;
        } catch (JsonException) {
        }

        $message = sprintf('Licensing service returned HTTP %d%s.', $status, $code !== null ? sprintf(' (%s)', $code) : '');

        return match (true) {
            $status === 404 && $code === 'not_found' => new NotFound($message),
            // Any other 404 (HTML, no body, other code) means a misrouted request, not "drop the purchase".
            $status === 404 => new ProviderError($message),
            $status === 409 && $code === 'not_paid' => new NotPaid($message),
            $status === 409 && $code === 'not_ready' => new NotReady($message),
            $status >= 500, $status === 429 => new ProviderError($message),
            default => new InvalidRequest($message),
        };
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $content, string $message): array
    {
        try {
            $data = json_decode($content, associative: true, depth: 16, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ProviderError($message);
        }

        if (! is_array($data)) {
            throw new ProviderError($message);
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    private function string(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        if (! is_string($value) || $value === '') {
            throw new ProviderError('Licensing service response is missing a required field.');
        }

        return $value;
    }

    /**
     * @param array<mixed> $data
     */
    private function licenseResponse(array $data): LicenseResponse
    {
        $entitlements = $data['entitlements'] ?? null;
        $keys = $data['keys'] ?? null;

        if (! is_array($entitlements) || ! is_array($keys)) {
            throw new ProviderError('Licensing service response is missing a required field.');
        }

        // keys[] follows the order of the keys sent, so a malformed entry keeps its place as a placeholder
        // (no prefix, status `unknown` unless one was given) rather than failing the whole response.
        $statuses = [];
        foreach ($keys as $key) {
            $key = is_array($key) ? $key : [];
            $plaintext = is_string($key['key'] ?? null) ? $key['key'] : null;
            $prefix = $key['key_prefix'] ?? null;
            $status = is_string($key['status'] ?? null) && $key['status'] !== '' ? $key['status'] : null;

            $statuses[] = is_string($prefix) && $prefix !== '' && $status !== null
                ? new KeyStatus($plaintext, $prefix, is_string($key['entitlement'] ?? null) ? $key['entitlement'] : null, $status, is_string($key['subject'] ?? null) ? $key['subject'] : null)
                : new KeyStatus($plaintext, '', entitlement: null, status: $status ?? KeyStatus::UNKNOWN);
        }

        return new LicenseResponse(
            $this->string($data, 'token'),
            array_values(array_filter($entitlements, is_string(...))),
            $statuses,
        );
    }
}
