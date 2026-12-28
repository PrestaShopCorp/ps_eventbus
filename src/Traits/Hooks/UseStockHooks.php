<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace PrestaShop\Module\PsEventbus\Traits\Hooks;

use PrestaShop\Module\PsEventbus\Config\Config;
use PrestaShop\Module\PsEventbus\Service\SynchronizationService;

if (!defined('_PS_VERSION_')) {
    exit;
}

trait UseStockHooks
{
    /**
     * @param array<mixed> $parameters
     *
     * @return void
     */
    public function hookActionObjectStockAvailableAddAfter($parameters)
    {
        $this->recordStockChange($parameters);
    }

    /**
     * @param array<mixed> $parameters
     *
     * @return void
     */
    public function hookActionObjectStockAvailableUpdateAfter($parameters)
    {
        $this->recordStockChange($parameters);
    }

    /**
     * A product carries its quantity, and a stock change (an order, a stock edit) does not save the product:
     * the product hooks do not run. The stock change is therefore recorded for the product too.
     *
     * @param array<mixed> $parameters
     *
     * @return void
     */
    private function recordStockChange($parameters)
    {
        /** @var SynchronizationService $synchronizationService * */
        $synchronizationService = $this->getService(Config::SYNC_SERVICE_NAME);

        /** @var \StockAvailable $stockAvailable */
        $stockAvailable = $parameters['object'];

        if (!isset($stockAvailable->id)) {
            return;
        }

        $contents = [Config::COLLECTION_STOCKS => $stockAvailable->id];

        if (!empty($stockAvailable->id_product)) {
            // unique product id, as sent in the products collection. The row of a product that has combinations
            // (attribute 0) matches no unique product and is dropped at sync time.
            $contents[Config::COLLECTION_PRODUCTS] = [
                (int) $stockAvailable->id_product . '-' . (int) $stockAvailable->id_product_attribute,
            ];
        }

        $synchronizationService->sendLiveSync(array_keys($contents), Config::INCREMENTAL_TYPE_UPSERT);
        $synchronizationService->insertContentIntoIncremental(
            $contents,
            Config::INCREMENTAL_TYPE_UPSERT,
            date(Config::MYSQL_DATE_FORMAT),
            $this->shopId,
            true
        );
    }
}
