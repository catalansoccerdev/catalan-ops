<?php
declare(strict_types=1);

/*
 * Colour themes for Ops (23 Oct 2026). Each person picks a theme (colours only) and Light / Dark / Match my device
 * on My account; the moon/sun button in the top bar flips light and dark. Stored per user in settings
 * (ui_theme_{id}, ui_mode_{id}). Styles live in public/assets/themes.css.
 */

const UI_THEMES = [
    'ops' => ['Ops blue', 'The standard Ops look'],
    'lfc' => ['Liverpool', 'Red and white with teal-green touches'],
    'mufc' => ['Man United', 'Red, black and white'],
    'afc' => ['Arsenal', 'Red and white with gold touches'],
];
const UI_MODES = ['light' => 'Light', 'dark' => 'Dark', 'auto' => 'Match my device'];

/** Starting theme for each person until they choose one. */
function ui_default_theme(string $name): string
{
    $n = mb_strtolower(trim($name));
    return match (true) {
        str_starts_with($n, 'ben') => 'lfc',
        str_contains($n, 'clarke') => 'mufc',
        str_contains($n, 'blanchflower'), str_starts_with($n, 'maki') => 'afc',
        default => 'ops',
    };
}

/** [theme, mode] for the signed-in user. */
function ui_theme(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $u = class_exists('Auth') ? Auth::user() : null;
    if (!$u) {
        return $cache = ['ops', 'light'];
    }
    $t = bk_get('ui_theme_' . (int) $u['id'], ui_default_theme((string) ($u['name'] ?? '')));
    $m = bk_get('ui_mode_' . (int) $u['id'], 'light');
    return $cache = [isset(UI_THEMES[$t]) ? $t : 'ops', isset(UI_MODES[$m]) ? $m : 'light'];
}

/** POST /account/theme — save the theme and mode, or flip light/dark (toggle=1). */
function account_theme_save(): void
{
    Auth::require();
    $id = (int) Auth::id();
    [$t, $m] = ui_theme();
    if (input('toggle') === '1') {
        $m = $m === 'dark' ? 'light' : 'dark';
    } else {
        $nt = (string) input('theme', $t);
        $nm = (string) input('mode', $m);
        $t = isset(UI_THEMES[$nt]) ? $nt : $t;
        $m = isset(UI_MODES[$nm]) ? $nm : $m;
        flash('Look updated: ' . UI_THEMES[$t][0] . ', ' . strtolower(UI_MODES[$m]) . '.');
    }
    bk_set('ui_theme_' . $id, $t);
    bk_set('ui_mode_' . $id, $m);
    $back = (string) input('back', '/account');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) {
        $back = '/account';
    }
    redirect($back);
}
