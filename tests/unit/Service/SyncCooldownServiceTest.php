<?php

namespace PrestaShop\Module\PsEventbus\Tests\Service;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Config\Config;
use PrestaShop\Module\PsEventbus\Service\SyncCooldownService;

class SyncCooldownServiceTest extends TestCase
{
    const NOW = 1800000000.0;

    /** @var float */
    private $cooldownUntil = 0.0;

    public function testARequestIsAcceptedWhenNoCooldownIsRunning()
    {
        $this->assertSame(0, $this->createService()->getRetryAfter(self::NOW));
    }

    public function testARequestIsRefusedUntilTheCooldownEnds()
    {
        $service = $this->createService();

        $service->startCooldown(self::NOW);

        $this->assertSame(1, $service->getRetryAfter(self::NOW));
        $this->assertSame(1, $service->getRetryAfter(self::NOW + Config::SYNC_COOLDOWN_SECONDS - 0.01));
        $this->assertSame(0, $service->getRetryAfter(self::NOW + Config::SYNC_COOLDOWN_SECONDS));
    }

    private function createService()
    {
        $service = $this->getMockBuilder(SyncCooldownService::class)
            ->onlyMethods(['readCooldownUntil', 'writeCooldownUntil'])
            ->getMock();
        $service->method('readCooldownUntil')->willReturnCallback(function () {
            return $this->cooldownUntil;
        });
        $service->method('writeCooldownUntil')->willReturnCallback(function ($microtime) {
            $this->cooldownUntil = $microtime;
        });

        return $service;
    }
}
