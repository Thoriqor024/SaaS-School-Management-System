<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Reads the first worksheet of an .xlsx file into rows of plain strings.
 * shortcut: first sheet, values only; switch to PhpSpreadsheet if the import
 * needs multiple sheets, dates or formats.
 */
class XlsxReader
{
    /** @return array<int, array<int, string>> */
    public static function rows(string $path): array
    {
        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            throw new RuntimeException('File Excel tidak dapat dibuka.');
        }

        $shared = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');

        if ($sharedXml !== false) {
            $xml = @simplexml_load_string($sharedXml, \SimpleXMLElement::class, LIBXML_NONET);

            if ($xml !== false) {
                foreach ($xml->si as $si) {
                    $text = '';
                    foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                        $text .= (string) $t;
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheetName = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet\d+\.xml$#', (string) $name)) {
                $sheetName = $name;
                break;
            }
        }

        $sheetXml = $sheetName ? $zip->getFromName($sheetName) : false;
        $zip->close();

        if ($sheetXml === false) {
            throw new RuntimeException('File Excel tidak memiliki lembar kerja.');
        }

        $xml = @simplexml_load_string($sheetXml, \SimpleXMLElement::class, LIBXML_NONET);

        if ($xml === false) {
            throw new RuntimeException('File Excel tidak dapat dibaca.');
        }

        $rows = [];

        foreach ($xml->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') ?: [] as $row) {
            $cells = [];
            $next = 0;

            foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                $column = preg_match('/^([A-Z]+)/', (string) $cell['r'], $match)
                    ? self::columnIndex($match[1])
                    : $next;
                $next = $column + 1;
                $type = (string) $cell['t'];

                if ($type === 'inlineStr') {
                    $value = '';
                    foreach ($cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [] as $t) {
                        $value .= (string) $t;
                    }
                } else {
                    $v = $cell->xpath('./*[local-name()="v"]');
                    $raw = $v ? (string) $v[0] : '';
                    $value = $type === 's' ? ($shared[(int) $raw] ?? '') : $raw;
                }

                $cells[$column] = $value;
            }

            if ($cells === []) {
                continue;
            }

            ksort($cells);
            $line = [];
            for ($index = 0; $index <= max(array_keys($cells)); $index++) {
                $line[] = $cells[$index] ?? '';
            }
            $rows[] = $line;
        }

        return $rows;
    }

    protected static function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $char) {
            $index = $index * 26 + (ord($char) - 64);
        }

        return $index - 1;
    }
}
