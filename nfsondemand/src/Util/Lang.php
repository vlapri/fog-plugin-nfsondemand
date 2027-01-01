<?php
/**
 * Translations of the plugin's pages.
 *
 * The plugin carries its own texts in lang/<code>.php, so it works the same
 * whatever languages the FOG server has installed. English is the default
 * and the fallback for any text a translation lacks. Settings > Language
 * switches all pages of the plugin. Another language is one more file.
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
 * Translations.
 *
 * @category NfsOnDemand
 * @package  FOGProject
 * @author   vlapri
 * @license  https://www.gnu.org/licenses/gpl-3.0.html GPL-3.0-or-later
 * @link     https://github.com/vlapri/fog-plugin-nfsondemand
 */
final class Lang
{
    /**
     * The language in use.
     *
     * @var string|null
     */
    private static ?string $code = null;
    /**
     * Loaded texts by language.
     *
     * @var array
     */
    private static array $texts = [];

    /**
     * The folder of the language files.
     *
     * @return string
     */
    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/lang';
    }

    /**
     * The languages there are files for: code => name.
     *
     * @return array
     */
    public static function available(): array
    {
        $list = [];
        foreach (glob(self::dir() . '/*.php') ?: [] as $file) {
            $code = basename($file, '.php');
            if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $code)) {
                continue;
            }
            $list[$code] = (string)(self::load($code)['_name'] ?? $code);
        }
        ksort($list);
        return $list;
    }

    /**
     * The language of the pages: the setting, else English.
     *
     * @return string
     */
    public static function code(): string
    {
        if (self::$code === null) {
            $code = 'en';
            try {
                $wanted = (string)(Store::settings()['language'] ?? 'en');
                if (isset(self::available()[$wanted])) {
                    $code = $wanted;
                }
            } catch (\Throwable $e) {
                $code = 'en';
            }
            self::$code = $code;
        }
        return self::$code;
    }

    /**
     * Forgets the language, after the setting changed.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$code = null;
    }

    /**
     * A text in the language of the pages, with sprintf arguments.
     *
     * @param string $key  the text's key
     * @param mixed  $args values for %s and %d
     *
     * @return string
     */
    public static function t(string $key, ...$args): string
    {
        $text = self::load(self::code())[$key] ?? self::load('en')[$key] ?? $key;
        if ($args) {
            $text = @vsprintf($text, $args) ?: $text;
        }
        return $text;
    }

    /**
     * Is there a text for this key?
     *
     * @param string $key the text's key
     *
     * @return bool
     */
    public static function has(string $key): bool
    {
        return isset(self::load(self::code())[$key]) || isset(self::load('en')[$key]);
    }

    /**
     * Loads one language file.
     *
     * @param string $code the language
     *
     * @return array
     */
    private static function load(string $code): array
    {
        if (!isset(self::$texts[$code])) {
            $file = self::dir() . '/' . $code . '.php';
            $data = is_file($file) ? include $file : [];
            self::$texts[$code] = is_array($data) ? $data : [];
        }
        return self::$texts[$code];
    }
}
