<?php

namespace App\Support;

use InvalidArgumentException;
use Smalot\PdfParser\Parser;

/**
 * Extracts candidate "asal sekolah" lines from an uploaded PDF or CSV.
 * PDF support is text-layer only; scanned PDFs are rejected with a clear message.
 */
class PpdbFileParser
{
    /**
     * @return array<int, array{raw: string, count: int, page: ?int}>
     */
    public function parse(string $path, string $format): array
    {
        return $format === 'csv' ? $this->parseCsv($path) : $this->parsePdf($path);
    }

    /**
     * @return array<int, array{raw: string, count: int, page: ?int}>
     */
    protected function parsePdf(string $path): array
    {
        try {
            $pdf = (new Parser())->parseFile($path);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('This PDF could not be opened. Upload a text-based PDF or CSV file.');
        }

        $rows = [];

        foreach ($pdf->getPages() as $index => $page) {
            $lines = preg_split('/\R+/', $page->getText()) ?: [];

            foreach ($lines as $line) {
                $line = trim(preg_replace('/\s+/', ' ', (string) $line) ?? '');

                if ($this->isCandidate($line)) {
                    $rows[] = ['raw' => $line, 'count' => 1, 'page' => $index + 1];
                }
            }
        }

        if ($rows === []) {
            throw new InvalidArgumentException('This PDF has no readable text layer (it may be a scan). Upload a text-based PDF or a CSV file instead.');
        }

        return $rows;
    }

    /**
     * @return array<int, array{raw: string, count: int, page: ?int}>
     */
    protected function parseCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new InvalidArgumentException('The CSV file could not be opened.');
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);

        $delimiter = ',';
        $bestCount = -1;

        foreach ([',', ';', '|', "\t"] as $candidate) {
            $count = substr_count($firstLine, $candidate);

            if ($count > $bestCount) {
                $bestCount = $count;
                $delimiter = $candidate;
            }
        }

        $rows = [];
        $nameIndex = 0;
        $countIndex = null;
        $lineNumber = 0;

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $lineNumber++;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if ($lineNumber === 1) {
                $lower = array_map('mb_strtolower', $cells);
                $nameColumn = null;

                foreach ($lower as $index => $header) {
                    if (str_contains($header, 'sekolah') || str_contains($header, 'asal')) {
                        $nameColumn = $index;
                        break;
                    }
                }

                if ($nameColumn !== null) {
                    $nameIndex = $nameColumn;

                    foreach ($lower as $index => $header) {
                        if (in_array($header, ['jumlah', 'total', 'count', 'pendaftar', 'jumlah pendaftar', 'siswa'], true)) {
                            $countIndex = $index;
                            break;
                        }
                    }

                    continue;
                }
            }

            $raw = $cells[$nameIndex] ?? '';

            if ($raw === '') {
                continue;
            }

            $count = $countIndex !== null && isset($cells[$countIndex]) && is_numeric($cells[$countIndex])
                ? max(1, (int) $cells[$countIndex])
                : 1;

            $rows[] = ['raw' => $raw, 'count' => $count, 'page' => null];
        }

        fclose($handle);

        if ($rows === []) {
            throw new InvalidArgumentException('No school rows could be read from this CSV. Add a column named "Asal Sekolah" (and optional "Jumlah").');
        }

        return $rows;
    }

    protected function isCandidate(string $line): bool
    {
        if (mb_strlen($line) < 4) {
            return false;
        }

        if (preg_match('/^\d+$/', $line)) {
            return false;
        }

        if (! preg_match('/[a-zA-Z]{3,}/', $line)) {
            return false;
        }

        $lower = mb_strtolower(rtrim($line, ':'));
        $noise = ['nama', 'asal sekolah', 'no', 'no.', 'keterangan', 'jumlah', 'total', 'halaman', 'page', 'daftar hadir', 'rekap', 'laporan'];

        if (in_array($lower, $noise, true)) {
            return false;
        }

        if (preg_match('/^\d{1,2}[\/\-.]\d{1,2}[\/\-.]\d{2,4}$/', $line)) {
            return false;
        }

        return true;
    }
}
