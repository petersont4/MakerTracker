<?php

namespace App\Imports;

use App\Enums\ImportType;
use App\Exceptions\UnreadableFile;
use DateTimeInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

/**
 * The rows of an Excel file. It uses the first sheet that has the columns of an ImportType, which can be in any order.
 */
class ExcelFile
{
    public const MAX_ROWS = 10_000;

    /** A title or an empty row can be above the names of the columns. */
    private const ROWS_TO_FIND_COLUMNS_IN = 10;

    /**
     * @param  array<int, array<string, int|float|string>>  $rows  What is in each column, by the number of the row in Excel. Empty cells are left out.
     * @param  list<string>  $skippedColumns  The names of the columns that aren't used.
     */
    private function __construct(
        public readonly ImportType $type,
        public readonly array $rows,
        public readonly array $skippedColumns,
    ) {}

    public static function read(string $path): self
    {
        $options = new Options;
        // So that the numbers of the rows are the same as in Excel.
        $options->SHOULD_PRESERVE_EMPTY_ROWS = true;
        $reader = new Reader($options);

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                $file = self::readSheet($sheet->getRowIterator());

                if ($file !== null) {
                    return $file;
                }
            }
        } catch (OpenSpoutException) {
            throw new UnreadableFile('This isn\'t an Excel file that can be read. Save it as .xlsx and try again.');
        } finally {
            $reader->close();
        }

        throw new UnreadableFile('The columns weren\'t found. An inventory needs Item, Location and QTY. Receipts need Store, Date, Item and QTY.');
    }

    /** The same for files with the same rows, also when only the categories, images, links or the order of the columns are different. */
    public function fingerprint(): string
    {
        $rows = array_map(function (array $row) {
            ksort($row);

            return array_map(strval(...), Arr::except($row, ['category', 'image_url', 'purchase_url', 'links']));
        }, $this->rows);

        return hash('sha256', $this->type->value.json_encode(array_values($rows)));
    }

    /** @param  iterable<int, Row>  $sheet */
    private static function readSheet(iterable $sheet): ?self
    {
        $type = null;
        $columns = $skipped = $rows = [];
        $number = 0;

        foreach ($sheet as $row) {
            $number++;
            $cells = array_map(self::value(...), $row->getCells());

            if ($type === null) {
                [$type, $columns, $skipped] = self::findColumns($cells);

                if ($type === null && $number >= self::ROWS_TO_FIND_COLUMNS_IN) {
                    return null;
                }

                continue;
            }

            $data = array_filter(array_map(fn (int $index) => $cells[$index] ?? null, $columns), fn (mixed $value) => $value !== null);

            if ($data !== []) {
                $rows[$number] = $data;
            }

            if (count($rows) > self::MAX_ROWS) {
                throw new UnreadableFile('This file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.');
            }
        }

        if ($type !== null && $rows === []) {
            throw new UnreadableFile('There are no rows in this file.');
        }

        return $type === null ? null : new self($type, $rows, $skipped);
    }

    /**
     * @param  array<int, int|float|string|null>  $cells
     * @return array{?ImportType, array<string, int>, list<string>}
     */
    private static function findColumns(array $cells): array
    {
        $names = array_map(fn (int|float|string|null $cell) => preg_replace('/[^a-z]/', '', Str::lower((string) $cell)), $cells);

        // Receipts first, because those could have a location too.
        foreach ([ImportType::Receipts, ImportType::Inventory] as $type) {
            $columns = [];

            foreach ($type->columns() as $column => $possibleNames) {
                $found = array_key_first(array_filter($names, fn (string $name) => in_array($name, $possibleNames, true)));

                if ($found !== null) {
                    $columns[$column] = $found;
                }
            }

            if (array_diff($type->requiredColumns(), array_keys($columns)) === []) {
                $skipped = array_filter($cells, fn (mixed $cell, int $index) => $cell !== null && ! in_array($index, $columns, true), ARRAY_FILTER_USE_BOTH);

                return [$type, $columns, array_values(array_map(strval(...), $skipped))];
            }
        }

        return [null, [], []];
    }

    private static function value(Cell $cell): int|float|string|null
    {
        $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_int($value), is_float($value) => $value,
            is_string($value) => Str::squish($value) === '' ? null : Str::squish($value),
            default => null,
        };
    }
}
