<?php
/**
 * Opens NFS for the computer that starts an imaging task.
 *
 * FOS, the Linux that runs an imaging task on the client, asks FOG for its
 * task in service/hostinfo.php and mounts the image share right after the
 * answer. This hook runs just before FOG answers, so the export is open by
 * the time FOS mounts it. The root helper checks everything again (is the
 * task running, did it boot from this address, is the address in the
 * target's networks) and does the work.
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

use FOG\Plugins\NfsOnDemand\Util\Helper;

/**
 * Opens NFS for the computer that starts an imaging task.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
class NfsOnDemandOpen extends \FOG\Base\Hook
{
    /**
     * The hook name.
     *
     * @var string
     */
    public $name = 'NfsOnDemandOpen';
    /**
     * The hook description.
     *
     * @var string
     */
    public $description = 'Opens NFS for the computer that starts an imaging task.';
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
     * Task types that mount NFS: deploy and capture, Performance Test and
     * file recovery (photorec). The helper decides read-only or read-write.
     */
    const NFS_TASKS = '/(^|\s)(type=(up|down)|mode=(perftest|photorec))(\s|$)/';

    /**
     * Registers the event while the plugin is installed.
     */
    public function __construct()
    {
        parent::__construct();
        $this->registerInstalled([
            ['HOST_INFO_EXPOSE', 'openNfs'],
        ]);
    }

    /**
     * Asks the root helper to open NFS for the address FOS called from.
     *
     * Never throws: a failure here must not break the answer to FOS. It is
     * written to the FOG fault log and to the plugin's event log.
     *
     * @param mixed $arguments repFields and Host from service/hostinfo.php
     *
     * @return void
     */
    public function openNfs($arguments)
    {
        try {
            $Host = $arguments['Host'] ?? null;
            if (!$Host || !$Host->isValid()) {
                return;
            }
            $Task = $Host->get('task');
            if (!$Task || !$Task->isValid()) {
                return;
            }
            $kernelArgs = (string)$Task->getTaskType()->get('kernelArgs');
            if (!preg_match(self::NFS_TASKS, $kernelArgs)) {
                return;
            }
            $ip = (string)self::$remoteaddr;
            $taskId = (int)$Task->get('id');
            if (false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                self::logFault(sprintf(
                    'nfsondemand: task %d: address "%s" is not IPv4, NFS not opened',
                    $taskId,
                    $ip
                ));
                return;
            }
            if (!Helper::installed()) {
                self::logFault(sprintf(
                    'nfsondemand: the root helper %s is missing, NFS for %s (task %d) not opened',
                    Helper::PATH,
                    $ip,
                    $taskId
                ));
                return;
            }
            list($code, , $stderr) = Helper::run(['open', $ip, (string)$taskId], 45);
            if ($code !== 0) {
                self::logFault(sprintf(
                    'nfsondemand: NFS for %s (task %d) not opened, exit %d: %s',
                    $ip,
                    $taskId,
                    $code,
                    preg_replace('/\s+/', ' ', $stderr)
                ));
            }
        } catch (\Throwable $e) {
            self::logFault('nfsondemand: ' . get_class($e) . ': ' . $e->getMessage());
        }
    }
}
