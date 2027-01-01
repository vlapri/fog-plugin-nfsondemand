<?php
/**
 * A small Markdown renderer for the built-in guide.
 *
 * The guide is kept as Markdown (guide/guide.<code>.md), so the same file
 * reads well on GitHub and inside FOG. This renders the part of Markdown the
 * guide uses: headings, paragraphs, lists, tables, block quotes, code blocks,
 * inline code, bold, italics and links. All text is escaped first.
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
 * A small Markdown renderer.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
final class Markdown
{
    /**
     * The headings of the last render: [level, id, text].
     *
     * @var array
     */
    public static array $headings = [];
    /**
     * Nesting of render() (block quotes render their inside).
     *
     * @var int
     */
    private static int $depth = 0;

    /**
     * Renders Markdown to HTML.
     *
     * @param string $md the Markdown
     *
     * @return string
     */
    public static function render(string $md): string
    {
        if (self::$depth === 0) {
            self::$headings = [];
        }
        self::$depth++;
        try {
            return self::renderBlocks($md);
        } finally {
            self::$depth--;
        }
    }

    /**
     * Renders the blocks of Markdown.
     *
     * @param string $md the Markdown
     *
     * @return string
     */
    private static function renderBlocks(string $md): string
    {
        $lines = preg_split('/\R/', $md);
        $html = '';
        $n = count($lines);
        $i = 0;
        while ($i < $n) {
            $line = $lines[$i];
            if (trim($line) === '') {
                $i++;
                continue;
            }
            if (preg_match('/^```/', $line)) {
                $code = [];
                $i++;
                while ($i < $n && !preg_match('/^```/', $lines[$i])) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;
                $html .= '<pre class="bg-body-tertiary border rounded p-2"><code>'
                    . self::e(implode("\n", $code)) . "</code></pre>\n";
                continue;
            }
            if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m)) {
                $level = strlen($m[1]);
                $text = trim($m[2]);
                $id = self::slug($text);
                self::$headings[] = [$level, $id, $text];
                $tag = 'h' . min(6, $level + 1);
                $html .= "<$tag id=\"$id\" class=\"mt-4\">" . self::inline($text) . "</$tag>\n";
                $i++;
                continue;
            }
            if (preg_match('/^\s*\|/', $line)) {
                $rows = [];
                while ($i < $n && preg_match('/^\s*\|/', $lines[$i])) {
                    $rows[] = $lines[$i];
                    $i++;
                }
                $html .= self::table($rows);
                continue;
            }
            if (preg_match('/^>\s?/', $line)) {
                $quote = [];
                while ($i < $n && preg_match('/^>\s?(.*)$/', $lines[$i], $m)) {
                    $quote[] = $m[1];
                    $i++;
                }
                $html .= '<div class="alert alert-info">' . self::render(implode("\n", $quote)) . "</div>\n";
                continue;
            }
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+/', $line)) {
                list($list, $i) = self::listBlock($lines, $i);
                $html .= $list;
                continue;
            }
            $para = [];
            while ($i < $n && trim($lines[$i]) !== ''
                && !preg_match('/^(```|#{1,4}\s|\s*\||>|\s*([-*]|\d+\.)\s)/', $lines[$i])
            ) {
                $para[] = trim($lines[$i]);
                $i++;
            }
            $html .= '<p>' . self::inline(implode(' ', $para)) . "</p>\n";
        }
        return $html;
    }

    /**
     * A list, with nested lists by indentation.
     *
     * @param array $lines all lines
     * @param int   $i     the first line of the list
     *
     * @return array [html, next line]
     */
    private static function listBlock(array $lines, int $i): array
    {
        preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i], $m);
        $indent = strlen($m[1]);
        $ordered = ctype_digit($m[2][0]);
        $tag = $ordered ? 'ol' : 'ul';
        $start = $ordered ? (int)$m[2] : 1;
        $html = $start > 1 ? "<ol start=\"$start\">" : "<$tag>";
        $n = count($lines);
        $item = null;
        while ($i < $n) {
            $line = $lines[$i];
            if (trim($line) === '') {
                if ($i + 1 < $n && preg_match('/^(\s*)([-*]|\d+\.)\s+/', $lines[$i + 1], $mm)
                    && strlen($mm[1]) >= $indent
                ) {
                    $i++;
                    continue;
                }
                break;
            }
            if (preg_match('/^(\s*)([-*]|\d+\.)\s+(.*)$/', $line, $mm)) {
                $ind = strlen($mm[1]);
                if ($ind < $indent) {
                    break;
                }
                if ($ind > $indent) {
                    list($sub, $i) = self::listBlock($lines, $i);
                    $item .= $sub;
                    continue;
                }
                if ($item !== null) {
                    $html .= '<li>' . $item . '</li>';
                }
                $item = self::inline($mm[3]);
                $i++;
                continue;
            }
            if (preg_match('/^\s+\S/', $line) && $item !== null) {
                $item .= ' ' . self::inline(trim($line));
                $i++;
                continue;
            }
            break;
        }
        if ($item !== null) {
            $html .= '<li>' . $item . '</li>';
        }
        return [$html . "</$tag>\n", $i];
    }

    /**
     * A pipe table.
     *
     * @param array $rows the table's lines
     *
     * @return string
     */
    private static function table(array $rows): string
    {
        $cells = function ($row) {
            $row = trim(trim($row), '|');
            return array_map('trim', explode('|', $row));
        };
        $html = '<div class="table-responsive"><table class="table table-sm table-striped align-middle">';
        $head = $cells($rows[0]);
        $start = 1;
        if (isset($rows[1]) && preg_match('/^[\s|:-]+$/', $rows[1])) {
            $html .= '<thead><tr>';
            foreach ($head as $c) {
                $html .= '<th>' . self::inline($c) . '</th>';
            }
            $html .= '</tr></thead>';
            $start = 2;
        } else {
            $start = 0;
        }
        $html .= '<tbody>';
        for ($r = $start; $r < count($rows); $r++) {
            $html .= '<tr>';
            foreach ($cells($rows[$r]) as $c) {
                $html .= '<td>' . self::inline($c) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . "</tbody></table></div>\n";
    }

    /**
     * Inline formatting of escaped text.
     *
     * @param string $text the text
     *
     * @return string
     */
    private static function inline(string $text): string
    {
        $codes = [];
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codes) {
            $codes[] = '<code>' . self::e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x02";
        }, $text);
        $text = self::e($text);
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
            $url = html_entity_decode($m[2], ENT_QUOTES);
            if (!preg_match('~^(https?://|#|\?|\.\./)~', $url)) {
                return $m[1];
            }
            $ext = preg_match('~^https?://~', $url) ? ' target="_blank" rel="noopener"' : '';
            return '<a href="' . self::e($url) . '"' . $ext . '>' . $m[1] . '</a>';
        }, $text);
        $text = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $text);
        return preg_replace_callback('/\x01(\d+)\x02/', fn($m) => $codes[(int)$m[1]], $text);
    }

    /**
     * An id for a heading.
     *
     * @param string $text the heading
     *
     * @return string
     */
    private static function slug(string $text): string
    {
        $t = strtolower(preg_replace('/[`*]/', '', $text));
        if (function_exists('iconv')) {
            $t = (string)@iconv('UTF-8', 'ASCII//TRANSLIT', $t);
        }
        $t = trim(preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        return 'g-' . ($t !== '' ? $t : substr(md5($text), 0, 8));
    }

    /**
     * Escapes text for HTML.
     *
     * @param string $text the text
     *
     * @return string
     */
    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
