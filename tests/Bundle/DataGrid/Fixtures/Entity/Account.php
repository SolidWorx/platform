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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Every field has a public reader, the way the platform's user exposes its password hash and
 * backup codes to the security layer.
 */
#[ORM\Entity]
class Account
{
    #[ORM\Id]
    #[ORM\Column]
    public int $id = 0;

    #[ORM\Column]
    public string $email = '';

    #[ORM\Column]
    public string $password = '';

    /**
     * @var list<string>
     */
    #[ORM\Column(type: Types::JSON)]
    public array $backupCodes = [];

    #[ORM\Column]
    public string $totpSecret = '';

    #[ORM\Column]
    public string $resetToken = '';

    #[ORM\Column]
    public string $apiKey = '';
}
