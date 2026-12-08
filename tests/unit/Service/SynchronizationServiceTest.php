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
    public function testRecordsTheEventWhenTheSizeCheckRuns()
    {
        $insertedRows = [];

        $syncRepository = $this->createMock(SyncRepository::class);
        $syncRepository->method('isFullSyncDoneForThisTypeSync')->willReturn(true);

        $incrementalSyncRepository = $this->createMock(IncrementalSyncRepository::class);
        $incrementalSyncRepository->method('getIncrementalSyncObjectCountByType')->willReturn(10);
        $incrementalSyncRepository->expects($this->never())->method('removeIncrementaSyncObjectByType');
        $incrementalSyncRepository->method('insertIncrementalObject')->willReturnCallback(function (array $rows) use (&$insertedRows) {
            $insertedRows = array_merge($insertedRows, $rows);
        });

        $languagesService = $this->createMock(LanguagesService::class);
        $languagesService->method('getDefaultLanguageIsoCode')->willReturn('en');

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
            false
        );

        $this->assertSame(
            [[Config::COLLECTION_CARTS, 7], [Config::COLLECTION_CART_PRODUCTS, 7]],
            array_map(function (array $row) {
                return [$row['type'], $row['id_object']];
            }, $insertedRows)
        );
    }
}
