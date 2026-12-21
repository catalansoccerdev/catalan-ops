<?php
/*
 * Player report PDF (26 Nov 2026): the same A4 layout as the Player Report Builder v12's "Download PDF"
 * (red and gold cover header with the crest, score panel, score tiles, skill bars, topic boxes, gold final box,
 * a slim header on later pages and a footer with page numbers), drawn server-side so Ops can store reports and
 * the parent account can serve them. Uses the PDF's built-in Helvetica, so no font files. PHP 7.4 compatible.
 *
 * rp_pdf(rp_model(...)) returns the PDF bytes. RpPdf is a small writer with just what the layout needs.
 */

require_once __DIR__ . '/pdfdata.php';

class RpPdf
{
    const W = 210.0;
    const H = 297.0;
    const K = 2.834645669; // points per mm

    private $pages = [];
    private $page = -1;
    private $size = 10.0;
    private $bold = false;
    private $text = [0, 0, 0];
    private $fill = [0, 0, 0];
    private $draw = [0, 0, 0];
    private $lw = 0.2;

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->page = count($this->pages) - 1;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    /** 1-based, like jsPDF. */
    public function setPage(int $n): void
    {
        $this->page = $n - 1;
    }

    private function out(string $s): void
    {
        $this->pages[$this->page] .= $s . "\n";
    }

    public function font(float $size, bool $bold = false): void
    {
        $this->size = $size;
        $this->bold = $bold;
    }

    public function textColor(array $c): void
    {
        $this->text = $c;
    }

    public function fillColor(array $c): void
    {
        $this->fill = $c;
    }

    public function drawColor(array $c): void
    {
        $this->draw = $c;
    }

    public function lineWidth(float $mm): void
    {
        $this->lw = $mm;
    }

    private static function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255);
    }

    /** UTF-8 to the PDF's WinAnsi (Windows-1252) bytes; anything it can't show is dropped. */
    public static function ansi(string $s): string
    {
        $out = @iconv('UTF-8', 'Windows-1252//IGNORE', $s);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '', $s) : $out;
    }

    /** Width in mm of UTF-8 text in the current font, or in the size and weight given. */
    public function width(string $s, ?float $size = null, ?bool $bold = null): float
    {
        $size = $size === null ? $this->size : $size;
        $bold = $bold === null ? $this->bold : $bold;
        $tab = $bold ? RP_HELVB : RP_HELV;
        $w = 0;
        $b = self::ansi($s);
        $n = strlen($b);
        for ($i = 0; $i < $n; $i++) {
            $o = ord($b[$i]);
            $w += ($o >= 32 && $o <= 255) ? $tab[$o - 32] : 0;
        }
        return $w / 1000 * $size / self::K;
    }

    /** Text with its baseline at y (mm from the top), like jsPDF's text(). */
    public function text(string $s, float $x, float $y): void
    {
        $b = str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], self::ansi($s));
        $this->out(self::rgb($this->text) . ' rg BT /' . ($this->bold ? 'F2' : 'F1') . sprintf(' %.2F Tf %.3F %.3F Td (', $this->size, $x * self::K, (self::H - $y) * self::K) . $b . ') Tj ET');
    }

    public function rect(float $x, float $y, float $w, float $h): void
    {
        $this->out(self::rgb($this->fill) . sprintf(' rg %.3F %.3F %.3F %.3F re f', $x * self::K, (self::H - $y - $h) * self::K, $w * self::K, $h * self::K));
    }

    /** jsPDF's roundedRect(): F fills, FD fills and strokes. */
    public function roundedRect(float $x, float $y, float $w, float $h, float $r, string $style = 'F'): void
    {
        $r = min($r, $w / 2, $h / 2);
        $k = self::K;
        $m = 4 / 3 * (M_SQRT2 - 1);
        $X = function ($v) use ($k) { return sprintf('%.3F', $v * $k); };
        $Y = function ($v) use ($k) { return sprintf('%.3F', (self::H - $v) * $k); };
        $p = [];
        $p[] = $X($x + $r) . ' ' . $Y($y) . ' m';
        $p[] = $X($x + $w - $r) . ' ' . $Y($y) . ' l';
        $p[] = $X($x + $w - $r + $r * $m) . ' ' . $Y($y) . ' ' . $X($x + $w) . ' ' . $Y($y + $r - $r * $m) . ' ' . $X($x + $w) . ' ' . $Y($y + $r) . ' c';
        $p[] = $X($x + $w) . ' ' . $Y($y + $h - $r) . ' l';
        $p[] = $X($x + $w) . ' ' . $Y($y + $h - $r + $r * $m) . ' ' . $X($x + $w - $r + $r * $m) . ' ' . $Y($y + $h) . ' ' . $X($x + $w - $r) . ' ' . $Y($y + $h) . ' c';
        $p[] = $X($x + $r) . ' ' . $Y($y + $h) . ' l';
        $p[] = $X($x + $r - $r * $m) . ' ' . $Y($y + $h) . ' ' . $X($x) . ' ' . $Y($y + $h - $r + $r * $m) . ' ' . $X($x) . ' ' . $Y($y + $h - $r) . ' c';
        $p[] = $X($x) . ' ' . $Y($y + $r) . ' l';
        $p[] = $X($x) . ' ' . $Y($y + $r - $r * $m) . ' ' . $X($x + $r - $r * $m) . ' ' . $Y($y) . ' ' . $X($x + $r) . ' ' . $Y($y) . ' c';
        $op = $style === 'FD' ? 'b' : 'f';
        $pre = self::rgb($this->fill) . ' rg';
        if ($style === 'FD') {
            $pre .= ' ' . self::rgb($this->draw) . ' RG ' . sprintf('%.3F w', $this->lw * $k);
        }
        $this->out($pre . ' ' . implode(' ', $p) . ' h ' . $op);
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $k = self::K;
        $this->out(self::rgb($this->draw) . sprintf(' RG %.3F w %.3F %.3F m %.3F %.3F l S', $this->lw * $k, $x1 * $k, (self::H - $y1) * $k, $x2 * $k, (self::H - $y2) * $k));
    }

    /** The crest, h mm tall, top-left at (x, y). */
    public function crest(float $x, float $y, float $h): void
    {
        $w = $h * RP_CREST['w'] / RP_CREST['h'];
        $k = self::K;
        $this->out(sprintf('q %.3F 0 0 %.3F %.3F %.3F cm /Im1 Do Q', $w * $k, $h * $k, $x * $k, (self::H - $y - $h) * $k));
    }

    public static function crestWidth(float $h): float
    {
        return $h * RP_CREST['w'] / RP_CREST['h'];
    }

    /** jsPDF's splitTextToSize(): wraps on spaces (and inside very long words) to fit max mm. */
    public function split(string $text, float $max): array
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $text) as $para) {
            $words = explode(' ', $para);
            $line = '';
            foreach ($words as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try) <= $max || $line === '' && $this->width($word) <= $max) {
                    $line = $try;
                    continue;
                }
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                while ($this->width($word) > $max && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word);
                    while ($cut > 1 && $this->width(mb_substr($word, 0, $cut)) > $max) {
                        $cut--;
                    }
                    $lines[] = mb_substr($word, 0, $cut);
                    $word = mb_substr($word, $cut);
                }
                $line = $word;
            }
            $lines[] = $line;
        }
        return $lines;
    }

    public function output(string $title = ''): string
    {
        $objs = [];
        $add = function ($s) use (&$objs) {
            $objs[] = $s;
            return count($objs);
        };
        $catalog = $add(''); // filled in below
        $pagesId = $add('');
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $alpha = base64_decode(RP_CREST['alpha']);
        $rgb = base64_decode(RP_CREST['rgb']);
        $sm = $add('<< /Type /XObject /Subtype /Image /Width ' . RP_CREST['w'] . ' /Height ' . RP_CREST['h'] . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen($alpha) . " >>\nstream\n" . $alpha . "\nendstream");
        $im = $add('<< /Type /XObject /Subtype /Image /Width ' . RP_CREST['w'] . ' /Height ' . RP_CREST['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /SMask ' . $sm . ' 0 R /Filter /FlateDecode /Length ' . strlen($rgb) . " >>\nstream\n" . $rgb . "\nendstream");
        $res = $add('<< /Font << /F1 ' . $f1 . ' 0 R /F2 ' . $f2 . ' 0 R >> /XObject << /Im1 ' . $im . ' 0 R >> /ProcSet [/PDF /Text /ImageB /ImageC] >>');
        $kids = [];
        foreach ($this->pages as $content) {
            $z = gzcompress($content, 6);
            $c = $add('<< /Filter /FlateDecode /Length ' . strlen($z) . " >>\nstream\n" . $z . "\nendstream");
            $kids[] = $add('<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 595.28 841.89] /Resources ' . $res . ' 0 R /Contents ' . $c . ' 0 R >>');
        }
        $objs[$pagesId - 1] = '<< /Type /Pages /Kids [' . implode(' ', array_map(function ($i) { return $i . ' 0 R'; }, $kids)) . '] /Count ' . count($kids) . ' >>';
        $objs[$catalog - 1] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';
        $info = $add('<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::ansi($title)) . ') /Producer (Catalan Soccer Ops) /CreationDate (D:' . date('YmdHis') . ') >>');
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        return $pdf . 'trailer << /Size ' . (count($objs) + 1) . ' /Root ' . $catalog . ' 0 R /Info ' . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}

/** The crest as a PNG (for report previews), made from the same pixels the PDF uses. */
function rp_crest_png(): string
{
    $w = RP_CREST['w'];
    $h = RP_CREST['h'];
    $rgb = gzuncompress(base64_decode(RP_CREST['rgb']));
    $a = gzuncompress(base64_decode(RP_CREST['alpha']));
    $raw = '';
    for ($y = 0; $y < $h; $y++) {
        $raw .= "\0";
        for ($x = 0; $x < $w; $x++) {
            $i = $y * $w + $x;
            $raw .= substr($rgb, $i * 3, 3) . $a[$i];
        }
    }
    $chunk = function (string $type, string $data): string {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    };
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', $w, $h, 8, 6, 0, 0, 0)) . $chunk('IDAT', gzcompress($raw, 9)) . $chunk('IEND', '');
}

/** The builder's pdfSafe(): straight quotes, plain dots and dashes, nothing the PDF font can't show. */
function rp_pdf_safe(string $s): string
{
    // Letters the PDF font can't show become their plain version (Ćosić → Cosic) instead of disappearing (Ops, 26 Nov 2026)
    $s = (string) preg_replace_callback('/[^\x{0}-\x{FF}—‘’‛′“”″…–]/u', function ($m) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $m[0]);
        return ($t === false || $t === '?') ? '' : (string) preg_replace('/[^\x20-\x7E]/', '', $t);
    }, $s);
    $s = preg_replace('/[‘’‛′]/u', "'", $s);
    $s = preg_replace('/[“”″]/u', '"', $s);
    $s = str_replace(['…', '–'], ['...', '-'], $s);
    $s = preg_replace('/[^\n\x{20}-\x{7E}\x{A0}-\x{FF}—]/u', '', $s);
    return trim(preg_replace('/ {2,}/', ' ', $s));
}

function rp_hex(string $h): array
{
    return [hexdec(substr($h, 1, 2)), hexdec(substr($h, 3, 2)), hexdec(substr($h, 5, 2))];
}

/** One report as a PDF (rp_model(), or a stored report with AI-written text). */
function rp_pdf(array $m): string
{
    $d = new RpPdf();
    rp_pdf_draw($d, $m);
    return $d->output(rp_pdf_safe($m['fullName']) . ' - player development report');
}

/** Several reports in one PDF (a class at once), each starting on a new page with its own page numbers. */
function rp_pdf_many(array $models, string $title): string
{
    $d = new RpPdf();
    foreach ($models as $m) {
        rp_pdf_draw($d, $m);
    }
    return $d->output($title);
}

/** The builder's buildPDF(): draws one report into the document, starting on a new page. */
function rp_pdf_draw(RpPdf $d, array $m): void
{
    $d->addPage();
    $startPage = $d->pageCount();
    $W = RpPdf::W;
    $H = RpPdf::H;
    $ml = 16;
    $mr = 16;
    $cw = $W - $ml - $mr;
    $LIMIT = $H - 15;
    $RED = [127, 29, 29];
    $RED2 = [110, 20, 20];
    $YEL = [251, 191, 36];
    $YBG = [254, 252, 232];
    $INK = [40, 16, 16];
    $MUTE = [160, 96, 96];
    $RULE = [240, 214, 214];
    $WHITE = [255, 255, 255];
    $full = rp_pdf_safe($m['fullName']);
    $first = rp_pdf_safe($m['info']['first'] !== '' ? $m['info']['first'] : 'Player');
    $y = 0.0;

    $rect = function ($x, $yy, $w, $h, $c) use ($d) {
        $d->fillColor($c);
        $d->rect($x, $yy, $w, $h);
    };
    $rr = function ($x, $yy, $w, $h, $r, $c, $stroke = null) use ($d) {
        $d->fillColor($c);
        if ($stroke) {
            $d->drawColor($stroke);
            $d->lineWidth(0.3);
        }
        $d->roundedRect($x, $yy, $w, $h, $r, $stroke ? 'FD' : 'F');
    };
    $tw = function ($s, $sz, $b) use ($d) {
        return $d->width($s, $sz, $b);
    };
    $pageHeader = function () use ($d, $rect, $tw, $W, $ml, $RED, $YEL, $full) {
        $rect(0, 0, $W, 10, $RED);
        $rect(0, 0, $W, 1.6, $YEL);
        $d->crest($ml, 2.1, 6.8);
        $x = $ml + RpPdf::crestWidth(6.8) + 2.5;
        $d->font(7, true);
        $d->textColor($YEL);
        $d->text('CATALAN SOCCER', $x, 6.6);
        $w = $tw('CATALAN SOCCER', 7, true);
        $d->font(7, false);
        $d->textColor([255, 200, 200]);
        $d->text('  —  ' . $full, $x + $w, 6.6);
    };
    $need = function ($h) use (&$y, $LIMIT, $d, $pageHeader) {
        if ($y + $h > $LIMIT) {
            $d->addPage();
            $pageHeader();
            $y = 19;
        }
    };
    $label = function ($t) use (&$y, $need, $d, $tw, $ml, $mr, $W, $MUTE, $RULE) {
        $need(18);
        $s = mb_strtoupper(rp_pdf_safe($t));
        $d->font(7, true);
        $d->textColor($MUTE);
        $d->text($s, $ml, $y);
        $d->drawColor($RULE);
        $d->lineWidth(0.25);
        $d->line($ml + $tw($s, 7, true) + 2.5, $y - 0.9, $W - $mr, $y - 0.9);
        $y += 5.4;
    };
    $para = function ($t) use (&$y, $need, $d, $ml, $cw, $INK) {
        $d->font(9.5, false);
        $d->textColor($INK);
        foreach ($d->split(rp_pdf_safe($t), $cw - 1) as $l) {
            $need(6);
            $d->font(9.5, false);
            $d->textColor($INK);
            $d->text($l, $ml, $y);
            $y += 5.3;
        }
        $y += 2.8;
    };
    $rule = function () use (&$y, $need, $d, $ml, $mr, $W, $RULE) {
        $need(8);
        $d->drawColor($RULE);
        $d->lineWidth(0.3);
        $d->line($ml, $y, $W - $mr, $y);
        $y += 7.5;
    };
    $box = function ($t) use (&$y, $need, $d, $rr, $ml, $cw, $YBG) {
        $pad = 5;
        $lh = 5.3;
        $d->font(9.5, false);
        $lines = $d->split(rp_pdf_safe($t), $cw - $pad * 2);
        $h = count($lines) * $lh + $pad * 2 - 1.2;
        $need($h + 2);
        $rr($ml, $y, $cw, $h, 2, $YBG, [250, 222, 140]);
        $d->textColor([100, 50, 0]);
        $d->font(9.5, false);
        foreach ($lines as $i => $l) {
            $d->text($l, $ml + $pad, $y + $pad + 2.6 + $i * $lh);
        }
        $y += $h + 4;
    };
    $bars = function ($list) use (&$y, $need, $d, $rr, $tw, $ml, $mr, $W) {
        foreach ($list as $sk) {
            $need(9);
            $mid = $y;
            $d->font(8.5, false);
            $d->textColor([120, 70, 70]);
            $d->text(rp_pdf_safe($sk['l']), $ml, $mid + 1.1);
            $sv = $sk['v'] . '/10';
            $bw = $tw($sv, 7.5, true) + 5;
            $bh = 5.4;
            $bxx = $W - $mr - $bw;
            $rr($bxx, $mid - $bh / 2, $bw, $bh, 1.2, rp_hex($sk['b']['bg']), rp_hex($sk['b']['bd']));
            $d->font(7.5, true);
            $d->textColor(rp_hex($sk['b']['c']));
            $d->text($sv, $bxx + 2.5, $mid + 1.15);
            $x0 = $ml + 37;
            $bw2 = $bxx - 4 - $x0;
            $rr($x0, $mid - 1.6, $bw2, 3.2, 1.6, [244, 226, 226]);
            $rr($x0, $mid - 1.6, max(3.2, $bw2 * $sk['v'] / 10), 3.2, 1.6, rp_hex($sk['b']['bar']));
            $y += 7.6;
        }
        $y += 3.5;
    };

    /* Cover header */
    $hH = 64;
    $PX = $W - 54;
    $pcx = $PX + 27;
    $rect(0, 0, $W, $hH, $RED);
    $rect($PX, 0, 54, $hH, $RED2);
    $rect(0, 0, $W, 3, $YEL);
    $d->drawColor([70, 12, 12]);
    $d->lineWidth(0.5);
    $d->line($PX, 3, $PX, $hH);
    $d->crest($ml, 6.5, 17);
    $tx = $ml + RpPdf::crestWidth(17) + 4;
    $d->font(9, true);
    $d->textColor($YEL);
    $d->text('CATALAN SOCCER', $tx, 12.6);
    $d->font(7, false);
    $d->textColor([255, 180, 180]);
    $d->text('PLAYER DEVELOPMENT REPORT', $tx, 17.6);
    $d->drawColor($YEL);
    $d->lineWidth(0.4);
    $d->line($tx, 20.4, $PX - 6, 20.4);
    $maxW = $PX - 6 - $ml;
    $fs = 24;
    while ($fs > 13 && $tw($full, $fs, true) > $maxW) {
        $fs -= 0.5;
    }
    $d->font($fs, true);
    $d->textColor($WHITE);
    $d->text($full, $ml, 35);
    $bx = $ml;
    $by = 41.5;
    foreach ($m['badges'] as $b0) {
        $b = rp_pdf_safe($b0);
        while (mb_strlen($b) > 4 && $tw($b, 8, false) + 7 > $maxW) {
            $b = mb_substr($b, 0, -2);
        }
        $w = $tw($b, 8, false) + 7;
        if ($bx + $w > $PX - 6 && $bx > $ml) {
            $bx = $ml;
            $by += 8;
        }
        $rr($bx, $by, $w, 6.5, 1.5, $RED2);
        $d->font(8, false);
        $d->textColor([255, 214, 214]);
        $d->text($b, $bx + 3.5, $by + 4.55);
        $bx += $w + 2.5;
    }
    $d->font(7.5, false);
    $d->textColor([205, 145, 145]);
    $d->text($m['dateStr'], $ml, min($hH - 3, max($hH - 4.5, $by + 12)));
    if (!$m['narrative']) {
        $d->crest($pcx - RpPdf::crestWidth(12) / 2, 11, 12);
        $s = (string) $m['overall'];
        $d->font(26, true);
        $d->textColor($WHITE);
        $d->text($s, $pcx - $tw($s, 26, true) / 2, 37);
        $d->font(8, false);
        $d->textColor([255, 200, 200]);
        $d->text('/100', $pcx - $tw('/100', 8, false) / 2, 43);
        $ob = $m['overallBand'];
        $bw = $tw($ob['l'], 7.5, true) + 7;
        $rr($pcx - $bw / 2, 46.5, $bw, 6.2, 1.6, rp_hex($ob['bg']));
        $d->font(7.5, true);
        $d->textColor(rp_hex($ob['c']));
        $d->text($ob['l'], $pcx - $bw / 2 + 3.5, 50.85);
    } else {
        $h = 38;
        $d->crest($pcx - RpPdf::crestWidth($h) / 2, ($hH - $h) / 2 + 1.5, $h);
    }
    $y = $hH + 9;
    $label('Introduction');
    $para($m['intro']);
    if (!$m['narrative'] && count($m['topics']) > 1) {
        $label('Score summary');
        $n = count($m['topics']);
        $g = 3;
        $tw_ = ($cw - $g * ($n - 1)) / $n;
        $th = 20;
        $need($th + 4);
        foreach ($m['topics'] as $i => $tp) {
            $x = $ml + $i * ($tw_ + $g);
            $b = $tp['b'];
            $rr($x, $y, $tw_, $th, 2, rp_hex($b['bg']), rp_hex($b['bd']));
            $d->font(8.5, true);
            $d->textColor($RED);
            $d->text($tp['t'], $x + 3.5, $y + 6.2);
            $s = (string) $tp['tot'];
            $d->font(15, true);
            $d->textColor(rp_hex($b['c']));
            $d->text($s, $x + 3.5, $y + 13.6);
            $sw = $tw($s, 15, true);
            $d->font(7, false);
            $d->textColor($MUTE);
            $d->text('/100', $x + 3.5 + $sw + 0.8, $y + 13.6);
            $bl = mb_strtoupper($b['l']);
            $d->font(6.3, true);
            $d->textColor(rp_hex($b['c']));
            $d->text($bl, $x + $tw_ - 3.5 - $tw($bl, 6.3, true), $y + 13.4);
            $rr($x + 3.5, $y + 15.9, $tw_ - 7, 1.7, 0.85, $WHITE);
            $rr($x + 3.5, $y + 15.9, max(1.7, ($tw_ - 7) * $tp['tot'] / 100), 1.7, 0.85, rp_hex($b['bar']));
        }
        $y += $th + 8;
    }
    $label('Effort & attitude');
    if (!$m['narrative']) {
        $bars($m['effort']['items']);
    }
    $para($m['effort']['text']);
    $rule();
    foreach ($m['topics'] as $tp) {
        $need(34);
        $rr($ml, $y, $cw, 11, 2, $YBG, [226, 172, 64]);
        $d->font(11, true);
        $d->textColor($RED);
        $d->text($tp['t'], $ml + 4, $y + 7.3);
        if (!$m['narrative']) {
            $b = $tp['b'];
            $bw = $tw($b['l'], 7.5, true) + 6;
            $bx2 = $W - $mr - 3.5 - $bw;
            $rr($bx2, $y + 2.6, $bw, 5.8, 1.4, rp_hex($b['bg']), rp_hex($b['bd']));
            $d->font(7.5, true);
            $d->textColor(rp_hex($b['c']));
            $d->text($b['l'], $bx2 + 3, $y + 6.7);
            $sl = $tp['tot'] . '/100';
            $d->font(10, true);
            $d->textColor(rp_hex($b['c']));
            $d->text($sl, $bx2 - 3 - $tw($sl, 10, true), $y + 7.3);
        }
        $y += 16;
        if (!$m['narrative']) {
            $bars($tp['skills']);
        }
        foreach ($tp['sections'] as $s) {
            $label($s['label']);
            $para($s['text']);
        }
        $rule();
    }
    $d->font(9.5, false);
    $h = count($d->split(rp_pdf_safe($m['final']['text']), $cw - 10)) * 5.3 + 8.8;
    $need($h + 8);
    $label($m['final']['label']);
    $box($m['final']['text']);

    /* Footer on every page of this report */
    $endPage = $d->pageCount();
    $count = $endPage - $startPage + 1;
    for ($i = 1; $i <= $count; $i++) {
        $d->setPage($startPage + $i - 1);
        $rect(0, $H - 9, $W, 9, $RED);
        $rect(0, $H - 9, $W, 1.4, $YEL);
        $d->crest($ml, $H - 7.6, 6.2);
        $fx = $ml + RpPdf::crestWidth(6.2) + 2.5;
        $d->font(7, true);
        $d->textColor($YEL);
        $d->text('CATALAN SOCCER', $fx, $H - 3.7);
        $w = $tw('CATALAN SOCCER', 7, true);
        $d->font(7, false);
        $d->textColor([255, 185, 185]);
        $d->text("  —  " . $first . "'s player development report", $fx + $w, $H - 3.7);
        $pg = 'catalansoccer.com   ·   Page ' . $i . ' of ' . $count;
        $d->font(7, false);
        $d->textColor([255, 214, 190]);
        $d->text($pg, $W - $mr - $tw($pg, 7, false), $H - 3.7);
    }
    $d->setPage($endPage);
}

/** File name like the builder's: Harry_Smith_Player_Report_2026-11-26.pdf */
function rp_pdf_name(array $m, string $date): string
{
    $base = trim((string) preg_replace('/[^a-z0-9]+/i', '_', $m['info']['first'] !== '' ? $m['fullName'] : 'Player'), '_');
    return ($base !== '' ? $base : 'Player') . '_Player_Report_' . $date . '.pdf';
}
