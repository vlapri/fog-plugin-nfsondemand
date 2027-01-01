<?php
/**
 * Menu item and permissions of the NFS On Demand plugin.
 *
 * PHP version 8
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */

namespace FOG\Plugins\NfsOnDemand\Hooks;

use FOG\Plugins\NfsOnDemand\Util\Lang;

/**
 * Menu item and permissions.
 *
 * Permissions: view (overview, events, guide), edit (modes, closing rules,
 * target settings, settings), create (new target), delete (remove target).
 * Roles grant them as nfsondemand.view and so on.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
class NfsOnDemandMenu extends \FOG\Base\Hook
{
    /**
     * The hook name.
     *
     * @var string
     */
    public $name = 'NfsOnDemandMenu';
    /**
     * The hook description.
     *
     * @var string
     */
    public $description = 'Adds the NFS On Demand menu item, permissions and page script.';
    /**
     * Active.
     *
     * @var bool
     */
    public $active = true;
    /**
     * The page node.
     *
     * @var string
     */
    public $node = 'nfsondemand';

    /**
     * Registers the events while the plugin is installed.
     */
    public function __construct()
    {
        parent::__construct();
        $this->registerInstalled([
            ['MAIN_MENU_DATA', 'menuData'],
            ['PERMISSION_REGISTRY_DATA', 'permData'],
            ['PAGE_JS_FILES', 'pageJs'],
        ]);
    }

    /**
     * Adds the menu item.
     *
     * @param mixed $arguments the menu
     *
     * @return void
     */
    public function menuData($arguments)
    {
        $arguments['hook_main'][$this->node] = [
            Lang::t('menu.title'),
            'fas fa-shield-halved',
        ];
    }

    /**
     * Registers the permissions of the page.
     *
     * @param mixed $arguments the registry
     *
     * @return void
     */
    public function permData($arguments)
    {
        $arguments['registry'][$this->node] = [
            'view', 'create', 'edit', 'delete',
        ];
    }

    /**
     * Adds the plugin's script (js/nfsondemand.js) to its own pages.
     *
     * FOG 1.8 cancels the native submit of every form, so without this
     * script the plugin's buttons post nothing.
     *
     * @param array $arguments the hook payload carrying the 'files' list
     *
     * @return void
     */
    public function pageJs($arguments)
    {
        global $node;
        if ($node !== $this->node) {
            return;
        }
        $root = method_exists('FOG\Items\Plugin', 'bundledWebRoot')
            ? \FOG\Items\Plugin::bundledWebRoot()
            : '../lib/plugins/';
        $arguments['files'][] = $root . $this->node . '/js/nfsondemand.js';
    }
}
