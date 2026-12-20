<?php

namespace App\Support;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * All-or-nothing CSV import. The first line names the columns. Every row is validated before anything is
 * written; if one fails, nothing is imported and the report lists each problem with its line number.
 */
final class CsvImport
{
    public const MAX_ROWS = 2000;

    /**
     * @param  array<string, list<mixed>>  $rules  column => validation rules; these are the accepted columns
     * @param  Closure(array<string, mixed>): mixed  $save  called once per row, inside one transaction
     * @param  list<string>  $unique  columns whose values may appear only once in the file
     * @return array{imported: int, errors: list<array{line: int, column: string, message: string}>}
     */
    public static function run(UploadedFile $file, array $rules, Closure $save, array $unique = []): array
    {
        $rows = self::read($file, array_keys($rules));
        $errors = [];
        $seen = [];

        foreach ($rows as $line => $row) {
            foreach (Validator::make($row, $rules)->errors()->messages() as $column => $messages) {
                $errors[] = ['line' => $line, 'column' => (string) $column, 'message' => $messages[0]];
            }

            foreach ($unique as $column) {
                $value = mb_strtolower((string) ($row[$column] ?? ''));

                if ($value !== '' && isset($seen[$column][$value])) {
                    $errors[] = ['line' => $line, 'column' => $column, 'message' => "Repeats line {$seen[$column][$value]}."];
                }

                $seen[$column][$value] ??= $line;
            }
        }

        if ($errors !== []) {
            return ['imported' => 0, 'errors' => $errors];
        }

        DB::transaction(function () use ($rows, $save): void {
            foreach ($rows as $row) {
                $save($row);
            }
        });

        return ['imported' => count($rows), 'errors' => []];
    }

    /**
     * @param  list<string>  $columns
     * @return array<int, array<string, string|null>> line number => row
     */
    private static function read(UploadedFile $file, array $columns): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle, escape: '') ?: [];
        $header = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $missing = array_diff($columns, $header);

        if ($missing !== []) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'Missing columns: '.implode(', ', $missing).'.']);
        }

        $rows = [];

        for ($line = 2; ($values = fgetcsv($handle, escape: '')) !== false; $line++) {
            if (trim(implode('', array_map(strval(...), $values))) === '') {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                fclose($handle);
                throw ValidationException::withMessages(['file' => 'At most '.self::MAX_ROWS.' rows per file.']);
            }

            $row = [];

            foreach ($columns as $column) {
                $value = trim((string) ($values[array_search($column, $header, true)] ?? ''));

                if (! mb_check_encoding($value, 'UTF-8')) {
                    fclose($handle);
                    throw ValidationException::withMessages(['file' => 'Save the file as CSV UTF-8.']);
                }

                $row[$column] = $value === '' ? null : $value;
            }

            $rows[$line] = $row;
        }

        fclose($handle);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'The file has no rows.']);
        }

        return $rows;
    }
}
