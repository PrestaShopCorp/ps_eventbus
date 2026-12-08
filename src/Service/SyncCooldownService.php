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

namespace PrestaShop\Module\PsEventbus\Service;

use PrestaShop\Module\PsEventbus\Config\Config;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SyncCooldownService
{
    const CONFIGURATION_KEY = 'PS_EVENTBUS_SYNC_COOLDOWN_UNTIL';

    /**
     * @param float $now microtime
     *
     * @return int seconds before the next sync request is accepted, 0 when it can run now
     */
    public function getRetryAfter($now)
    {
        $remaining = $this->readCooldownUntil() - $now;

        // further away than a whole cooldown: the server clock changed
        if ($remaining <= 0 || $remaining > Config::SYNC_COOLDOWN_SECONDS) {
            return 0;
        }

        // Retry-After only counts whole seconds
        return (int) ceil($remaining);
    }

    /**
     * @param float $now microtime
     *
     * @return void
     */
    public function startCooldown($now)
    {
        $this->writeCooldownUntil($now + Config::SYNC_COOLDOWN_SECONDS);
    }

    /**
     * @return void
     */
    public function startCooldownNow()
    {
        try {
            $this->startCooldown(microtime(true));
        } catch (\Exception $e) {
        } catch (\Throwable $e) {
        }
    }

    /**
     * @return float microtime
     */
    protected function readCooldownUntil()
    {
        return (float) \Configuration::getGlobalValue(self::CONFIGURATION_KEY);
    }

    /**
     * @param float $microtime
     *
     * @return void
     */
    protected function writeCooldownUntil($microtime)
    {
        \Configuration::updateGlobalValue(self::CONFIGURATION_KEY, sprintf('%.3F', $microtime));
    }
}
