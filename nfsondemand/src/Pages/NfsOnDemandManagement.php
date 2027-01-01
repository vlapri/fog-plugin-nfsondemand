<?php
/**
 * The pages of the NFS On Demand plugin.
 *
 * Overview (what is open now and the mode of each target), Targets, Storage
 * nodes, Events, Settings and the built-in Guide. The pages never change
 * exports themselves: every button asks the root helper through sudo, and
 * the helper checks the request again.
 *
 * Permissions: nfsondemand.view for the pages, nfsondemand.edit for every
 * button and form, nfsondemand.create to add a target and
 * nfsondemand.delete to remove one.
 *
 * PHP version 8
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */

namespace FOG\Plugins\NfsOnDemand\Pages;

use FOG\Plugins\NfsOnDemand\Util\Helper;
use FOG\Plugins\NfsOnDemand\Util\Lang;
use FOG\Plugins\NfsOnDemand\Util\Markdown;
use FOG\Plugins\NfsOnDemand\Util\Store;

/**
 * The pages of the plugin.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
class NfsOnDemandManagement extends \FOG\Base\FOGPage
{
    /**
     * The page node.
     *
     * @var string
     */
    public $node = 'nfsondemand';
    /**
     * The tabs: sub => text key.
     */
    const TABS = [
        'index' => 'tab.overview',
        'targets' => 'tab.targets',
        'nodes' => 'tab.nodes',
        'events' => 'tab.events',
        'settings' => 'tab.settings',
        'guide' => 'tab.guide',
    ];
    /**
     * Where a form may send the admin back to.
     */
    const RETURNS = ['index', 'targets', 'target', 'nodes', 'events', 'settings'];
    /** Minutes between checks of idle SSH targets; 0 = never. */
    const IDLE_CHECKS = [10, 30, 60, 240, 0];

    /**
     * Sets the page title.
     *
     * @param string $name unused
     */
    public function __construct($name = '')
    {
        $this->name = Lang::t('menu.title');
        parent::__construct($this->name);
    }

    // -----------------------------------------------------------------
    // Small helpers

    /**
     * Escapes for HTML.
     *
     * @param mixed $s the text
     *
     * @return string
     */
    private static function h($s): string
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * A text of the plugin, escaped.
     *
     * @param string $key  the text's key
     * @param mixed  $args values
     *
     * @return string
     */
    private static function t(string $key, ...$args): string
    {
        return self::h(Lang::t($key, ...$args));
    }

    /**
     * A link to a page of the plugin.
     *
     * @param string $sub the page
     * @param array  $q   more query values
     *
     * @return string
     */
    private static function url(string $sub = '', array $q = []): string
    {
        $url = '../management/index.php?node=nfsondemand';
        if ($sub !== '' && $sub !== 'index') {
            $url .= '&sub=' . rawurlencode($sub);
        }
        if ($q) {
            $url .= '&' . http_build_query($q);
        }
        return $url;
    }

    /**
     * May the current user do this?
     *
     * @param string $action view, create, edit or delete
     *
     * @return bool
     */
    private static function can(string $action): bool
    {
        try {
            return (bool)\FOG\Auth\Authorization::can('nfsondemand.' . $action);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The current user's name, for the event log.
     *
     * @return string
     */
    private static function user(): string
    {
        try {
            return (string)self::$FOGUser->get('name');
        } catch (\Throwable $e) {
            return 'unknown';
        }
    }

    /**
     * The opening of a POST form with the CSRF token.
     *
     * @param string $sub    the handler
     * @param string $return the page to come back to
     * @param array  $q      query values of that page
     * @param string $class  CSS class of the form
     * @param string $extra  more attributes
     *
     * @return string
     */
    private static function form(
        string $sub,
        string $return = 'index',
        array $q = [],
        string $class = '',
        string $extra = ''
    ): string {
        return '<form method="post" data-nfsod action="' . self::h(self::url($sub)) . '"'
            . ($class !== '' ? ' class="' . self::h($class) . '"' : '')
            . ($extra !== '' ? ' ' . $extra : '') . '>'
            . '<input type="hidden" name="_csrf" value="' . self::h(\FOG\Auth\CSRF::token()) . '">'
            . '<input type="hidden" name="return" value="' . self::h($return) . '">'
            . '<input type="hidden" name="returnq" value="' . self::h(http_build_query($q)) . '">';
    }

    /**
     * A small form with one button.
     *
     * @param string $sub     the handler
     * @param array  $fields  hidden fields
     * @param string $label   the button's text (escaped already)
     * @param string $class   the button's CSS class
     * @param string $confirm a question to confirm, or ''
     * @param string $return  the page to come back to
     * @param array  $q       query values of that page
     *
     * @return string
     */
    private static function button(
        string $sub,
        array $fields,
        string $label,
        string $class = 'btn btn-sm btn-outline-secondary',
        string $confirm = '',
        string $return = 'index',
        array $q = []
    ): string {
        // Asked by js/nfsondemand.js: an onsubmit confirm cannot be told
        // apart from FOG's own block of every form's submit.
        $extra = $confirm !== ''
            ? 'data-nfsod-confirm="' . self::h($confirm) . '"'
            : '';
        $html = self::form($sub, $return, $q, 'd-inline', $extra);
        foreach ($fields as $k => $v) {
            $html .= '<input type="hidden" name="' . self::h($k) . '" value="' . self::h($v) . '">';
        }
        return $html . '<button type="submit" class="' . self::h($class) . '">' . $label . '</button></form>';
    }

    /**
     * A badge.
     *
     * @param string $text  the text (escaped already)
     * @param string $color success, danger, warning, info, secondary, primary
     *
     * @return string
     */
    private static function badge(string $text, string $color): string
    {
        return '<span class="badge text-bg-' . $color . '">' . $text . '</span>';
    }

    /**
     * A date and time.
     *
     * @param int $ts the time
     *
     * @return string
     */
    private static function when(int $ts): string
    {
        if ($ts <= 0) {
            return '–';
        }
        $d = new \DateTime('@' . $ts);
        $d->setTimezone(self::zone());
        return $d->format('Y-m-d H:i:s');
    }

    /**
     * The time zone FOG shows dates in to this user (FOG runs PHP in UTC).
     *
     * @return \DateTimeZone
     */
    private static function zone(): \DateTimeZone
    {
        static $zone = null;
        if ($zone instanceof \DateTimeZone) {
            return $zone;
        }
        try {
            if (method_exists(\FOG\Base\FOGBase::class, 'displayTimeZone')) {
                $z = \FOG\Base\FOGBase::displayTimeZone();
                if ($z instanceof \DateTimeZone) {
                    return $zone = $z;
                }
            }
            $name = (string)self::getSetting('FOG_TZ_INFO');
            if ($name !== '') {
                return $zone = new \DateTimeZone($name);
            }
        } catch (\Throwable $e) {
            // Fall back to PHP's zone below.
        }
        return $zone = new \DateTimeZone(date_default_timezone_get());
    }

    /**
     * How long ago, in words.
     *
     * @param int $ts the time
     *
     * @return string
     */
    private static function ago(int $ts): string
    {
        $s = max(0, time() - $ts);
        if ($s < 90) {
            return Lang::t('time.seconds', $s);
        }
        if ($s < 5400) {
            return Lang::t('time.minutes', (int)round($s / 60));
        }
        if ($s < 172800) {
            return Lang::t('time.hours', (int)round($s / 3600));
        }
        return Lang::t('time.days', (int)round($s / 86400));
    }

    /**
     * Keeps a message for the next page.
     *
     * @param string $text the message
     * @param string $kind success, danger, warning or info
     *
     * @return void
     */
    private static function flash(string $text, string $kind = 'success'): void
    {
        $_SESSION['nfsondemand_flash'][] = [$kind, $text];
    }

    /**
     * Keeps a result for the target page.
     *
     * @param int    $id   the target
     * @param string $key  what it is
     * @param mixed  $data the result
     *
     * @return void
     */
    private static function keep(int $id, string $key, $data): void
    {
        $_SESSION['nfsondemand_result'][$id][$key] = $data;
    }

    /**
     * Takes a kept result.
     *
     * @param int    $id  the target
     * @param string $key what it is
     *
     * @return mixed
     */
    private static function take(int $id, string $key)
    {
        $data = $_SESSION['nfsondemand_result'][$id][$key] ?? null;
        unset($_SESSION['nfsondemand_result'][$id][$key]);
        return $data;
    }

    /**
     * Sends the admin back to the page the form came from.
     *
     * @param string $sub the default page
     * @param array  $q   the default query values
     *
     * @return void
     */
    private static function back(string $sub = 'index', array $q = []): void
    {
        $return = self::post('return');
        if (in_array($return, self::RETURNS, true)) {
            $sub = $return;
            parse_str(self::post('returnq'), $q);
            $q = array_intersect_key($q, ['id' => 1, 'target' => 1]);
            $q = array_map('intval', $q);
        }
        self::redirect(self::url($sub, $q), 303);
    }

    /**
     * A POSTed value.
     *
     * @param string $name the field
     *
     * @return string
     */
    private static function post(string $name): string
    {
        $v = $_POST[$name] ?? null;
        return is_string($v) ? trim($v) : '';
    }

    /**
     * A value from the query string.
     *
     * @param string $name the parameter
     *
     * @return string
     */
    private static function query(string $name): string
    {
        $v = $_GET[$name] ?? null;
        return is_string($v) ? trim($v) : '';
    }

    /**
     * Runs a helper command and reports the result as a message.
     *
     * @param array  $args the web command
     * @param string $ok   the text key for success
     *
     * @return bool
     */
    private static function runAndReport(array $args, string $ok, ?int &$code = null): bool
    {
        if (!Helper::installed()) {
            $code = -1;
            self::flash(Lang::t('msg.no_helper', Helper::PATH), 'danger');
            return false;
        }
        list($code, , $err) = Helper::run($args);
        if ($code === 0) {
            self::flash(Lang::t($ok));
            return true;
        }
        self::flash(Lang::t($code === 2 ? 'msg.refused' : 'msg.failed', $err !== '' ? $err : "exit $code"), 'danger');
        return false;
    }

    /**
     * The tab bar and the kept messages.
     *
     * @param string $active the current tab
     *
     * @return string
     */
    private function top(string $active): string
    {
        $html = '<ul class="nav nav-tabs mb-3">';
        foreach (self::TABS as $sub => $key) {
            $html .= '<li class="nav-item"><a class="nav-link' . ($sub === $active ? ' active' : '') . '" href="'
                . self::h(self::url($sub)) . '">' . self::t($key) . '</a></li>';
        }
        $html .= '</ul>';
        foreach ((array)($_SESSION['nfsondemand_flash'] ?? []) as $m) {
            $html .= '<div class="alert alert-' . self::h($m[0]) . ' alert-dismissible">' . self::h($m[1])
                . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
        }
        unset($_SESSION['nfsondemand_flash']);
        return $html;
    }

    /**
     * A card.
     *
     * @param string $title the title (escaped already)
     * @param string $body  the body (HTML)
     * @param string $color primary, warning, danger, success
     * @param string $tools HTML for the header's right side
     *
     * @return string
     */
    private static function card(string $title, string $body, string $color = 'primary', string $tools = ''): string
    {
        return '<div class="card card-' . $color . ' card-outline mb-3"><div class="card-header">'
            . '<h3 class="card-title">' . $title . '</h3>'
            . ($tools !== '' ? '<div class="card-tools float-end">' . $tools . '</div>' : '')
            . '</div><div class="card-body">' . $body . '</div></div>';
    }

    /**
     * Warnings about the installation, shown on top of the overview.
     *
     * @param array|null $state the helper's state
     *
     * @return string
     */
    private function problems(?array $state): string
    {
        $html = '';
        $guide = ' <a href="' . self::h(self::url('guide')) . '">' . self::t('tab.guide') . '</a>';
        if (!Helper::installed()) {
            $html .= '<div class="alert alert-danger">' . self::t('warn.no_helper', Helper::PATH) . $guide . '</div>';
        } elseif (Helper::limits() === null) {
            $html .= '<div class="alert alert-danger">' . self::t('warn.no_limits', Helper::LIMITS) . $guide . '</div>';
        } elseif ($state === null) {
            $html .= '<div class="alert alert-warning">' . self::t('warn.no_state', Helper::STATE) . '</div>';
        } elseif ((int)($state['checked'] ?? 0) < time() - 180) {
            $html .= '<div class="alert alert-warning">'
                . self::t('warn.stale', self::ago((int)($state['checked'] ?? 0))) . '</div>';
        }
        if ((Store::settings()['enabled'] ?? '1') !== '1') {
            $html .= '<div class="alert alert-warning">' . self::t('warn.disabled') . '</div>';
        }
        return $html;
    }

    /**
     * The name of a target, or its number.
     *
     * @param array $targets all targets
     * @param int   $id      the target
     *
     * @return string
     */
    private static function targetName(array $targets, int $id): string
    {
        return isset($targets[$id]) ? (string)$targets[$id]['ntName'] : '#' . $id;
    }

    /**
     * The mode of a target as a badge.
     *
     * @param array $t the target
     *
     * @return string
     */
    private static function modeBadge(array $t): string
    {
        if ((int)$t['ntEnabled'] !== 1) {
            return self::badge(self::t('mode.disabled'), 'secondary');
        }
        if ($t['ntMode'] === 'closed') {
            return self::badge(self::t('mode.closed'), 'danger');
        }
        if ($t['ntMode'] === 'manual') {
            return self::badge(self::t(
                'mode.manual_until',
                $t['ntManualScope'],
                self::when((int)$t['ntManualUntil'])
            ), 'warning');
        }
        return self::badge(self::t('mode.auto'), 'success');
    }

    /**
     * A task type name, translated when the plugin knows it.
     *
     * @param string|null $name the FOG task type name
     *
     * @return string
     */
    private static function taskType(?string $name): string
    {
        $key = 'ttype.' . strtolower(preg_replace('/[^A-Za-z]+/', '_', (string)$name));
        return Lang::has($key) ? Lang::t($key) : (string)$name;
    }

    // -----------------------------------------------------------------
    // Overview

    /**
     * Overview: open rules and the state and mode of each target.
     *
     * @param mixed ...$args unused
     *
     * @return void
     */
    public function index(...$args)
    {
        $this->title = Lang::t('tab.overview');
        $state = Helper::state();
        echo $this->top('index');
        echo $this->problems($state);
        $targets = Store::targets();
        if (!$targets) {
            $body = '<p>' . self::t('overview.none') . '</p>';
            if (self::can('create')) {
                $body .= '<a class="btn btn-primary" href="' . self::h(self::url('addTarget')) . '">'
                    . self::t('target.add') . '</a> ';
            }
            $body .= '<a class="btn btn-outline-secondary" href="' . self::h(self::url('guide')) . '">'
                . self::t('tab.guide') . '</a>';
            echo self::card(self::t('overview.welcome'), $body);
            return;
        }
        echo $this->rulesCard($state ?? [], $targets);
        $counts = Store::nodeCounts();
        $limits = Helper::limits();
        foreach ($targets as $id => $t) {
            echo $this->targetCard($t, $state['targets'][$id] ?? null, $limits, $counts[$id] ?? 0);
        }
    }

    /**
     * The table of rules that are open now.
     *
     * @param array $state   the helper's state
     * @param array $targets all targets
     *
     * @return string
     */
    private function rulesCard(array $state, array $targets): string
    {
        $rules = (array)($state['rules'] ?? []);
        if (!$rules) {
            return self::card(self::t('rules.title'), '<p class="mb-0">' . self::t('rules.none') . '</p>', 'success');
        }
        $edit = self::can('edit');
        $html = '<div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0"><thead><tr>'
            . '<th>' . self::t('col.target') . '</th><th>' . self::t('col.client') . '</th>'
            . '<th>' . self::t('col.access') . '</th><th>' . self::t('col.path') . '</th>'
            . '<th>' . self::t('col.why') . '</th><th>' . self::t('col.since') . '</th>'
            . ($edit ? '<th></th>' : '') . '</tr></thead><tbody>';
        foreach ($rules as $r) {
            $access = ($r['access'] ?? 'ro') === 'rw'
                ? self::badge(self::t('access.rw'), 'warning')
                : self::badge(self::t('access.ro'), 'info');
            if (($r['source'] ?? '') === 'manual') {
                $why = self::t('rules.manual', $r['by'] ?? '?', self::when((int)($r['until'] ?? 0)));
            } else {
                $why = self::t('rules.task', (int)($r['task'] ?? 0), self::taskType($r['ttype'] ?? ''))
                    . '<br><small>' . self::t('rules.host_image', $r['host'] ?? '?', $r['image'] ?? '?') . '</small>';
                if (!empty($r['ended'])) {
                    $why .= '<br><small class="text-body-secondary">' . self::t('rules.ended', self::ago((int)$r['ended'])) . '</small>';
                }
            }
            $html .= '<tr><td>' . self::h(self::targetName($targets, (int)$r['target'])) . '</td>'
                . '<td><code>' . self::h($r['ip']) . '</code></td><td>' . $access . '</td>'
                . '<td><code>' . self::h($r['path']) . '</code></td><td>' . $why . '</td>'
                . '<td>' . self::h(self::when((int)($r['opened'] ?? 0))) . '<br><small>'
                . self::h(self::ago((int)($r['opened'] ?? 0))) . '</small></td>';
            if ($edit) {
                $html .= '<td class="text-end">' . self::button(
                    'closeRule',
                    ['target' => (int)$r['target'], 'client' => $r['ip']],
                    self::t('rules.close'),
                    'btn btn-sm btn-outline-danger',
                    Lang::t('rules.close_confirm', $r['ip'])
                ) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
        return self::card(self::t('rules.title') . ' ' . self::badge((string)count($rules), 'primary'), $html, 'warning');
    }

    /**
     * The card of one target: state, warnings and mode buttons.
     *
     * @param array      $t      the target
     * @param array|null $report the helper's last check of it
     * @param array|null $limits the security limits
     * @param int        $nodes  storage nodes that use it
     *
     * @return string
     */
    private function targetCard(array $t, ?array $report, ?array $limits, int $nodes): string
    {
        $id = (int)$t['ntID'];
        $edit = self::can('edit');
        $where = $t['ntType'] === 'ssh'
            ? self::t('type.ssh_host', $t['ntUser'] . '@' . $t['ntHost'] . ':' . $t['ntPort'])
            : self::t('type.local');
        $title = self::h($t['ntName']) . ' <small class="text-body-secondary">' . $where . '</small> '
            . self::modeBadge($t);
        $body = '';
        if ($report === null) {
            $body .= '<p class="text-body-secondary">' . self::t('target.not_checked') . '</p>';
        } elseif (empty($report['ok'])) {
            $body .= '<div class="alert alert-danger mb-2">' . self::t('target.check_failed') . ' <code>'
                . self::h($report['error'] ?? '') . '</code></div>';
        } else {
            $body .= '<p class="mb-2">' . self::badge(self::t('target.reachable'), 'success') . ' <small class="text-body-secondary">'
                . self::t('target.checked', self::ago((int)($report['checked'] ?? 0))) . '</small></p>';
        }
        if ($nodes === 0) {
            $body .= '<div class="alert alert-warning mb-2">' . self::t('target.no_nodes')
                . ' <a href="' . self::h(self::url('nodes')) . '">' . self::t('tab.nodes') . '</a></div>';
        } else {
            $body .= '<p class="mb-2">' . self::t('target.nodes', $nodes) . '</p>';
        }
        $list = function (array $items) {
            $out = '<ul class="mb-1">';
            foreach ($items as $e) {
                $out .= '<li><code>' . self::h($e['path']) . '</code> → <code>' . self::h($e['client']) . '</code> ('
                    . self::t($e['access'] === 'rw' ? 'access.rw' : 'access.ro') . ')</li>';
            }
            return $out . '</ul>';
        };
        if (!empty($report['everyone'])) {
            $body .= '<div class="alert alert-danger mb-2"><strong>' . self::t('target.everyone') . '</strong>'
                . $list($report['everyone']) . '<small>' . self::t(
                    $t['ntType'] === 'local' ? 'target.everyone_local' : 'target.everyone_ssh'
                ) . '</small>';
            if ($edit && $t['ntType'] === 'local') {
                $body .= '<div class="mt-2">' . self::button(
                    'fixExports',
                    ['id' => $id],
                    self::t('target.fix'),
                    'btn btn-sm btn-danger',
                    Lang::t('target.fix_confirm')
                ) . '</div>';
            }
            $body .= '</div>';
        }
        if (!empty($report['wide'])) {
            $body .= '<div class="alert alert-warning mb-2"><strong>' . self::t('target.wide') . '</strong>'
                . $list($report['wide']) . '</div>';
        }
        if (!empty($report['other'])) {
            $body .= '<div class="alert alert-secondary mb-2"><strong>' . self::t('target.other') . '</strong>'
                . $list($report['other']) . '</div>';
        }
        if (!empty($report['fixed'])) {
            $body .= '<p class="text-body-secondary">' . self::t('target.fixed', implode(', ', $report['fixed'])) . '</p>';
        }
        if ($edit && (int)$t['ntEnabled'] === 1) {
            $body .= '<hr><div class="d-flex flex-wrap gap-2 align-items-end">';
            if ($t['ntMode'] !== 'auto') {
                $body .= self::button('mode', ['id' => $id, 'mode' => 'auto'], self::t('mode.set_auto'), 'btn btn-sm btn-success');
            }
            if ($t['ntMode'] !== 'closed') {
                $body .= self::button(
                    'mode',
                    ['id' => $id, 'mode' => 'closed'],
                    self::t('mode.set_closed'),
                    'btn btn-sm btn-outline-danger',
                    Lang::t('mode.closed_confirm')
                );
            }
            $max = $limits['max_manual_minutes'] ?? 480;
            $body .= self::form('mode', 'index', [], 'd-flex flex-wrap gap-2 align-items-end ms-md-3')
                . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="mode" value="manual">'
                . '<div><label class="form-label small mb-0">' . self::t('mode.scope') . '</label>'
                . '<input class="form-control form-control-sm" name="scope" required placeholder="192.168.1.50" '
                . 'pattern="[0-9./]+" size="18"></div>'
                . '<div><label class="form-label small mb-0">' . self::t('col.access') . '</label>'
                . '<select class="form-select form-select-sm" name="access"><option value="ro">' . self::t('access.ro') . '</option>'
                . (!empty($limits['allow_manual_rw']) ? '<option value="rw">' . self::t('access.rw') . '</option>' : '')
                . '</select></div><div><label class="form-label small mb-0">' . self::t('mode.minutes') . '</label>'
                . '<select class="form-select form-select-sm" name="minutes">';
            foreach ([15, 30, 60, 120, 240, 480, 720, 1440] as $m) {
                if ($m <= $max) {
                    $body .= '<option value="' . $m . '"' . ($m === 60 ? ' selected' : '') . '>' . $m . '</option>';
                }
            }
            $body .= '</select></div><button type="submit" class="btn btn-sm btn-warning">' . self::t('mode.set_manual')
                . '</button></form></div><p class="small text-body-secondary mt-2 mb-0">' . self::t('mode.help') . '</p>';
        }
        $tools = '<a class="btn btn-sm btn-outline-primary" href="' . self::h(self::url('target', ['id' => $id])) . '">'
            . self::t('target.edit') . '</a> <a class="btn btn-sm btn-outline-secondary" href="'
            . self::h(self::url('events', ['target' => $id])) . '">' . self::t('tab.events') . '</a>';
        $color = (!empty($report['everyone']) || ($report !== null && empty($report['ok']))) ? 'danger' : 'primary';
        return self::card($title, $body, $color, $tools);
    }

    /**
     * Sets the mode of a target: automatic, closed or open manually.
     *
     * @return void
     */
    public function modePost()
    {
        $id = (int)self::post('id');
        $mode = self::post('mode');
        $t = Store::target($id);
        if (!$t || !in_array($mode, ['auto', 'closed', 'manual'], true)) {
            self::flash(Lang::t('msg.bad_request'), 'danger');
            self::back();
            return;
        }
        $fields = ['ntMode' => $mode];
        if ($mode === 'manual') {
            $limits = Helper::limits() ?? [];
            $scope = self::post('scope');
            $access = self::post('access') === 'rw' ? 'rw' : 'ro';
            $minutes = (int)self::post('minutes');
            $max = (int)($limits['max_manual_minutes'] ?? 480);
            $err = self::cidrError($scope, 'msg.bad_scope');
            if ($err === '' && $minutes < 1) {
                $err = Lang::t('msg.bad_minutes');
            }
            if ($err !== '') {
                self::flash($err, 'danger');
                self::back();
                return;
            }
            if ($access === 'rw' && empty($limits['allow_manual_rw'])) {
                self::flash(Lang::t('msg.no_manual_rw'), 'danger');
                self::back();
                return;
            }
            $fields += [
                'ntManualScope' => $scope,
                'ntManualAccess' => $access,
                'ntManualUntil' => time() + min($minutes, $max) * 60,
                'ntManualBy' => self::user(),
            ];
        }
        if (!Store::saveTarget($fields, $id)) {
            self::flash(Lang::t('msg.save_failed'), 'danger');
            self::back();
            return;
        }
        $code = 0;
        $ok = self::runAndReport(['apply', $id, self::user()], 'msg.mode_' . $mode, $code);
        if (!$ok && $mode === 'manual') {
            // Back to what the target had. A refusal changed nothing on the
            // server; after any other failure the helper applies it again.
            $before = array_intersect_key($t, array_flip(['ntMode', 'ntManualScope', 'ntManualAccess', 'ntManualUntil', 'ntManualBy']));
            Store::saveTarget($before, $id);
            if ($code !== 2 && Helper::installed()) {
                Helper::run(['apply', $id, self::user()]);
            }
        }
        self::back();
    }

    /**
     * Closes one open rule.
     *
     * @return void
     */
    public function closeRulePost()
    {
        $id = (int)self::post('target');
        $client = self::post('client');
        if ($id < 1 || !self::validCidr($client)) {
            self::flash(Lang::t('msg.bad_request'), 'danger');
        } else {
            self::runAndReport(['close', $id, $client, self::user()], 'msg.closed');
        }
        self::back();
    }

    /**
     * Switches off this server's permanent exports that are open to everyone.
     *
     * @return void
     */
    public function fixExportsPost()
    {
        $id = (int)self::post('id');
        $res = Helper::json(['fix-exports', $id, self::user()], 90);
        if (!empty($res['ok'])) {
            $files = (array)($res['changed'] ?? []);
            self::flash($files ? Lang::t('msg.fixed', implode(', ', $files)) : Lang::t('msg.fixed_none'));
        } else {
            self::flash(Lang::t('msg.failed', (string)($res['error'] ?? '?')), 'danger');
        }
        self::back();
    }

    // -----------------------------------------------------------------
    // Targets

    /**
     * The list of targets.
     *
     * @return void
     */
    public function targets()
    {
        $this->title = Lang::t('tab.targets');
        echo $this->top('targets');
        $targets = Store::targets();
        $counts = Store::nodeCounts();
        $html = '<p>' . self::t('targets.intro') . '</p>';
        if ($targets) {
            $html .= '<div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead><tr>'
                . '<th>' . self::t('col.name') . '</th><th>' . self::t('col.where') . '</th>'
                . '<th>' . self::t('col.paths') . '</th><th>' . self::t('col.networks') . '</th>'
                . '<th>' . self::t('tab.nodes') . '</th><th>' . self::t('col.mode') . '</th><th></th></tr></thead><tbody>';
            foreach ($targets as $id => $t) {
                $nets = self::networks((string)$t['ntNetworks']);
                $html .= '<tr><td>' . self::h($t['ntName']) . '</td><td>'
                    . ($t['ntType'] === 'ssh'
                        ? self::t('type.ssh_host', $t['ntUser'] . '@' . $t['ntHost'] . ':' . $t['ntPort'])
                        : self::t('type.local'))
                    . '</td><td><code>' . self::h($t['ntImagePath']) . '</code> (' . self::t('access.ro') . ')<br><code>'
                    . self::h($t['ntCapturePath']) . '</code> (' . self::t('access.rw') . ')</td><td>'
                    . self::h(implode(', ', array_slice($nets, 0, 4)) . (count($nets) > 4 ? ' …' : ''))
                    . '</td><td>' . (int)($counts[$id] ?? 0) . '</td><td>' . self::modeBadge($t) . '</td>'
                    . '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="'
                    . self::h(self::url('target', ['id' => $id])) . '">' . self::t('target.edit') . '</a></td></tr>';
            }
            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p>' . self::t('overview.none') . '</p>';
        }
        $tools = self::can('create')
            ? '<a class="btn btn-sm btn-primary" href="' . self::h(self::url('addTarget')) . '">' . self::t('target.add') . '</a>'
            : '';
        echo self::card(self::t('tab.targets'), $html, 'primary', $tools);
    }

    /**
     * The presets for a new target.
     *
     * @return array preset => [text key, fields]
     */
    private static function presets(): array
    {
        $local = self::localDefaults();
        $fog = function ($root, $uid, $gid) {
            return [
                'ntImagePath' => $root,
                'ntCapturePath' => rtrim($root, '/') . '/dev',
                'ntOptsRo' => "sync,no_wdelay,subtree_check,insecure_locks,all_squash,anonuid=$uid,anongid=$gid,fsid=0",
                'ntOptsRw' => "async,no_wdelay,subtree_check,all_squash,anonuid=$uid,anongid=$gid,fsid=1",
            ];
        };
        return [
            'fog-local' => ['preset.fog_local', ['ntType' => 'local'] + $fog($local['root'], $local['uid'], $local['gid'])],
            'synology' => ['preset.synology', [
                'ntType' => 'ssh', 'ntUser' => 'fognfs', 'ntPort' => 22, 'ntSudo' => 1,
                'ntExportfs' => '/sbin/exportfs',
                'ntImagePath' => '/volume1/images', 'ntCapturePath' => '/volume1/images/dev',
                'ntOptsRo' => 'async,no_wdelay,crossmnt,no_root_squash,insecure_locks,sec=sys',
                // dev is a folder inside the shared folder: subtree_check keeps
                // a client with write access inside it.
                'ntOptsRw' => 'async,no_wdelay,subtree_check,no_root_squash,insecure_locks,sec=sys',
            ]],
            'fog-ssh' => ['preset.fog_ssh', [
                'ntType' => 'ssh', 'ntUser' => 'fognfs', 'ntPort' => 22, 'ntSudo' => 1,
                'ntExportfs' => '/usr/sbin/exportfs',
            ] + $fog('/images', 1001, 1001)],
            'linux' => ['preset.linux', [
                'ntType' => 'ssh', 'ntUser' => 'fognfs', 'ntPort' => 22, 'ntSudo' => 1,
                'ntExportfs' => '/usr/sbin/exportfs',
                'ntImagePath' => '/images', 'ntCapturePath' => '/images/dev',
                // As FOG's own exports: subtree_check keeps clients inside
                // the exported folders.
                'ntOptsRo' => 'sync,no_wdelay,subtree_check,insecure_locks,all_squash,anonuid=1001,anongid=1001',
                'ntOptsRw' => 'async,no_wdelay,subtree_check,all_squash,anonuid=1001,anongid=1001',
            ]],
        ];
    }

    /**
     * This server's image folder and its owner, for the local preset.
     *
     * @return array root, uid, gid
     */
    private static function localDefaults(): array
    {
        $root = '/images';
        foreach (Store::nodes() as $n) {
            if (self::isLocalAddress((string)$n['ngmHostname'])) {
                $root = rtrim((string)$n['ngmRootPath'], '/') ?: '/images';
                break;
            }
        }
        $uid = @fileowner($root);
        $gid = @filegroup($root);
        return [
            'root' => $root,
            'uid' => $uid === false ? 1001 : $uid,
            'gid' => $gid === false ? 1001 : $gid,
        ];
    }

    /**
     * Is this one of this server's own addresses?
     *
     * @param string $ip the address
     *
     * @return bool
     */
    private static function isLocalAddress(string $ip): bool
    {
        return in_array($ip, array_column(self::localNetworks(), 'ip'), true);
    }

    /**
     * This server's IPv4 addresses and networks, without loopback.
     *
     * @return array of [ip, cidr]
     */
    private static function localNetworks(): array
    {
        $list = [];
        foreach ((array)@net_get_interfaces() as $name => $if) {
            if ($name === 'lo') {
                continue;
            }
            foreach ((array)($if['unicast'] ?? []) as $u) {
                if ((int)($u['family'] ?? 0) !== 2 || empty($u['address']) || empty($u['netmask'])) {
                    continue;
                }
                $mask = ip2long($u['netmask']);
                $prefix = $mask === false ? 24 : substr_count(decbin($mask & 0xFFFFFFFF), '1');
                $net = long2ip(ip2long($u['address']) & ($mask & 0xFFFFFFFF));
                $list[] = ['ip' => $u['address'], 'cidr' => $net . '/' . $prefix];
            }
        }
        return $list;
    }

    /**
     * The networks of a target, one per line.
     *
     * @param string $text the stored networks
     *
     * @return array
     */
    private static function networks(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $text)), 'strlen'));
    }

    /**
     * Is this an IPv4 address or network (a.b.c.d/nn)?
     *
     * @param string $cidr the value
     *
     * @return bool
     */
    private static function validCidr(string $cidr): bool
    {
        return self::cidrError($cidr, 'msg.bad_scope') === '';
    }

    /**
     * Why an address or network is not accepted, or '' when it is.
     *
     * @param string $cidr   the address or network
     * @param string $badKey the message for a value that is no network at all
     *
     * @return string
     */
    private static function cidrError(string $cidr, string $badKey): string
    {
        if (!preg_match('~^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,2}))?$~', $cidr, $m)
            || false === filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        ) {
            return Lang::t($badKey, $cidr);
        }
        $prefix = isset($m[2]) ? (int)$m[2] : 32;
        if ($prefix > 32) {
            return Lang::t($badKey, $cidr);
        }
        if ($prefix < 8) {
            return Lang::t('msg.too_wide', $cidr);
        }
        $mask = (~0 << (32 - $prefix)) & 0xFFFFFFFF;
        $net = ip2long($m[1]) & $mask;
        if ($net !== ip2long($m[1])) {
            return Lang::t('msg.host_bits', $cidr, long2ip($net) . '/' . $prefix);
        }
        return '';
    }

    /**
     * The form for a new target.
     *
     * @return void
     */
    public function addTarget()
    {
        $this->title = Lang::t('target.add');
        echo $this->top('targets');
        $html = self::form('addTarget', 'targets')
            . '<div class="mb-3"><label class="form-label">' . self::t('col.name') . '</label>'
            . '<input class="form-control" name="name" required maxlength="100"></div>'
            . '<div class="mb-3"><label class="form-label">' . self::t('target.preset') . '</label>';
        foreach (self::presets() as $key => $p) {
            $html .= '<div class="form-check"><input class="form-check-input" type="radio" name="preset" id="p-'
                . self::h($key) . '" value="' . self::h($key) . '"' . ($key === 'fog-local' ? ' checked' : '') . '>'
                . '<label class="form-check-label" for="p-' . self::h($key) . '">' . self::t($p[0]) . '</label></div>';
        }
        $html .= '</div><div class="mb-3"><label class="form-label">' . self::t('field.host') . '</label>'
            . '<input class="form-control" name="host" maxlength="255" placeholder="192.168.1.10">'
            . '<div class="form-text">' . self::t('field.host_help') . '</div></div>'
            . '<button type="submit" class="btn btn-primary">' . self::t('target.create') . '</button></form>';
        echo self::card(self::t('target.add'), $html);
    }

    /**
     * Creates a target from a preset.
     *
     * @return void
     */
    public function addTargetPost()
    {
        $name = self::post('name');
        $preset = self::post('preset');
        $host = self::post('host');
        $presets = self::presets();
        if ($name === '' || mb_strlen($name) > 100 || !isset($presets[$preset])) {
            self::flash(Lang::t('msg.bad_request'), 'danger');
            self::redirect(self::url('addTarget'), 303);
            return;
        }
        if (Store::nameTaken($name)) {
            self::flash(Lang::t('msg.name_taken', $name), 'danger');
            self::redirect(self::url('addTarget'), 303);
            return;
        }
        $fields = $presets[$preset][1];
        if ($fields['ntType'] === 'ssh' && !self::validHost($host)) {
            self::flash(Lang::t('msg.bad_host', $host), 'danger');
            self::redirect(self::url('addTarget'), 303);
            return;
        }
        $fields += [
            'ntName' => $name,
            'ntPreset' => $preset,
            'ntEnabled' => 1,
            'ntMode' => 'auto',
            'ntHost' => $fields['ntType'] === 'ssh' ? $host : '',
            'ntNetworks' => implode("\n", array_unique(array_column(self::localNetworks(), 'cidr'))),
            'ntBootIp' => 1,
            'ntCloseDelay' => 60,
            'ntMaxHours' => 8,
        ];
        $id = Store::saveTarget($fields);
        if (!$id) {
            self::flash(Lang::t('msg.save_failed'), 'danger');
            self::redirect(self::url('targets'), 303);
            return;
        }
        self::flash(Lang::t('msg.created', $name));
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    /**
     * Is this a host name or an IPv4 address?
     *
     * @param string $host the value
     *
     * @return bool
     */
    private static function validHost(string $host): bool
    {
        if (false !== filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }
        return (bool)preg_match(
            '~^(?=.{1,253}$)[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?(\.[A-Za-z0-9]([A-Za-z0-9-]*[A-Za-z0-9])?)*$~',
            $host
        );
    }

    /**
     * One form field.
     *
     * @param string $label the label key
     * @param string $input the input (HTML)
     * @param string $help  the help key, or ''
     *
     * @return string
     */
    private static function field(string $label, string $input, string $help = ''): string
    {
        return '<div class="row mb-2"><label class="col-sm-3 col-form-label">' . self::t($label) . '</label>'
            . '<div class="col-sm-9">' . $input . ($help !== '' ? '<div class="form-text">' . self::t($help) . '</div>' : '')
            . '</div></div>';
    }

    /**
     * A text input.
     *
     * @param string $name  the field
     * @param mixed  $value its value
     * @param string $extra more attributes
     *
     * @return string
     */
    private static function input(string $name, $value, string $extra = ''): string
    {
        return '<input class="form-control" name="' . self::h($name) . '" value="' . self::h($value) . '" ' . $extra . '>';
    }

    /**
     * A check box.
     *
     * @param string $name  the field
     * @param bool   $on    checked
     * @param string $label the label key
     *
     * @return string
     */
    private static function check(string $name, bool $on, string $label): string
    {
        return '<div class="form-check mt-2"><input class="form-check-input" type="checkbox" value="1" name="'
            . self::h($name) . '" id="c-' . self::h($name) . '"' . ($on ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="c-' . self::h($name) . '">' . self::t($label) . '</label></div>';
    }

    /**
     * One target: its settings, SSH key, host key, test and removal.
     *
     * @return void
     */
    public function target()
    {
        $id = (int)self::query('id');
        $t = Store::target($id);
        echo $this->top('targets');
        if (!$t) {
            echo '<div class="alert alert-warning">' . self::t('msg.no_target') . '</div>';
            return;
        }
        $this->title = $t['ntName'];
        $edit = self::can('edit');
        $dis = $edit ? '' : ' disabled';
        $ssh = $t['ntType'] === 'ssh';
        $limits = Helper::limits();
        $html = self::form('target', 'target', ['id' => $id]) . '<input type="hidden" name="id" value="' . $id . '">'
            . '<fieldset' . $dis . '><h5>' . self::t('target.general') . '</h5>'
            . self::field('col.name', self::input('name', $t['ntName'], 'required maxlength="100"'))
            . self::field('field.enabled', self::check('enabled', (int)$t['ntEnabled'] === 1, 'field.enabled_help'))
            . self::field(
                'field.type',
                '<select class="form-select" name="type"><option value="local"' . (!$ssh ? ' selected' : '') . '>'
                . self::t('type.local') . '</option><option value="ssh"' . ($ssh ? ' selected' : '') . '>'
                . self::t('type.ssh') . '</option></select>'
            )
            . '<h5 class="mt-4">' . self::t('target.ssh') . '</h5><p class="small text-body-secondary">' . self::t('target.ssh_help') . '</p>'
            . self::field('field.host', self::input('host', $t['ntHost'], 'maxlength="255"'))
            . self::field('field.port', self::input('port', $t['ntPort'], 'type="number" min="1" max="65535"'))
            . self::field('field.user', self::input('user', $t['ntUser'], 'maxlength="32"'))
            . self::field('field.sudo', self::check('sudo', (int)$t['ntSudo'] === 1, 'field.sudo_help'))
            . self::field('field.exportfs', self::input('exportfs', $t['ntExportfs'], 'maxlength="255"'), 'field.exportfs_help')
            . '<h5 class="mt-4">' . self::t('target.exports') . '</h5>'
            . self::field('field.image_path', self::input('imagePath', $t['ntImagePath'], 'required'), 'field.image_path_help')
            . self::field('field.capture_path', self::input('capturePath', $t['ntCapturePath'], 'required'), 'field.capture_path_help')
            . self::field('field.opts_ro', self::input('optsRo', $t['ntOptsRo']), 'field.opts_help')
            . self::field('field.opts_rw', self::input('optsRw', $t['ntOptsRw']))
            . '<h5 class="mt-4">' . self::t('target.clients') . '</h5>'
            . self::field(
                'field.networks',
                '<textarea class="form-control font-monospace" rows="5" name="networks">'
                . self::h(implode("\n", self::networks((string)$t['ntNetworks']))) . '</textarea>',
                'field.networks_help'
            )
            . self::field('field.boot_ip', self::check('bootIp', (int)$t['ntBootIp'] === 1, 'field.boot_ip_help'))
            . self::field('field.close_delay', self::input('closeDelay', $t['ntCloseDelay'], 'type="number" min="0" max="3600"'), 'field.close_delay_help')
            . self::field('field.max_hours', self::input('maxHours', $t['ntMaxHours'], 'type="number" min="1" max="' . (int)($limits['max_rule_hours'] ?? 24) . '"'), 'field.max_hours_help')
            . '</fieldset>'
            . ($edit ? '<button type="submit" class="btn btn-primary mt-2">' . self::t('target.save') . '</button>' : '')
            . '</form>';
        echo self::card(self::h($t['ntName']), $html);
        if ($limits !== null) {
            $problems = [];
            if (!in_array(rtrim($t['ntImagePath'], '/'), $limits['ro_paths'], true)) {
                $problems[] = Lang::t('limits.path_ro', $t['ntImagePath']);
            }
            if (!in_array(rtrim($t['ntCapturePath'], '/'), $limits['rw_paths'], true)) {
                $problems[] = Lang::t('limits.path_rw', $t['ntCapturePath']);
            }
            if ($problems) {
                echo '<div class="alert alert-danger">' . self::h(implode(' ', $problems)) . ' '
                    . self::t('limits.fix', Helper::LIMITS) . '</div>';
            }
        }
        if ($edit) {
            echo $this->toolsCard($t);
        }
        if (self::can('delete')) {
            echo self::card(
                self::t('target.delete'),
                '<p>' . self::t('target.delete_help') . '</p>' . self::button(
                    'deleteTarget',
                    ['id' => $id],
                    self::t('target.delete'),
                    'btn btn-danger',
                    Lang::t('target.delete_confirm', $t['ntName']),
                    'targets'
                ),
                'danger'
            );
        }
    }

    /**
     * Test, SSH key and host key of a target.
     *
     * @param array $t the target
     *
     * @return string
     */
    private function toolsCard(array $t): string
    {
        $id = (int)$t['ntID'];
        $q = ['id' => $id];
        $html = '<p>' . self::t('test.help') . '</p>'
            . self::button('testTarget', ['id' => $id], self::t('test.run'), 'btn btn-outline-primary', '', 'target', $q);
        $test = self::take($id, 'test');
        if (is_array($test)) {
            if (!empty($test['ok'])) {
                $html .= '<div class="alert alert-success mt-2">' . self::t('test.ok', (int)($test['all'] ?? 0)) . '</div>';
                if (!empty($test['exports'])) {
                    $html .= '<table class="table table-sm"><thead><tr><th>' . self::t('col.path') . '</th><th>'
                        . self::t('col.client') . '</th><th>' . self::t('col.options') . '</th></tr></thead><tbody>';
                    foreach ($test['exports'] as $e) {
                        $cls = ($e['width'] ?? '') === 'everyone' ? ' class="table-danger"' : '';
                        $html .= '<tr' . $cls . '><td><code>' . self::h($e['path']) . '</code></td><td><code>'
                            . self::h($e['client']) . '</code></td><td><small>' . self::h($e['options']) . '</small></td></tr>';
                    }
                    $html .= '</tbody></table>';
                } else {
                    $html .= '<p>' . self::t('test.none_open') . '</p>';
                }
            } else {
                $html .= '<div class="alert alert-danger mt-2">' . self::t('test.failed') . ' <code>'
                    . self::h($test['error'] ?? '') . '</code></div>';
            }
        }
        if ($t['ntType'] === 'ssh') {
            $html .= '<hr><h5>' . self::t('key.title') . '</h5><p>' . self::t('key.help') . '</p>'
                . self::button('keygen', ['id' => $id], self::t('key.show'), 'btn btn-outline-secondary', '', 'target', $q);
            $key = self::take($id, 'key');
            if (is_array($key)) {
                if (!empty($key['ok'])) {
                    $from = implode(',', (array)($key['from'] ?? []));
                    $line = ($from !== '' ? 'from="' . $from . '",' : '')
                        . 'no-pty,no-port-forwarding,no-agent-forwarding,no-X11-forwarding ' . $key['public_key'];
                    $html .= '<p class="mt-2 mb-1">' . self::t('key.line') . '</p><textarea class="form-control font-monospace" rows="4" readonly>'
                        . self::h($line) . '</textarea>';
                } else {
                    $html .= '<div class="alert alert-danger mt-2">' . self::h($key['error'] ?? '') . '</div>';
                }
            }
            $trusted = is_file('/etc/fog-nfsondemand/known_hosts/target-' . $id);
            $html .= '<hr><h5>' . self::t('hostkey.title') . ' '
                . ($trusted ? self::badge(self::t('hostkey.trusted'), 'success') : self::badge(self::t('hostkey.untrusted'), 'warning'))
                . '</h5><p>' . self::t('hostkey.help') . '</p>'
                . self::button('hostkey', ['id' => $id], self::t('hostkey.load'), 'btn btn-outline-secondary', '', 'target', $q);
            $hk = self::take($id, 'hostkey');
            if (is_array($hk)) {
                if (!empty($hk['ok'])) {
                    $html .= '<p class="mt-2">' . self::t('hostkey.compare') . '</p><ul>';
                    foreach ((array)($hk['fingerprints'] ?? []) as $fp) {
                        $html .= '<li class="mb-1"><code>' . self::h($fp['type']) . ' ' . self::h($fp['fingerprint']) . '</code> '
                            . self::button('trust', ['id' => $id, 'fingerprint' => $fp['fingerprint']], self::t('hostkey.trust'), 'btn btn-sm btn-success', '', 'target', $q)
                            . '</li>';
                    }
                    $html .= '</ul>';
                } else {
                    $html .= '<div class="alert alert-danger mt-2">' . self::h($hk['error'] ?? '') . '</div>';
                }
            }
        }
        return self::card(self::t('target.tools'), $html);
    }

    /**
     * Saves the settings of a target.
     *
     * @return void
     */
    public function targetPost()
    {
        $id = (int)self::post('id');
        $t = Store::target($id);
        if (!$t) {
            self::flash(Lang::t('msg.no_target'), 'danger');
            self::redirect(self::url('targets'), 303);
            return;
        }
        $f = [
            'ntName' => self::post('name'),
            'ntEnabled' => self::post('enabled') === '1' ? 1 : 0,
            'ntType' => self::post('type') === 'ssh' ? 'ssh' : 'local',
            'ntHost' => self::post('host'),
            'ntPort' => (int)self::post('port') ?: 22,
            'ntUser' => self::post('user'),
            'ntSudo' => self::post('sudo') === '1' ? 1 : 0,
            'ntExportfs' => self::post('exportfs') ?: '/usr/sbin/exportfs',
            'ntImagePath' => rtrim(self::post('imagePath'), '/') ?: '/',
            'ntCapturePath' => rtrim(self::post('capturePath'), '/') ?: '/',
            'ntOptsRo' => preg_replace('/\s+/', '', self::post('optsRo')),
            'ntOptsRw' => preg_replace('/\s+/', '', self::post('optsRw')),
            'ntNetworks' => implode("\n", self::networks(self::post('networks'))),
            'ntBootIp' => self::post('bootIp') === '1' ? 1 : 0,
            'ntCloseDelay' => max(0, min(3600, (int)self::post('closeDelay'))),
            'ntMaxHours' => max(1, min(168, (int)self::post('maxHours'))),
        ];
        $errors = [];
        if ($f['ntName'] === '' || mb_strlen($f['ntName']) > 100) {
            $errors[] = Lang::t('msg.bad_name');
        } elseif (Store::nameTaken($f['ntName'], $id)) {
            $errors[] = Lang::t('msg.name_taken', $f['ntName']);
        }
        if ($f['ntType'] === 'ssh') {
            if (!self::validHost($f['ntHost'])) {
                $errors[] = Lang::t('msg.bad_host', $f['ntHost']);
            }
            if ($f['ntPort'] < 1 || $f['ntPort'] > 65535) {
                $errors[] = Lang::t('msg.bad_port');
            }
            if (!preg_match('~^[a-z_][a-z0-9_.-]{0,31}$~i', $f['ntUser'])) {
                $errors[] = Lang::t('msg.bad_user', $f['ntUser']);
            }
        }
        foreach (['ntExportfs', 'ntImagePath', 'ntCapturePath'] as $k) {
            if (!preg_match('~^/[A-Za-z0-9._/@+-]*$~', $f[$k]) || str_contains($f[$k], '..')) {
                $errors[] = Lang::t('msg.bad_path', $f[$k]);
            }
        }
        foreach (['ntOptsRo', 'ntOptsRw'] as $k) {
            if ($f[$k] !== '' && !preg_match('~^[a-z0-9_=:-]+(,[a-z0-9_=:-]+)*$~i', $f[$k])) {
                $errors[] = Lang::t('msg.bad_options', $f[$k]);
            }
        }
        $nets = self::networks($f['ntNetworks']);
        if (!$nets) {
            $errors[] = Lang::t('msg.no_networks');
        }
        foreach ($nets as $n) {
            $err = self::cidrError($n, 'msg.bad_network');
            if ($err !== '') {
                $errors[] = $err;
            }
        }
        if ($errors) {
            self::flash(implode(' ', $errors), 'danger');
            self::redirect(self::url('target', ['id' => $id]), 303);
            return;
        }
        if (!Store::saveTarget($f, $id)) {
            self::flash(Lang::t('msg.save_failed'), 'danger');
        } else {
            self::flash(Lang::t('msg.saved'));
        }
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    /**
     * Removes a target after closing everything it opened.
     *
     * @return void
     */
    public function deleteTargetPost()
    {
        $id = (int)self::post('id');
        $t = Store::target($id);
        if (!$t) {
            self::flash(Lang::t('msg.no_target'), 'danger');
            self::redirect(self::url('targets'), 303);
            return;
        }
        Store::saveTarget(['ntMode' => 'closed'], $id);
        if (Helper::installed()) {
            Helper::run(['apply', $id, self::user()]);
        }
        if (Store::deleteTarget($id)) {
            self::flash(Lang::t('msg.deleted', $t['ntName']));
        } else {
            self::flash(Lang::t('msg.save_failed'), 'danger');
        }
        self::redirect(self::url('targets'), 303);
    }

    /**
     * Tests a target (lists its exports, changes nothing).
     *
     * @return void
     */
    public function testTargetPost()
    {
        $id = (int)self::post('id');
        self::keep($id, 'test', Helper::installed()
            ? Helper::json(['test', $id])
            : ['ok' => false, 'error' => Lang::t('msg.no_helper', Helper::PATH)]);
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    /**
     * Creates (once) and shows the SSH key of a target.
     *
     * @return void
     */
    public function keygenPost()
    {
        $id = (int)self::post('id');
        self::keep($id, 'key', Helper::installed()
            ? Helper::json(['keygen', $id])
            : ['ok' => false, 'error' => Lang::t('msg.no_helper', Helper::PATH)]);
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    /**
     * Fetches the host key of an SSH target, to be confirmed.
     *
     * @return void
     */
    public function hostkeyPost()
    {
        $id = (int)self::post('id');
        self::keep($id, 'hostkey', Helper::installed()
            ? Helper::json(['hostkey', $id])
            : ['ok' => false, 'error' => Lang::t('msg.no_helper', Helper::PATH)]);
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    /**
     * Trusts the fetched host key with the chosen fingerprint.
     *
     * @return void
     */
    public function trustPost()
    {
        $id = (int)self::post('id');
        $res = Helper::json(['trust', $id, self::post('fingerprint'), self::user()]);
        self::flash(
            !empty($res['ok']) ? Lang::t('msg.trusted') : Lang::t('msg.failed', (string)($res['error'] ?? '?')),
            !empty($res['ok']) ? 'success' : 'danger'
        );
        self::redirect(self::url('target', ['id' => $id]), 303);
    }

    // -----------------------------------------------------------------
    // Storage nodes

    /**
     * Which target manages each FOG storage node.
     *
     * @return void
     */
    public function nodes()
    {
        $this->title = Lang::t('tab.nodes');
        echo $this->top('nodes');
        $targets = Store::targets();
        $edit = self::can('edit');
        $html = '<p>' . self::t('nodes.intro') . '</p>' . self::form('nodes', 'nodes')
            . '<div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead><tr>'
            . '<th>ID</th><th>' . self::t('col.name') . '</th><th>' . self::t('col.address') . '</th><th>'
            . self::t('col.path') . '</th><th>' . self::t('col.group') . '</th><th>' . self::t('col.target') . '</th></tr></thead><tbody>';
        foreach (Store::nodes() as $n) {
            $tid = (int)($n['nnTargetID'] ?? 0);
            $select = '<select class="form-select form-select-sm" name="node[' . (int)$n['ngmID'] . ']"' . ($edit ? '' : ' disabled') . '>'
                . '<option value="0">' . self::t('nodes.unmanaged') . '</option>';
            foreach ($targets as $id => $t) {
                $select .= '<option value="' . $id . '"' . ($id === $tid ? ' selected' : '') . '>' . self::h($t['ntName']) . '</option>';
            }
            $select .= '</select>';
            $warn = '';
            if ($tid && isset($targets[$tid])
                && rtrim((string)$n['ngmRootPath'], '/') !== rtrim((string)$targets[$tid]['ntImagePath'], '/')
            ) {
                $warn = '<div class="small text-danger">' . self::t('nodes.path_differs', $targets[$tid]['ntImagePath']) . '</div>';
            }
            $html .= '<tr><td>' . (int)$n['ngmID'] . '</td><td>' . self::h($n['ngmMemberName'])
                . ((int)$n['ngmIsEnabled'] !== 1 ? ' ' . self::badge(self::t('nodes.disabled'), 'secondary') : '')
                . '</td><td><code>' . self::h($n['ngmHostname']) . '</code>'
                . (self::isLocalAddress((string)$n['ngmHostname']) ? ' ' . self::badge(self::t('nodes.this_server'), 'info') : '')
                . '</td><td><code>' . self::h($n['ngmRootPath']) . '</code></td><td>' . self::h($n['ngName'] ?? '')
                . '</td><td>' . $select . $warn . '</td></tr>';
        }
        $html .= '</tbody></table></div>'
            . ($edit ? '<button type="submit" class="btn btn-primary">' . self::t('nodes.save') . '</button>' : '')
            . '</form>';
        echo self::card(self::t('tab.nodes'), $html);
    }

    /**
     * Saves which target manages each storage node.
     *
     * @return void
     */
    public function nodesPost()
    {
        $targets = Store::targets();
        $known = array_map('intval', array_column(Store::nodes(), 'ngmID'));
        $map = is_array($_POST['node'] ?? null) ? $_POST['node'] : [];
        $ok = true;
        foreach ($map as $node => $target) {
            $node = (int)$node;
            $target = (int)$target;
            if (!in_array($node, $known, true) || ($target !== 0 && !isset($targets[$target]))) {
                continue;
            }
            $ok = Store::setNodeTarget($node, $target) && $ok;
        }
        self::flash(Lang::t($ok ? 'msg.saved' : 'msg.save_failed'), $ok ? 'success' : 'danger');
        self::redirect(self::url('nodes'), 303);
    }

    // -----------------------------------------------------------------
    // Events

    /**
     * The event log, newest first.
     *
     * @return void
     */
    public function events()
    {
        $this->title = Lang::t('tab.events');
        echo $this->top('events');
        $targets = Store::targets();
        $filter = (int)self::query('target');
        $events = Helper::events(300, $filter > 0 ? $filter : null);
        $html = '<form method="get" data-nfsod action="../management/index.php" class="d-flex gap-2 mb-3">'
            . '<input type="hidden" name="node" value="nfsondemand"><input type="hidden" name="sub" value="events">'
            . '<select class="form-select form-select-sm w-auto" name="target"><option value="0">' . self::t('events.all') . '</option>';
        foreach ($targets as $id => $t) {
            $html .= '<option value="' . $id . '"' . ($id === $filter ? ' selected' : '') . '>' . self::h($t['ntName']) . '</option>';
        }
        $html .= '</select><button class="btn btn-sm btn-outline-primary" type="submit">' . self::t('events.filter') . '</button></form>';
        if ($events === null) {
            $html .= '<div class="alert alert-warning">' . self::t('events.unreadable', Helper::EVENTS) . '</div>';
        } elseif (!$events) {
            $html .= '<p>' . self::t('events.none') . '</p>';
        } else {
            $html .= '<div class="table-responsive"><table class="table table-sm table-striped align-middle"><thead><tr>'
                . '<th>' . self::t('col.time') . '</th><th>' . self::t('col.event') . '</th><th>' . self::t('col.target')
                . '</th><th>' . self::t('col.client') . '</th><th>' . self::t('col.task') . '</th><th>'
                . self::t('col.details') . '</th></tr></thead><tbody>';
            foreach ($events as $e) {
                $html .= $this->eventRow($e, $targets);
            }
            $html .= '</tbody></table></div>';
        }
        echo self::card(self::t('tab.events'), $html);
    }

    /**
     * One row of the event log.
     *
     * @param array $e       the event
     * @param array $targets all targets
     *
     * @return string
     */
    private function eventRow(array $e, array $targets): string
    {
        $colors = [
            'opened' => 'warning', 'closed' => 'success', 'refused' => 'danger', 'failed' => 'danger',
            'reapplied' => 'info', 'mode' => 'primary', 'health_ok' => 'success', 'health_error' => 'danger',
            'open_to_everyone' => 'danger', 'baseline_fixed' => 'success', 'key_created' => 'secondary',
            'hostkey_trusted' => 'secondary', 'key_removed' => 'secondary',
        ];
        $ev = (string)$e['ev'];
        $label = Lang::has('ev.' . $ev) ? Lang::t('ev.' . $ev) : $ev;
        if ($ev === 'mode' && isset($e['mode'])) {
            $label .= ': ' . Lang::t('mode.' . $e['mode']);
        }
        $target = isset($e['target']) ? ($e['tname'] ?? self::targetName($targets, (int)$e['target'])) : '';
        $ip = $e['ip'] ?? ($e['scope'] ?? null);
        $client = $ip !== null && $ip !== '' ? '<code>' . self::h((string)$ip) . '</code>' : '';
        if (isset($e['access'])) {
            $client .= ' ' . self::badge(self::t($e['access'] === 'rw' ? 'access.rw' : 'access.ro'), $e['access'] === 'rw' ? 'warning' : 'info');
        }
        if (isset($e['path'])) {
            $client .= '<br><small><code>' . self::h($e['path']) . '</code></small>';
        }
        $task = '';
        if (!empty($e['task'])) {
            $task = self::t('rules.task', (int)$e['task'], self::taskType($e['ttype'] ?? ''));
            if (!empty($e['host']) || !empty($e['image'])) {
                $task .= '<br><small>' . self::t('rules.host_image', $e['host'] ?? '?', $e['image'] ?? '?') . '</small>';
            }
        }
        $details = [];
        $reasonKnown = false;
        if (!empty($e['reason'])) {
            $key = 'reason.' . $e['reason'];
            $reasonKnown = Lang::has($key);
            $details[] = self::h($reasonKnown ? Lang::t($key) : $e['reason']);
        }
        if (!empty($e['by'])) {
            $details[] = self::t('events.by', $e['by']);
        }
        if (!empty($e['until'])) {
            $details[] = self::t('events.until', self::when(strtotime((string)$e['until']) ?: 0));
        }
        if (!empty($e['exports'])) {
            $details[] = '<code>' . self::h(implode(' ', (array)$e['exports'])) . '</code>';
        }
        if (!empty($e['files'])) {
            $details[] = '<code>' . self::h(implode(' ', (array)$e['files'])) . '</code>';
        }
        if (!empty($e['fingerprint'])) {
            $details[] = '<code>' . self::h($e['fingerprint']) . '</code>';
        }
        // A refusal with a known reason says it already; the helper's own
        // words matter for failures.
        if (!empty($e['error']) && !($ev === 'refused' && $reasonKnown)) {
            $details[] = '<span class="text-danger">' . self::h($e['error']) . '</span>';
        }
        $ts = strtotime((string)($e['ts'] ?? '')) ?: 0;
        return '<tr><td class="text-nowrap">' . self::h(self::when($ts)) . '</td><td>'
            . self::badge(self::h($label), $colors[$ev] ?? 'secondary') . '</td><td>' . self::h($target) . '</td><td>'
            . $client . '</td><td>' . $task . '</td><td>' . implode('<br>', $details) . '</td></tr>';
    }

    // -----------------------------------------------------------------
    // Settings

    /**
     * Settings of the plugin, the security limits and the helper's status.
     *
     * @return void
     */
    public function settings()
    {
        $this->title = Lang::t('tab.settings');
        echo $this->top('settings');
        $s = Store::settings();
        $edit = self::can('edit');
        $html = self::form('settings', 'settings') . '<fieldset' . ($edit ? '' : ' disabled') . '>';
        $langs = '<select class="form-select" name="language">';
        foreach (Lang::available() as $code => $name) {
            $langs .= '<option value="' . self::h($code) . '"' . ($code === Lang::code() ? ' selected' : '') . '>'
                . self::h($name) . '</option>';
        }
        $langs .= '</select>';
        $html .= self::field('settings.language', $langs, 'settings.language_help')
            . self::field('settings.enabled', self::check('enabled', $s['enabled'] === '1', 'settings.enabled_help'))
            . self::field(
                'settings.baseline',
                '<select class="form-select" name="baseline"><option value="warn"' . ($s['baseline'] !== 'fix' ? ' selected' : '')
                . '>' . self::t('settings.baseline_warn') . '</option><option value="fix"' . ($s['baseline'] === 'fix' ? ' selected' : '')
                . '>' . self::t('settings.baseline_fix') . '</option></select>',
                'settings.baseline_help'
            )
            . self::field('settings.idle_check', self::idleSelect((int)($s['idle_check'] ?? 10)), 'settings.idle_check_help')
            . '</fieldset>' . ($edit ? '<button type="submit" class="btn btn-primary mt-2">' . self::t('target.save') . '</button>' : '')
            . '</form>';
        echo self::card(self::t('tab.settings'), $html);
        $limits = Helper::limits();
        $state = Helper::state();
        $info = '<dl class="row mb-0">'
            . '<dt class="col-sm-4">' . self::t('status.helper') . '</dt><dd class="col-sm-8"><code>' . self::h(Helper::PATH) . '</code> '
            . (Helper::installed() ? self::badge(self::t('status.installed'), 'success') : self::badge(self::t('status.missing'), 'danger'))
            . (isset($state['helper']) ? ' ' . self::t('status.version', $state['helper']) : '') . '</dd>'
            . '<dt class="col-sm-4">' . self::t('status.last_check') . '</dt><dd class="col-sm-8">'
            . ($state && !empty($state['checked']) ? self::h(self::when((int)$state['checked']) . ' (' . self::ago((int)$state['checked']) . ')') : '–')
            . '</dd>';
        if ($limits === null) {
            $info .= '<dt class="col-sm-4">' . self::t('status.limits') . '</dt><dd class="col-sm-8">'
                . self::badge(self::t('status.missing'), 'danger') . ' <code>' . self::h(Helper::LIMITS) . '</code></dd>';
        } else {
            $rows = [
                'limits.ro_paths' => implode(', ', $limits['ro_paths']),
                'limits.rw_paths' => implode(', ', $limits['rw_paths']),
                'limits.networks' => implode(', ', $limits['networks']),
                'limits.no_root_squash' => Lang::t($limits['allow_no_root_squash'] ? 'yes' : 'no'),
                'limits.manual_rw' => Lang::t($limits['allow_manual_rw'] ? 'yes' : 'no'),
                'limits.max_manual' => (string)$limits['max_manual_minutes'],
                'limits.max_rule' => (string)$limits['max_rule_hours'],
            ];
            foreach ($rows as $k => $v) {
                $info .= '<dt class="col-sm-4">' . self::t($k) . '</dt><dd class="col-sm-8"><code>' . self::h($v) . '</code></dd>';
            }
        }
        $info .= '</dl><p class="small text-body-secondary mt-2 mb-0">' . self::t('limits.help', Helper::LIMITS) . '</p>';
        echo self::card(self::t('status.title'), $info, 'secondary');
    }

    /**
     * Saves the settings of the plugin.
     *
     * @return void
     */
    /**
     * The select for how often idle SSH targets are checked.
     *
     * @param int $current minutes, 0 for never
     *
     * @return string
     */
    private static function idleSelect(int $current): string
    {
        $html = '<select class="form-select" name="idle_check">';
        foreach (self::IDLE_CHECKS as $m) {
            $label = $m === 0 ? self::t('settings.idle_never') : self::t('settings.idle_minutes', $m);
            $html .= '<option value="' . $m . '"' . ($m === $current ? ' selected' : '') . '>' . $label . '</option>';
        }
        return $html . '</select>';
    }

    public function settingsPost()
    {
        $lang = self::post('language');
        $ok = true;
        if (isset(Lang::available()[$lang])) {
            $ok = Store::saveSetting('language', $lang) && $ok;
        }
        $ok = Store::saveSetting('enabled', self::post('enabled') === '1' ? '1' : '0') && $ok;
        $ok = Store::saveSetting('baseline', self::post('baseline') === 'fix' ? 'fix' : 'warn') && $ok;
        $idle = (int)self::post('idle_check');
        if (in_array($idle, self::IDLE_CHECKS, true)) {
            $ok = Store::saveSetting('idle_check', (string)$idle) && $ok;
        }
        Lang::reset();
        self::flash(Lang::t($ok ? 'msg.saved' : 'msg.save_failed'), $ok ? 'success' : 'danger');
        self::redirect(self::url('settings'), 303);
    }

    // -----------------------------------------------------------------
    // Guide

    /**
     * The built-in guide, in the language of the pages or the one chosen.
     *
     * @return void
     */
    public function guide()
    {
        $this->title = Lang::t('tab.guide');
        echo $this->top('guide');
        $dir = dirname(__DIR__, 2) . '/guide';
        $langs = [];
        foreach (glob($dir . '/guide.*.md') ?: [] as $file) {
            if (preg_match('/guide\.([a-z]{2}(?:_[A-Z]{2})?)\.md$/', $file, $m)) {
                $langs[$m[1]] = $file;
            }
        }
        $want = self::query('glang');
        if (!isset($langs[$want])) {
            $want = isset($langs[Lang::code()]) ? Lang::code() : 'en';
        }
        $file = $langs[$want] ?? null;
        if ($file === null) {
            echo '<div class="alert alert-warning">' . self::t('guide.missing') . '</div>';
            return;
        }
        $names = Lang::available();
        $switch = [];
        foreach (array_keys($langs) as $code) {
            $switch[] = $code === $want
                ? '<strong>' . self::h($names[$code] ?? $code) . '</strong>'
                : '<a href="' . self::h(self::url('guide', ['glang' => $code])) . '">' . self::h($names[$code] ?? $code) . '</a>';
        }
        $body = Markdown::render((string)file_get_contents($file));
        $toc = '';
        foreach (Markdown::$headings as $hd) {
            if ($hd[0] === 2) {
                $toc .= '<li><a href="#' . self::h($hd[1]) . '">' . self::h(preg_replace('/[`*]/', '', $hd[2])) . '</a></li>';
            }
        }
        echo self::card(
            self::t('tab.guide'),
            '<p class="small">' . implode(' · ', $switch) . '</p>'
            . ($toc !== '' ? '<div class="border rounded p-2 mb-3"><strong>' . self::t('guide.contents') . '</strong><ul class="mb-0">' . $toc . '</ul></div>' : '')
            . $body
        );
    }
}
