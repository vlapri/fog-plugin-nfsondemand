<?php
/**
 * The web side's access to the root helper, its state and its event log.
 *
 * The web server never changes exports itself. It asks the root helper
 * through sudo, and the sudoers rule lets it run only
 * "/usr/local/sbin/fog-nfsondemand web ...". The helper checks every request
 * against the FOG database and against /etc/fog-nfsondemand/limits.conf.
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
 * Access to the root helper.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
final class Helper
{
    const PATH = '/usr/local/sbin/fog-nfsondemand';
    const SUDO = '/usr/bin/sudo';
    const STATE = '/var/lib/fog-nfsondemand/state.json';
    const EVENTS = '/var/log/fog-nfsondemand/events.log';
    const LIMITS = '/etc/fog-nfsondemand/limits.conf';

    /**
     * Is the root helper installed?
     *
     * @return bool
     */
    public static function installed(): bool
    {
        return is_file(self::PATH) && is_executable(self::PATH);
    }

    /**
     * Runs "fog-nfsondemand web <args>" through sudo, without a shell.
     *
     * @param array $args    the web command and its arguments
     * @param int   $timeout seconds
     *
     * @return array [exit code, stdout, stderr]
     */
    public static function run(array $args, int $timeout = 60): array
    {
        $cmd = array_merge(
            [self::SUDO, '-n', self::PATH, 'web'],
            array_map('strval', $args)
        );
        $spec = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        // English messages whatever the web server's locale, so that the
        // sudo hint below works; a fixed PATH for sudo.
        $env = ['LC_ALL' => 'C', 'LANG' => 'C', 'PATH' => '/usr/sbin:/usr/bin:/sbin:/bin'];
        $p = @proc_open($cmd, $spec, $pipes, null, $env);
        if (!is_resource($p)) {
            return [127, '', 'cannot start sudo'];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = $err = '';
        $end = microtime(true) + $timeout;
        while (true) {
            $read = [];
            foreach ([1, 2] as $i) {
                if (!feof($pipes[$i])) {
                    $read[] = $pipes[$i];
                }
            }
            if (!$read) {
                break;
            }
            $left = $end - microtime(true);
            if ($left <= 0) {
                proc_terminate($p, 9);
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($p);
                return [124, $out, trim($err . "\ntimed out after $timeout s")];
            }
            $w = $e = null;
            if (@stream_select($read, $w, $e, (int)$left, 200000) === false) {
                break;
            }
            foreach ($read as $r) {
                $data = (string)fread($r, 65536);
                if ($r === $pipes[1]) {
                    $out .= $data;
                } else {
                    $err .= $data;
                }
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($p);
        // Only sudo's own one-line refusal to start the helper; the helper's
        // messages (about remote servers too) never start with "sudo:".
        if ($code !== 0 && str_starts_with(trim($err), 'sudo:') && !str_contains(trim($err), "\n")) {
            $err = 'sudo refused to start the helper: the sudoers rule of the plugin on this server is missing or broken'
                . ' (run server/install.sh again). sudo said: ' . trim($err);
        }
        return [$code, $out, trim($err)];
    }

    /**
     * Runs a web command that answers with JSON.
     *
     * @param array $args    the web command and its arguments
     * @param int   $timeout seconds
     *
     * @return array the answer, or ['ok' => false, 'error' => ...]
     */
    public static function json(array $args, int $timeout = 60): array
    {
        list($code, $out, $err) = self::run($args, $timeout);
        $data = json_decode(trim($out), true);
        if (!is_array($data)) {
            return [
                'ok' => false,
                'error' => $err !== '' ? $err : "exit code $code",
            ];
        }
        if (empty($data['ok']) && empty($data['error']) && $err !== '') {
            $data['error'] = $err;
        }
        return $data;
    }

    /**
     * The helper's state: open rules and the last check of each target.
     *
     * @return array|null null when it cannot be read
     */
    public static function state(): ?array
    {
        if (!is_readable(self::STATE)) {
            return null;
        }
        $data = json_decode((string)@file_get_contents(self::STATE), true);
        return is_array($data) ? $data : null;
    }

    /**
     * The newest events, newest first.
     *
     * @param int      $limit  how many
     * @param int|null $target only this target
     *
     * @return array|null null when the log cannot be read
     */
    public static function events(int $limit = 300, ?int $target = null): ?array
    {
        $files = [self::EVENTS, self::EVENTS . '.1'];
        $events = [];
        foreach ($files as $file) {
            if (!is_file($file)) {
                continue;
            }
            if (!is_readable($file)) {
                return null;
            }
            $size = filesize($file);
            $f = fopen($file, 'r');
            if ($f === false) {
                return null;
            }
            $chunk = 1048576;
            if ($size > $chunk) {
                fseek($f, -$chunk, SEEK_END);
                fgets($f);
            }
            $lines = [];
            while (($line = fgets($f)) !== false) {
                $lines[] = $line;
            }
            fclose($f);
            foreach (array_reverse($lines) as $line) {
                $e = json_decode($line, true);
                if (!is_array($e) || !isset($e['ev'])) {
                    continue;
                }
                if ($target !== null && (int)($e['target'] ?? 0) !== $target) {
                    continue;
                }
                $events[] = $e;
                if (count($events) >= $limit) {
                    return $events;
                }
            }
        }
        return $events;
    }

    /**
     * The security limits set by root, or null when the file is missing.
     *
     * @return array|null
     */
    public static function limits(): ?array
    {
        if (!is_readable(self::LIMITS)) {
            return null;
        }
        $ini = @parse_ini_file(self::LIMITS, false, INI_SCANNER_RAW);
        if (!is_array($ini)) {
            return null;
        }
        $bool = function ($k, $d) use ($ini) {
            if (!isset($ini[$k])) {
                return $d;
            }
            return in_array(strtolower((string)$ini[$k]), ['1', 'yes', 'true', 'on'], true);
        };
        return [
            'web_user' => (string)($ini['web_user'] ?? 'www-data'),
            'ro_paths' => array_values((array)($ini['allowed_ro_path'] ?? [])),
            'rw_paths' => array_values((array)($ini['allowed_rw_path'] ?? [])),
            'networks' => array_values((array)($ini['allowed_network'] ?? [])),
            'allow_no_root_squash' => $bool('allow_no_root_squash', true),
            'allow_manual_rw' => $bool('allow_manual_rw', false),
            'max_manual_minutes' => max(1, (int)($ini['max_manual_minutes'] ?? 480)),
            'max_rule_hours' => max(1, (int)($ini['max_rule_hours'] ?? 24)),
        ];
    }
}
