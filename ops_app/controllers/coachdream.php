<?php
declare(strict_types=1);

/*
 * Coaches' Dream Teams (4 Dec 2026): the "Dream Team" tab in the coach area. A coach signed in with their own PIN gets a
 * one-time link (2 minutes) to their own Dream Team in the cards app, where they open packs with today's coins (1,600 a day,
 * gone at midnight) with the kids. Everything else lives in cardsapp/coach.php, shared with the app.
 */
require_once APP_ROOT . '/cardsapp/coins.php';
require_once APP_ROOT . '/cardsapp/dream.php';
require_once APP_ROOT . '/cardsapp/coach.php';

/** GET /coach/dreamteam */
function coach_dreamteam(): void
{
    sesscat_coach_require(false);
    $me = function_exists('coach_me') ? coach_me() : null;
    if (!$me) {
        flash('Sign in with your own PIN to open your Dream Team.', 'bad');
        redirect('/coach/me');
    }
    if (function_exists('onb_gate')) {
        onb_gate($me);
    }
    if (function_exists('coach_activity_log')) {
        coach_activity_log($me);
    }
    $app = (string) (Db::value("SELECT v FROM settings WHERE k = 'dt_app_url'") ?: 'https://www.catalansoccer.com/cards');
    header('Cache-Control: no-store');
    redirect(rtrim($app, '/') . '/coach/l/' . dtco_make_link(Db::pdo(), (int) $me['id']));
}
