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

namespace SolidWorx\Platform\PlatformBundle\Twig\Components\Security;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Override;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\Totp\TotpAuthenticatorInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Trusted\TrustedDeviceManagerInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Trusted\TrustedDeviceTokenStorage;
use SolidWorx\Platform\PlatformBundle\Attributes\WithoutTenant;
use SolidWorx\Platform\PlatformBundle\Contracts\Security\TwoFactor\UserTwoFactorInterface;
use SolidWorx\Platform\PlatformBundle\Form\Type\Security\TwoFactorVerifyType;
use SolidWorx\Platform\PlatformBundle\Model\User;
use SolidWorx\Platform\PlatformBundle\Security\TwoFactor\TwoFactorManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\TwigComponent\Attribute\ExposeInTemplate;
use Symfony\UX\TwigComponent\Attribute\PreMount;
use function assert;
use function is_array;
use function is_string;

// The actions have a URL of their own, which the check on the page around the component does not cover.
#[IsGranted(attribute: 'IS_AUTHENTICATED_FULLY')]
#[WithoutTenant(onlyWithRoutePrefix: true)]
#[AsLiveComponent(name: 'Platform:Security:TwoFactor', template: '@SolidWorxPlatform/Components/Security/two_factor.html.twig')]
final class TwoFactor extends AbstractController
{
    use DefaultActionTrait;
    use ComponentWithFormTrait;
    use ComponentToolsTrait;

    #[LiveProp]
    public string $totpSecret;

    /**
     * Codes made by this request. Only now can they be shown, so they are no LiveProp.
     *
     * @var list<string>
     */
    public array $newBackupCodes = [];

    public function __construct(
        private readonly TwoFactorManager $twoFactor,
        private readonly TotpAuthenticatorInterface $totpAuthenticator,
        #[Autowire(service: 'scheb_two_factor.trusted_token_storage')]
        private readonly TrustedDeviceTokenStorage $trustedDeviceTokenStorage,
        #[Autowire(service: 'scheb_two_factor.default_trusted_device_manager')]
        private readonly TrustedDeviceManagerInterface $trustedDeviceManager,
        private readonly SluggerInterface $slugger,
        #[Autowire(param: 'solidworx_platform.app.name')]
        private readonly string $appName,
    ) {
    }

    /**
     * The name of the file the browser saves the backup codes as.
     *
     * It leads with the application name because these end up in a downloads folder next to every
     * other file called `backup-codes.txt`, and a user with two accounts has no way to tell them
     * apart otherwise.
     */
    #[ExposeInTemplate]
    public function backupCodesFilename(): string
    {
        $name = $this->slugger->slug($this->appName)->lower()->toString();

        return ($name !== '' ? $name . '-' : '') . 'backup-codes.txt';
    }

    #[PreMount()]
    public function preMount(): void
    {
        $this->totpSecret = $this->totpAuthenticator->generateSecret();
    }

    #[LiveAction()]
    #[IsGranted(attribute: 'IS_AUTHENTICATED_VERY_RECENTLY')]
    public function enableEmailAuth(): void
    {
        $this->newBackupCodes = $this->twoFactor->enableEmail($this->user());
    }

    #[LiveAction()]
    #[IsGranted(attribute: 'IS_AUTHENTICATED_VERY_RECENTLY')]
    public function disableEmailAuth(): void
    {
        $this->twoFactor->disableEmail($this->user());
    }

    public function getQrContent(): string
    {
        $user = $this->getUser();
        assert($user instanceof UserTwoFactorInterface);

        if (! $user->isTotpAuthenticationEnabled()) {
            $user = clone $user;
            $user->setTotpSecret($this->totpSecret);
        }

        $qrContent = $this->totpAuthenticator->getQRContent($user);

        $builder = new Builder(
            writer: new PngWriter(),
            writerOptions: [],
            validateResult: false,
            data: $qrContent,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 10,
            roundBlockSizeMode: RoundBlockSizeMode::Margin,
        );

        return $builder->build()->getDataUri();
    }

    #[LiveAction()]
    #[IsGranted(attribute: 'IS_AUTHENTICATED_VERY_RECENTLY')]
    public function enableTOTPAuth(): void
    {
        $this->submitForm();

        $data = $this->getForm()->getData();

        $secret = is_array($data) && isset($data['secret']) && is_string($data['secret'])
            ? $data['secret']
            : $this->totpSecret;

        $this->newBackupCodes = $this->twoFactor->enableApp($this->user(), $secret);

        $this->dispatchBrowserEvent('modal:close');
    }

    #[LiveAction()]
    #[IsGranted(attribute: 'IS_AUTHENTICATED_VERY_RECENTLY')]
    public function disableTOTPAuth(): void
    {
        $this->twoFactor->disableApp($this->user());
    }

    #[LiveAction()]
    #[IsGranted(attribute: 'IS_AUTHENTICATED_VERY_RECENTLY')]
    public function regenerateBackupCodes(): void
    {
        $user = $this->user();

        if ($user->is2FaEnabled()) {
            $this->newBackupCodes = $this->twoFactor->renewBackupCodes($user);
        }
    }

    #[ExposeInTemplate]
    public function isDeviceTrusted(): bool
    {
        $user = $this->getUser();
        assert($user instanceof UserTwoFactorInterface);

        return $this->trustedDeviceManager->isTrustedDevice($user, 'main');
    }

    #[LiveAction()]
    public function clearTrustedDevice(): void
    {
        $user = $this->getUser();
        assert($user instanceof UserInterface);

        $this->trustedDeviceTokenStorage->clearTrustedToken($user->getUserIdentifier(), 'main');
    }

    /**
     * @return FormInterface<mixed>
     */
    #[Override]
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(TwoFactorVerifyType::class, [
            'secret' => $this->totpSecret,
        ], [
            'secret' => $this->totpSecret,
        ]);
    }

    private function user(): User
    {
        $user = $this->getUser();
        assert($user instanceof User);

        return $user;
    }
}
