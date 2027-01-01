<?php
/**
 * One NFS target of the plugin: this FOG server or a storage server over SSH.
 *
 * FOG needs an item class named after the plugin's manager. The pages read
 * and write targets through Util\Store, which keeps all SQL in one place.
 *
 * PHP version 8
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */

namespace FOG\Plugins\NfsOnDemand\Items;

/**
 * One NFS target.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
class NfsOnDemand extends \FOG\Base\FOGController
{
    /**
     * The table of targets.
     *
     * @var string
     */
    protected $databaseTable = 'nfsondemandTargets';
    /**
     * The fields of a target.
     *
     * @var array
     */
    protected $databaseFields = [
        'id' => 'ntID',
        'name' => 'ntName',
        'type' => 'ntType',
        'preset' => 'ntPreset',
        'enabled' => 'ntEnabled',
        'mode' => 'ntMode',
        'host' => 'ntHost',
        'port' => 'ntPort',
        'user' => 'ntUser',
        'sudo' => 'ntSudo',
        'exportfs' => 'ntExportfs',
        'imagePath' => 'ntImagePath',
        'capturePath' => 'ntCapturePath',
        'optsRo' => 'ntOptsRo',
        'optsRw' => 'ntOptsRw',
        'networks' => 'ntNetworks',
        'bootIp' => 'ntBootIp',
        'closeDelay' => 'ntCloseDelay',
        'maxHours' => 'ntMaxHours',
        'manualScope' => 'ntManualScope',
        'manualAccess' => 'ntManualAccess',
        'manualUntil' => 'ntManualUntil',
        'manualBy' => 'ntManualBy',
    ];
    /**
     * The fields a target must have.
     *
     * @var array
     */
    protected $databaseFieldsRequired = [
        'name',
        'type',
    ];
}
