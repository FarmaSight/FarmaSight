<?php

namespace App\Support;

/** Pembaca CSV yang toleran: pemisah koma/titik koma, BOM, judul kolom berbahasa Indonesia atau Inggris, angka dan tanggal lokal. */
final class Csv
{
    /**
     * @param array<string,string[]> $aliases nama baku => daftar nama judul yang diterima
     * @return array{rows: array<int,array<string,string>>, missing: string[], line_of: array<int,int>}
     */
    public static function parse(string $text, array $aliases): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? $text;
        $lines = preg_split('/\r\n|\n|\r/', $text) ?: [];
        while ($lines && trim((string) end($lines)) === '') {
            array_pop($lines);
        }
        if ($lines === []) {
            return ['rows' => [], 'missing' => array_keys($aliases), 'line_of' => []];
        }
        $delim = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $head = array_map(fn ($h) => self::norm($h), str_getcsv($lines[0], $delim, '"', ''));
        $map = [];
        foreach ($aliases as $key => $names) {
            foreach (array_merge([$key], $names) as $n) {
                $i = array_search(self::norm($n), $head, true);
                if ($i !== false) {
                    $map[$key] = $i;
                    break;
                }
            }
        }
        $rows = [];
        $lineOf = [];
        for ($i = 1; $i < count($lines); $i++) {
            if (trim($lines[$i]) === '') {
                continue;
            }
            $cells = str_getcsv($lines[$i], $delim, '"', '');
            $row = [];
            foreach ($map as $key => $idx) {
                $row[$key] = trim((string) ($cells[$idx] ?? ''));
            }
            $rows[] = $row;
            $lineOf[] = $i + 1;
        }

        return ['rows' => $rows, 'missing' => array_values(array_diff(array_keys($aliases), array_keys($map))), 'line_of' => $lineOf];
    }

    public static function norm(string $h): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($h))) ?? '', '_');
    }

    /** "1.234,5" -> 1234.5, "12,5" -> 12.5, "1,234.5" -> 1234.5. Null bila bukan angka. */
    public static function number(string $v): ?float
    {
        $v = str_replace([' ', "\u{00A0}"], '', trim($v));
        if ($v === '' || ! preg_match('/^-?[\d.,]+$/', $v)) {
            return null;
        }
        $dot = strrpos($v, '.');
        $com = strrpos($v, ',');
        if ($dot !== false && $com !== false) {
            $v = $dot > $com ? str_replace(',', '', $v) : str_replace(',', '.', str_replace('.', '', $v));
        } elseif ($com !== false) {
            $v = substr_count($v, ',') > 1 ? str_replace(',', '', $v) : str_replace(',', '.', $v);
        } elseif ($dot !== false && (substr_count($v, '.') > 1 || preg_match('/^-?[1-9]\d{0,2}\.\d{3}$/', $v))) {
            $v = str_replace('.', '', $v);   // "1.500" = seribu lima ratus (pemisah ribuan gaya Indonesia)
        }

        return is_numeric($v) ? (float) $v : null;
    }

    /** Terima YYYY-MM-DD, DD/MM/YYYY, DD-MM-YYYY. Null bila tidak valid. */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }
}
