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
    public $description = 'Adds the NFS On Demand menu item and its entries, permissions and page script.';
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
            ['SUB_MENULINK_DATA', 'subMenu'],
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
     * The plugin's entries under its item in the side menu.
     *
     * Without this FOG makes up "List All Nfsondemands" (sub=list) and
     * "Create New Nfsondemand" (sub=add), two pages the plugin does not
     * have: both showed the Overview. FOG drops each entry the user may not
     * open (sub=addTarget needs nfsondemand.create, the others view).
     *
     * @param array $arguments the hook payload with 'menu' and 'node'
     *
     * @return void
     */
    public function subMenu($arguments)
    {
        if ($arguments['node'] !== $this->node) {
            return;
        }
        $arguments['menu'] = [
            'index' => Lang::t('tab.overview'),
            'targets' => Lang::t('tab.targets'),
            'addTarget' => Lang::t('target.add'),
            'nodes' => Lang::t('tab.nodes'),
            'events' => Lang::t('tab.events'),
            'settings' => Lang::t('tab.settings'),
            'guide' => Lang::t('tab.guide'),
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
