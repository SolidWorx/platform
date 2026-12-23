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

namespace SolidWorx\Platform\PlatformBundle\Tenant\Member;

use SolidWorx\Platform\PlatformBundle\Exception\SeatLimitReachedException;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureGate;
use SolidWorx\Platform\PlatformBundle\Model\TenantInterface;
use SolidWorx\Platform\PlatformBundle\Repository\InvitationRepository;
use SolidWorx\Platform\PlatformBundle\Repository\UserTenantRepository;
use Symfony\Component\Uid\Ulid;

/**
 * The plan's `members` seats. Active members and open invitations each hold one, so everything that
 * adds either of them asks here first.
 */
final readonly class MemberSeats
{
    public const string FEATURE_KEY = 'members';

    public function __construct(
        private UserTenantRepository $userTenantRepository,
        private InvitationRepository $invitationRepository,
        private FeatureGate $featureGate,
    ) {
    }

    /**
     * Whether one more member fits in the plan.
     */
    public function hasFree(TenantInterface | Ulid $tenant): bool
    {
        // `canUse()` takes the usage so far and says whether one more fits.
        return $this->featureGate->canUse(
            self::FEATURE_KEY,
            $this->userTenantRepository->countActive($tenant) + $this->invitationRepository->countPending($tenant),
        );
    }

    /**
     * @throws SeatLimitReachedException
     */
    public function assertFree(TenantInterface | Ulid $tenant): void
    {
        if (! $this->hasFree($tenant)) {
            throw new SeatLimitReachedException();
        }
    }
}
