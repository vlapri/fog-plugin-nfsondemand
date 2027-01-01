<?php
/**
 * Unit tests of the root helper's checks. They change nothing on the system.
 *
 * Run: php server/tests/run-tests.php
 *
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 */
declare(strict_types=1);

define('NFSOD_NO_MAIN', true);
require dirname(__DIR__) . '/fog-nfsondemand';

$failed = 0;
$passed = 0;

function check(string $name, bool $ok): void
{
    global $failed, $passed;
    if ($ok) {
        $passed++;
        return;
    }
    $failed++;
    fwrite(STDOUT, "FAIL: $name\n");
}

function refuses(string $name, callable $fn, string $reason = ''): void
{
    try {
        $fn();
        check("$name (no refusal)", false);
    } catch (Refused $e) {
        check("$name (reason {$e->reason})", $reason === '' || $e->reason === $reason);
    }
}

// Networks and addresses
check('cidr /24', parseCidr('192.168.1.0/24') === [ip2long('192.168.1.0'), 24]);
check('single address is /32', parseCidr('10.0.0.1') === [ip2long('10.0.0.1'), 32]);
check('host bits refused', parseCidr('192.168.1.5/24') === null);
check('bad octet refused', parseCidr('300.1.1.1') === null);
check('bad prefix refused', parseCidr('1.2.3.4/33') === null);
check('garbage refused', parseCidr('192.168.1.0/24; rm -rf /') === null);
check('ip in network', ipInCidr('192.168.50.12', '192.168.50.0/24'));
check('ip not in network', !ipInCidr('192.168.50.12', '192.168.51.0/24'));
check('/24 within /16', cidrWithin('192.168.50.0/24', '192.168.0.0/16'));
check('/16 not within /24', !cidrWithin('192.168.0.0/16', '192.168.50.0/24'));
check('address within rfc1918', cidrWithinAny('172.20.1.5', ['10.0.0.0/8', '172.16.0.0/12']));
check('public address not within rfc1918', !cidrWithinAny('8.8.8.8', ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16']));
check('0.0.0.0/0 not within rfc1918', !cidrWithinAny('0.0.0.0/0', ['10.0.0.0/8', '192.168.0.0/16']));

// Paths
check('path ok', validPath('/volume1/images'));
check('path with .. refused', !validPath('/images/../etc'));
check('relative path refused', !validPath('images'));
check('path with space refused', !validPath('/a b'));
check('path with quote refused', !validPath("/images'"));

// Export options
$limits = [
    'allow_no_root_squash' => true, 'allow_manual_rw' => false, 'max_manual_minutes' => 480,
    'max_rule_hours' => 24, 'ro_paths' => ['/images', '/volume1/images'],
    'rw_paths' => ['/images/dev', '/volume1/images/dev'], 'networks' => ['192.168.0.0/16'],
    'local_exportfs' => '/usr/sbin/exportfs', 'web_user' => 'www-data',
];
check('ro and rw dropped', cleanOptions('ro,sync,rw,no_subtree_check', $limits) === 'sync,no_subtree_check');
check('fog default options', cleanOptions('sync,no_wdelay,subtree_check,insecure_locks,all_squash,anonuid=1001,anongid=1001,fsid=0', $limits) !== '');
check('synology options', cleanOptions('async,no_wdelay,crossmnt,no_root_squash,insecure_locks,sec=sys', $limits) !== '');
refuses('unknown option', fn() => cleanOptions('sync,mp=/x', $limits), 'option_not_allowed');
refuses('bad fsid', fn() => cleanOptions('fsid=abc', $limits), 'option_not_allowed');
refuses('option injection', fn() => cleanOptions('sync 1.2.3.4(rw)', $limits), 'option_not_allowed');
refuses('no_root_squash when not allowed', fn() => cleanOptions('no_root_squash', ['allow_no_root_squash' => false] + $limits), 'option_not_allowed');

// Task types
check('deploy ro', accessForKernelArgs('type=down') === 'ro');
check('capture rw', accessForKernelArgs('type=up') === 'rw');
check('multicast ro', accessForKernelArgs('type=down mc=yes') === 'ro');
check('deploy debug ro', accessForKernelArgs('type=down mode=debug') === 'ro');
check('perftest ro', accessForKernelArgs('mode=perftest') === 'ro');
check('photorec rw', accessForKernelArgs('mode=photorec') === 'rw');
check('debug none', accessForKernelArgs('mode=debug') === null);
check('inventory none', accessForKernelArgs('mode=autoreg') === null);
check('no substring match', accessForKernelArgs('xtype=upx') === null);

// exportfs -v output
$out = "/volume1/backup   10.1.2.3(rw,async,no_wdelay,hide)\n"
    . "/volume1/images\n\t\t<world>(rw,async,no_wdelay,hide,crossmnt,sec=sys)\n"
    . "/volume1/images\n\t\t192.168.50.12(ro,async,sec=sys)\n"
    . "/images/dev     192.168.1.0/24(rw,sync) 10.0.0.5(ro,sync)\n";
$e = parseExports($out);
check('five exports parsed', count($e) === 5);
check('same-line client', $e[0] === ['path' => '/volume1/backup', 'client' => '10.1.2.3', 'options' => 'rw,async,no_wdelay,hide']);
check('next-line world', $e[1]['path'] === '/volume1/images' && $e[1]['client'] === '<world>');
check('next-line host ro', $e[2]['client'] === '192.168.50.12' && accessOfOptions($e[2]['options']) === 'ro');
check('two clients on one line', $e[3]['client'] === '192.168.1.0/24' && $e[4]['client'] === '10.0.0.5');
check('rw detected', accessOfOptions('rw,sync') === 'rw');
check('ro not fooled by no_wdelay', accessOfOptions('ro,no_wdelay,crossmnt') === 'ro');

// Width of export clients
check('world is everyone', clientWidth('<world>') === 'everyone');
check('star is everyone', clientWidth('*') === 'everyone');
check('host', clientWidth('192.168.1.5') === 'host');
check('host /32', clientWidth('192.168.1.5/32') === 'host');
check('network is wide', clientWidth('192.168.1.0/24') === 'wide');
check('wildcard is wide', clientWidth('*.example.org') === 'wide');
check('netgroup is wide', clientWidth('@classroom') === 'wide');

// Who did it
check('by keeps letters', sanitizeBy('Vladimír Novák') === 'Vladimír Novák');
check('by strips shell characters', sanitizeBy('a;b`c$(d)') === 'abcd');
check('by is never empty', sanitizeBy('$$$') === 'unknown');

// Targets are checked against the limits
$row = [
    'ntID' => 3, 'ntName' => 'NAS', 'ntType' => 'ssh', 'ntEnabled' => 1, 'ntMode' => 'auto',
    'ntHost' => '192.168.1.10', 'ntPort' => 22, 'ntUser' => 'fognfs', 'ntSudo' => 1,
    'ntExportfs' => '/sbin/exportfs', 'ntImagePath' => '/volume1/images', 'ntCapturePath' => '/volume1/images/dev',
    'ntOptsRo' => 'async,no_root_squash,sec=sys', 'ntOptsRw' => 'async,no_root_squash,sec=sys',
    'ntNetworks' => "192.168.50.0/24\n192.168.60.0/24", 'ntBootIp' => 1, 'ntCloseDelay' => 60, 'ntMaxHours' => 8,
    'ntManualScope' => '', 'ntManualAccess' => 'ro', 'ntManualUntil' => 0, 'ntManualBy' => '',
];
$t = target($row, $limits);
check('valid ssh target', $t['host'] === '192.168.1.10' && $t['key'] === KEY_DIR . '/target-3');
check('networks parsed', $t['networks'] === ['192.168.50.0/24', '192.168.60.0/24']);
check('local exportfs comes from the limits', target(['ntType' => 'local', 'ntExportfs' => '/tmp/evil'] + $row, $limits)['exportfs'] === '/usr/sbin/exportfs');
refuses('image path outside limits', fn() => target(['ntImagePath' => '/etc'] + $row, $limits), 'path_not_allowed');
refuses('capture path outside limits', fn() => target(['ntCapturePath' => '/volume1/images'] + $row, $limits), 'path_not_allowed');
refuses('network outside limits', fn() => target(['ntNetworks' => '10.0.0.0/8'] + $row, $limits), 'network_not_allowed');
refuses('no networks', fn() => target(['ntNetworks' => ''] + $row, $limits), 'no_networks');
refuses('bad network', fn() => target(['ntNetworks' => '192.168.1.5/24'] + $row, $limits), 'bad_network');
refuses('host option injection', fn() => target(['ntHost' => '-oProxyCommand=x'] + $row, $limits), 'bad_target');
refuses('user option injection', fn() => target(['ntUser' => '-oProxyCommand=x'] + $row, $limits), 'bad_target');
refuses('bad exportfs path', fn() => target(['ntExportfs' => '/sbin/exportfs;reboot'] + $row, $limits), 'bad_target');
refuses('unknown type', fn() => target(['ntType' => 'ftp'] + $row, $limits), 'bad_target');
$manual = ['ntMode' => 'manual', 'ntManualScope' => '192.168.50.0/24', 'ntManualAccess' => 'ro',
    'ntManualUntil' => time() + 100000, 'ntManualBy' => 'admin'] + $row;
$tm = target($manual, $limits);
check('manual opening kept', $tm['manual'] !== null && $tm['manual']['scope'] === '192.168.50.0/24');
check('manual opening capped', $tm['manual']['until'] <= time() + 480 * 60);
check('manual rw refused by limits', target(['ntManualAccess' => 'rw'] + $manual, $limits)['manual'] === null);
check('manual outside networks refused', target(['ntManualScope' => '192.168.0.0/16'] + $manual, $limits)['manual'] === null);
check('max hours capped', target(['ntMaxHours' => 999] + $row, $limits)['max_hours'] === 24);

// Switching off permanent exports open to everyone
$dir = sys_get_temp_dir() . '/nfsod-test-' . getmypid();
mkdir($dir);
$f = "$dir/fog.exports";
file_put_contents($f, "# a comment\n/images *(ro,sync,fsid=0)\n/images/dev *(rw,async,fsid=1)\n"
    . "/other *(ro)\n/images 192.168.1.0/24(ro)\n\"/images\" (ro)\n");
$changed = disableLocalWorldExports(['/images', '/images/dev'], [$f]);
$after = file($f, FILE_IGNORE_NEW_LINES);
check('file reported as changed', $changed === [$f]);
check('world line of /images commented', str_starts_with($after[1], '# fog-nfsondemand'));
check('world line of /images/dev commented', str_starts_with($after[2], '# fog-nfsondemand'));
check('other path untouched', $after[3] === '/other *(ro)');
check('network line untouched', $after[4] === '/images 192.168.1.0/24(ro)');
check('line without client commented', str_starts_with($after[5], '# fog-nfsondemand'));
check('comment untouched', $after[0] === '# a comment');
check('backup kept', count(glob("$dir/fog.exports.fog-nfsondemand-*.bak")) === 1);
check('second run changes nothing', disableLocalWorldExports(['/images', '/images/dev'], [$f]) === []);
array_map('unlink', glob("$dir/*"));
rmdir($dir);

// -- sudo refusals on an SSH target
$tssh = ['host' => 'nas.example', 'user' => 'fognfs', 'exportfs' => '/sbin/exportfs'];
check('remote sudo: password required', str_contains((string)remoteSudoError("sudo: a password is required\n", $tssh), 'sudo on nas.example does not let fognfs run /sbin/exportfs'));
check('remote sudo: terminal required', remoteSudoError("sudo: a terminal is required to read the password\n", $tssh) !== null);
check('remote sudo: not in sudoers', remoteSudoError("sudo: fognfs is not in the sudoers file.\n", $tssh) !== null);
check('remote sudo: exportfs error', remoteSudoError("exportfs: Failed to stat /volume1/x: No such file or directory\n", $tssh) === null);
check('remote sudo: ssh error', remoteSudoError("ssh: connect to host nas.example port 22: Connection timed out\n", $tssh) === null);

// -- database errors: only a missing table means "no targets"
$e = new PDOException('Table doesn\'t exist');
$e->errorInfo = ['42S02', 1146, "Table 'fog.nfsondemandTargets' doesn't exist"];
check('missing table', tableMissing($e));
$e = new PDOException('Connection refused');
$e->errorInfo = ['HY000', 2002, 'Connection refused'];
check('connection error is not a missing table', !tableMissing($e));

fwrite(STDOUT, "$passed passed, $failed failed\n");
exit($failed ? 1 : 0);
