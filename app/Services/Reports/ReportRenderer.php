<?php

namespace App\Services\Reports;

use App\Support\CsvSafe;
use Dompdf\Dompdf;
use Dompdf\Options;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** Writes a ReportData to a file. Any text a user typed goes through CsvSafe so a formula can't run in a spreadsheet. */
class ReportRenderer
{
    public const PAPERS = ['a4', 'letter'];

    public const DEFAULT_SETTINGS = ['paper' => 'a4', 'orientation' => 'portrait', 'header_text' => null, 'footer_text' => null];

    /** Money and count columns: real numbers in a spreadsheet, so they can be summed. */
    private const NUMERIC = ['cash_in', 'cash_out', 'net', 'balance', 'count'];

    /** @param array<string, mixed> $settings */
    public function render(ReportData $report, string $format, string $path, array $settings = []): void
    {
        match ($format) {
            'pdf' => $this->pdf($report, $path, $settings + self::DEFAULT_SETTINGS),
            'xlsx' => $this->xlsx($report, $path),
            default => $this->csv($report, $path),
        };
    }

    /** @param array<string, mixed> $settings */
    private function pdf(ReportData $report, string $path, array $settings): void
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false); // never fetch anything over the network while rendering
        $options->set('isPhpEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $pdf = new Dompdf($options);
        $pdf->setPaper(in_array($settings['paper'], self::PAPERS, true) ? $settings['paper'] : 'a4', $settings['orientation'] === 'landscape' ? 'landscape' : 'portrait');
        $pdf->loadHtml(view('reports.pdf', ['report' => $report, 'settings' => $settings])->render());
        $pdf->render();

        file_put_contents($path, $pdf->output());
    }

    private function xlsx(ReportData $report, string $path): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);

        $writer->addRow(Row::fromValuesWithStyle([CsvSafe::cell($report->title)], $bold));
        $writer->addRow(Row::fromValues([CsvSafe::cell($report->meta['business'].($report->meta['book'] ? ' · '.$report->meta['book'] : '')), $report->meta['period'], $report->meta['currency']]));
        $writer->addRow(Row::fromValues(['Total cash in', (float) $report->totals['cash_in'], 'Total cash out', (float) $report->totals['cash_out'], 'Final balance', (float) $report->totals['net']]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(array_column($report->columns, 'label'), $bold));

        foreach ($report->rows as $row) {
            $cells = [];

            foreach ($report->columns as $col) {
                $value = $row[$col['key']] ?? null;
                $cells[] = match (true) {
                    $value === null || $value === '' => Cell::fromValue(''),
                    in_array($col['key'], self::NUMERIC, true) => Cell::fromValue(str_contains((string) $value, '.') ? (float) $value : (int) $value),
                    default => Cell::fromValue(CsvSafe::cell((string) $value)),
                };
            }

            $writer->addRow(new Row($cells));
        }

        $writer->close();
    }

    private function csv(ReportData $report, string $path): void
    {
        $handle = fopen($path, 'wb') ?: throw new \RuntimeException('The report file could not be created.');
        fwrite($handle, "\xEF\xBB\xBF"); // so Excel reads it as UTF-8
        fputcsv($handle, array_column($report->columns, 'label'), ',', '"', '\\');

        foreach ($report->rows as $row) {
            $line = [];

            foreach ($report->columns as $col) {
                $value = $row[$col['key']] ?? '';
                $line[] = in_array($col['key'], self::NUMERIC, true) ? (string) $value : CsvSafe::cell((string) $value);
            }

            fputcsv($handle, $line, ',', '"', '\\');
        }

        fputcsv($handle, [], ',', '"', '\\');
        fputcsv($handle, ['Total cash in', $report->totals['cash_in'], 'Total cash out', $report->totals['cash_out'], 'Final balance', $report->totals['net'], 'Entries', $report->totals['count']], ',', '"', '\\');
        fclose($handle);
    }
}
