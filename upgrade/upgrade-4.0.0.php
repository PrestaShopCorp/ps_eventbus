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
function upgrade_module_4_0_0()
{
    $db = Db::getInstance();

    // Retirer les doublons de la table type sync
    if (!eventbusUpgradeRemoveDuplicateEntryFromTypeSyncTable($db)) {
        throw new PrestaShopException('Failed to remove duplicate entry from eventbus_type_sync.');
    }

    // Ajouter la clé primaire
    if (!eventbusUpgradeAddPrimaryKeyToTypeSyncTable($db)) {
        throw new PrestaShopException('Failed to add primary key to eventbus_type_sync.');
    }

    // Ajouter la colonne action
    if (!eventbusUpgradeAddActionToIncrementalSyncTable($db)) {
        throw new PrestaShopException("Failed to add 'action' column to eventbus_incremental_sync.");
    }

    // Migrer les données
    if (!eventbusUpgradeMigrateDeleteTableToIncremantalTable($db)) {
        throw new PrestaShopException('Failed to migrate data to eventbus_incremental_sync.');
    }

    // relancer une full sync pour products (erreurs de synchro par le passé)
    if (!eventbusUpgradeResetProductFullSync($db)) {
        throw new PrestaShopException('Failed to migrate data to eventbus_incremental_sync.');
    }

    return true;
}

function eventbusUpgradeRemoveDuplicateEntryFromTypeSyncTable($db)
{
    if (eventbusUpgradeTableTypeSyncAlreadyMigrated($db)) {
        return true;
    }

    $table = '`' . _DB_PREFIX_ . 'eventbus_type_sync`';
    $oldTable = '`' . _DB_PREFIX_ . 'eventbus_type_sync_old`';
    $queries = [];

    // Check if old table exist (after error at install ?)
    if ($db->executeS("SHOW TABLES LIKE '" . _DB_PREFIX_ . "eventbus_type_sync_old';")) {
        // A previous run stopped midway: the original data is in the old table, the new one is a partial copy
        $queries[] = 'DROP TABLE IF EXISTS ' . $table;
        $queries[] = 'RENAME TABLE ' . $oldTable . ' TO ' . $table;
    }

    // Rename original table to old (for temporary edit)
    $queries[] = 'RENAME TABLE ' . $table . ' TO ' . $oldTable;

    // Create new table, clone of original table (old here)
    $queries[] = 'CREATE TABLE ' . $table . ' LIKE ' . $oldTable;

    // Migrate data from old table to new table, and remove duplicate entries
    $queries[] = '
        INSERT INTO ' . $table . ' (`type`, `offset`, `id_shop`, `lang_iso`, `full_sync_finished`, `last_sync_date`)
        SELECT
            `type`,
            CASE
                WHEN COUNT(*) > 1 THEN 0 -- Si plusieurs entrées similaires, offset = 0
                ELSE MAX(`offset`) -- Sinon, on garde la valeur existante
            END AS `offset`,
            `id_shop`,
            `lang_iso`,
            CASE
                WHEN COUNT(*) > 1 THEN 0 -- Si plusieurs entrées similaires, full_sync_finished = 0
                ELSE MAX(`full_sync_finished`) -- Sinon, on garde la valeur existante
            END AS `full_sync_finished`,
            CASE
                WHEN COUNT(*) > 1 THEN MAX(`last_sync_date`) -- Si plusieurs entrées similaires, garder la dernière date
                ELSE MAX(`last_sync_date`) -- Sinon, on garde la date existante
            END AS `last_sync_date`
        FROM ' . $oldTable . '
        GROUP BY `type`, `id_shop`, `lang_iso`
    ';

    // remove old table
    $queries[] = 'DROP TABLE ' . $oldTable;

    foreach ($queries as $query) {
        if (!$db->query($query)) {
            return false;
        }
    }

    return true;
}

function eventbusUpgradeAddPrimaryKeyToTypeSyncTable($db)
{
    if (eventbusUpgradeTableTypeSyncAlreadyMigrated($db)) {
        return true;
    }

    // Add primary key
    $editTypeSyncTable = 'ALTER TABLE `' . _DB_PREFIX_ . 'eventbus_type_sync` ADD PRIMARY KEY (type, id_shop, lang_iso);';

    return (bool) $db->query($editTypeSyncTable);
}

function eventbusUpgradeAddActionToIncrementalSyncTable($db)
{
    // Check if the 'action' column exists in the table, if column not exist, this migration script aren't executed before
    $checkColumnQuery = 'SHOW COLUMNS FROM `' . _DB_PREFIX_ . "eventbus_incremental_sync` LIKE 'action';";
    $columns = $db->executeS($checkColumnQuery);

    // Add 'action' column if it does'nt exist
    if (empty($columns)) {
        $editIncrementalTable = '
            ALTER TABLE `' . _DB_PREFIX_ . "eventbus_incremental_sync`
            ADD action varchar(50) NOT NULL DEFAULT 'upsert',
            MODIFY COLUMN id_object VARCHAR(50);
        ";

        return (bool) $db->query($editIncrementalTable);
    }

    return true; // Column already exists, no need to alter
}

function eventbusUpgradeMigrateDeleteTableToIncremantalTable($db)
{
    // check if 'ps_eventbus_deleted_objects' exist
    $checkDeletedTableExistsQuery = "SHOW TABLES LIKE '" . _DB_PREFIX_ . "eventbus_deleted_objects'";
    $tableExists = $db->executeS($checkDeletedTableExistsQuery);

    if (!$tableExists) {
        return true;
    }

    // Get default lang_iso
    $defaultLangId = Configuration::get('PS_LANG_DEFAULT');
    $defaultLangIso = Language::getIsoById($defaultLangId);

    // Prepare the query with dynamic lang_iso
    $migrationRequest = sprintf(
        'INSERT INTO `' . _DB_PREFIX_ . "eventbus_incremental_sync` (type, id_object, id_shop, lang_iso, created_at, action)
        SELECT
            type,
            id_object,
            id_shop,
            '%s', -- This is a dynamic value
            created_at,
            'deleted'
        FROM `" . _DB_PREFIX_ . 'eventbus_deleted_objects`
        ON DUPLICATE KEY UPDATE
            type = VALUES(type),
            id_object = VALUES(id_object),
            id_shop = VALUES(id_shop),
            lang_iso = VALUES(lang_iso),
            created_at = VALUES(created_at),
            action = VALUES(action);',
        $defaultLangIso // This is where the dynamic value is injected
    );

    if (!$db->query($migrationRequest)) {
        return false;
    }

    // Drop eventbus_deleted_objects table
    $dropDeletedTable = 'DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'eventbus_deleted_objects`';

    return (bool) $db->query($dropDeletedTable);
}

function eventbusUpgradeTableTypeSyncAlreadyMigrated($db)
{
    // Check if the primary key exists by inspecting the indexes
    $checkPrimaryKeyQuery = 'SHOW INDEXES FROM `' . _DB_PREFIX_ . "eventbus_type_sync` WHERE Key_name = 'PRIMARY';";

    // Exécuter la requête pour obtenir les index et vérifier s'il y a un index primaire
    return $db->executeS($checkPrimaryKeyQuery);
}

function eventbusUpgradeResetProductFullSync($db)
{
    $resetProductFullSyncQuery = 'DELETE FROM `' . _DB_PREFIX_ . "eventbus_type_sync` WHERE type = 'products'";

    return (bool) $db->query($resetProductFullSyncQuery);
}
