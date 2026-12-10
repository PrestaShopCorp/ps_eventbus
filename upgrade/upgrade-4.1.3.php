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
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Registers the hooks added in 4.0.0 and 4.0.3, which no upgrade script registered:
 * only the shops that installed the module in 4.x had them.
 *
 * Unregisters the hooks of the versions before 4.0.0 that are no longer needed:
 * only the shops that installed the module before 4.0.0 still have them.
 *
 * @param Ps_eventbus $module
 *
 * @return bool
 */
function upgrade_module_4_1_3($module)
{
    $unneededHooks = [
        // Replaced in 4.0.0 by the StockAvailable and StockMvt hooks
        'actionObjectStockAddAfter',
        'actionObjectStockUpdateAfter',

        // A new tax is not used by any tax rule yet
        'actionObjectTaxAddAfter',

        // No shop content reads the zone table
        'actionObjectZoneAddAfter',
        'actionObjectZoneUpdateAfter',
    ];

    foreach ($unneededHooks as $hook) {
        // A hook unknown to the shop has no id
        if (Hook::getIdByName($hook)) {
            $module->unregisterHook($hook);
        }
    }

    return (bool) $module->registerHook([
        'actionObjectCombinationAddAfter',
        'actionObjectCombinationUpdateAfter',

        'actionObjectCurrencyDeleteAfter',

        'actionObjectImageTypeAddAfter',
        'actionObjectImageTypeUpdateAfter',
        'actionObjectImageTypeDeleteAfter',

        'actionObjectOrderCarrierAddAfter',
        'actionObjectOrderCarrierUpdateAfter',

        'actionObjectOrderCartRuleAddAfter',
        'actionObjectOrderCartRuleUpdateAfter',

        'actionObjectOrderDetailAddAfter',
        'actionObjectOrderDetailUpdateAfter',

        'actionObjectOrderHistoryAddAfter',
        'actionObjectOrderHistoryUpdateAfter',

        'actionObjectStockAvailableAddAfter',
        'actionObjectStockAvailableUpdateAfter',

        'actionObjectStockMvtAddAfter',
    ]);
}
