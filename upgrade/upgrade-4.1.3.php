<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Adds `remaining_objects` to eventbus_type_sync: the number of objects left to send in a
 * running full sync, stored after each page instead of being counted again.
 *
 * It starts NULL for every row: a running full sync counts once on its next page.
 *
 * Safe to run again: the column is only added when it is missing.
 *
 * @return bool
 */
function upgrade_module_4_1_3()
{
    $db = Db::getInstance();
    $table = _DB_PREFIX_ . 'eventbus_type_sync';

    $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '`');

    if (!is_array($columns) || empty($columns)) {
        return false;
    }

    if (in_array('remaining_objects', array_column($columns, 'Field'), true)) {
        return true;
    }

    return (bool) $db->execute('ALTER TABLE `' . $table . '` ADD COLUMN `remaining_objects` INT(10) UNSIGNED DEFAULT NULL AFTER `last_seek_key`');
}
