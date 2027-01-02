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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2Client;
use League\OAuth2\Client\Provider\Google;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RequestStack;
use function json_encode;
use function parse_str;

/**
 * The real client with a Google that answers what a test wants.
 */
final class FakeGoogle
{
    public const string REDIRECT = 'https://app.example.com/social-login/google/callback';

    /**
     * @var array<string, mixed>
     */
    public array $claims = [
        'sub' => 'google-1',
        'email' => 'ada@example.com',
        'email_verified' => true,
        'given_name' => 'Ada',
    ];

    /**
     * What Google answers when the code is exchanged, as it goes over the wire.
     */
    public string $token = '{"access_token":"the-token"}';

    /**
     * @var array<array-key, mixed> what was sent to exchange the code
     */
    public array $sent = [];

    public function clients(): ClientRegistry
    {
        $google = new Google([
            'clientId' => 'client',
            'clientSecret' => 'secret',
            'redirectUri' => self::REDIRECT,
        ], [
            'httpClient' => new Client([
                'handler' => $this->answer(...),
            ]),
        ]);
        $container = new Container();
        $container->set('google_client', new OAuth2Client($google, new RequestStack()));

        return new ClientRegistry($container, [
            'google' => 'google_client',
        ]);
    }

    private function answer(RequestInterface $request): PromiseInterface
    {
        $isToken = $request->getUri()->getHost() === 'oauth2.googleapis.com';

        if ($isToken) {
            parse_str((string) $request->getBody(), $this->sent);
        }

        return Create::promiseFor(new Response(200, [
            'Content-Type' => 'application/json',
        ], $isToken ? $this->token : (string) json_encode($this->claims)));
    }
}
