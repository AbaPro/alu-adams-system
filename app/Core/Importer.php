<?php
declare(strict_types=1);

namespace App\Core;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Excel/CSV import with template download, header matching, dry-run validation and all-or-nothing commit.
 * Modules declare imports in their manifest:
 *   'imports' => ['users' => [
 *       'label' => 'Users', 'permission' => 'users.import',
 *       'columns' => ['name' => ['label' => 'Full name', 'required' => true, 'aliases' => ['name'], 'example' => '…', 'help' => '…']],
 *       'validate' => fn (array $row, array &$ctx): array => [field => error],   // $ctx is shared across rows
 *       'save' => fn (array $row, array &$ctx): int => newId,
 *   ]]
 */
final class Importer
{
    public const MAX_ROWS = 5000;

    public static function types(): array
    {
        return array_filter(Modules::collect('imports'), fn ($d) => can($d['permission']));
    }

    public static function definition(string $type): array
    {
        $def = Modules::collect('imports')[$type] ?? throw new HttpException(404, 'Unknown import type.');
        if (!can($def['permission'])) {
            throw new HttpException(403, 'You cannot import ' . $def['label'] . '.');
        }
        return $def + ['key' => $type];
    }

    /** Stream an XLSX template: data sheet with headers + example row, and an instructions sheet. */
    public static function template(array $def): never
    {
        $writer = new XlsxWriter();
        $writer->openToBrowser('import-' . $def['key'] . '-template.xlsx');
        $head = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('972832');
        $example = (new Style())->setFontItalic()->setFontColor('6B6B68');
        $writer->getCurrentSheet()->setName($def['label']);
        $writer->addRow(Row::fromValues(array_map(fn ($c) => $c['label'] . (!empty($c['required']) ? ' *' : ''), $def['columns']), $head));
        $writer->addRow(Row::fromValues(array_map(fn ($c) => $c['example'] ?? '', $def['columns']), $example));

        $writer->addNewSheetAndMakeItCurrent()->setName('Instructions');
        $writer->addRow(Row::fromValues(['Column', 'Required', 'Notes'], $head));
        foreach ($def['columns'] as $c) {
            $writer->addRow(Row::fromValues([$c['label'], !empty($c['required']) ? 'Yes' : '', $c['help'] ?? '']));
        }
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(Row::fromValues(['Delete the grey example row before importing. Columns can be in any order; extra columns are ignored.']));
        $writer->close();
        exit;
    }

    /**
     * Read the first sheet and map columns by header text.
     * @return array{rows: array<int, array>, unmatched: string[], missing: string[]}  rows keyed by Excel row number
     */
    public static function read(array $def, string $path): array
    {
        $sheet = IOFactory::load($path)->getSheet(0);
        $data = $sheet->toArray(null, true, false, false);
        if (!$data) {
            return ['rows' => [], 'unmatched' => [], 'missing' => array_keys(array_filter($def['columns'], fn ($c) => !empty($c['required'])))];
        }

        $lookup = [];
        foreach ($def['columns'] as $key => $c) {
            foreach (array_merge([$c['label'], $key], $c['aliases'] ?? []) as $name) {
                $lookup[self::norm($name)] = $key;
            }
        }
        $map = [];
        $unmatched = [];
        foreach (array_shift($data) as $i => $header) {
            $h = self::norm((string) $header);
            if ($h === '') {
                continue;
            }
            isset($lookup[$h]) ? $map[$i] = $lookup[$h] : $unmatched[] = (string) $header;
        }
        $missing = array_values(array_diff(
            array_keys(array_filter($def['columns'], fn ($c) => !empty($c['required']))),
            array_values($map)
        ));

        $rows = [];
        foreach ($data as $n => $cells) {
            $row = [];
            foreach ($map as $i => $key) {
                $v = $cells[$i] ?? null;
                $row[$key] = is_string($v) ? trim($v) : $v;
            }
            if (!array_filter($row, fn ($v) => $v !== null && $v !== '')) {
                continue; // blank line
            }
            $rows[$n + 2] = $row; // Excel row number (header is row 1)
            if (count($rows) > self::MAX_ROWS) {
                throw new HttpException(400, 'The file has more than ' . self::MAX_ROWS . ' rows. Split it into smaller files.');
            }
        }
        return ['rows' => $rows, 'unmatched' => $unmatched, 'missing' => $missing];
    }

    /** Validate every row. @return array<int, array> errors keyed by Excel row number */
    public static function validate(array $def, array $rows): array
    {
        $ctx = isset($def['prepare']) ? ($def['prepare'])($rows) : [];
        $errors = [];
        foreach ($rows as $n => $row) {
            $rowErrors = $ctx['errors'][$n] ?? [];
            foreach ($def['columns'] as $key => $c) {
                if (!empty($c['required']) && ($row[$key] ?? '') === '') {
                    $rowErrors[$key] = $c['label'] . ' is required.';
                }
            }
            if (!$rowErrors) {
                $rowErrors = ($def['validate'])($row, $ctx);
            }
            if ($rowErrors) {
                $errors[$n] = $rowErrors;
            }
        }
        return $errors;
    }

    /** Import rows in one transaction (all-or-nothing). Returns the shared context (e.g. generated credentials). */
    public static function commit(array $def, array $rows): array
    {
        $ctx = ['created' => 0];
        DB::transaction(function () use ($def, $rows, &$ctx) {
            $ctx += isset($def['prepare']) ? ($def['prepare'])($rows) : [];
            if (!empty($ctx['errors'])) { throw new HttpException(422, 'The import contains invalid parent references or a hierarchy cycle.'); }
            $ordered = isset($def['order_rows']) ? ($def['order_rows'])($rows, $ctx) : $rows;
            foreach ($ordered as $row) {
                ($def['save'])($row, $ctx);
                $ctx['created']++;
            }
        });
        Audit::log('import', null, 'import', null, ['type' => $def['key'], 'rows' => $ctx['created']]);
        return $ctx;
    }

    private static function norm(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(str_replace('*', '', $s))));
    }
}
