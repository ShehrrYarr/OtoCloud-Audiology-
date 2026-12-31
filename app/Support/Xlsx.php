<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Writes a plain Excel sheet: one bold heading row, then rows of text and numbers.
 * Text is stored as text, so "0300-…" keeps its zero and "=…" is never run as a formula.
 */
final class Xlsx
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string|int|float|null>>  $rows
     * @param  list<int>  $widths  column widths in characters
     */
    public static function make(string $sheet, array $headings, iterable $rows, array $widths = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'oto');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The Excel file could not be made.');
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006';
        $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml';

        $zip->addFromString('[Content_Types].xml', $xml."<Types xmlns=\"{$package}/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
            ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$type}.sheet.main+xml\"/><Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"{$type}.worksheet+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"{$type}.styles+xml\"/></Types>");
        $zip->addFromString('_rels/.rels', $xml."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$rels}/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', $xml."<Relationships xmlns=\"{$package}/relationships\"><Relationship Id=\"rId1\" Type=\"{$rels}/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"{$rels}/styles\" Target=\"styles.xml\"/></Relationships>");
        // Excel allows 31 characters in a sheet's name, and none of []:*?/\
        $name = self::escape(mb_substr(preg_replace('~[\[\]:*?/\\\\]~', ' ', $sheet), 0, 31));
        $zip->addFromString('xl/workbook.xml', $xml."<workbook xmlns=\"{$main}\" xmlns:r=\"{$rels}\"><sheets><sheet name=\"{$name}\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>");
        $zip->addFromString('xl/styles.xml', $xml."<styleSheet xmlns=\"{$main}\"><fonts count=\"2\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font><font><b/><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts>"
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs></styleSheet>');

        $cols = '';
        foreach ($widths as $i => $width) {
            $n = $i + 1;
            $cols .= "<col min=\"{$n}\" max=\"{$n}\" width=\"{$width}\" customWidth=\"1\"/>";
        }
        $data = self::row(1, $headings, 1);
        $line = 1;
        foreach ($rows as $row) {
            $data .= self::row(++$line, $row, 0);
        }
        // The heading row stays in view while scrolling.
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml."<worksheet xmlns=\"{$main}\"><sheetViews><sheetView workbookViewId=\"0\"><pane ySplit=\"1\" topLeftCell=\"A2\" activePane=\"bottomLeft\" state=\"frozen\"/></sheetView></sheetViews>"
            .($cols ? "<cols>{$cols}</cols>" : '')."<sheetData>{$data}</sheetData></worksheet>");
        $zip->close();

        $content = file_get_contents($path);
        unlink($path);

        return $content;
    }

    private static function row(int $line, array $cells, int $style): string
    {
        $out = "<row r=\"{$line}\">";
        foreach (array_values($cells) as $i => $value) {
            $ref = chr(65 + $i).$line;
            $out .= match (true) {
                $value === null || $value === '' => '',
                is_int($value) || is_float($value) => "<c r=\"{$ref}\" s=\"{$style}\"><v>{$value}</v></c>",
                default => "<c r=\"{$ref}\" s=\"{$style}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::escape($value).'</t></is></c>',
            };
        }

        return $out.'</row>';
    }

    private static function escape(string $text): string
    {
        // Control characters are not allowed in XML at all.
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
