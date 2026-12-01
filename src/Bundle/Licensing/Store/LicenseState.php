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

namespace SolidWorx\Platform\LicensingBundle\Store;

use SensitiveParameter;

final readonly class LicenseState
{
    /**
     * @param list<string> $keys
     * @param list<PendingPurchase> $pending
     */
    public function __construct(
        #[SensitiveParameter]
        public array $keys = [],
        #[SensitiveParameter]
        public ?string $token = null,
        #[SensitiveParameter]
        public array $pending = [],
    ) {
    }

    /**
     * @param list<string> $keys
     */
    public function withKeys(#[SensitiveParameter] array $keys): self
    {
        return new self($keys, $this->token, $this->pending);
    }

    public function withToken(#[SensitiveParameter] ?string $token): self
    {
        return new self($this->keys, $token, $this->pending);
    }

    /**
     * @param list<PendingPurchase> $pending
     */
    public function withPending(#[SensitiveParameter] array $pending): self
    {
        return new self($this->keys, $this->token, $pending);
    }
}
