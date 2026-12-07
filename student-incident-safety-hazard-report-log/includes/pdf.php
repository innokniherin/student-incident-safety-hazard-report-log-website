<?php
/**
 * Minimal, dependency-free PDF writer used by the "Print" / "Print List" buttons.
 * Standard Helvetica fonts only (no Composer / no extensions beyond mbstring or iconv), A4, automatic page breaks,
 * repeating table headers, wrapped cell text, zebra rows and "Page x of y" footers.
 */
declare(strict_types=1);

final class SimplePdf
{
    /** Helvetica advance widths for ASCII 32..126 (1/1000 em). */
    private const W_REG = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];
    /** Helvetica-Bold advance widths for ASCII 32..126. */
    private const W_BOLD = [278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611,
        975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556,
        333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611,
        611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584];

    public float $w;
    public float $h;
    public float $margin = 36.0;

    /** @var string[] content stream per page */
    private array $pages = [];
    private int $cur = -1;
    public float $y = 0.0;
    /** @var array<int,array{data:string,w:int,h:int}> */
    private array $images = [];
    /** @var array<int,array<int,int>> page index => image ids used */
    private array $pageImages = [];
    private string $footerLeft = '';

    public function __construct(bool $landscape = false, string $footerLeft = '')
    {
        $this->w = $landscape ? 841.89 : 595.28;
        $this->h = $landscape ? 595.28 : 841.89;
        $this->footerLeft = $footerLeft;
        $this->addPage();
    }

    public function contentWidth(): float
    {
        return $this->w - 2 * $this->margin;
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->pageImages[] = [];
        $this->cur = count($this->pages) - 1;
        $this->y = $this->margin;
    }

    /** Space left above the footer band, in points. */
    public function remaining(): float
    {
        return $this->h - $this->margin - 18 - $this->y;
    }

    public function ensure(float $need): void
    {
        if ($need > $this->remaining()) {
            $this->addPage();
        }
    }

    /* ------------------------------------------------------------ text */
    public static function enc(string $s): string
    {
        $s = str_replace(["\u{2192}", "\u{2190}", "\u{2026}", "\u{2022}"], ['->', '<-', '...', "\u{2022}"], $s);
        $s = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $s);
        $out = false;
        if (function_exists('mb_convert_encoding')) {
            $out = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        }
        if (($out === false || $out === null || $out === '') && function_exists('iconv')) {
            $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        }
        if ($out === false || $out === null) {
            $out = preg_replace('/[^\x20-\x7E\n]/', '?', $s) ?? '';
        }
        return $out;
    }

    public function textWidth(string $encoded, float $size, bool $bold = false): float
    {
        $tbl = $bold ? self::W_BOLD : self::W_REG;
        $sum = 0;
        $n = strlen($encoded);
        for ($i = 0; $i < $n; $i++) {
            $c = ord($encoded[$i]);
            if ($c >= 32 && $c <= 126) {
                $sum += $tbl[$c - 32];
            } elseif ($c === 0x97) {      // em dash
                $sum += 1000;
            } elseif ($c === 0x96) {      // en dash
                $sum += 556;
            } elseif ($c === 0xB7) {      // middle dot
                $sum += 278;
            } elseif ($c === 0x95) {      // bullet
                $sum += 350;
            } else {
                $sum += 556;
            }
        }
        return $sum * $size / 1000;
    }

    /** Word-wrap UTF-8 text to a pixel width; returns encoded lines. @return string[] */
    public function wrap(string $text, float $width, float $size, bool $bold = false): array
    {
        $lines = [];
        foreach (explode("\n", self::enc($text)) as $para) {
            $words = preg_split('/ +/', trim($para)) ?: [''];
            $line = '';
            foreach ($words as $word) {
                // Break words that are wider than the column.
                while ($this->textWidth($word, $size, $bold) > $width && strlen($word) > 1) {
                    $cut = strlen($word) - 1;
                    while ($cut > 1 && $this->textWidth(substr($word, 0, $cut), $size, $bold) > $width) {
                        $cut--;
                    }
                    if ($line !== '') {
                        $lines[] = $line;
                        $line = '';
                    }
                    $lines[] = substr($word, 0, $cut);
                    $word = substr($word, $cut);
                }
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($line !== '' && $this->textWidth($try, $size, $bold) > $width) {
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

    private static function esc(string $encoded): string
    {
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], $encoded);
    }

    private static function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255);
    }

    private function out(string $s): void
    {
        $this->pages[$this->cur] .= $s . "\n";
    }

    /** Draw one already-encoded line with its baseline at $yTop + size. */
    public function textLine(float $x, float $yTop, string $encoded, float $size, bool $bold = false, array $color = [20, 20, 20]): void
    {
        $py = $this->h - ($yTop + $size * 0.82);
        $this->out(sprintf('BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, self::rgb($color), $x, $py, self::esc($encoded)));
    }

    public function rect(float $x, float $yTop, float $w, float $h, ?array $fill, ?array $stroke = null, float $lw = 0.5): void
    {
        $py = $this->h - ($yTop + $h);
        $op = '';
        if ($fill) {
            $op .= self::rgb($fill) . ' rg ';
        }
        if ($stroke) {
            $op .= self::rgb($stroke) . ' RG ' . sprintf('%.2F w ', $lw);
        }
        $paint = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->out(sprintf('%s%.2F %.2F %.2F %.2F re %s', $op, $x, $py, $w, $h, $paint));
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [190, 190, 190], float $lw = 0.5): void
    {
        $this->out(sprintf('%s RG %.2F w %.2F %.2F m %.2F %.2F l S', self::rgb($color), $lw, $x1, $this->h - $y1, $x2, $this->h - $y2));
    }

    /** A wrapped paragraph in the page flow. */
    public function paragraph(string $text, float $size = 10, bool $bold = false, array $color = [30, 30, 30], float $gap = 4, ?float $width = null): void
    {
        $width = $width ?? $this->contentWidth();
        $lh = $size * 1.35;
        foreach ($this->wrap($text, $width, $size, $bold) as $ln) {
            $this->ensure($lh);
            $this->textLine($this->margin, $this->y, $ln, $size, $bold, $color);
            $this->y += $lh;
        }
        $this->y += $gap;
    }

    /* ----------------------------------------------------------- table */
    /**
     * @param array<int,array{0:string,1:float}> $cols  header label and relative width
     * @param array<int,array<int,mixed>> $rows         each cell is a string or ['text'=>..,'color'=>[r,g,b],'bold'=>bool]
     */
    public function table(array $cols, array $rows, float $size = 8.5): void
    {
        $total = array_sum(array_map(fn($c) => $c[1], $cols));
        $widths = [];
        foreach ($cols as $c) {
            $widths[] = $this->contentWidth() * $c[1] / $total;
        }
        $pad = 4.5;
        $lh = $size * 1.32;
        $head = fn() => $this->tableHeader($cols, $widths, $size, $pad);
        $head();

        if (!$rows) {
            $this->ensure(26);
            $this->textLine($this->margin + $pad, $this->y + 8, self::enc('No records to display.'), $size + 1, false, [110, 110, 110]);
            $this->y += 26;
            return;
        }
        foreach ($rows as $i => $row) {
            $cells = [];
            $maxLines = 1;
            foreach ($cols as $k => $_) {
                $cell = $row[$k] ?? '';
                $opts = is_array($cell) ? $cell : ['text' => (string)$cell];
                $lines = $this->wrap((string)($opts['text'] ?? ''), $widths[$k] - 2 * $pad, $size, !empty($opts['bold']));
                $cells[$k] = [$lines, $opts];
                $maxLines = max($maxLines, count($lines));
            }
            $rowH = $maxLines * $lh + 2 * 4.2;
            if ($rowH > $this->remaining()) {
                $this->addPage();
                $head();
            }
            if ($i % 2 === 1) {
                $this->rect($this->margin, $this->y, $this->contentWidth(), $rowH, [243, 246, 244]);
            }
            $x = $this->margin;
            foreach ($cols as $k => $_) {
                [$lines, $opts] = $cells[$k];
                $color = $opts['color'] ?? [35, 35, 35];
                $bold = !empty($opts['bold']);
                foreach ($lines as $li => $ln) {
                    $this->textLine($x + $pad, $this->y + 4.2 + $li * $lh, $ln, $size, $bold, $color);
                }
                $x += $widths[$k];
            }
            $this->line($this->margin, $this->y + $rowH, $this->margin + $this->contentWidth(), $this->y + $rowH, [222, 227, 224], 0.4);
            $this->y += $rowH;
        }
        $this->y += 6;
    }

    private function tableHeader(array $cols, array $widths, float $size, float $pad): void
    {
        $hh = $size * 1.32 + 10;
        $this->ensure($hh + 30);
        $this->rect($this->margin, $this->y, $this->contentWidth(), $hh, [31, 94, 58]);
        $x = $this->margin;
        foreach ($cols as $k => $c) {
            $this->textLine($x + $pad, $this->y + 5, self::enc(strtoupper($c[0])), $size - 0.8, true, [255, 255, 255]);
            $x += $widths[$k];
        }
        $this->y += $hh;
    }

    /** Two-column "label | value" grid for a single report. @param array<int,array{0:string,1:string}> $pairs */
    public function keyValues(array $pairs, float $labelW = 140, float $size = 9.5): void
    {
        $pad = 6;
        $lh = $size * 1.35;
        $valW = $this->contentWidth() - $labelW - 2 * $pad;
        foreach ($pairs as [$label, $value]) {
            $lines = $this->wrap($value === '' ? '-' : $value, $valW, $size);
            $rowH = max(1, count($lines)) * $lh + 10;
            $this->ensure($rowH);
            $this->rect($this->margin, $this->y, $labelW, $rowH, [236, 242, 238]);
            $this->textLine($this->margin + $pad, $this->y + 5, self::enc($label), $size, true, [31, 94, 58]);
            foreach ($lines as $i => $ln) {
                $this->textLine($this->margin + $labelW + $pad, $this->y + 5 + $i * $lh, $ln, $size);
            }
            $this->line($this->margin, $this->y + $rowH, $this->margin + $this->contentWidth(), $this->y + $rowH, [214, 220, 217], 0.5);
            $this->y += $rowH;
        }
        $this->y += 8;
    }

    /** Branded document header band. */
    public function header(string $kicker, string $title, string $metaRight): void
    {
        $this->rect(0, 0, $this->w, 70, [20, 70, 44]);
        $this->textLine($this->margin, 16, self::enc(strtoupper($kicker)), 7.5, true, [185, 245, 200]);
        $this->textLine($this->margin, 30, self::enc($title), 17, true, [255, 255, 255]);
        $rw = $this->textWidth(self::enc($metaRight), 8);
        $this->textLine($this->w - $this->margin - $rw, 34, self::enc($metaRight), 8, false, [220, 240, 226]);
        $this->y = 86;
    }

    /** Embed a JPEG file at the current position (scaled to fit). Returns false when it is not a usable JPEG. */
    public function jpeg(string $path, float $maxW, float $maxH): bool
    {
        $info = @getimagesize($path);
        if (!$info || $info[2] !== IMAGETYPE_JPEG || !empty($info['channels']) && !in_array((int)$info['channels'], [1, 3], true)) {
            return false;
        }
        $data = @file_get_contents($path);
        if ($data === false || strlen($data) > 6 * 1024 * 1024) {
            return false;
        }
        [$iw, $ih] = $info;
        $scale = min($maxW / $iw, $maxH / $ih, 1);
        $dw = $iw * $scale;
        $dh = $ih * $scale;
        $this->ensure($dh + 8);
        $id = count($this->images) + 1;
        $this->images[$id] = ['data' => $data, 'w' => $iw, 'h' => $ih, 'gray' => ((int)($info['channels'] ?? 3)) === 1];
        $this->pageImages[$this->cur][] = $id;
        $this->out(sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q', $dw, $dh, $this->margin, $this->h - ($this->y + $dh), $id));
        $this->y += $dh + 8;
        return true;
    }

    /* ---------------------------------------------------------- output */
    public function render(): string
    {
        $total = count($this->pages);
        // Footers need the final page count, so they are drawn last.
        for ($i = 0; $i < $total; $i++) {
            $this->cur = $i;
            $fy = $this->h - 26;
            $this->line($this->margin, $fy, $this->w - $this->margin, $fy, [200, 206, 203], 0.4);
            $this->textLine($this->margin, $fy + 5, self::enc($this->footerLeft), 7.5, false, [120, 120, 120]);
            $label = self::enc('Page ' . ($i + 1) . ' of ' . $total);
            $this->textLine($this->w - $this->margin - $this->textWidth($label, 7.5), $fy + 5, $label, 7.5, false, [120, 120, 120]);
        }

        $objs = [];                       // 1-based object bodies
        $add = function (string $body) use (&$objs): int {
            $objs[] = $body;
            return count($objs);
        };
        $catalog = $add('');              // 1: catalog (filled later)
        $pagesObj = $add('');             // 2: page tree (filled later)
        $f1 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>');
        $f2 = $add('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>');

        $imgObj = [];
        foreach ($this->images as $id => $im) {
            $cs = $im['gray'] ? '/DeviceGray' : '/DeviceRGB';
            $imgObj[$id] = $add(sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace %s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $im['w'], $im['h'], $cs, strlen($im['data']), $im['data']));
        }

        $kids = [];
        foreach ($this->pages as $i => $content) {
            $compressed = function_exists('gzcompress') ? gzcompress($content, 6) : false;
            if ($compressed !== false) {
                $stream = sprintf("<< /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream", strlen($compressed), $compressed);
            } else {
                $stream = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
            }
            $cObj = $add($stream);
            $xo = '';
            foreach (array_unique($this->pageImages[$i]) as $id) {
                $xo .= sprintf('/Im%d %d 0 R ', $id, $imgObj[$id]);
            }
            $res = sprintf('<< /Font << /F1 %d 0 R /F2 %d 0 R >>%s >>', $f1, $f2, $xo !== '' ? ' /XObject << ' . $xo . '>>' : '');
            $kids[] = $add(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>', $pagesObj, $this->w, $this->h, $res, $cObj));
        }
        $objs[$pagesObj - 1] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', array_map(fn($k) => $k . ' 0 R', $kids)), count($kids));
        $objs[$catalog - 1] = sprintf('<< /Type /Catalog /Pages %d 0 R >>', $pagesObj);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i + 1] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= sprintf("trailer\n<< /Size %d /Root %d 0 R >>\nstartxref\n%d\n%%%%EOF", count($objs) + 1, $catalog, $xref);
        return $pdf;
    }

    /** Send the PDF to the browser as a download and stop. */
    public function download(string $filename): never
    {
        $bin = $this->render();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: private, no-store');
        echo $bin;
        exit;
    }
}

/** Severity / status colours used in the PDF tables. */
function pdf_sev_color(string $s): array
{
    return ['High' => [185, 28, 28], 'Medium' => [180, 83, 9], 'Low' => [22, 101, 52]][$s] ?? [40, 40, 40];
}
