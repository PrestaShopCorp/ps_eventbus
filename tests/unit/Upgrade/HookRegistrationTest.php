<?php

namespace PrestaShop\Module\PsEventbus\Tests\Upgrade;

use PHPUnit\Framework\TestCase;
use PrestaShop\Module\PsEventbus\Traits\UseHooks;

class HookRegistrationTest extends TestCase
{
    /**
     * Hooks of the 1.0.0 release: every shop got them at install.
     */
    const INITIAL_HOOKS = [
        'actionObjectCartAddAfter',
        'actionObjectCartUpdateAfter',
        'actionObjectCategoryAddAfter',
        'actionObjectCategoryDeleteAfter',
        'actionObjectCategoryUpdateAfter',
        'actionObjectOrderAddAfter',
        'actionObjectOrderUpdateAfter',
        'actionObjectProductAddAfter',
        'actionObjectProductDeleteAfter',
        'actionObjectProductUpdateAfter',
    ];

    /**
     * install() only runs on a new install. On a shop that upgrades the module, a hook added to getHooks()
     * is registered only if an upgrade script does it.
     */
    public function testEveryHookAddedAfterTheFirstReleaseIsRegisteredByAnUpgradeScript()
    {
        $module = new class() {
            use UseHooks;
        };

        $upgradeScripts = '';

        foreach ((array) glob(__DIR__ . '/../../../upgrade/upgrade-*.php') as $file) {
            $upgradeScripts .= file_get_contents((string) $file);
        }

        $missing = [];

        foreach (array_diff($module->getHooks(), self::INITIAL_HOOKS) as $hook) {
            if (strpos($upgradeScripts, "'" . $hook . "'") === false) {
                $missing[] = $hook;
            }
        }

        $this->assertSame([], $missing, 'Register these hooks in an upgrade script');
    }
}
