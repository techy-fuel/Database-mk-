<?php

namespace App\Support\Import;

use DateInterval;
use DateTimeInterface;
use Generator;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\CSV;
use OpenSpout\Reader\XLSX;
use OpenSpout\Writer\XLSX\Writer;
use ZipArchive;

/** Reads xlsx and csv row by row, so a large file does not fill the memory, and writes xlsx. */
final class Spreadsheet
{
    public const MAX_COLUMNS = 100;

    private const MAX_UNPACKED = 500 * 1024 * 1024;

    /** @return list<string> sheet names; throws a readable error when the file cannot be used */
    public static function sheets(string $path): array
    {
        self::isCsv($path) ? self::checkCsv($path) : self::checkXlsx($path);
        try {
            $reader = self::reader($path);
            $names = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                $names[] = $sheet->getName();
            }
            $reader->close();
        } catch (OpenSpoutException) {
            self::refuse('import_unreadable');
        }

        return $names ?: self::refuse('import_unreadable');
    }

    /** @return Generator<int, list<string>> the row number as Excel shows it, then the cell texts */
    public static function rows(string $path, int $sheetIndex): Generator
    {
        $reader = self::reader($path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                if ($sheet->getIndex() !== $sheetIndex) {
                    continue;
                }
                foreach ($sheet->getRowIterator() as $number => $row) {
                    yield $number => array_map(self::text(...), array_slice($row->getCells(), 0, self::MAX_COLUMNS));
                }

                return;
            }
        } finally {
            $reader->close();
        }
    }

    /** Every text is written as text, so a name like "=HYPERLINK(...)" can never run as a formula. Whole numbers stay numbers. */
    public static function write(string $path, iterable $rows): int
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $count = 0;
        foreach ($rows as $row) {
            $writer->addRow(new Row(array_map(fn ($v) => is_int($v) ? new Cell\NumericCell($v, null) : new Cell\StringCell((string) $v, null), array_values($row))));
            $count++;
        }
        $writer->close();

        return $count;
    }

    private static function text(Cell $cell): string
    {
        $value = $cell instanceof FormulaCell ? ($cell->getComputedValue() ?? $cell->getValue()) : $cell->getValue();
        $text = match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof DateInterval, $value === null => '',
            is_bool($value) => $value ? '1' : '0',
            // Large whole numbers, such as phone numbers, without an exponent.
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => number_format($value, 0, '', ''),
            default => (string) $value,
        };

        return mb_substr(trim(preg_replace('/[\x00-\x08\x0B-\x1F\x{00A0}\x{FEFF}]+/u', ' ', $text) ?? ''), 0, 2000);
    }

    private static function reader(string $path): CSV\Reader|XLSX\Reader
    {
        if (self::isCsv($path)) {
            $options = new CSV\Options;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $options->FIELD_DELIMITER = self::delimiter($path);
            $reader = new CSV\Reader($options);
        } else {
            $options = new XLSX\Options;
            $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
            $reader = new XLSX\Reader($options);
        }
        $reader->open($path);

        return $reader;
    }

    private static function isCsv(string $path): bool
    {
        return str_ends_with($path, '.csv');
    }

    private static function delimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $line = (string) fgets($handle);
        fclose($handle);
        $counts = array_combine([',', ';', "\t"], array_map(fn ($d) => substr_count($line, $d), [',', ';', "\t"]));
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /** Guessing an old encoding would quietly store unreadable names, so only UTF-8 is accepted. */
    private static function checkCsv(string $path): void
    {
        $handle = fopen($path, 'r');
        while (($line = fgets($handle)) !== false) {
            if (! mb_check_encoding($line, 'UTF-8') || str_contains($line, "\0")) {
                fclose($handle);
                self::refuse('import_encoding');
            }
        }
        fclose($handle);
    }

    /** A small file can unpack to a huge one; refuse it before reading. */
    private static function checkXlsx(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true || $zip->locateName('[Content_Types].xml') === false) {
            self::refuse('import_unreadable');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'];
        }
        $zip->close();
        if ($size > self::MAX_UNPACKED) {
            self::refuse('import_too_large');
        }
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['file' => __("messages.$message")]);
    }
}
