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

namespace SolidWorx\Platform\PlatformBundle\Kms\Command;

use Doctrine\DBAL\Exception\TableNotFoundException;
use IteratorIterator;
use Override;
use RuntimeException;
use SolidWorx\Platform\PlatformBundle\Console\Command;
use SolidWorx\Platform\PlatformBundle\Kms\LocalKeyManager;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\KeyManagement\RewrappableDataKeyStoreInterface;
use function file_exists;
use function is_array;
use function sprintf;

#[AsCommand(
    name: 'platform:kms:generate-key',
    description: 'Generates the local master key (sodium+dir:// or openssl+dir:// KMS DSNs only).',
)]
final class GenerateKeyCommand extends Command
{
    public function __construct(
        private readonly LocalKeyManager $localKeys,
        // The real store, not the DataKeyStoreInterface alias, which is the traceable wrapper in debug.
        #[Autowire(service: 'key_management.store')]
        private readonly ?RewrappableDataKeyStoreInterface $store = null,
    ) {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption('force', mode: InputOption::VALUE_NONE, description: 'Overwrite an existing key; everything encrypted under it becomes unreadable');
        $this->addOption('if-missing', mode: InputOption::VALUE_NONE, description: 'Succeed without doing anything when the key exists, for startup scripts');
    }

    #[Override]
    protected function handle(): int
    {
        $force = $this->io->getOption('force') === true;
        $existing = $this->localKeys->keyPath();

        if (! $force && $existing !== null && file_exists($existing)) {
            if ($this->io->getOption('if-missing') === true) {
                $this->io->note(sprintf('The master key %s already exists.', $existing));

                return self::SUCCESS;
            }

            $this->io->error(sprintf('The master key %s already exists. Pass --force to replace it; everything encrypted under it becomes unreadable.', $existing));

            return self::FAILURE;
        }

        // A remote KMS holds its own master key: there is nothing to generate, so a boot-time run is a no-op.
        if ($existing === null && $this->io->getOption('if-missing') === true) {
            $this->io->note('The KMS DSN does not use a local key file, so there is no master key to generate.');

            return self::SUCCESS;
        }

        // A missing key with stored data keys means the key was lost, not that this is a first run:
        // a new key cannot unwrap them, and new data would be written under a different master key.
        if (! $force && $this->hasDataKeys()) {
            $this->io->error(sprintf('The master key %s is missing, but the data key store holds data keys wrapped by it. Restore the key file from a backup. --force generates a new key anyway, and everything encrypted under the old one becomes unreadable.', $existing ?? ''));

            return self::FAILURE;
        }

        try {
            $path = $this->localKeys->generate($force);
        } catch (RuntimeException $runtimeException) {
            $this->io->error($runtimeException->getMessage());

            return self::FAILURE;
        }

        $this->io->success(sprintf('Master key written to %s', $path));

        return self::SUCCESS;
    }

    private function hasDataKeys(): bool
    {
        if (! $this->store instanceof RewrappableDataKeyStoreInterface) {
            return false;
        }

        try {
            $keys = $this->store->all();

            if (is_array($keys)) {
                return $keys !== [];
            }

            $iterator = new IteratorIterator($keys);
            $iterator->rewind();

            return $iterator->valid();
        } catch (TableNotFoundException) {
            // First run: the migrations that create the data key table have not run yet.
        }

        return false;
    }
}
