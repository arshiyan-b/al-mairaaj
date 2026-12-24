<?php

namespace App\Services\Csv;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Reads the spreadsheets people really upload: saved from Excel or Google
 * Sheets, with a BOM, semicolons instead of commas, or reformatted dates.
 */
class CsvFile
{
    public const MAX_ROWS = 200;

    /**
     * @return array<int, array<string, string>> Rows keyed by their line in the
     *                                           spreadsheet, so errors can point at it.
     */
    public static function rows(string $contents, array $required, array $optional): array
    {
        if (str_starts_with($contents, "PK\x03\x04") || str_starts_with($contents, "\xD0\xCF\x11\xE0")) {
            self::fail('This is an Excel file. In Excel choose File > Save As > CSV, then upload that file.');
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($contents, "\r\n") ?: '';
        $separator = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($firstLine, $s))->first();

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, str_replace(["\r\n", "\r"], "\n", $contents));
        rewind($stream);

        $header = array_map(
            fn ($name) => preg_replace('/[^a-z0-9]+/', '_', trim(strtolower((string) $name))),
            fgetcsv($stream, null, $separator, '"', '') ?: []
        );

        if ($missing = array_diff($required, $header)) {
            self::fail('Missing column'.(count($missing) > 1 ? 's' : '').': '.implode(', ', $missing).'. Download the demo file to see the layout.');
        }

        $rows = [];
        $line = 1;
        while (($cells = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $line++;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);

            if (implode('', $cells) === '') {
                continue;
            }

            foreach ([...$required, ...$optional] as $column) {
                $index = array_search($column, $header, true);
                $rows[$line][$column] = $index === false ? '' : ($cells[$index] ?? '');
            }

            if (count($rows) > self::MAX_ROWS) {
                self::fail('A file can have up to '.self::MAX_ROWS.' rows. Please split it into smaller files.');
            }
        }

        if (! $rows) {
            self::fail('This file has no rows below the header.');
        }

        return $rows;
    }

    /** "2027-01-15", "15/01/2027" (day first), "15-Jan-27"... as Y-m-d, or the text unchanged. */
    public static function date(string $value): string
    {
        foreach (['Y-m-d', 'Y/m/d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'd-m-y', 'd-M-Y', 'd-M-y', 'd M Y', 'd M y', 'd F Y', 'j F Y'] as $format) {
            if (self::matches($value, $format)) {
                return Carbon::createFromFormat("!{$format}", $value)->format('Y-m-d');
            }
        }

        return $value;
    }

    /** "17:00", "17:00:00", "5:00 PM", "5 PM"... as H:i, or the text unchanged. */
    public static function time(string $value): string
    {
        $value = strtoupper(preg_replace('/\s+/', ' ', $value));

        foreach (['G:i', 'G:i:s', 'g:i A', 'g:i:s A', 'g:iA', 'g A', 'gA'] as $format) {
            if (self::matches($value, $format)) {
                return Carbon::createFromFormat("!{$format}", $value)->format('H:i');
            }
        }

        return $value;
    }

    /** "5,000" or "Rs. 5000" as "5000". */
    public static function amount(string $value): string
    {
        $value = preg_replace('/^(rs\.?|pkr)\s*/i', '', $value);
        $value = preg_match('/^\d{1,3}(,\d{2,3})+(\.\d+)?$/', $value) ? str_replace(',', '', $value) : $value;

        return preg_replace('/^(\d+)\.0+$/', '$1', $value);
    }

    /** Lower case with single spaces, for comparing names typed by hand. */
    public static function key(?string $value): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}@.]+/u', ' ', mb_strtolower((string) $value)));
    }

    public static function download(string $filename, array $header, array $rows)
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // So Excel reads accented names correctly
            foreach ([$header, ...$rows] as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function fail(string $message): never
    {
        throw ValidationException::withMessages(['csv' => $message])->errorBag('csv');
    }

    /** PHP happily turns 31/02 into 3 March; a real date has no warnings. */
    private static function matches(string $value, string $format): bool
    {
        $parsed = date_parse_from_format("!{$format}", $value);

        return $parsed['error_count'] === 0 && $parsed['warning_count'] === 0
            // "Y" also accepts "27", which would be the year 27.
            && ($parsed['year'] === false || $parsed['year'] === 1970 || $parsed['year'] >= 2000);
    }
}
