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

class OrderStatusHistoryRepository extends AbstractRepository implements RepositoryInterface
{
    const TABLE_NAME = 'order_history';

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
        $langId = (int) \Language::getIdByIso($langIso);

        $this->generateMinimalQuery(self::TABLE_NAME, 'oh');

        $this->joinOrdersOfCurrentShop('oh.id_order', $withSelecParameters);

        // on a page, the order states are looked up for each row: starting from them, or joining them
        // through a buffer, sorts the whole history
        $join = ($withSelecParameters ? 'STRAIGHT_JOIN' : 'INNER JOIN') . ' `' . _DB_PREFIX_;
        $lookup = $withSelecParameters ? ' FORCE INDEX (PRIMARY)' : '';

        $this->query
            ->join($join . 'order_state` os' . $lookup . ' ON os.id_order_state = oh.id_order_State')
            ->join($join . 'order_state_lang` osl' . $lookup . ' ON osl.id_order_state = os.id_order_State AND osl.id_lang = ' . (int) $langId)
        ;

        if ($withSelecParameters) {
            $this->query
                ->select('oh.id_order_state')
                ->select('osl.name')
                ->select('osl.template')
                ->select('oh.date_add')
                ->select('oh.id_order')
                ->select('oh.id_order_history')
                ->select('os.logable AS is_validated')
                ->select('os.delivery AS is_delivered')
                ->select('os.shipped AS is_shipped')
                ->select('os.paid AS is_paid')
                ->select('os.deleted AS is_deleted')
                ->orderBy('oh.id_order_history ASC')
            ;
        }
    }

    /**
     * Seek-based page: returns rows strictly after $lastSeekKey, ordered by oh.id_order_history.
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
            $this->query->where('oh.id_order_history > ' . (int) $lastSeekKey);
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
            ->where("oh.id_order_history IN('" . implode("','", array_map('intval', $contentIds ?: [-1])) . "')")
            ->limit($limit)
        ;

        return $this->runQuery();
    }

    /**
     * Count rows with oh.id_order_history > cursor.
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
            $this->query->where('oh.id_order_history > ' . (int) $lastSeekKey);
        }

        $this->query->select('COUNT(*) as count');

        $result = $this->runQuery(true);

        return !empty($result[0]['count']) ? (int) $result[0]['count'] : 0;
    }

    /**
     * @param array<mixed> $orderIds
     * @param string $langIso
     *
     * @return array<mixed>
     *
     * @throws \PrestaShopDatabaseException
     */
    public function getOrderStatusHistoriesByOrderIds($orderIds, $langIso)
    {
        if (!$orderIds) {
            return [];
        }

        $this->generateFullQuery($langIso, true);

        $this->query->where("oh.id_order IN ('" . implode("','", array_map('intval', $orderIds)) . "')");

        return $this->runQuery();
    }
}
