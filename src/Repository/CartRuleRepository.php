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

namespace PrestaShop\Module\PsEventbus\Repository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class CartRuleRepository extends AbstractRepository implements RepositoryInterface
{
    const TABLE_NAME = 'cart_rule';

    /**
     * @param string $langIso
     * @param bool $withSelecParameters
     *
     * @return void
     *
     * @throws \PrestaShopException
     */
    public function generateFullQuery($langIso, $withSelecParameters)
    {
        $this->generateMinimalQuery(self::TABLE_NAME, 'cr');

        // a cart rule without shop restriction applies to every shop
        if ($this->isMultishop()) {
            $this->query->where('
                cr.shop_restriction = 0
                OR EXISTS (
                    SELECT 1
                    FROM `' . _DB_PREFIX_ . 'cart_rule_shop` crs
                    WHERE crs.id_cart_rule = cr.id_cart_rule
                    AND crs.id_shop = ' . (int) parent::getShopContext()->id . '
                )
            ');
        }

        if ($withSelecParameters) {
            $this->query
                ->select('cr.id_cart_rule')
                ->select('cr.id_customer')
                ->select('cr.code')
                ->select('cr.date_from AS "from"')
                ->select('cr.date_to AS "to"')
                ->select('cr.description')
                ->select('cr.quantity')
                ->select('cr.quantity_per_user')
                ->select('cr.priority')
                ->select('cr.partial_use')
                ->select('cr.minimum_amount')
                ->select('cr.minimum_amount_tax')
                ->select('cr.minimum_amount_currency')
                ->select('cr.minimum_amount_shipping')
                ->select('cr.country_restriction')
                ->select('cr.carrier_restriction')
                ->select('cr.group_restriction')
                ->select('cr.cart_rule_restriction')
                ->select('cr.product_restriction')
                ->select('cr.shop_restriction')
                ->select('cr.free_shipping')
                ->select('cr.reduction_percent')
                ->select('cr.reduction_amount')
                ->select('cr.reduction_tax')
                ->select('cr.reduction_currency')
                ->select('cr.reduction_product')
                ->select('cr.gift_product')
                ->select('cr.gift_product_attribute')
                ->select('cr.highlight')
                ->select('cr.active')
                ->select('cr.date_add AS created_at')
                ->select('cr.date_upd AS updated_at')
                ->orderBy('cr.id_cart_rule ASC')
            ;

            if (defined('_PS_VERSION_') && version_compare(_PS_VERSION_, '1.7', '>=')) {
                $this->query->select('cr.reduction_exclude_special');
            }
        }
    }

    /**
     * Seek-based page: returns rows strictly after $lastSeekKey, ordered by cr.id_cart_rule.
     *
     * @param string|null $lastSeekKey
     * @param int $limit
     * @param string $langIso
     *
     * @return array<mixed>
     *
     * @throws \PrestaShopException
     * @throws \PrestaShopDatabaseException
     */
    public function retrieveContentsForFull($lastSeekKey, $limit, $langIso)
    {
        $this->generateFullQuery($langIso, true);

        if ($lastSeekKey !== null) {
            $this->query->where('cr.id_cart_rule > ' . (int) $lastSeekKey);
        }

        $this->query->limit((int) $limit);

        return $this->runQuery();
    }

    /**
     * @param int $limit
     * @param array<mixed> $contentIds
     * @param string $langIso
     *
     * @return array<mixed>
     *
     * @throws \PrestaShopException
     * @throws \PrestaShopDatabaseException
     */
    public function retrieveContentsForIncremental($limit, $contentIds, $langIso)
    {
        $this->generateFullQuery($langIso, true);

        $this->query
            ->where("cr.id_cart_rule IN('" . implode("','", array_map('intval', $contentIds ?: [-1])) . "')")
            ->limit($limit)
        ;

        return $this->runQuery();
    }

    /**
     * Count rows with cr.id_cart_rule > cursor.
     *
     * @param string|null $lastSeekKey
     * @param string $langIso
     *
     * @return int
     *
     * @throws \PrestaShopException
     * @throws \PrestaShopDatabaseException
     */
    public function countFullSyncContentLeft($lastSeekKey, $langIso)
    {
        $this->generateFullQuery($langIso, false);

        if ($lastSeekKey !== null) {
            $this->query->where('cr.id_cart_rule > ' . (int) $lastSeekKey);
        }

        $this->query->select('COUNT(*) as count');

        $result = $this->runQuery(true);

        return !empty($result[0]['count']) ? (int) $result[0]['count'] : 0;
    }
}
