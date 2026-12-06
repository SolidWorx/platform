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

namespace SolidWorx\Platform\Tests\Bundle\Notification\Layout;

use PHPUnit\Framework\Assert;
use Symfony\Contracts\HttpClient\ResponseInterface;
use function sprintf;

/**
 * The kernel's HTTP transport: any request fails the running test.
 */
final class FailingResponseFactory
{
    public int $calls = 0;

    public function __invoke(string $method, string $url): ResponseInterface
    {
        ++$this->calls;

        Assert::fail(sprintf('Rendering a page must not make HTTP calls, got %s %s.', $method, $url));
    }
}
