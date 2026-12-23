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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Invitation;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use function base64_encode;
use function count;
use function explode;
use function hash;
use function hash_equals;
use function hash_hmac;
use function random_bytes;
use function rtrim;
use function strtr;

/**
 * Makes and checks the tokens in invitation links.
 *
 * A token is a random value followed by its HMAC under the application secret. Only the SHA-256 of the
 * whole token is stored, so a copy of the database holds nothing that opens a link, and a token that
 * was not made here is turned away on its signature without a database lookup.
 */
final readonly class InvitationTokens
{
    public function __construct(
        #[Autowire(param: 'kernel.secret')]
        private string $secret,
    ) {
    }

    /**
     * @return array{token: string, hash: string} the token to put in the link, and what to store
     */
    public function generate(): array
    {
        $random = $this->encode(random_bytes(32));
        $token = $random . '.' . $this->encode(hash_hmac('sha256', $random, $this->secret, binary: true));

        return [
            'token' => $token,
            'hash' => hash('sha256', $token),
        ];
    }

    /**
     * The hash to look the invitation up by, or null when the token was not signed by this
     * application.
     */
    public function hashOf(string $token): ?string
    {
        $parts = explode('.', $token);

        if (count($parts) !== 2) {
            return null;
        }

        $expected = $this->encode(hash_hmac('sha256', $parts[0], $this->secret, binary: true));

        return hash_equals($expected, $parts[1]) ? hash('sha256', $token) : null;
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
