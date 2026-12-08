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
 * @return bool
 */
function upgrade_module_3_0_0($module)
{
    $db = Db::getInstance();

    $query = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'eventbus_live_sync` (
        `shop_content`   VARCHAR(50) NOT NULL,
        `last_change_at` DATETIME    NOT NULL,
        PRIMARY KEY (`shop_content`)
    ) ENGINE = ' . _MYSQL_ENGINE_ . '
      DEFAULT CHARSET = utf8;';

    $results = [
        $db->execute($query),
        (bool) $module->registerHook([
            'actionObjectCartRuleAddAfter',
            'actionObjectCartRuleDeleteAfter',
            'actionObjectCartRuleUpdateAfter',
        ]),
    ];

    return !in_array(false, $results, true);
}
