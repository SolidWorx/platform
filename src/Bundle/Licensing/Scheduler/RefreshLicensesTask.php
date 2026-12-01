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

namespace SolidWorx\Platform\LicensingBundle\Scheduler;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use SolidWorx\Platform\LicensingBundle\Client\Exception\LicensingException;
use SolidWorx\Platform\LicensingBundle\LicenseRefresher;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * The 12-hourly job from SPEC.md: claim pending purchases, then verify all keys. Ignores the lazy-refresh back-off.
 */
#[AsCronTask(expression: '0 */12 * * *', schedule: 'licensing_refresh')]
final readonly class RefreshLicensesTask
{
    public function __construct(
        private LicenseRefresher $refresher,
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function __invoke(): void
    {
        $this->refresher->claimAllPending();

        try {
            $this->refresher->verify();
        } catch (LicensingException $licensingException) {
            $this->logger->warning('Scheduled license verification failed: {message}', [
                'message' => $licensingException->getMessage(),
            ]);
        }
    }
}
