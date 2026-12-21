<?php
declare(strict_types=1);

/*
 * Print PDF writer for Dream Team cards (14 Nov 2026). Every page is one card side at the printer's size:
 * 69 x 94 mm (a 63 x 88 mm card plus 3 mm bleed all round), the same as the Photoshop files Matt sends to the printer.
 * Pictures go in as JPEG exactly as they are (RGB from Ops, or CMYK from Photoshop with its colour profile), shared
 * between pages, so a batch of thousands of cards stays small. Writes to a temporary file, then sends it.
 */

final class DtPrintPdf
{
    public const W = 195.6;   // 69 mm in points
    public const H = 266.4;   // 94 mm in points
    public const BLEED = 8.504; // 3 mm
    public const PX = 0.24;   // points per pixel at 300 dpi (artwork is 815 x 1110 px)

    /** @var resource */
    private $fh;
    private string $path;
    private int $pos = 0;
    private array $offsets = [];
    private int $next = 3; // 1 = catalog, 2 = pages
    private array $pages = [];
    private array $images = [];
    private int $fontObj = 0;

    public function __construct(string $tmpDir)
    {
        if (!is_dir($tmpDir)) {
            @mkdir($tmpDir, 0750, true);
        }
        $this->path = (string) tempnam($tmpDir, 'dtp');
        $this->fh = fopen($this->path, 'wb');
        $this->raw("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");
        $this->fontObj = $this->obj('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');
        $this->obj('<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>');
    }

    private function raw(string $s): void
    {
        fwrite($this->fh, $s);
        $this->pos += strlen($s);
    }

    private function obj(string $body, ?int $id = null): int
    {
        $id = $id ?? $this->next++;
        $this->offsets[$id] = $this->pos;
        $this->raw($id . " 0 obj\n" . $body . "\nendobj\n");
        return $id;
    }

    private function stream(string $dict, string $data, ?int $id = null): int
    {
        $id = $id ?? $this->next++;
        $this->offsets[$id] = $this->pos;
        $this->raw($id . " 0 obj\n" . $dict . "\nstream\n");
        $this->raw($data);
        $this->raw("\nendstream\nendobj\n");
        return $id;
    }

    /**
     * Add a JPEG once and get its name for pages ("Im3"). $art = ['jpeg' => bytes, 'w', 'h', 'cs' => DeviceRGB|DeviceCMYK|DeviceGray,
     * optional 'icc' => ['data' => raw stream bytes, 'filter' => '/FlateDecode' or '', 'n' => 4]]. $key reuses an image already added.
     */
    public function image(string $key, array $art): string
    {
        if (isset($this->images[$key])) {
            return $this->images[$key]['name'];
        }
        $cs = '/' . $art['cs'];
        $icc = 0;
        if (!empty($art['icc']['data'])) {
            $f = (string) ($art['icc']['filter'] ?? '');
            $icc = $this->stream('<< /N ' . (int) ($art['icc']['n'] ?? 4) . ($f !== '' ? ' /Filter ' . $f : '') . ' /Length ' . strlen($art['icc']['data']) . ' >>', $art['icc']['data']);
            $cs = '[/ICCBased ' . $icc . ' 0 R]';
        }
        $id = $this->stream(
            '<< /Type /XObject /Subtype /Image /Width ' . (int) $art['w'] . ' /Height ' . (int) $art['h'] . ' /ColorSpace ' . $cs
            . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($art['jpeg']) . ' >>',
            $art['jpeg']
        );
        $name = 'Im' . $id;
        $this->images[$key] = ['name' => $name, 'id' => $id];
        return $name;
    }

    /** Add a page: drawing operators, plus the image names it uses. */
    public function page(string $content, array $imageNames = []): void
    {
        $xo = '';
        foreach ($this->images as $img) {
            if (in_array($img['name'], $imageNames, true)) {
                $xo .= '/' . $img['name'] . ' ' . $img['id'] . ' 0 R ';
            }
        }
        $data = function_exists('gzcompress') ? gzcompress($content, 6) : $content;
        $cid = $this->stream('<< ' . (function_exists('gzcompress') ? '/Filter /FlateDecode ' : '') . '/Length ' . strlen($data) . ' >>', $data);
        $b = self::BLEED;
        $box = sprintf('[%.3F %.3F %.3F %.3F]', $b, $b, self::W - $b, self::H - $b);
        $this->pages[] = $this->obj(sprintf(
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /BleedBox [0 0 %.2F %.2F] /TrimBox %s /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> /XObject << %s>> >> /Contents %d 0 R >>',
            self::W, self::H, self::W, self::H, $box, $this->fontObj, $this->fontObj + 1, $xo, $cid
        ));
    }

    /** Finish the file and return its path (the caller sends and deletes it). */
    public function finish(string $title): string
    {
        $kids = implode(' ', array_map(fn ($p) => $p . ' 0 R', $this->pages));
        $this->obj('<< /Type /Pages /Kids [' . $kids . '] /Count ' . count($this->pages) . ' >>', 2);
        $this->obj('<< /Type /Catalog /Pages 2 0 R >>', 1);
        $info = $this->obj('<< /Title (' . self::esc($title) . ') /Producer (Catalan Soccer Ops) /CreationDate (D:' . date('YmdHis') . ') >>');
        $xref = $this->pos;
        $max = max(array_keys($this->offsets));
        $out = "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $out .= isset($this->offsets[$i]) ? sprintf("%010d 00000 n \n", $this->offsets[$i]) : "0000000000 65535 f \n";
        }
        $out .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info " . $info . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        $this->raw($out);
        fclose($this->fh);
        return $this->path;
    }

    public function pageCount(): int
    {
        return count($this->pages);
    }

    public static function esc(string $s): string
    {
        $s = function_exists('iconv') ? (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s) : $s;
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }

    /** Draw a full-page picture. */
    public static function fullPage(string $imageName): string
    {
        return sprintf("q %.2F 0 0 %.2F 0 0 cm /%s Do Q\n", self::W, self::H, $imageName);
    }

    /** A rounded rectangle path; x, y are the top-left corner in points measured from the TOP of the page. */
    public static function roundRect(float $x, float $y, float $w, float $h, float $r): string
    {
        $y = self::H - $y - $h; // to PDF coordinates (bottom-left)
        $k = 0.5523 * $r;
        return sprintf(
            "%.3F %.3F m %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c %.3F %.3F l %.3F %.3F %.3F %.3F %.3F %.3F c h\n",
            $x + $r, $y,
            $x + $w - $r, $y,
            $x + $w - $r + $k, $y, $x + $w, $y + $r - $k, $x + $w, $y + $r,
            $x + $w, $y + $h - $r,
            $x + $w, $y + $h - $r + $k, $x + $w - $r + $k, $y + $h, $x + $w - $r, $y + $h,
            $x + $r, $y + $h,
            $x + $r - $k, $y + $h, $x, $y + $h - $r + $k, $x, $y + $h - $r,
            $x, $y + $r,
            $x, $y + $r - $k, $x + $r - $k, $y, $x + $r, $y
        );
    }

    /** A QR matrix as one filled path of squares; x, y (top-left, from the top) and size in points. */
    public static function qrPath(array $matrix, float $x, float $y, float $size): string
    {
        $n = count($matrix);
        $m = $size / $n;
        $out = '';
        foreach ($matrix as $r => $row) {
            $c = 0;
            while ($c < $n) {
                if (!$row[$c]) {
                    $c++;
                    continue;
                }
                $start = $c;
                while ($c < $n && $row[$c]) {
                    $c++;
                }
                $out .= sprintf("%.3F %.3F %.3F %.3F re\n", $x + $start * $m, self::H - $y - ($r + 1) * $m, ($c - $start) * $m, $m);
            }
        }
        return $out . "f\n";
    }

    /** Text at (x, y-baseline from the top) in points; font F1 Helvetica-Bold or F2 Courier-Bold; align L, C or R. */
    public static function text(string $s, float $x, float $y, float $size, string $font = 'F1', string $align = 'L'): string
    {
        $w = self::width($s, $size, $font);
        if ($align === 'C') {
            $x -= $w / 2;
        } elseif ($align === 'R') {
            $x -= $w;
        }
        return sprintf("BT /%s %.2F Tf %.3F %.3F Td (%s) Tj ET\n", $font, $size, $x, self::H - $y, self::esc($s));
    }

    /** Width of text in points (Courier-Bold is monospaced; Helvetica-Bold uses its standard widths). */
    public static function width(string $s, float $size, string $font = 'F1'): float
    {
        if ($font === 'F2') {
            return strlen($s) * 0.6 * $size;
        }
        static $hb = [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584];
        $w = 0;
        foreach (str_split($s) as $ch) {
            $o = ord($ch);
            $w += ($o >= 32 && $o <= 126) ? $hb[$o - 32] : 556;
        }
        return $w * $size / 1000;
    }
}
