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
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeletableType;
use SolidWorx\Platform\PlatformBundle\SoftDelete\SoftDeleteRegistry;
use SolidWorx\Platform\PlatformBundle\SoftDelete\TrashPurger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use function array_keys;
use function array_sum;
use function implode;
use function is_string;
use function sprintf;

#[AsCommand(
    name: 'platform:trash:purge',
    description: 'Permanently deletes the items that have been in the trash longer than their retention.',
)]
final class PurgeTrashCommand extends Command
{
    public function __construct(
        private readonly TrashPurger $purger,
        private readonly SoftDeleteRegistry $registry,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this
            ->addOption('dry-run', shortcut: null, mode: InputOption::VALUE_NONE, description: 'Show what would be deleted without deleting anything.')
            ->addOption('type', shortcut: null, mode: InputOption::VALUE_REQUIRED, description: 'Only purge this type, by its key (an entity with the Trashable attribute).');
    }

    #[Override]
    protected function handle(): int
    {
        $dryRun = $this->io->getOption('dry-run') === true;
        $type = $this->io->getOption('type');
        $type = is_string($type) && $type !== '' ? $type : null;

        if ($type !== null && ! $this->registry->get($type) instanceof SoftDeletableType) {
            $this->io->error(sprintf('Unknown type "%s". Known types: %s.', $type, implode(', ', array_keys($this->registry->all()))));

            return self::FAILURE;
        }

        $counts = $this->purger->purge($dryRun, $type);

        if ($counts === []) {
            $this->io->note('No soft-deletable types are registered.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($counts as $key => $count) {
            $rows[] = [$key, $this->registry->retentionDays($this->registry->all()[$key]), $count];
        }

        $this->io->table(['Type', 'Retention (days)', $dryRun ? 'Would delete' : 'Deleted'], $rows);
        $this->io->success(sprintf($dryRun ? 'Dry run: %d item(s) would be deleted.' : '%d item(s) deleted.', array_sum($counts)));

        return self::SUCCESS;
    }
}
