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
     * @var string[]
     */
    private $fullSyncReset = [];

    public function testRecordsTheEventWhenTheSizeCheckRuns()
    {
        $incrementalSyncRepository = $this->createIncrementalSyncRepository(10);
        $incrementalSyncRepository->expects($this->never())->method('removeIncrementaSyncObjectByType');

        $this->assertSame(
            [[Config::COLLECTION_CARTS, 7], [Config::COLLECTION_CART_PRODUCTS, 7]],
            $this->insertWhileTheSizeCheckRuns($incrementalSyncRepository)
        );
    }

    public function testKeepsTheOutboxAtTheCap()
    {
        $incrementalSyncRepository = $this->createIncrementalSyncRepository(Config::INCREMENTAL_SYNC_MAX_TABLE_SIZE);
        $incrementalSyncRepository->expects($this->never())->method('removeIncrementaSyncObjectByType');

        $this->insertWhileTheSizeCheckRuns($incrementalSyncRepository);

        $this->assertSame([], $this->fullSyncReset);
    }

    public function testPurgesAndResetsTheFullSyncAboveTheCap()
    {
        $incrementalSyncRepository = $this->createIncrementalSyncRepository(Config::INCREMENTAL_SYNC_MAX_TABLE_SIZE + 1);
        $incrementalSyncRepository->expects($this->once())
            ->method('removeIncrementaSyncObjectByType')
            ->with(Config::COLLECTION_CARTS)
            ->willReturn(true);

        $this->insertWhileTheSizeCheckRuns($incrementalSyncRepository);

        $this->assertSame([Config::COLLECTION_CARTS], $this->fullSyncReset);
    }

    /**
     * @param int $outboxSize
     *
     * @return IncrementalSyncRepository&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createIncrementalSyncRepository($outboxSize)
    {
        $incrementalSyncRepository = $this->createMock(IncrementalSyncRepository::class);
        $incrementalSyncRepository->method('getIncrementalSyncObjectCountByType')->willReturn($outboxSize);
        $incrementalSyncRepository->method('insertIncrementalObject')->willReturnCallback(function (array $rows) {
            $this->insertedRows = array_merge($this->insertedRows, $rows);
        });

        return $incrementalSyncRepository;
    }

    /**
     * @param IncrementalSyncRepository $incrementalSyncRepository
     *
     * @return array<int, array<int, mixed>> [type, id_object] of the recorded rows
     */
    private function insertWhileTheSizeCheckRuns($incrementalSyncRepository)
    {
        $syncRepository = $this->createMock(SyncRepository::class);
        $syncRepository->method('isFullSyncDoneForThisTypeSync')->willReturn(true);
        $syncRepository->method('resetFullSyncByType')->willReturnCallback(function ($type) {
            $this->fullSyncReset[] = $type;

            return true;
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

        return array_map(function (array $row) {
            return [$row['type'], $row['id_object']];
        }, $this->insertedRows);
    }
}
