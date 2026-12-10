<?php
/**
 * Minimal Excel (.xlsx) writer with no external library: a zip of a few XML parts.
 *
 *   send_xlsx('laporan.xlsx', [
 *       'Ringkasan' => ['cols' => [28, 14], 'rows' => [xr_title('Laporan tiket'), ['Tempoh', '1 - 30 Sep'], xr_header(['Perkara', 'Nilai']), xr_row(['Diterima', 12])]],
 *   ]);
 *
 * Rows: a plain array of cells is written unstyled; xr_header() gives a bold shaded bordered row,
 * xr_row() a bordered body row, xr_title() a bold line. Numbers stay numbers in Excel; everything else is text.
 */

function xr_title(string $text): array  { return ['s' => 2, 'c' => [$text]]; }
function xr_header(array $cells): array { return ['s' => 1, 'c' => $cells]; }
function xr_row(array $cells): array    { return ['s' => 3, 'c' => $cells]; }

function xlsx_build(array $sheets): string
{
    $esc = fn(string $s): string => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $col = function (int $i): string { $s = ''; $i++; while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - 1, 26); } return $s; };
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $z = new ZipArchive();
    $z->open($tmp, ZipArchive::OVERWRITE);
    $names = array_keys($sheets);

    $ct = $xml . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    foreach ($names as $i => $n) {
        $ct .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $z->addFromString('[Content_Types].xml', $ct . '</Types>');
    $z->addFromString('_rels/.rels', $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');

    $wb = $xml . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    $rels = $xml . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($names as $i => $n) {
        $id = $i + 1;
        $title = mb_substr(preg_replace('#[\\\\/\?\*\[\]:]#', ' ', (string) $n), 0, 31);
        $wb .= '<sheet name="' . $esc($title) . '" sheetId="' . $id . '" r:id="rId' . $id . '"/>';
        $rels .= '<Relationship Id="rId' . $id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $id . '.xml"/>';
    }
    $rels .= '<Relationship Id="rId' . (count($names) + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    $z->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', $rels);

    // cell styles: 0 plain, 1 bold shaded bordered header, 2 bold title, 3 bordered body (wrapped, top aligned)
    $z->addFromString('xl/styles.xml', $xml . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="14"/><name val="Calibri"/></font></fonts>'
        . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFE7ECF0"/><bgColor indexed="64"/></patternFill></fill></fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left style="thin"><color rgb="FFBFC8D0"/></left><right style="thin"><color rgb="FFBFC8D0"/></right><top style="thin"><color rgb="FFBFC8D0"/></top><bottom style="thin"><color rgb="FFBFC8D0"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs></styleSheet>');

    foreach ($names as $i => $n) {
        $sheet = $sheets[$n];
        $out = $xml . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';
        if (!empty($sheet['cols'])) {
            $out .= '<cols>';
            foreach (array_values($sheet['cols']) as $ci => $w) {
                $out .= '<col min="' . ($ci + 1) . '" max="' . ($ci + 1) . '" width="' . (float) $w . '" customWidth="1"/>';
            }
            $out .= '</cols>';
        }
        $out .= '<sheetData>';
        foreach (array_values($sheet['rows']) as $ri => $row) {
            $style = 0; $cells = $row;
            if (isset($row['c']) && is_array($row['c'])) { $style = (int) ($row['s'] ?? 0); $cells = $row['c']; }
            $out .= '<row r="' . ($ri + 1) . '">';
            foreach (array_values($cells) as $ci => $v) {
                $ref = $col($ci) . ($ri + 1);
                if ($v === null || $v === '') {
                    $out .= '<c r="' . $ref . '" s="' . $style . '"/>';
                } elseif (is_int($v) || is_float($v)) {
                    $out .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $v . '</v></c>';
                } else {
                    $out .= '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t xml:space="preserve">' . $esc((string) $v) . '</t></is></c>';
                }
            }
            $out .= '</row>';
        }
        $out .= '</sheetData></worksheet>';
        $z->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $out);
    }
    $z->close();
    $bin = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $bin;
}

function send_xlsx(string $filename, array $sheets): never
{
    $bin = xlsx_build($sheets);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}
