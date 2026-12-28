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

namespace SolidWorx\Platform\Tests\Bundle\PlatformBundle\Doctrine\EventListener;

use Doctrine\Common\EventManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\ORM\Tools\SchemaTool;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use SolidWorx\Platform\PlatformBundle\Doctrine\EventListener\ResetLinkRemovalListener;
use SolidWorx\Platform\PlatformBundle\Repository\ResetPasswordRequestRepository;
use SolidWorx\Platform\PlatformBundle\Security\ResetPassword\ResetPasswordRequest;
use SolidWorx\Platform\Tests\Bundle\PlatformBundle\Fixtures\TenantOrmTestCase;
use Symfony\Component\Clock\DatePoint;

#[CoversNothing]
final class ResetLinkRemovalListenerTest extends TenantOrmTestCase
{
    private ?EntityManagerInterface $em = null;

    #[Override]
    protected function tearDown(): void
    {
        // The other tests do not know this table, and could not drop the users it points at.
        if ($this->em instanceof EntityManagerInterface) {
            new SchemaTool($this->em)->dropSchema([$this->em->getClassMetadata(ResetPasswordRequest::class)]);
        }

        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function addresses(): iterable
    {
        yield 'another address' => ['new@example.com', 0];
        yield 'the same address' => ['ada@example.com', 1];
    }

    #[DataProvider('addresses')]
    public function testLinksOnlyLastAsLongAsTheAddressTheyWereSentTo(string $email, int $left): void
    {
        $eventManager = new EventManager();
        $em = $this->em = $this->createTenantEntityManager($eventManager);
        new SchemaTool($em)->createSchema([$em->getClassMetadata(ResetPasswordRequest::class)]);

        $requests = new ResetPasswordRequestRepository($this->createRegistry($em));
        $eventManager->addEventListener(Events::preUpdate, new ResetLinkRemovalListener($requests));

        $user = $this->persistUser($em, 'ada@example.com');
        $other = $this->persistUser($em, 'grace@example.com');
        $em->persist($requests->createResetPasswordRequest($user, new DatePoint('+1 hour'), 'selector-a', 'hash'));
        $em->persist($requests->createResetPasswordRequest($other, new DatePoint('+1 hour'), 'selector-b', 'hash'));
        $em->flush();

        $user->setEmail($email)->setFirstName('Changed');
        $em->flush();

        $this->assertSame($left, $requests->count([
            'selector' => 'selector-a',
        ]));
        $this->assertSame(1, $requests->count([
            'selector' => 'selector-b',
        ]));
    }
}
