<?php
declare(strict_types=1);

namespace App\Core;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Streams a list (with the user's current filters) as XLSX, CSV or PDF. Every export is audit-logged. */
final class Export
{
    public static function stream(array $def, array $params, string $format): never
    {
        if (!in_array($format, ['xlsx', 'csv', 'pdf'], true)) {
            throw new HttpException(400, 'Unknown export format.');
        }
        $columns = array_filter($def['columns'], fn ($c) => ($c['export'] ?? true) !== false);
        $result = ListQuery::run($def, $params, false);
        $filename = preg_replace('/[^A-Za-z0-9_-]+/', '-', strtolower($def['title'])) . '-' . date('Ymd-His') . '.' . $format;

        Audit::log('export', null, 'export', null, [
            'list' => $def['key'],
            'format' => $format,
            'rows' => count($result['rows']),
            'filters' => ListQuery::describeFilters($def, $params),
        ]);

        $headers = array_map(fn ($c) => $c['label'], $columns);
        $rows = (function () use ($result, $columns) {
            foreach ($result['rows'] as $row) {
                $out = [];
                foreach ($columns as $key => $col) {
                    $out[] = ListQuery::plain($col, $row, $key);
                }
                yield $out;
            }
        })();

        match ($format) {
            'xlsx' => self::xlsx($filename, $headers, $rows),
            'csv' => self::csv($filename, $headers, $rows),
            'pdf' => self::pdf($filename, $def, $params, $headers, $rows, count($result['rows'])),
        };
        exit;
    }

    private static function xlsx(string $filename, array $headers, iterable $rows): void
    {
        $writer = new XlsxWriter();
        $writer->openToBrowser($filename);
        $head = (new Style())->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('2B2B2B');
        $writer->addRow(Row::fromValues($headers, $head));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues($row));
        }
        $writer->close();
    }

    private static function csv(string $filename, array $headers, iterable $rows): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads Arabic/special characters correctly
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
        fclose($out);
    }

    private static function pdf(string $filename, array $def, array $params, array $headers, iterable $rows, int $count): void
    {
        $maxPdfRows = 3000;
        if ($count > $maxPdfRows) {
            throw new HttpException(400, "PDF export is limited to $maxPdfRows rows. Narrow the filters or export to Excel.");
        }
        $html = View::render('exports/list_pdf', [
            'title' => $def['title'],
            'headers' => $headers,
            'rows' => $rows,
            'filters' => ListQuery::describeFilters($def, $params),
            'count' => $count,
        ], null);
        $pdf = Pdf::make(count($headers) > 6 ? 'A4-L' : 'A4');
        $pdf->SetTitle($def['title']);
        $pdf->WriteHTML($html);
        $pdf->Output($filename, 'D');
    }
}
