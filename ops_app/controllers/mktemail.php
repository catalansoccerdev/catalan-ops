<?php
declare(strict_types=1);

/*
 * Catalan marketing email look (26 Dec 2026, Matt: "improve all our marketing designs").
 * One shared shell for the emails Ops sends to parents as marketing: the parent account launch email
 * (portallaunch.php) and the birthday present email (birthdaymail.php). It follows the "Catalan Soccer Marketing"
 * design system (claude.ai artifact; rules in the project doc claude/marketing-design-playbook.md):
 *   - a Senyera stripe band, then a near-black hero with the badge, a yellow kicker and one big headline;
 *   - a white body in 16px text, short headed sections (numbered yellow discs where it's a list of features);
 *   - one action: a red pill in the body, repeated as a yellow pill on the dark closing band;
 *   - a key phrase can carry a yellow highlighter mark ("no password needed", the order-by date);
 *   - a quiet footer with the address and "Ofsted registered".
 * Email-safe: tables, inline styles, no background images. Baloo 2 and Nunito (Ops' own font files) load where the mail app allows
 * (Apple Mail, iOS), with Arial fallbacks elsewhere (Gmail, Outlook). Plain-text parts are untouched.
 */

const MKT_NIGHT = '#0e0f12';
const MKT_RED = '#d7262e';
const MKT_YELLOW = '#ffc72c';
const MKT_INK = '#14202e';
const MKT_MUTED = '#5b6470';
const MKT_CHALK = '#f4f2ee';
const MKT_ON_NIGHT = '#c9ccd3';
const MKT_BADGE = 'https://ops.catalansoccer.com/assets/masterclass-badge.png'; // the cut-out badge, 192×219, transparent
const MKT_DISPLAY = "'Baloo 2','Arial Rounded MT Bold',Arial,Helvetica,sans-serif";
const MKT_BODY = "Nunito,'Segoe UI',Arial,Helvetica,sans-serif";
const MKT_FONTS = 'https://ops.catalansoccer.com/assets/fonts/'; // Ops' own copies of Baloo 2 and Nunito

function mkt_esc(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** @font-face rules for the mail apps that load web fonts. */
function mkt_fonts(): string
{
    $css = '';
    foreach ([['Baloo 2', 'baloo-2-latin-800-normal', 800], ['Nunito', 'nunito-latin-500-normal', 500], ['Nunito', 'nunito-latin-700-normal', 700], ['Nunito', 'nunito-latin-800-normal', 800]] as [$fam, $file, $w]) {
        $css .= "@font-face{font-family:'$fam';font-style:normal;font-weight:$w;font-display:swap;src:url(" . MKT_FONTS . $file . ".woff2) format('woff2')}";
    }
    return $css;
}

/** The Senyera: yellow and red stripes across the top of the email. */
function mkt_senyera(int $height = 8): string
{
    $cells = '';
    for ($i = 0; $i < 18; $i++) {
        $c = $i % 2 ? MKT_RED : MKT_YELLOW;
        $cells .= '<td width="5.55%" height="' . $height . '" bgcolor="' . $c . '" style="background:' . $c . ';height:' . $height . 'px;font-size:0;line-height:0">&nbsp;</td>';
    }
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr>' . $cells . '</tr></table>';
}

/** A pill button. $tone: 'red' (on white) or 'yellow' (on the dark band). */
function mkt_button(string $label, string $url, string $tone = 'red'): string
{
    $bg = $tone === 'yellow' ? MKT_YELLOW : MKT_RED;
    $fg = $tone === 'yellow' ? MKT_INK : '#ffffff';
    return '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:0 auto"><tr>'
        . '<td bgcolor="' . $bg . '" style="background:' . $bg . ';border-radius:999px;text-align:center">'
        . '<a href="' . mkt_esc($url) . '" style="display:inline-block;padding:15px 30px;font-family:' . MKT_BODY . ';font-size:17px;font-weight:800;line-height:20px;color:' . $fg . ';text-decoration:none;border-radius:999px">'
        . mkt_esc($label) . ' &rarr;</a></td></tr></table>';
}

/** A yellow highlighter mark on a phrase that is already escaped HTML. */
function mkt_mark(string $html, array $phrases): string
{
    foreach ($phrases as $p) {
        $p = mkt_esc((string) $p);
        if ($p === '' || !str_contains($html, $p)) {
            continue;
        }
        $html = preg_replace('/' . preg_quote($p, '/') . '/', '<span style="background:' . MKT_YELLOW . ';color:' . MKT_INK . ';font-weight:800;padding:0 3px;border-radius:3px">' . $p . '</span>', $html, 1);
    }
    return $html;
}

/**
 * Turns an admin-edited email text into body HTML. Paragraphs are split by blank lines. A paragraph whose first
 * line is short and has no end punctuation is a heading ("Payments", "Catalan kit"). $blocks maps a placeholder
 * on its own line ({button}, {kit}…) to ready-made HTML. $opt: 'numbered' => headed paragraphs become numbered
 * feature rows; 'mark' => phrases to highlight; 'head_max' => longest heading (default 60 characters).
 */
function mkt_paras(string $tpl, array $blocks, array $opt = []): string
{
    $html = '';
    $n = 0;
    $p = 'margin:0 0 14px;font-family:' . MKT_BODY . ';font-size:16px;line-height:25px;color:' . MKT_INK;
    foreach (preg_split("/\n\s*\n/", trim($tpl)) as $para) {
        $para = trim($para);
        if ($para === '') {
            continue;
        }
        if (isset($blocks[$para])) {
            $html .= $blocks[$para];
            continue;
        }
        $lines = explode("\n", $para);
        $head = null;
        if (count($lines) > 1 && mb_strlen($lines[0]) < ($opt['head_max'] ?? 60) && !preg_match('/[.!?:,]$/', $lines[0])) {
            $head = array_shift($lines);
        }
        $rest = mkt_esc(implode("\n", $lines));
        $after = '';
        foreach ($blocks as $ph => $rep) {
            $e = mkt_esc($ph);
            if (str_contains($rest, $e)) {
                $rest = str_replace($e, '', $rest);
                $after .= $rep; // placeholder written on the same line as words
            }
        }
        $rest = mkt_mark(nl2br(trim($rest), false), $opt['mark'] ?? []);
        if ($head !== null && !empty($opt['numbered'])) {
            $n++;
            $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 16px"><tr>'
                . '<td width="44" valign="top" style="padding:2px 14px 0 0"><table role="presentation" cellpadding="0" cellspacing="0"><tr>'
                . '<td width="34" height="34" bgcolor="' . MKT_YELLOW . '" style="background:' . MKT_YELLOW . ';border-radius:17px;text-align:center;font-family:' . MKT_DISPLAY . ';font-size:18px;font-weight:800;line-height:34px;color:' . MKT_INK . '">' . $n . '</td>'
                . '</tr></table></td><td valign="top">'
                . '<div style="font-family:' . MKT_DISPLAY . ';font-size:19px;font-weight:800;line-height:24px;color:' . MKT_INK . ';margin:0 0 2px">' . mkt_esc($head) . '</div>'
                . ($rest !== '' ? '<div style="font-family:' . MKT_BODY . ';font-size:15px;line-height:23px;color:' . MKT_MUTED . '">' . $rest . '</div>' : '')
                . '</td></tr></table>' . $after;
            continue;
        }
        if ($head !== null) {
            $html .= '<h2 style="margin:26px 0 6px;font-family:' . MKT_DISPLAY . ';font-size:22px;font-weight:800;line-height:26px;color:' . MKT_INK . '">' . mkt_esc($head) . '</h2>';
        }
        if ($rest !== '') {
            $html .= '<p style="' . $p . '">' . $rest . '</p>';
        }
        $html .= $after;
    }
    return $html;
}

/** The body's own button, with a little space around it. */
function mkt_body_button(string $label, string $url, string $note = ''): string
{
    return '<div style="margin:22px 0 ' . ($note !== '' ? '8' : '24') . 'px">' . mkt_button($label, $url, 'red') . '</div>'
        . ($note !== '' ? '<p style="margin:0 0 22px;text-align:center;font-family:' . MKT_BODY . ';font-size:13px;line-height:18px;color:' . MKT_MUTED . '">' . mkt_esc($note) . '</p>' : '');
}

/**
 * The whole email. $o: title, preheader, kicker, headline, sub (optional), body (HTML from mkt_paras),
 * close => ['headline', 'text' (optional), 'label', 'url'] (the dark closing band, optional),
 * footer_extra (HTML, optional, e.g. a stop link).
 */
function mkt_email(array $o): string
{
    $close = '';
    if (!empty($o['close']['url'])) {
        $c = $o['close'];
        $close = '<tr><td class="mk-pad" bgcolor="' . MKT_NIGHT . '" style="background:' . MKT_NIGHT . ';padding:30px 32px 34px;text-align:center">'
            . '<div style="font-family:' . MKT_DISPLAY . ';font-size:26px;font-weight:800;line-height:30px;color:' . MKT_YELLOW . ';margin:0 0 6px">' . mkt_esc($c['headline']) . '</div>'
            . (!empty($c['text']) ? '<div style="font-family:' . MKT_BODY . ';font-size:15px;line-height:22px;color:' . MKT_ON_NIGHT . ';margin:0 0 18px">' . mkt_esc($c['text']) . '</div>' : '<div style="height:14px;line-height:14px;font-size:0">&nbsp;</div>')
            . mkt_button($c['label'], $c['url'], 'yellow') . '</td></tr>';
    }
    $sub = !empty($o['sub']) ? '<div style="font-family:' . MKT_BODY . ';font-size:17px;line-height:25px;color:' . MKT_ON_NIGHT . ';margin:12px 0 0">' . mkt_esc($o['sub']) . '</div>' : '';
    $pre = mkt_esc((string) ($o['preheader'] ?? ''));
    return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">'
        . '<title>' . mkt_esc((string) ($o['title'] ?? 'Catalan Soccer')) . '</title>'
        . '<style>' . mkt_fonts() . '@media (max-width:480px){.mk-h1{font-size:30px!important;line-height:33px!important}.mk-pad{padding-left:22px!important;padding-right:22px!important}}</style>'
        . '</head><body style="margin:0;padding:0;background:' . MKT_CHALK . '">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:' . MKT_CHALK . '">' . $pre . str_repeat('&#8202;&zwnj;', 40) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . MKT_CHALK . '" style="background:' . MKT_CHALK . '"><tr><td align="center" style="padding:20px 10px 28px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:18px;overflow:hidden">'
        . '<tr><td>' . mkt_senyera() . '</td></tr>'
        . '<tr><td class="mk-pad" bgcolor="' . MKT_NIGHT . '" style="background:' . MKT_NIGHT . ';padding:28px 32px 34px;text-align:center">'
        . '<img src="' . MKT_BADGE . '" width="76" height="87" alt="Catalan Soccer" style="display:block;margin:0 auto 18px;width:76px;height:87px;border:0">'
        . '<div style="font-family:' . MKT_BODY . ';font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:' . MKT_YELLOW . ';margin:0 0 10px">' . mkt_esc((string) $o['kicker']) . '</div>'
        . '<h1 class="mk-h1" style="margin:0;font-family:' . MKT_DISPLAY . ';font-size:38px;font-weight:800;line-height:40px;color:#ffffff">' . mkt_esc((string) $o['headline']) . '</h1>'
        . $sub . '</td></tr>'
        . '<tr><td class="mk-pad" style="padding:30px 32px 10px">' . $o['body'] . '</td></tr>'
        . $close
        . '<tr><td class="mk-pad" bgcolor="' . MKT_CHALK . '" style="background:' . MKT_CHALK . ';padding:18px 32px 22px;text-align:center;font-family:' . MKT_BODY . ';font-size:12px;line-height:18px;color:' . MKT_MUTED . '">'
        . '<b style="color:' . MKT_INK . '">Catalan Soccer</b> &middot; Ofsted registered<br>Redcote Lane, Leeds LS4 2AW &middot; 07378 342588 &middot; <a href="mailto:inbox@catalansoccer.com" style="color:' . MKT_MUTED . '">inbox@catalansoccer.com</a>'
        . (!empty($o['footer_extra']) ? '<br>' . $o['footer_extra'] : '')
        . '</td></tr></table></td></tr></table></body></html>';
}
