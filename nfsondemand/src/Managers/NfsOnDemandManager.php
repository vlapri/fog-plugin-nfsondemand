<?php
/**
 * Database schema of the NFS On Demand plugin.
 *
 * Three tables: the targets (where exports are opened), the mapping of FOG
 * storage nodes to targets, and the plugin settings. The schema list is
 * append-only: FOG counts the steps it has applied (pSchema), so a later
 * version adds steps at the end and never changes the old ones.
 *
 * PHP version 8
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */

namespace FOG\Plugins\NfsOnDemand\Managers;

/**
 * Database schema of the plugin.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
class NfsOnDemandManager extends \FOG\Base\FOGManagerController
{
    /**
     * The main table.
     *
     * @var string
     */
    public $tablename = 'nfsondemandTargets';
    /**
     * All tables of the plugin, for uninstall.
     */
    const TABLES = [
        'nfsondemandTargets',
        'nfsondemandNodes',
        'nfsondemandSettings',
    ];

    /**
     * The schema steps, oldest first. Append only.
     *
     * @return array
     */
    public function schema()
    {
        return [
            'CREATE TABLE IF NOT EXISTS `nfsondemandTargets` ('
            . '`ntID` INT UNSIGNED NOT NULL AUTO_INCREMENT,'
            . '`ntName` VARCHAR(100) NOT NULL,'
            . "`ntType` VARCHAR(10) NOT NULL DEFAULT 'local',"
            . "`ntPreset` VARCHAR(20) NOT NULL DEFAULT '',"
            . '`ntEnabled` TINYINT(1) NOT NULL DEFAULT 1,'
            . "`ntMode` VARCHAR(10) NOT NULL DEFAULT 'auto',"
            . "`ntHost` VARCHAR(255) NOT NULL DEFAULT '',"
            . '`ntPort` INT UNSIGNED NOT NULL DEFAULT 22,'
            . "`ntUser` VARCHAR(64) NOT NULL DEFAULT '',"
            . '`ntSudo` TINYINT(1) NOT NULL DEFAULT 1,'
            . "`ntExportfs` VARCHAR(255) NOT NULL DEFAULT '/usr/sbin/exportfs',"
            . "`ntImagePath` VARCHAR(255) NOT NULL DEFAULT '/images',"
            . "`ntCapturePath` VARCHAR(255) NOT NULL DEFAULT '/images/dev',"
            . "`ntOptsRo` VARCHAR(255) NOT NULL DEFAULT '',"
            . "`ntOptsRw` VARCHAR(255) NOT NULL DEFAULT '',"
            . '`ntNetworks` TEXT NULL,'
            . '`ntBootIp` TINYINT(1) NOT NULL DEFAULT 1,'
            . '`ntCloseDelay` INT UNSIGNED NOT NULL DEFAULT 60,'
            . '`ntMaxHours` INT UNSIGNED NOT NULL DEFAULT 8,'
            . "`ntManualScope` VARCHAR(64) NOT NULL DEFAULT '',"
            . "`ntManualAccess` VARCHAR(4) NOT NULL DEFAULT 'ro',"
            . '`ntManualUntil` INT UNSIGNED NOT NULL DEFAULT 0,'
            . "`ntManualBy` VARCHAR(64) NOT NULL DEFAULT '',"
            . 'PRIMARY KEY (`ntID`),'
            . 'UNIQUE KEY `ntName` (`ntName`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `nfsondemandNodes` ('
            . '`nnNodeID` INT UNSIGNED NOT NULL,'
            . '`nnTargetID` INT UNSIGNED NOT NULL,'
            . 'PRIMARY KEY (`nnNodeID`),'
            . 'KEY `nnTargetID` (`nnTargetID`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS `nfsondemandSettings` ('
            . '`nsKey` VARCHAR(50) NOT NULL,'
            . '`nsValue` TEXT NULL,'
            . 'PRIMARY KEY (`nsKey`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            "INSERT IGNORE INTO `nfsondemandSettings` (`nsKey`, `nsValue`) VALUES"
            . " ('enabled', '1'), ('language', 'en'), ('baseline', 'warn')",
        ];
    }

    /**
     * Creates the tables.
     *
     * @return bool
     */
    public function install()
    {
        $res = \FOG\Items\Schema::applyUpdates($this->schema(), 0);
        return $res['error'] === null;
    }

    /**
     * Drops all tables of the plugin.
     *
     * The root helper closes every rule it opened when the server part is
     * removed (server/uninstall.sh), so dropping the tables first leaves
     * nothing open: the helper remembers how to reach each target.
     *
     * @return bool
     */
    public function uninstall()
    {
        $ok = true;
        foreach (self::TABLES as $table) {
            self::$DB->query(\FOG\Items\Schema::dropTable($table));
            if (self::$DB->error) {
                self::logFault('nfsondemand: cannot drop ' . $table . ': ' . self::$DB->error);
                $ok = false;
            }
        }
        return $ok;
    }
}
