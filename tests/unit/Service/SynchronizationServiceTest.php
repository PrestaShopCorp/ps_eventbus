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
     * @dataProvider remainingObjectsProvider
     *
     * @param int|null $storedRemainingObjects
     * @param int $sentObjects
     * @param int|null $expected
     */
    public function testEstimatesTheRemainingObjectsFromTheStoredCount($storedRemainingObjects, $sentObjects, $expected)
    {
        $service = new SynchronizationService(
            $this->createMock(CloudSyncClient::class),
            $this->createMock(SyncRepository::class),
            $this->createMock(IncrementalSyncRepository::class),
            $this->createMock(LiveSyncRepository::class),
            $this->createMock(LanguagesService::class),
            $this->createMock(ErrorHandler::class)
        );

        $this->assertSame($expected, $service->estimateRemainingObjects($storedRemainingObjects, $sentObjects));
    }

    /**
     * @return array<string, array<int, int|null>>
     */
    public static function remainingObjectsProvider()
    {
        return [
            'never counted: count' => [null, 50, null],
            'page in the middle: subtract' => [500, 50, 450],
            'last page by the estimate: count to confirm' => [50, 50, null],
            'more sent than estimated: count to confirm' => [30, 50, null],
            'empty page: count to confirm' => [500, 0, null],
        ];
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
