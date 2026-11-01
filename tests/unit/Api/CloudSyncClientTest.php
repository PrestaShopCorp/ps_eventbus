<?php

namespace PrestaShop\Module\PsEventbus\Tests\Api;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Api\CloudSyncClient;
use PrestaShop\Module\PsEventbus\Service\PsAccountsAdapterService;

class CloudSyncClientTest extends TestCase
{
    public function testDoesNotReadTheAccountsCredentialsWhenBuilt()
    {
        // the module class needs the core: this test stands in for it, the constructor only stores it
        if (!class_exists('Ps_eventbus', false)) {
            class_alias(self::class, 'Ps_eventbus');
        }

        $psAccountsAdapterService = $this->createMock(PsAccountsAdapterService::class);
        $psAccountsAdapterService->expects($this->never())->method('getShopToken');
        $psAccountsAdapterService->expects($this->never())->method('getShopUuid');

        new CloudSyncClient('', '', '', $this, $psAccountsAdapterService);
    }
}
