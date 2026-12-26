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

namespace SolidWorx\Platform\Tests\Bundle\DataGrid\Controller;

use const JSON_THROW_ON_ERROR;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\UsesClass;
use SolidWorx\Platform\DataGridBundle\Controller\SaveGridPreferencesController;
use SolidWorx\Platform\DataGridBundle\Preferences\GridPreferences;
use SolidWorx\Platform\DataGridBundle\Preferences\UserGridPreferenceStorage;
use SolidWorx\Platform\DataGridBundle\Twig\Components\DataGrid;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Fixtures\Entity\GridUser;
use SolidWorx\Platform\Tests\Bundle\DataGrid\Kernel\DataGridKernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use function html_entity_decode;
use function json_decode;
use function json_encode;

/**
 * Column visibility and row density are saved per user and per grid, only for the signed-in user,
 * and read back when the grid renders.
 */
#[CoversClass(SaveGridPreferencesController::class)]
#[CoversClass(DataGrid::class)]
#[UsesClass(GridPreferences::class)]
#[UsesClass(UserGridPreferenceStorage::class)]
#[RequiresPhpExtension('pdo_sqlite')]
final class SaveGridPreferencesControllerTest extends DataGridKernelTestCase
{
    #[Override]
    protected function datagridConfig(): array
    {
        return [
            'preferences' => [
                'enabled' => true,
            ],
        ];
    }

    public function testAUsersColumnsAndDensityAreSavedForThatGrid(): void
    {
        $this->logIn('user');

        $this->save('client', [
            'columns' => [
                'notes' => false,
                'companyName' => true,
            ],
        ]);
        $this->save('client', [
            'density' => 'compact',
        ]);

        $this->assertSame([
            'datagrid' => [
                'client' => [
                    'columns' => [
                        'notes' => false,
                        'companyName' => true,
                    ],
                    'density' => 'compact',
                ],
            ],
        ], $this->storedPreferences('user'));
    }

    public function testOneUsersPreferencesDoNotReachAnotherUser(): void
    {
        $this->logIn('user');
        $this->save('client', [
            'density' => 'compact',
        ]);

        $this->logIn('admin');
        $this->assertSame('comfortable', $this->renderedDensity('client'));
        $this->assertSame([], $this->storedPreferences('admin'));

        $this->logIn('user');
        $this->assertSame('compact', $this->renderedDensity('client'));
    }

    public function testPreferencesAreKeptPerGrid(): void
    {
        $this->logIn('user');
        $this->save('client', [
            'density' => 'compact',
            'columns' => [
                'notes' => false,
            ],
        ]);
        $this->save('sortable_client', [
            'columns' => [
                'seatCount' => false,
            ],
        ]);

        $this->assertSame('comfortable', $this->renderedDensity('sortable_client'));

        $options = $this->renderedOptions('client');
        $this->assertIsArray($options['preferences'] ?? null);
        $this->assertSame([
            'notes' => false,
        ], $options['preferences']['columns'] ?? null);

        $options = $this->renderedOptions('sortable_client');
        $this->assertIsArray($options['preferences'] ?? null);
        $this->assertSame([
            'seatCount' => false,
        ], $options['preferences']['columns'] ?? null);
    }

    public function testASignedOutVisitorCannotSave(): void
    {
        $this->post('client', [
            'density' => 'compact',
        ], 'any');

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    public function testARequestWithoutTheCsrfTokenIsRefused(): void
    {
        $this->logIn('user');

        $this->post('client', [
            'density' => 'compact',
        ], 'forged');

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
        $this->assertSame([], $this->storedPreferences('user'));
    }

    public function testAFormPostIsRefused(): void
    {
        $this->logIn('user');

        $this->client->request('POST', '/datagrid/preferences/client', [
            'density' => 'compact',
        ], server: [
            'HTTP_X_CSRF_TOKEN' => $this->csrfToken(),
        ]);

        $this->assertSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, $this->client->getResponse()->getStatusCode());
    }

    public function testAnUnknownGridIsRefused(): void
    {
        $this->logIn('user');

        $this->post('no_such_grid', [
            'density' => 'compact',
        ], $this->csrfToken());

        $this->assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
        $this->assertSame([], $this->storedPreferences('user'));
    }

    public function testInvalidPreferencesAreRefused(): void
    {
        $this->logIn('user');

        foreach ([
            [
                'density' => 'huge',
            ],
            [
                'columns' => [
                    'notes' => 'no',
                ],
            ],
            [
                'columns' => ['notes'],
            ],
            [
                'columns' => [
                    '<script>' => true,
                ],
            ],
        ] as $body) {
            $this->post('client', $body, $this->csrfToken());

            $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode(), json_encode($body, JSON_THROW_ON_ERROR));
        }

        $this->assertSame([], $this->storedPreferences('user'));
    }

    public function testTheDensitySwitchIsOfferedToASignedInUser(): void
    {
        $this->logIn('user');
        $this->client->request('GET', '/grid/client');

        $crawler = new Crawler((string) $this->client->getResponse()->getContent());

        $this->assertCount(2, $crawler->filter('[data-datagrid-density]'));
        $this->assertSame('true', $crawler->filter('[data-datagrid-density="comfortable"]')->attr('aria-pressed'));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(string $grid, array $body): void
    {
        $this->post($grid, $body, $this->csrfToken());

        $this->assertSame(Response::HTTP_NO_CONTENT, $this->client->getResponse()->getStatusCode(), (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed>|list<mixed> $body
     */
    private function post(string $grid, array $body, string $csrfToken): void
    {
        $this->client->request('POST', '/datagrid/preferences/' . $grid, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrfToken,
        ], content: json_encode($body, JSON_THROW_ON_ERROR));
    }

    private function csrfToken(): string
    {
        $this->client->request('GET', '/_test/csrf/' . SaveGridPreferencesController::CSRF_TOKEN_ID);

        return (string) $this->client->getResponse()->getContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function storedPreferences(string $username): array
    {
        $this->entityManager->clear();
        $user = $this->entityManager->getRepository(GridUser::class)->findOneBy([
            'username' => $username,
        ]);
        $this->assertInstanceOf(GridUser::class, $user);

        return $user->getPreferences();
    }

    private function renderedDensity(string $grid): string
    {
        $this->client->request('GET', '/grid/' . $grid);
        $crawler = new Crawler((string) $this->client->getResponse()->getContent());

        $pressed = $crawler->filter('[data-datagrid-density][aria-pressed="true"]');
        $this->assertCount(1, $pressed);

        return (string) $pressed->attr('data-datagrid-density');
    }

    /**
     * @return array<string, mixed>
     */
    private function renderedOptions(string $grid): array
    {
        $this->client->request('GET', '/grid/' . $grid);
        $crawler = new Crawler((string) $this->client->getResponse()->getContent());

        $options = json_decode(html_entity_decode((string) $crawler->filter('[data-datagrid-options]')->attr('data-datagrid-options')), associative: true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($options);

        /** @var array<string, mixed> $options */
        return $options;
    }
}
