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

namespace SolidWorx\Platform\PlatformBundle\Exception;

use RuntimeException;
use Throwable;
use function sprintf;

/**
 * A member or invitation action the rules of the tenant do not allow.
 *
 * The message is for developers. {@see self::getTranslationKey()} is a key in the `SolidWorxPlatform`
 * translation domain, for the sentence to show the person who asked.
 */
class MemberException extends RuntimeException
{
    /**
     * @param array<string, string> $translationParameters
     */
    public function __construct(
        string $message,
        private readonly string $translationKey,
        private readonly array $translationParameters = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function getTranslationKey(): string
    {
        return $this->translationKey;
    }

    /**
     * @return array<string, string>
     */
    public function getTranslationParameters(): array
    {
        return $this->translationParameters;
    }

    public static function notAllowed(string $message): self
    {
        return new self($message, 'members.error.not_allowed');
    }

    public static function unknownRole(string $role): self
    {
        return new self(sprintf('The role "%s" is not one of platform.multi_tenancy.roles.', $role), 'members.error.unknown_role');
    }
}
