<?php
/**
 * All database access of the plugin's pages.
 *
 * Reads and writes the plugin's own tables, and reads the FOG storage nodes
 * and groups. It never reads the storage node user names or passwords.
 *
 * PHP version 8
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */

namespace FOG\Plugins\NfsOnDemand\Util;

/**
 * Database access.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
abstract class Store extends \FOG\Base\FOGBase
{
    /**
     * Cached settings.
     *
     * @var array|null
     */
    private static ?array $settings = null;

    /**
     * Rows of a query with bound parameters.
     *
     * @param string $sql    the query, with :name placeholders
     * @param array  $params name => value
     *
     * @return array
     */
    public static function rows(string $sql, array $params = []): array
    {
        $rows = self::$DB->query($sql, [], $params)
            ->fetch(\PDO::FETCH_ASSOC, 'fetch_all')
            ->get();
        return is_array($rows) ? $rows : [];
    }

    /**
     * Runs a statement with bound parameters.
     *
     * @param string $sql    the statement, with :name placeholders
     * @param array  $params name => value
     *
     * @return bool
     */
    public static function exec(string $sql, array $params = []): bool
    {
        self::$DB->query($sql, [], $params);
        return empty(self::$DB->error);
    }

    /**
     * The plugin settings with defaults.
     *
     * @return array
     */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = ['enabled' => '1', 'language' => 'en', 'baseline' => 'warn'];
            foreach (self::rows('SELECT `nsKey`, `nsValue` FROM `nfsondemandSettings`') as $r) {
                $s[$r['nsKey']] = (string)$r['nsValue'];
            }
            self::$settings = $s;
        }
        return self::$settings;
    }

    /**
     * Saves one setting.
     *
     * @param string $key   the setting
     * @param string $value its value
     *
     * @return bool
     */
    public static function saveSetting(string $key, string $value): bool
    {
        self::$settings = null;
        return self::exec(
            'INSERT INTO `nfsondemandSettings` (`nsKey`, `nsValue`) VALUES (:k, :v)'
            . ' ON DUPLICATE KEY UPDATE `nsValue` = VALUES(`nsValue`)',
            ['k' => $key, 'v' => $value]
        );
    }

    /**
     * All targets by id.
     *
     * @return array
     */
    public static function targets(): array
    {
        $list = [];
        foreach (self::rows('SELECT * FROM `nfsondemandTargets` ORDER BY `ntName`') as $r) {
            $list[(int)$r['ntID']] = $r;
        }
        return $list;
    }

    /**
     * One target, or null.
     *
     * @param int $id the target
     *
     * @return array|null
     */
    public static function target(int $id): ?array
    {
        $rows = self::rows('SELECT * FROM `nfsondemandTargets` WHERE `ntID` = :id', ['id' => $id]);
        return $rows[0] ?? null;
    }

    /**
     * Is a target name taken by another target?
     *
     * @param string $name the name
     * @param int    $id   the target that may keep it
     *
     * @return bool
     */
    public static function nameTaken(string $name, int $id = 0): bool
    {
        return (bool)self::rows(
            'SELECT `ntID` FROM `nfsondemandTargets` WHERE `ntName` = :n AND `ntID` <> :id',
            ['n' => $name, 'id' => $id]
        );
    }

    /**
     * Inserts or updates a target.
     *
     * @param array $fields column => value
     * @param int   $id     0 for a new target
     *
     * @return int the target's id, 0 on failure
     */
    public static function saveTarget(array $fields, int $id = 0): int
    {
        $cols = array_keys($fields);
        foreach ($cols as $c) {
            if (!preg_match('/^nt[A-Za-z]+$/', $c)) {
                return 0;
            }
        }
        $params = [];
        foreach ($fields as $c => $v) {
            $params[$c] = $v;
        }
        if ($id > 0) {
            $set = implode(', ', array_map(fn($c) => "`$c` = :$c", $cols));
            $params['id'] = $id;
            return self::exec("UPDATE `nfsondemandTargets` SET $set WHERE `ntID` = :id", $params) ? $id : 0;
        }
        $sql = 'INSERT INTO `nfsondemandTargets` (`' . implode('`, `', $cols) . '`) VALUES (:'
            . implode(', :', $cols) . ')';
        if (!self::exec($sql, $params)) {
            return 0;
        }
        return (int)self::$DB->insertId();
    }

    /**
     * Removes a target and its node mapping.
     *
     * @param int $id the target
     *
     * @return bool
     */
    public static function deleteTarget(int $id): bool
    {
        return self::exec('DELETE FROM `nfsondemandNodes` WHERE `nnTargetID` = :id', ['id' => $id])
            && self::exec('DELETE FROM `nfsondemandTargets` WHERE `ntID` = :id', ['id' => $id]);
    }

    /**
     * The FOG storage nodes with their group and target. Without the node
     * user name and password.
     *
     * @return array
     */
    public static function nodes(): array
    {
        return self::rows(
            'SELECT n.`ngmID`, n.`ngmMemberName`, n.`ngmHostname`, n.`ngmRootPath`,'
            . ' n.`ngmIsEnabled`, n.`ngmIsMasterNode`, n.`ngmGroupID`, g.`ngName`,'
            . ' m.`nnTargetID`'
            . ' FROM `nfsGroupMembers` n'
            . ' LEFT JOIN `nfsGroups` g ON g.`ngID` = n.`ngmGroupID`'
            . ' LEFT JOIN `nfsondemandNodes` m ON m.`nnNodeID` = n.`ngmID`'
            . ' ORDER BY n.`ngmID`'
        );
    }

    /**
     * Sets the target of a storage node; 0 means not managed.
     *
     * @param int $nodeId   the storage node
     * @param int $targetId the target, or 0
     *
     * @return bool
     */
    public static function setNodeTarget(int $nodeId, int $targetId): bool
    {
        if ($targetId <= 0) {
            return self::exec('DELETE FROM `nfsondemandNodes` WHERE `nnNodeID` = :n', ['n' => $nodeId]);
        }
        return self::exec(
            'INSERT INTO `nfsondemandNodes` (`nnNodeID`, `nnTargetID`) VALUES (:n, :t)'
            . ' ON DUPLICATE KEY UPDATE `nnTargetID` = VALUES(`nnTargetID`)',
            ['n' => $nodeId, 't' => $targetId]
        );
    }

    /**
     * How many storage nodes each target manages.
     *
     * @return array target id => count
     */
    public static function nodeCounts(): array
    {
        $counts = [];
        foreach (self::rows('SELECT `nnTargetID`, COUNT(*) AS c FROM `nfsondemandNodes` GROUP BY `nnTargetID`') as $r) {
            $counts[(int)$r['nnTargetID']] = (int)$r['c'];
        }
        return $counts;
    }
}
