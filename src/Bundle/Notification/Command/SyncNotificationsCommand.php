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

namespace SolidWorx\Platform\NotificationBundle\Command;

use Override;
use SolidWorx\Platform\NotificationBundle\Remote\FeedSynchronizer;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use function sprintf;

#[AsCommand(
    name: 'platform:notifications:sync',
    description: 'Fetches the remote notification feed now.',
)]
final class SyncNotificationsCommand extends Command
{
    public function __construct(
        private readonly FeedSynchronizer $synchronizer,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function handle(): int
    {
        $result = $this->synchronizer->sync();

        if ($result->skipped !== null) {
            $this->io->note($result->skipped);

            return self::SUCCESS;
        }

        $this->io->success(sprintf('Upserted %d, revoked %d.', $result->upserted, $result->revoked));

        return self::SUCCESS;
    }
}
