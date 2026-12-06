<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class LegacyXlsxReader
{
    /**
     * @param  list<string>  $codeHeaders
     * @return array{sheet: string, header_row: int, rows: list<array<string, string|null>>}
     */
    public function readFirstTable(string $path, array $codeHeaders): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new RuntimeException("Unable to open legacy workbook [{$path}].");
        }

        try {
            $sharedStrings = $this->sharedStrings($zip);

            foreach ($this->worksheets($zip) as $worksheet) {
                $rows = $this->worksheetRows($zip, $worksheet['target'], $sharedStrings);
                $headerIndex = $this->headerIndex($rows, $codeHeaders);

                if ($headerIndex === null) {
                    continue;
                }

                $headers = $rows[$headerIndex]['cells'];
                $records = [];

                foreach (array_slice($rows, $headerIndex + 1) as $row) {
                    $record = ['_row' => (string) $row['number']];

                    foreach ($headers as $column => $header) {
                        $label = trim((string) $header);

                        if ($label !== '') {
                            $record[$label] = $row['cells'][$column] ?? null;
                        }
                    }

                    $records[] = $record;
                }

                return [
                    'sheet' => $worksheet['name'],
                    'header_row' => $rows[$headerIndex]['number'],
                    'rows' => $records,
                ];
            }
        } finally {
            $zip->close();
        }

        throw new RuntimeException("No supported data table was found in [{$path}].");
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if (! is_string($xml)) {
            return [];
        }

        $document = $this->document($xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $strings = [];

        foreach ($xpath->query('//x:si') ?: [] as $item) {
            if (! $item instanceof DOMElement) {
                continue;
            }

            $value = '';

            foreach ($xpath->query('.//x:t', $item) ?: [] as $text) {
                if ($text instanceof DOMElement) {
                    $value .= $text->textContent;
                }
            }

            $strings[] = $value;
        }

        return $strings;
    }

    /** @return list<array{name: string, target: string}> */
    private function worksheets(ZipArchive $zip): array
    {
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $relationshipsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if (! is_string($workbookXml) || ! is_string($relationshipsXml)) {
            throw new RuntimeException('The workbook is missing its worksheet manifest.');
        }

        $relationshipsDocument = $this->document($relationshipsXml);
        $relationshipsXpath = new DOMXPath($relationshipsDocument);
        $relationshipsXpath->registerNamespace('r', 'http://schemas.openxmlformats.org/package/2006/relationships');
        $targets = [];

        foreach ($relationshipsXpath->query('//r:Relationship') ?: [] as $relationship) {
            if ($relationship instanceof DOMElement) {
                $targets[$relationship->getAttribute('Id')] = $relationship->getAttribute('Target');
            }
        }

        $workbookDocument = $this->document($workbookXml);
        $workbookXpath = new DOMXPath($workbookDocument);
        $workbookXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $workbookXpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $worksheets = [];

        foreach ($workbookXpath->query('//x:sheets/x:sheet') ?: [] as $sheet) {
            if (! $sheet instanceof DOMElement) {
                continue;
            }

            $relationshipId = $sheet->getAttributeNS(
                'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
                'id',
            );
            $target = $targets[$relationshipId] ?? null;

            if (is_string($target)) {
                $target = ltrim(str_replace('\\', '/', $target), '/');

                $worksheets[] = [
                    'name' => $sheet->getAttribute('name'),
                    'target' => str_starts_with($target, 'xl/') ? $target : 'xl/'.$target,
                ];
            }
        }

        return $worksheets;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<array{number: int, cells: array<int, string|null>}>
     */
    private function worksheetRows(ZipArchive $zip, string $target, array $sharedStrings): array
    {
        $xml = $zip->getFromName($target);

        if (! is_string($xml)) {
            return [];
        }

        $document = $this->document($xml);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $rows = [];

        foreach ($xpath->query('//x:sheetData/x:row') ?: [] as $row) {
            if (! $row instanceof DOMElement) {
                continue;
            }

            $cells = [];

            foreach ($xpath->query('./x:c', $row) ?: [] as $cell) {
                if (! $cell instanceof DOMElement) {
                    continue;
                }

                $reference = $cell->getAttribute('r');
                preg_match('/^[A-Z]+/', $reference, $matches);
                $column = $this->columnIndex($matches[0] ?? 'A');
                $type = $cell->getAttribute('t');
                $valueNodes = $xpath->query('./x:v', $cell);
                $valueNode = $valueNodes === false ? null : $valueNodes->item(0);
                $value = $valueNode instanceof DOMElement ? $valueNode->textContent : null;

                if ($type === 's' && $value !== null) {
                    $value = $sharedStrings[(int) $value] ?? null;
                } elseif ($type === 'inlineStr') {
                    $value = '';

                    foreach ($xpath->query('./x:is//x:t', $cell) ?: [] as $text) {
                        if ($text instanceof DOMElement) {
                            $value .= $text->textContent;
                        }
                    }
                }

                $cells[$column] = $value === null ? null : trim($value);
            }

            $rows[] = [
                'number' => (int) $row->getAttribute('r'),
                'cells' => $cells,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{number: int, cells: array<int, string|null>}>  $rows
     * @param  list<string>  $codeHeaders
     */
    private function headerIndex(array $rows, array $codeHeaders): ?int
    {
        foreach ($rows as $index => $row) {
            if ($row['number'] > 10) {
                break;
            }

            $values = array_map(fn (?string $value): string => trim((string) $value), $row['cells']);

            if (array_intersect($codeHeaders, $values) !== []) {
                return $index;
            }
        }

        return null;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index;
    }

    private function document(string $xml): DOMDocument
    {
        $document = new DOMDocument;

        if (! $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Unable to parse legacy workbook XML.');
        }

        return $document;
    }
}
