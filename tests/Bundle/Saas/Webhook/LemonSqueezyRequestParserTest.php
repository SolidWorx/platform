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

namespace SolidWorx\Platform\Tests\Bundle\Saas\Webhook;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SolidWorx\Platform\SaasBundle\RemoteEvent\SubscriptionRemoteEvent;
use SolidWorx\Platform\SaasBundle\Webhook\Converter\LemonSqueezyPayloadConverter;
use SolidWorx\Platform\SaasBundle\Webhook\LemonSqueezyRequestParser;
use SolidWorx\Platform\Test\Traits\UsesFixturesTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

#[CoversClass(LemonSqueezyRequestParser::class)]
final class LemonSqueezyRequestParserTest extends TestCase
{
    use UsesFixturesTrait;

    public function testAcceptsARequestSignedWithTheSecret(): void
    {
        $event = new LemonSqueezyRequestParser(new LemonSqueezyPayloadConverter())->parse($this->signedRequest('s3cret'), 's3cret');

        $this->assertInstanceOf(SubscriptionRemoteEvent::class, $event);
    }

    public function testRejectsAWrongSignature(): void
    {
        $this->expectException(RejectWebhookException::class);

        new LemonSqueezyRequestParser(new LemonSqueezyPayloadConverter())->parse($this->signedRequest('other'), 's3cret');
    }

    public function testRejectsEverythingWhenTheSecretIsEmpty(): void
    {
        // A request signed with the empty key would otherwise pass.
        try {
            new LemonSqueezyRequestParser(new LemonSqueezyPayloadConverter())->parse($this->signedRequest(''), '');
            self::fail('An empty secret must reject the request.');
        } catch (RejectWebhookException $e) {
            self::assertStringContainsString('not configured', $e->getMessage());
        }
    }

    private function signedRequest(string $key): Request
    {
        $payload = self::loadFixture('webhook/lemon_squeezy/subscription_updated.json');
        $meta = $payload['meta'] ?? [];
        self::assertIsArray($meta);
        $meta['custom_data'] = [
            'subscription_id' => '1Chp3MWHcLXjhvUQhShPqN',
        ];
        $payload['meta'] = $meta;
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return Request::create('/webhook/lemon_squeezy', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_EVENT_NAME' => 'subscription_updated',
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, $key),
        ], content: $body);
    }
}
