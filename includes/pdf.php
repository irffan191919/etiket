<?php
/**
 * Minimal PDF writer with no external library: A4 pages, the standard Helvetica fonts, text, rules,
 * shaded boxes and tables that wrap text and continue on the next page with their heading repeated.
 *
 *   $pdf = new MiniPdf(landscape: true);
 *   $pdf->title('Laporan tiket', '23 September - 22 Oktober 2026');
 *   $pdf->heading('Kedudukan tiket');
 *   $pdf->table(['Status', 'Diterima'], [['Terbuka', 3], ['Ditutup', 5]], [60, 20], ['align' => ['l', 'r']]);
 *   send_pdf('laporan.pdf', $pdf);
 *
 * Column widths are in percent of the usable width. Text is converted to Windows-1252 (what the
 * standard fonts carry); characters outside it become "?".
 */
class MiniPdf
{
    private float $w; private float $h;
    private float $margin = 36.0;
    private float $y = 0.0;
    private array $pages = [];     // content streams
    private string $footer = '';
    private string $docTitle = '';
    private float $fontSize = 9.0;
    private bool $bold = false;

    // Helvetica glyph widths (per 1000 em) for ASCII 32..126; anything else counts as 556.
    private const WIDTHS = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];

    public function __construct(bool $landscape = true)
    {
        [$this->w, $this->h] = $landscape ? [841.89, 595.28] : [595.28, 841.89];
        $this->addPage();
    }

    public function setFooter(string $text): void { $this->footer = $text; }
    public function setTitle(string $t): void { $this->docTitle = $t; }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->y = $this->margin;
    }

    private function usable(): float { return $this->w - 2 * $this->margin; }

    /** Width of a string in points at the given size. */
    public function textWidth(string $s, float $size, bool $bold = false): float
    {
        $w = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = ord($s[$i]);
            $w += ($c >= 32 && $c <= 126) ? self::WIDTHS[$c - 32] : 556;
        }
        return $w * $size / 1000 * ($bold ? 1.04 : 1.0);
    }

    private function enc(string $s): string
    {
        $s = str_replace(["\u{2014}", "\u{2013}", "\u{00B7}", "\u{2192}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ['-', '-', '-', '->', "'", "'", '"', '"'], $s);
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        if ($out === false) { $out = preg_replace('/[^\x20-\x7E]/', '?', $s); }
        return str_replace(['\\', '(', ')', "\r"], ['\\\\', '\\(', '\\)', ''], (string) $out);
    }

    private function wrap(string $text, float $width, float $size, bool $bold): array
    {
        $lines = [];
        foreach (explode("\n", $text) as $para) {
            $words = preg_split('/\s+/', trim($para)) ?: [];
            $cur = '';
            foreach ($words as $word) {
                $try = $cur === '' ? $word : $cur . ' ' . $word;
                if ($this->textWidth($this->enc($try), $size, $bold) <= $width) {
                    $cur = $try;
                } else {
                    if ($cur !== '') { $lines[] = $cur; }
                    // a single word wider than the cell is cut
                    while ($this->textWidth($this->enc($word), $size, $bold) > $width && strlen($word) > 1) {
                        $cut = max(1, (int) (strlen($word) * $width / $this->textWidth($this->enc($word), $size, $bold)) - 1);
                        $lines[] = substr($word, 0, $cut); $word = substr($word, $cut);
                    }
                    $cur = $word;
                }
            }
            $lines[] = $cur;
        }
        return $lines;
    }

    private function op(string $s): void { $this->pages[count($this->pages) - 1] .= $s . "\n"; }

    /** Text at x from the left margin edge of the page, y from the top. */
    public function text(float $x, float $yTop, string $s, float $size, bool $bold = false, array $rgb = [0, 0, 0]): void
    {
        $this->op(sprintf('BT /F%d %.1f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET', $bold ? 2 : 1, $size, $rgb[0], $rgb[1], $rgb[2], $x, $this->h - $yTop - $size * 0.8, $this->enc($s)));
    }

    public function rule(float $yTop, array $rgb = [0.75, 0.78, 0.82], float $width = 0.6): void
    {
        $this->op(sprintf('%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S', $rgb[0], $rgb[1], $rgb[2], $width, $this->margin, $this->h - $yTop, $this->w - $this->margin, $this->h - $yTop));
    }

    private function box(float $x, float $yTop, float $w, float $h, array $fill): void
    {
        $this->op(sprintf('%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f', $fill[0], $fill[1], $fill[2], $x, $this->h - $yTop - $h, $w, $h));
    }

    private function need(float $h): void
    {
        if ($this->y + $h > $this->h - $this->margin - 18) { $this->addPage(); }
    }

    public function title(string $title, string $subtitle = ''): void
    {
        $this->text($this->margin, $this->y, $title, 16, true, [0.06, 0.16, 0.31]);
        $this->y += 22;
        if ($subtitle !== '') {
            $this->text($this->margin, $this->y, $subtitle, 10, false, [0.3, 0.34, 0.4]);
            $this->y += 16;
        }
        $this->rule($this->y); $this->y += 10;
    }

    public function heading(string $text): void
    {
        $this->need(30);
        $this->y += 6;
        $this->text($this->margin, $this->y, strtoupper($text), 8.5, true, [0.35, 0.4, 0.47]);
        $this->y += 13;
        $this->rule($this->y - 2); $this->y += 6;
    }

    public function paragraph(string $text, float $size = 9, array $rgb = [0.2, 0.22, 0.26]): void
    {
        foreach ($this->wrap($text, $this->usable(), $size, false) as $line) {
            $this->need($size + 4);
            $this->text($this->margin, $this->y, $line, $size, false, $rgb);
            $this->y += $size + 3.5;
        }
        $this->y += 3;
    }

    /** Key figures as shaded tiles, $n per row: [[label, value, note], ...]. */
    public function tiles(array $items, int $n = 4): void
    {
        $gap = 8; $tw = ($this->usable() - $gap * ($n - 1)) / $n; $th = 44;
        foreach (array_chunk($items, $n) as $row) {
            $this->need($th + $gap);
            foreach ($row as $i => [$label, $value, $note]) {
                $x = $this->margin + $i * ($tw + $gap);
                $this->box($x, $this->y, $tw, $th, [0.95, 0.965, 0.975]);
                $this->text($x + 8, $this->y + 6, $label, 7.5, false, [0.35, 0.4, 0.47]);
                $this->text($x + 8, $this->y + 17, (string) $value, 14, true, [0.06, 0.16, 0.31]);
                $this->text($x + 8, $this->y + 33, $note, 7, false, [0.45, 0.5, 0.55]);
            }
            $this->y += $th + $gap;
        }
        $this->y += 4;
    }

    /**
     * A table. $widths in percent of the usable width; $opts['align'] = ['l'|'r'|'c', ...];
     * a cell string may hold "\n" for a smaller grey second line.
     */
    public function table(array $headers, array $rows, array $widths, array $opts = []): void
    {
        $size = (float) ($opts['size'] ?? 8); $pad = 4; $lineH = $size + 2.6;
        $align = $opts['align'] ?? [];
        $usable = $this->usable();
        $pts = array_map(fn($p) => $usable * $p / 100, $widths);
        $drawHeader = function () use ($headers, $pts, $size, $pad, $lineH, $align) {
            $hLines = []; $maxL = 1;
            foreach ($headers as $i => $hd) { $hLines[$i] = $this->wrap((string) $hd, $pts[$i] - 2 * $pad, $size, true); $maxL = max($maxL, count($hLines[$i])); }
            $rh = $maxL * $lineH + 2 * $pad;
            $this->box($this->margin, $this->y, array_sum($pts), $rh, [0.906, 0.925, 0.94]);
            $x = $this->margin;
            foreach ($headers as $i => $hd) {
                foreach ($hLines[$i] as $k => $line) {
                    $tx = $x + $pad;
                    if (($align[$i] ?? 'l') === 'r') { $tx = $x + $pts[$i] - $pad - $this->textWidth($this->enc($line), $size, true); }
                    $this->text($tx, $this->y + $pad + $k * $lineH, $line, $size, true, [0.12, 0.16, 0.2]);
                }
                $x += $pts[$i];
            }
            $this->y += $rh;
            $this->rule($this->y, [0.55, 0.6, 0.66], 0.8);
        };
        $this->need(3 * $lineH + 2 * $pad);
        $drawHeader();
        foreach ($rows as $row) {
            $cellLines = []; $maxL = 1;
            foreach (array_values($row) as $i => $v) {
                $parts = explode("\n", (string) $v, 2);
                $main = $this->wrap($parts[0], $pts[$i] - 2 * $pad, $size, false);
                $sub  = isset($parts[1]) && $parts[1] !== '' ? $this->wrap($parts[1], $pts[$i] - 2 * $pad, $size - 1, false) : [];
                $cellLines[$i] = [$main, $sub];
                $maxL = max($maxL, count($main) + count($sub));
            }
            $rh = $maxL * $lineH + 2 * $pad;
            if ($this->y + $rh > $this->h - $this->margin - 18) { $this->addPage(); $drawHeader(); }
            $x = $this->margin;
            foreach ($cellLines as $i => [$main, $sub]) {
                $k = 0;
                foreach ($main as $line) {
                    $tx = $x + $pad;
                    if (($align[$i] ?? 'l') === 'r') { $tx = $x + $pts[$i] - $pad - $this->textWidth($this->enc($line), $size, false); }
                    $this->text($tx, $this->y + $pad + $k * $lineH, $line, $size, false, [0.1, 0.12, 0.15]); $k++;
                }
                foreach ($sub as $line) {
                    $this->text($x + $pad, $this->y + $pad + $k * $lineH, $line, $size - 1, false, [0.45, 0.5, 0.55]); $k++;
                }
                $x += $pts[$i];
            }
            $this->y += $rh;
            $this->rule($this->y, [0.85, 0.88, 0.9], 0.5);
        }
        $this->y += 8;
    }

    public function output(): string
    {
        $objs = [];
        $objs[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objs[] = '';   // pages, filled below
        $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $info = sprintf('<< /Title (%s) /Producer (eTiket) /CreationDate (D:%s) >>', $this->enc($this->docTitle), date('YmdHis'));
        $objs[] = $info;
        $kids = [];
        $total = count($this->pages);
        foreach ($this->pages as $n => $stream) {
            if ($this->footer !== '') {
                $foot = $this->footer . '   ' . ($n + 1) . ' / ' . $total;
                $stream .= sprintf("BT /F1 7 Tf 0.45 0.5 0.55 rg %.2f %.2f Td (%s) Tj ET\n", $this->margin, $this->margin - 14, $this->enc($foot));
            }
            $objs[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream';
            $cId = count($objs);
            $objs[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->w, $this->h, $cId);
            $kids[] = count($objs) . ' 0 R';
        }
        $objs[1] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $total . ' >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) { $out .= sprintf("%010d 00000 n \n", $o); }
        $out .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        return $out;
    }
}

function send_pdf(string $filename, MiniPdf $pdf): never
{
    $bin = $pdf->output();
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}
