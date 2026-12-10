<?php
/**
 * Tiny translation layer.
 *
 * Source strings are written in English in the code and passed through t().
 * includes/lang/ms.php maps each English string to Bahasa Melayu. A string
 * with no translation falls back to the English text, so nothing ever breaks.
 * Placeholders look like :name and are replaced from the $params array.
 */
declare(strict_types=1);

const APP_LANGS = ['en' => 'English', 'ms' => 'Bahasa Melayu'];

function current_lang(): string
{
    $l = $_SESSION['lang'] ?? 'ms';   // Bahasa Melayu is the default; each person may switch
    return isset(APP_LANGS[$l]) ? $l : 'ms';
}

function set_lang(string $lang): void
{
    if (isset(APP_LANGS[$lang])) {
        $_SESSION['lang'] = $lang;
    }
}

function t(string $text, array $params = []): string
{
    static $dict = [];
    static $dictLang = null;
    $lang = current_lang();
    if ($dictLang !== $lang) {
        $file = __DIR__ . '/lang/' . $lang . '.php';
        $dict = is_file($file) ? (array) require $file : [];
        $dictLang = $lang;
    }
    $out = $dict[$text] ?? $text;
    foreach ($params as $k => $v) {
        $out = str_replace(':' . $k, (string) $v, $out);
    }
    return $out;
}

/** Run $fn with another language active (used to build e-mails in the recipient's language). */
function with_lang(string $lang, callable $fn): mixed
{
    $prev = $_SESSION['lang'] ?? null;
    set_lang($lang);
    try {
        return $fn();
    } finally {
        if ($prev === null) {
            unset($_SESSION['lang']);
        } else {
            $_SESSION['lang'] = $prev;
        }
    }
}

/** Translated count phrase: tn(3, ':n ticket', ':n tickets'). */
function tn(int $n, string $one, string $many): string
{
    return t($n === 1 ? $one : $many, ['n' => $n]);
}

/** "Tuesday, 8 September 2026" in the current language. */
function fmt_long_date(?int $ts = null): string
{
    $ts = $ts ?? time();
    return t(date('l', $ts)) . ', ' . date('j', $ts) . ' ' . t(date('F', $ts)) . ' ' . date('Y', $ts);
}

/** Build the current URL with the ?lang= parameter replaced. */
function lang_switch_url(string $lang): string
{
    $uri   = $_SERVER['REQUEST_URI'] ?? '/';
    $parts = parse_url($uri);
    parse_str($parts['query'] ?? '', $qs);
    $qs['lang'] = $lang;
    return ($parts['path'] ?? '/') . '?' . http_build_query($qs);
}

/** Small EN | BM switch used in the top bar and on the login page. */
function render_lang_switch(): string
{
    $cur = current_lang();
    $h = '<div class="lang-switch" aria-label="Language">';
    foreach (['en' => 'EN', 'ms' => 'BM'] as $code => $label) {
        $h .= '<a href="' . e(lang_switch_url($code)) . '" class="' . ($cur === $code ? 'on' : '') . '" title="' . e(APP_LANGS[$code]) . '" hreflang="' . $code . '">' . $label . '</a>';
    }
    return $h . '</div>';
}
