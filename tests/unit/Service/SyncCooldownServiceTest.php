<?php

namespace PrestaShop\Module\PsEventbus\Tests\Service;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Config\Config;
use PrestaShop\Module\PsEventbus\Service\SyncCooldownService;

class SyncCooldownServiceTest extends TestCase
{
    const NOW = 1800000000;

    /** @var int */
    private $cooldownUntil = 0;

    public function testAFastRequestStartsNoCooldown()
    {
        $service = $this->createService();

        $service->startCooldown(Config::SYNC_COOLDOWN_MIN_REQUEST_SECONDS - 0.1, self::NOW);

        $this->assertSame(0, $service->getRetryAfter(self::NOW));
    }

    public function testASlowRequestIsFollowedByACooldownOfItsOwnDuration()
    {
        $service = $this->createService();

        $service->startCooldown(12.3, self::NOW);

        $this->assertSame(13, $service->getRetryAfter(self::NOW));
        $this->assertSame(1, $service->getRetryAfter(self::NOW + 12));
        $this->assertSame(0, $service->getRetryAfter(self::NOW + 13));
    }

    public function testTheCooldownIsCapped()
    {
        $service = $this->createService();

        $service->startCooldown(Config::SYNC_COOLDOWN_MAX_SECONDS * 10, self::NOW);

        $this->assertSame(Config::SYNC_COOLDOWN_MAX_SECONDS, $service->getRetryAfter(self::NOW));
    }

    private function createService()
    {
        $service = $this->getMockBuilder(SyncCooldownService::class)
            ->onlyMethods(['readCooldownUntil', 'writeCooldownUntil'])
            ->getMock();
        $service->method('readCooldownUntil')->willReturnCallback(function () {
            return $this->cooldownUntil;
        });
        $service->method('writeCooldownUntil')->willReturnCallback(function ($timestamp) {
            $this->cooldownUntil = $timestamp;
        });

        return $service;
    }
}
