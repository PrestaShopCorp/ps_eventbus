<?php

namespace PrestaShop\Module\PsEventbus\Tests\Service;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Api\CloudSyncClient;
use PrestaShop\Module\PsEventbus\Config\Config;
use PrestaShop\Module\PsEventbus\Handler\ErrorHandler\ErrorHandler;
use PrestaShop\Module\PsEventbus\Repository\IncrementalSyncRepository;
use PrestaShop\Module\PsEventbus\Repository\LiveSyncRepository;
use PrestaShop\Module\PsEventbus\Repository\SyncRepository;
use PrestaShop\Module\PsEventbus\Service\ShopContent\LanguagesService;
use PrestaShop\Module\PsEventbus\Service\SynchronizationService;

class SynchronizationServiceTest extends TestCase
{
    /**
     * @var array<int, array<string, mixed>>
     */
    private $insertedRows = [];

    /**
     * @var string[] "type lang" pairs
     */
    private $purged = [];

    /**
     * @var string[]
     */
    private $fullSyncReset = [];

    public function testRecordsTheEventWhenTheSizeCheckRuns()
    {
        $this->insertWhileTheSizeCheckRuns([]);

        $this->assertSame([], $this->purged);
        $this->assertSame(
            [['carts', 'en'], ['cart_products', 'en'], ['carts', 'fr'], ['cart_products', 'fr']],
            $this->insertedTypesAndLangs()
        );
    }

    public function testPurgesAndResetsOnlyTheOversizedTypeAndLanguage()
    {
        $this->insertWhileTheSizeCheckRuns([Config::COLLECTION_CART_PRODUCTS => ['fr']]);

        $this->assertSame(['cart_products fr'], $this->purged);
        $this->assertSame(['cart_products fr'], $this->fullSyncReset);
        $this->assertSame(
            [['carts', 'en'], ['cart_products', 'en'], ['carts', 'fr']],
            $this->insertedTypesAndLangs()
        );
    }

    /**
     * @param array<string, string[]> $oversizedLangIsos languages over the size limit, per content type
     */
    private function insertWhileTheSizeCheckRuns(array $oversizedLangIsos)
    {
        $syncRepository = $this->createMock(SyncRepository::class);
        $syncRepository->method('isFullSyncDoneForThisTypeSync')->willReturnCallback(function ($type, $langIso) {
            return !in_array($type . ' ' . $langIso, $this->fullSyncReset);
        });
        $syncRepository->method('upsertTypeSync')->willReturnCallback(function ($type, $lastSeekKey, $date, $fullSyncFinished, $langIso) {
            $this->fullSyncReset[] = $type . ' ' . $langIso;
        });

        $incrementalSyncRepository = $this->createMock(IncrementalSyncRepository::class);
        $incrementalSyncRepository->method('getLangIsosOverSize')->willReturnCallback(function ($type) use ($oversizedLangIsos) {
            return isset($oversizedLangIsos[$type]) ? $oversizedLangIsos[$type] : [];
        });
        $incrementalSyncRepository->method('removeIncrementalSyncObjectsByTypeAndLang')->willReturnCallback(function ($type, $langIso) {
            $this->purged[] = $type . ' ' . $langIso;

            return true;
        });
        $incrementalSyncRepository->method('insertIncrementalObject')->willReturnCallback(function (array $rows) {
            $this->insertedRows = array_merge($this->insertedRows, $rows);
        });

        $languagesService = $this->createMock(LanguagesService::class);
        $languagesService->method('getLanguagesIsoCodes')->willReturn(['en', 'fr']);

        $service = $this->getMockBuilder(SynchronizationService::class)
            ->setConstructorArgs([
                $this->createMock(CloudSyncClient::class),
                $syncRepository,
                $incrementalSyncRepository,
                $this->createMock(LiveSyncRepository::class),
                $languagesService,
                $this->createMock(ErrorHandler::class),
            ])
            ->onlyMethods(['shouldCheckOutboxSize'])
            ->getMock();
        $service->method('shouldCheckOutboxSize')->willReturn(true);

        $service->insertContentIntoIncremental(
            [Config::COLLECTION_CARTS => 7, Config::COLLECTION_CART_PRODUCTS => 7],
            Config::INCREMENTAL_TYPE_UPSERT,
            '2026-11-01 12:00:00',
            1,
            true
        );
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function insertedTypesAndLangs()
    {
        return array_map(function (array $row) {
            return [$row['type'], $row['lang_iso']];
        }, $this->insertedRows);
    }
}
