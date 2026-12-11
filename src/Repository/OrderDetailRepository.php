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

class OrderDetailRepository extends AbstractRepository implements RepositoryInterface
{
    const TABLE_NAME = 'order_detail';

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
        $context = \Context::getContext();

        if ($context == null) {
            throw new \PrestaShopException('Context is null');
        }

        if ($context->shop === null) {
            throw new \PrestaShopException('No shop context');
        }

        $this->generateMinimalQuery(self::TABLE_NAME, 'od');

        $this->joinOrdersOfCurrentShop('od.id_order', $withSelecParameters);

        $this->query
            ->leftJoin('product_shop', 'ps', 'od.product_id = ps.id_product AND ps.id_shop = ' . (int) $context->shop->id)
            ->leftJoin('currency', 'c', 'c.id_currency = o.id_currency')
            ->leftJoin('lang', 'l', 'o.id_lang = l.id_lang')
            ->select('od.id_order_detail')
        ;

        if ($withSelecParameters) {
            // Refunds are aggregated with a plain LEFT JOIN + GROUP BY rather
            // than the previous two correlated subqueries. Those subqueries sat
            // in the SELECT list and were re-run once per output row, each a
            // full scan of order_slip_detail (no index on id_order_detail: it
            // is the 2nd column of the composite PK). The join runs once per
            // page instead, and SUM handles details refunded across several
            // slips (the scalar subquery errored on >1 row). GROUP BY on the
            // id_order_detail PK keeps one row per detail.
            $this->query
                ->leftJoin('order_slip_detail', 'osd', 'osd.id_order_detail = od.id_order_detail')
                ->select('od.id_order')
                ->select('od.product_id')
                ->select('od.product_attribute_id')
                ->select('od.product_quantity')
                ->select('od.unit_price_tax_incl')
                ->select('od.unit_price_tax_excl')
                ->select('SUM(osd.total_price_tax_incl) as refund')
                ->select('SUM(osd.total_price_tax_excl) as refund_tax_excl')
                ->select('c.iso_code as currency')
                ->select('ps.id_category_default as category')
                ->select('l.iso_code')
                ->select('o.conversion_rate as conversion_rate')
                ->groupBy('od.id_order_detail')
                ->orderBy('od.id_order_detail ASC')
            ;
        }
    }

    /**
     * Seek-based page: returns rows strictly after $lastSeekKey, ordered by od.id_order_detail.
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
        // Two-step pagination: the refunds join cannot use an index, which made the page sort every order detail
        $orderDetailIds = $this->getFullSyncPageOrderDetailIds($lastSeekKey, (int) $limit);

        $this->generateFullQuery($langIso, true);

        // -1 when the page is empty: the query still runs, which the explain_sql debug mode relies on
        $this->query->where('od.id_order_detail IN (' . implode(',', $orderDetailIds ?: [-1]) . ')');

        return $this->runQuery();
    }

    /**
     * Ids of the order details of a full sync page, read in primary key order.
     *
     * @param string|null $lastSeekKey
     * @param int $limit
     *
     * @return int[]
     *
     * @throws \PrestaShopException
     * @throws \PrestaShopDatabaseException
     */
    private function getFullSyncPageOrderDetailIds($lastSeekKey, $limit)
    {
        $this->generateMinimalQuery(self::TABLE_NAME, 'od');
        $this->joinOrdersOfCurrentShop('od.id_order', true);

        $this->query
            ->select('od.id_order_detail')
            ->orderBy('od.id_order_detail ASC')
            ->limit($limit)
        ;

        if ($lastSeekKey !== null) {
            $this->query->where('od.id_order_detail > ' . (int) $lastSeekKey);
        }

        return array_map('intval', array_column($this->runQuery(true), 'id_order_detail'));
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
            ->where("od.id_order_detail IN('" . implode("','", array_map('intval', $contentIds ?: [-1])) . "')")
            ->limit($limit)
        ;

        return $this->runQuery();
    }

    /**
     * Count rows with od.id_order_detail > cursor.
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
            $this->query->where('od.id_order_detail > ' . (int) $lastSeekKey);
        }

        $this->query->select('COUNT(*) as count');

        $result = $this->runQuery(true);

        return !empty($result[0]['count']) ? (int) $result[0]['count'] : 0;
    }
}
