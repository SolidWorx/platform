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

namespace SolidWorx\Platform\PlatformBundle\Command;

use Override;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\PlatformBundle\Tenant\Invitation\InvitationExpirer;
use Symfony\Component\Console\Attribute\AsCommand;
use function sprintf;

/**
 * Runs daily in the `invitation_expiry` schedule when Messenger is installed. The extension adds it
 * there, not an attribute: a scheduled task without Messenger fails the container build.
 */
#[AsCommand(
    name: 'platform:invitations:expire',
    description: 'Marks the invitations nobody accepted in time as expired, and tells the people who sent them.',
)]
final class ExpireInvitationsCommand extends Command
{
    public function __construct(
        private readonly InvitationExpirer $expirer,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function handle(): int
    {
        $this->io->success(sprintf('Marked %d invitation(s) as expired.', $this->expirer->expire()));

        return self::SUCCESS;
    }
}
