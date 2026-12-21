<?php
declare(strict_types=1);

/**
 * Minimal PDF writer: A4 pages, Helvetica / Helvetica-Bold, text, lines and filled boxes.
 * No external libraries. Text is converted to Windows-1252 so £, é, ’ etc. print correctly.
 * Coordinates are in points from the TOP-left of the page (converted internally).
 */
final class Pdf
{
    public const W = 595.28;
    public const H = 841.89;
    private const FONTS = ['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold'];
    private const WIDTHS = ['F1' => [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,556,222,556,333,1000,556,556,333,1000,667,333,1000,556,611,556,556,222,222,333,333,350,556,1000,333,1000,500,333,944,556,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500], 'F2' => [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,556,278,556,500,1000,556,556,333,1000,667,333,1000,556,611,556,556,278,278,500,500,350,556,1000,333,1000,556,333,944,556,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556]];

    private array $pages = [];
    private string $cur = '';

    public function addPage(): void
    {
        if ($this->cur !== '') {
            $this->pages[] = $this->cur;
        }
        $this->cur = ' ';
    }

    public static function enc(string $s): string
    {
        $s = strtr($s, ["\u{2013}" => '-', "\u{2014}" => '-']);
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    /** Width in points of a UTF-8 string. */
    public static function width(string $s, float $size, bool $bold = false): float
    {
        $w = self::WIDTHS[$bold ? 'F2' : 'F1'];
        $t = 0;
        foreach (str_split(self::enc($s)) as $ch) {
            $o = ord($ch);
            $t += $o >= 32 ? $w[$o - 32] : 0;
        }
        return $t * $size / 1000;
    }

    private static function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255);
    }

    /** Draw text. $align: L, R (x is the right edge) or C (x is the centre). */
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $color = [17, 24, 39], string $align = 'L'): void
    {
        if ($align === 'R') {
            $x -= self::width($s, $size, $bold);
        } elseif ($align === 'C') {
            $x -= self::width($s, $size, $bold) / 2;
        }
        $e = strtr(self::enc($s), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->cur .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            self::rgb($color), $bold ? 'F2' : 'F1', $size, $x, self::H - $y, $e);
    }

    /** Wrap text to a width; returns the lines. */
    public static function wrap(string $s, float $maxWidth, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($line !== '' && self::width($try, $size, $bold) > $maxWidth) {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /** Draw wrapped text; returns the y below the last line. */
    public function para(float $x, float $y, string $s, float $maxWidth, float $size = 10, bool $bold = false, array $color = [17, 24, 39], float $leading = 1.35): float
    {
        foreach (self::wrap($s, $maxWidth, $size, $bold) as $line) {
            $this->text($x, $y, $line, $size, $bold, $color);
            $y += $size * $leading;
        }
        return $y;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [209, 213, 219], float $w = 0.75): void
    {
        $this->cur .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", self::rgb($color), $w, $x1, self::H - $y1, $x2, self::H - $y2);
    }

    /** Filled rectangle; $y is the top edge. Optional border colour. */
    public function rect(float $x, float $y, float $w, float $h, array $fill, ?array $stroke = null): void
    {
        $this->cur .= sprintf("%s rg ", self::rgb($fill));
        if ($stroke) {
            $this->cur .= sprintf("%s RG 1 w %.2F %.2F %.2F %.2F re B\n", self::rgb($stroke), $x, self::H - $y - $h, $w, $h);
        } else {
            $this->cur .= sprintf("%.2F %.2F %.2F %.2F re f\n", $x, self::H - $y - $h, $w, $h);
        }
    }

    public function output(string $title = ''): string
    {
        if ($this->cur !== '') {
            $this->pages[] = $this->cur;
            $this->cur = '';
        }
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $fontIds = [];
        $n = 3;
        foreach (self::FONTS as $key => $base) {
            $fontIds[$key] = $n;
            $objs[$n++] = "<< /Type /Font /Subtype /Type1 /BaseFont /$base /Encoding /WinAnsiEncoding >>";
        }
        $fontRes = implode(' ', array_map(fn($k, $id) => "/$k $id 0 R", array_keys($fontIds), $fontIds));
        $kids = [];
        foreach ($this->pages as $content) {
            $stream = gzcompress($content);
            $cid = $n++;
            $objs[$cid] = "<< /Length " . strlen($stream) . " /Filter /FlateDecode >>\nstream\n$stream\nendstream";
            $pid = $n++;
            $objs[$pid] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s >> >> /Contents %d 0 R >>', self::W, self::H, $fontRes, $cid);
            $kids[] = "$pid 0 R";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $info = $n++;
        $objs[$info] = '<< /Title (' . strtr(self::enc($title), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ') /Producer (Catalan Soccer Ops) /CreationDate (D:' . date('YmdHis') . ') >>';
        ksort($objs);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . ($n) . "\n0000000000 65535 f \n";
        for ($i = 1; $i < $n; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size $n /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
