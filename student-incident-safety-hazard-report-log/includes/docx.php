<?php
/**
 * Minimal, dependency-free Word (.docx) writer used by the "Generate" buttons.
 * It mirrors the small part of the SimplePdf API that the export code uses (header, paragraph, keyValues, table, jpeg,
 * download), so the same data feeds both formats. The file is a standard Office Open XML package, written as an
 * uncompressed ZIP by hand: no Composer, no ZipArchive extension needed. Opens in Microsoft Word, LibreOffice and Google Docs.
 */
declare(strict_types=1);

final class SimpleDocx
{
    private const BLUE = '2B579A';          // Microsoft Word blue
    private const BLUE_SOFT = 'EAF0FA';
    private const LINE = 'C9D3E6';

    public float $margin = 54.0;            // points (0.75 in); kept public for API parity with SimplePdf
    public float $y = 0.0;                  // unused, API parity

    private bool $landscape;
    private string $footerLeft;
    private string $body = '';
    /** @var array<string,string> media file name => binary */
    private array $media = [];
    private int $imgId = 0;

    public function __construct(bool $landscape = false, string $footerLeft = '')
    {
        $this->landscape = $landscape;
        $this->footerLeft = $footerLeft;
    }

    /* ------------------------------------------------------------------ helpers */

    private function pageW(): int { return $this->landscape ? 16838 : 11906; }   // twips
    private function pageH(): int { return $this->landscape ? 11906 : 16838; }
    private function marginTw(): int { return 1080; }                              // 0.75 in
    public function contentWidth(): float { return ($this->pageW() - 2 * $this->marginTw()) / 20; }   // points

    private static function x(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '';
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function hex(array $c): string
    {
        return strtoupper(sprintf('%02x%02x%02x', $c[0] ?? 0, $c[1] ?? 0, $c[2] ?? 0));
    }

    /** The PDF code uses a dark green accent; in Word it becomes Word blue so the document matches the buttons. */
    private static function color(?array $c): string
    {
        if (!$c) return '1F1F1F';
        if ($c === [31, 94, 58]) return self::BLUE;
        return self::hex($c);
    }

    /** Runs for text that may contain line breaks. */
    private function runs(string $text, float $sizePt, bool $bold, string $color): string
    {
        $rpr = '<w:rPr>' . ($bold ? '<w:b/>' : '') . '<w:color w:val="' . $color . '"/><w:sz w:val="' . (int)round($sizePt * 2) . '"/><w:szCs w:val="' . (int)round($sizePt * 2) . '"/></w:rPr>';
        $out = '';
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $text)) as $i => $line) {
            $out .= '<w:r>' . $rpr . ($i > 0 ? '<w:br/>' : '') . '<w:t xml:space="preserve">' . self::x($line) . '</w:t></w:r>';
        }
        return $out;
    }

    /* ------------------------------------------------------------------ content API (same names as SimplePdf) */

    public function ensure(float $need): void { /* Word paginates by itself */ }

    public function header(string $kicker, string $title, string $metaRight): void
    {
        $this->body .= '<w:p><w:pPr><w:spacing w:before="0" w:after="40"/></w:pPr>' . $this->runs(strtoupper($kicker), 8.5, true, self::BLUE) . '</w:p>';
        $this->body .= '<w:p><w:pPr><w:pStyle w:val="Title"/></w:pPr><w:r><w:t xml:space="preserve">' . self::x($title) . '</w:t></w:r></w:p>';
        $this->body .= '<w:p><w:pPr><w:pBdr><w:bottom w:val="single" w:sz="8" w:space="6" w:color="' . self::BLUE . '"/></w:pBdr><w:spacing w:before="0" w:after="200"/></w:pPr>'
            . $this->runs($metaRight, 9, false, '666666') . '</w:p>';
    }

    public function paragraph(string $text, float $size = 10, bool $bold = false, array $color = [30, 30, 30], float $gap = 4, ?float $width = null): void
    {
        $style = '';
        if ($bold && $size >= 13) $style = '<w:pStyle w:val="Heading1"/>';
        elseif ($bold && $size >= 11) $style = '<w:pStyle w:val="Heading2"/>';
        $this->body .= '<w:p><w:pPr>' . $style . '<w:spacing w:after="' . (int)round($gap * 20) . '"/></w:pPr>'
            . $this->runs($text, $size, $bold, self::color($color)) . '</w:p>';
    }

    /** Two-column "label / value" block. */
    public function keyValues(array $pairs, float $labelW = 140, float $size = 9.5): void
    {
        $total = (int)($this->contentWidth() * 20);
        $lw = (int)($total * 0.27);
        $rows = '';
        foreach ($pairs as [$label, $value]) {
            $rows .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>'
                . $this->cell($lw, $this->runs((string)$label, $size, true, '33415C'), self::BLUE_SOFT)
                . $this->cell($total - $lw, $this->runs((string)$value === '' ? '-' : (string)$value, $size, false, '1F1F1F'), null)
                . '</w:tr>';
        }
        $this->body .= $this->tbl([$lw, $total - $lw], $rows) . $this->spacer(160);
    }

    /**
     * @param array<int,array{0:string,1:float}> $cols  heading + relative width
     * @param array<int,array<int,string|array>> $rows  cell = string, or ['text'=>, 'bold'=>, 'color'=>[r,g,b]]
     */
    public function table(array $cols, array $rows, float $size = 8.5): void
    {
        $total = (int)($this->contentWidth() * 20);
        $sum = array_sum(array_column($cols, 1)) ?: 1;
        $widths = [];
        foreach ($cols as $c) $widths[] = (int)floor($total * $c[1] / $sum);

        $x = '<w:tr><w:trPr><w:cantSplit/><w:tblHeader/></w:trPr>';
        foreach ($cols as $i => $c) {
            $x .= $this->cell($widths[$i], $this->runs((string)$c[0], $size, true, 'FFFFFF'), self::BLUE);
        }
        $x .= '</w:tr>';

        if (!$rows) {
            $x .= '<w:tr>' . $this->cell($total, $this->runs('No records.', $size, false, '666666'), null, count($cols)) . '</w:tr>';
        }
        foreach ($rows as $n => $row) {
            $x .= '<w:tr><w:trPr><w:cantSplit/></w:trPr>';
            foreach ($cols as $i => $c) {
                $cell = $row[$i] ?? '';
                $text = is_array($cell) ? (string)($cell['text'] ?? '') : (string)$cell;
                $bold = is_array($cell) && !empty($cell['bold']);
                $color = is_array($cell) && !empty($cell['color']) ? self::hex($cell['color']) : '1F1F1F';
                $x .= $this->cell($widths[$i], $this->runs($text, $size, $bold, $color), $n % 2 ? 'F5F8FD' : null);
            }
            $x .= '</w:tr>';
        }
        $this->body .= $this->tbl($widths, $x) . $this->spacer(120);
    }

    /** Embeds a JPEG / PNG / GIF scaled to fit inside maxW x maxH points. Returns false for anything Word cannot embed. */
    public function jpeg(string $path, float $maxW, float $maxH): bool
    {
        $info = @getimagesize($path);
        $ext = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'][$info[2] ?? 0] ?? null;
        $data = @file_get_contents($path);
        if (!$info || !$ext || $data === false || $info[0] < 1 || $info[1] < 1) return false;

        $scale = min($maxW / $info[0], $maxH / $info[1], 1.0);
        $cx = (int)round($info[0] * $scale * 12700);
        $cy = (int)round($info[1] * $scale * 12700);
        $this->imgId++;
        $name = 'image' . $this->imgId . '.' . $ext;
        $this->media[$name] = $data;
        $rid = 'rIdImg' . $this->imgId;

        $this->body .= '<w:p><w:pPr><w:spacing w:after="160"/></w:pPr><w:r><w:drawing>'
            . '<wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="' . $cx . '" cy="' . $cy . '"/>'
            . '<wp:docPr id="' . $this->imgId . '" name="Evidence photo ' . $this->imgId . '" descr="Evidence photo"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic>'
            . '<pic:nvPicPr><pic:cNvPr id="' . $this->imgId . '" name="' . $name . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip r:embed="' . $rid . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
        return true;
    }

    /** Two signature lines at the end of a single report. */
    public function signatures(string $left, string $right): void
    {
        $total = (int)($this->contentWidth() * 20);
        $half = (int)($total / 2);
        $this->body .= '<w:p><w:pPr><w:spacing w:before="600" w:after="0"/></w:pPr></w:p>';
        $mk = function (string $label) use ($half): string {
            return '<w:tc><w:tcPr><w:tcW w:w="' . $half . '" w:type="dxa"/><w:tcBorders><w:top w:val="single" w:sz="6" w:space="0" w:color="888888"/></w:tcBorders></w:tcPr>'
                . '<w:p><w:pPr><w:spacing w:before="60" w:after="0"/><w:jc w:val="center"/></w:pPr>' . $this->runs($label, 9, false, '555555') . '</w:p></w:tc>';
        };
        $gap = '<w:tc><w:tcPr><w:tcW w:w="400" w:type="dxa"/></w:tcPr><w:p/></w:tc>';
        $this->body .= '<w:tbl><w:tblPr><w:tblW w:w="' . ($total) . '" w:type="dxa"/><w:tblLayout w:type="fixed"/></w:tblPr>'
            . '<w:tblGrid><w:gridCol w:w="' . ($half - 200) . '"/><w:gridCol w:w="400"/><w:gridCol w:w="' . ($half - 200) . '"/></w:tblGrid><w:tr>'
            . str_replace('w:w="' . $half . '"', 'w:w="' . ($half - 200) . '"', $mk($left)) . $gap
            . str_replace('w:w="' . $half . '"', 'w:w="' . ($half - 200) . '"', $mk($right)) . '</w:tr></w:tbl>';
    }

    /* ------------------------------------------------------------------ table building blocks */

    private function spacer(int $after): string
    {
        return '<w:p><w:pPr><w:spacing w:before="0" w:after="' . $after . '" w:line="120" w:lineRule="exact"/></w:pPr></w:p>';
    }

    private function cell(int $w, string $runs, ?string $fill, int $span = 1): string
    {
        return '<w:tc><w:tcPr><w:tcW w:w="' . $w . '" w:type="dxa"/>' . ($span > 1 ? '<w:gridSpan w:val="' . $span . '"/>' : '')
            . ($fill ? '<w:shd w:val="clear" w:color="auto" w:fill="' . $fill . '"/>' : '') . '</w:tcPr>'
            . '<w:p><w:pPr><w:spacing w:before="0" w:after="0"/></w:pPr>' . $runs . '</w:p></w:tc>';
    }

    private function tbl(array $widths, string $rowsXml): string
    {
        $b = fn(string $side) => '<w:' . $side . ' w:val="single" w:sz="4" w:space="0" w:color="' . self::LINE . '"/>';
        $grid = '';
        foreach ($widths as $w) $grid .= '<w:gridCol w:w="' . $w . '"/>';
        return '<w:tbl><w:tblPr><w:tblW w:w="' . array_sum($widths) . '" w:type="dxa"/>'
            . '<w:tblBorders>' . $b('top') . $b('left') . $b('bottom') . $b('right') . $b('insideH') . $b('insideV') . '</w:tblBorders>'
            . '<w:tblLayout w:type="fixed"/><w:tblCellMar><w:top w:w="60" w:type="dxa"/><w:left w:w="100" w:type="dxa"/><w:bottom w:w="60" w:type="dxa"/><w:right w:w="100" w:type="dxa"/></w:tblCellMar>'
            . '</w:tblPr><w:tblGrid>' . $grid . '</w:tblGrid>' . $rowsXml . '</w:tbl>';
    }

    /* ------------------------------------------------------------------ package */

    private function documentXml(): string
    {
        $w = $this->pageW(); $h = $this->pageH(); $m = $this->marginTw();
        $sect = '<w:sectPr><w:footerReference w:type="default" r:id="rIdFooter"/>'
            . '<w:pgSz w:w="' . $w . '" w:h="' . $h . '"' . ($this->landscape ? ' w:orient="landscape"' : '') . '/>'
            . '<w:pgMar w:top="' . $m . '" w:right="' . $m . '" w:bottom="' . ($m + 200) . '" w:left="' . $m . '" w:header="500" w:footer="500" w:gutter="0"/></w:sectPr>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"'
            . ' xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"'
            . ' xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<w:body>' . $this->body . '<w:p/>' . $sect . '</w:body></w:document>';
    }

    private function stylesXml(): string
    {
        $font = '<w:rFonts w:ascii="Calibri" w:hAnsi="Calibri" w:eastAsia="Calibri" w:cs="Calibri"/>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr>' . $font . '<w:sz w:val="21"/><w:szCs w:val="21"/><w:lang w:val="en-US"/></w:rPr></w:rPrDefault>'
            . '<w:pPrDefault><w:pPr><w:spacing w:after="120" w:line="264" w:lineRule="auto"/></w:pPr></w:pPrDefault></w:docDefaults>'
            . '<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:qFormat/></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Title"><w:name w:val="Title"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/>'
            . '<w:pPr><w:spacing w:before="0" w:after="60"/></w:pPr><w:rPr><w:b/><w:color w:val="1F2A44"/><w:sz w:val="44"/><w:szCs w:val="44"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/>'
            . '<w:pPr><w:keepNext/><w:spacing w:before="200" w:after="60"/><w:outlineLvl w:val="0"/></w:pPr><w:rPr><w:b/><w:sz w:val="30"/><w:szCs w:val="30"/></w:rPr></w:style>'
            . '<w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:next w:val="Normal"/><w:qFormat/>'
            . '<w:pPr><w:keepNext/><w:spacing w:before="240" w:after="80"/><w:outlineLvl w:val="1"/></w:pPr><w:rPr><w:b/><w:sz w:val="24"/><w:szCs w:val="24"/></w:rPr></w:style>'
            . '</w:styles>';
    }

    private function footerXml(): string
    {
        $rpr = '<w:rPr><w:color w:val="777777"/><w:sz w:val="16"/><w:szCs w:val="16"/></w:rPr>';
        $fld = fn(string $instr) => '<w:fldSimple w:instr="' . $instr . '"><w:r>' . $rpr . '<w:t>1</w:t></w:r></w:fldSimple>';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:ftr xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:p><w:pPr><w:pBdr><w:top w:val="single" w:sz="4" w:space="6" w:color="' . self::LINE . '"/></w:pBdr>'
            . '<w:tabs><w:tab w:val="right" w:pos="' . ($this->pageW() - 2 * $this->marginTw()) . '"/></w:tabs></w:pPr>'
            . '<w:r>' . $rpr . '<w:t xml:space="preserve">' . self::x($this->footerLeft) . '</w:t></w:r>'
            . '<w:r>' . $rpr . '<w:tab/><w:t xml:space="preserve">Page </w:t></w:r>' . $fld(' PAGE ')
            . '<w:r>' . $rpr . '<w:t xml:space="preserve"> of </w:t></w:r>' . $fld(' NUMPAGES ')
            . '</w:p></w:ftr>';
    }

    /** @param array<string,string> $files */
    private static function zip(array $files): string
    {
        $out = ''; $cd = ''; $count = 0;
        $t = getdate();
        $dosTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | ((int)($t['seconds'] / 2));
        $dosDate = ((max(1980, $t['year']) - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $len = strlen($data);
            $nl = strlen($name);
            $off = strlen($out);
            $out .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $len, $len, $nl, 0) . $name . $data;
            $cd .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate, $crc, $len, $len, $nl, 0, 0, 0, 0, 0, $off) . $name;
            $count++;
        }
        return $out . $cd . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($cd), strlen($out), 0);
    }

    public function render(): string
    {
        $ns = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $rt = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $docRels = '<Relationship Id="rIdStyles" Type="' . $rt . '/styles" Target="styles.xml"/>'
            . '<Relationship Id="rIdFooter" Type="' . $rt . '/footer" Target="footer1.xml"/>';
        $types = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
        $defaults = '';
        $files = [];
        $i = 0;
        foreach ($this->media as $name => $bin) {
            $i++;
            $docRels .= '<Relationship Id="rIdImg' . $i . '" Type="' . $rt . '/image" Target="media/' . $name . '"/>';
            $files['word/media/' . $name] = $bin;
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            if (!str_contains($defaults, 'Extension="' . $ext . '"')) {
                $defaults .= '<Default Extension="' . $ext . '" ContentType="' . $types[$ext] . '"/>';
            }
        }
        $pkg = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>' . $defaults
                . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
                . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
                . '<Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/>'
                . '</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="' . $ns . '">'
                . '<Relationship Id="rId1" Type="' . $rt . '/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/document.xml' => $this->documentXml(),
            'word/_rels/document.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="' . $ns . '">' . $docRels . '</Relationships>',
            'word/styles.xml' => $this->stylesXml(),
            'word/footer1.xml' => $this->footerXml(),
        ];
        return self::zip($pkg + $files);
    }

    public function download(string $filename): never
    {
        $bin = $this->render();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
        header('Content-Length: ' . strlen($bin));
        header('Cache-Control: private, no-store');
        echo $bin;
        exit;
    }
}
