<?php

namespace App\Domain\Reports\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\User;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ReportExportService
{
    /**
     * Render and download any of the 9 commercial reports as an editorial PDF document.
     *
     * @param  array<string, mixed>  $report
     */
    public function exportPdf(
        array $report,
        Business $business,
        ?Branch $branch,
        ?User $user
    ): Response {
        $symbol = (string) ($report['currency']['symbol'] ?? $business->currency_symbol ?? 'C$');
        $generatedAt = CarbonImmutable::now();

        $formattedSummary = array_map(
            fn (array $item): array => [
                'label' => (string) ($item['label'] ?? ''),
                'value' => $this->formatCellValue($item['value'] ?? '', (string) ($item['format'] ?? 'text'), $symbol),
                'subvalue' => (string) ($item['subvalue'] ?? ''),
            ],
            $report['summary'] ?? []
        );

        $columns = $report['columns'] ?? [];
        $formattedRows = [];
        foreach ($report['rows'] ?? [] as $row) {
            $cells = [];
            foreach ($columns as $col) {
                $key = (string) $col['key'];
                $format = (string) ($col['format'] ?? 'text');
                $cells[$key] = $this->formatCellValue($row[$key] ?? null, $format, $symbol);
            }
            $formattedRows[] = $cells;
        }

        $formattedTotals = [];
        if (is_array($report['totals'] ?? null) && $report['totals'] !== []) {
            foreach ($columns as $col) {
                $key = (string) $col['key'];
                if (! array_key_exists($key, $report['totals'])) {
                    $formattedTotals[$key] = '';

                    continue;
                }
                $raw = $report['totals'][$key];
                $format = (string) ($col['format'] ?? 'text');
                $formattedTotals[$key] = is_string($raw) && ! preg_match('/^[+-]?\d+(?:\.\d+)?$/', trim($raw))
                    ? $raw
                    : $this->formatCellValue($raw, $format, $symbol);
            }
        }

        $orientation = count($columns) >= 7 ? 'landscape' : 'portrait';

        $pdf = Pdf::loadView('reports.report', [
            'business' => $business,
            'branchName' => $branch ? "{$branch->name} ({$branch->code})" : 'Todas las sucursales',
            'generatedBy' => $user?->name ?? 'Sistema',
            'generatedAt' => $generatedAt->format('d/m/Y H:i'),
            'report' => $report,
            'summary' => $formattedSummary,
            'columns' => $columns,
            'rows' => $formattedRows,
            'totals' => $formattedTotals,
            'symbol' => $symbol,
        ])->setPaper('letter', $orientation);

        $filename = $this->buildFilename((string) ($report['type'] ?? 'reporte'), 'pdf');

        return $pdf->download($filename);
    }

    /**
     * Stream any of the 9 commercial reports as an Excel-compatible UTF-8 BOM CSV file.
     *
     * @param  array<string, mixed>  $report
     */
    public function exportExcel(
        array $report,
        Business $business,
        ?Branch $branch,
        ?User $user
    ): StreamedResponse {
        $symbol = (string) ($report['currency']['symbol'] ?? $business->currency_symbol ?? 'C$');
        $generatedAt = CarbonImmutable::now()->format('d/m/Y H:i');
        $branchLabel = $branch ? "{$branch->name} ({$branch->code})" : 'Todas las sucursales';
        $filename = $this->buildFilename((string) ($report['type'] ?? 'reporte'), 'csv');
        $columns = $report['columns'] ?? [];

        return new StreamedResponse(function () use ($report, $business, $branchLabel, $user, $generatedAt, $columns, $symbol): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM so Microsoft Excel preserves Spanish accents and "C$" cleanly
            fwrite($handle, "\xEF\xBB\xBF");

            $this->writeCsvRow($handle, ['TechNiPos — Reporte Comercial']);
            $this->writeCsvRow($handle, ['Comercio', $business->name]);
            $this->writeCsvRow($handle, ['Sucursal', $branchLabel]);
            $this->writeCsvRow($handle, ['Reporte', (string) ($report['title'] ?? '')]);
            if (($report['period']['uses_date_range'] ?? true) === true) {
                $this->writeCsvRow($handle, [
                    'Período',
                    sprintf('%s al %s', (string) ($report['period']['from'] ?? ''), (string) ($report['period']['to'] ?? '')),
                ]);
            } else {
                $this->writeCsvRow($handle, ['Corte', $generatedAt]);
            }
            $this->writeCsvRow($handle, ['Generado por', $user?->name ?? 'Sistema', 'Fecha', $generatedAt]);
            $this->writeCsvRow($handle, []);

            // Summary KPI block
            if (! empty($report['summary'])) {
                $this->writeCsvRow($handle, ['Resumen de Indicadores']);
                foreach ($report['summary'] as $kpi) {
                    $this->writeCsvRow($handle, [
                        (string) ($kpi['label'] ?? ''),
                        $this->formatCellValue($kpi['value'] ?? '', (string) ($kpi['format'] ?? 'text'), $symbol),
                        (string) ($kpi['subvalue'] ?? ''),
                    ]);
                }
                $this->writeCsvRow($handle, []);
            }

            // Column headers
            $this->writeCsvRow($handle, array_map(
                static fn (array $col): string => (string) ($col['label'] ?? ''),
                $columns
            ));

            // Data rows
            foreach ($report['rows'] ?? [] as $row) {
                $csvRow = [];
                foreach ($columns as $col) {
                    $key = (string) $col['key'];
                    $format = (string) ($col['format'] ?? 'text');
                    $csvRow[] = $this->formatCellValue($row[$key] ?? null, $format, $symbol);
                }
                $this->writeCsvRow($handle, $csvRow);
            }

            // Totals row
            if (is_array($report['totals'] ?? null) && $report['totals'] !== []) {
                $totalsRow = [];
                foreach ($columns as $col) {
                    $key = (string) $col['key'];
                    if (! array_key_exists($key, $report['totals'])) {
                        $totalsRow[] = '';

                        continue;
                    }
                    $raw = $report['totals'][$key];
                    $format = (string) ($col['format'] ?? 'text');
                    $totalsRow[] = is_string($raw) && ! preg_match('/^[+-]?\d+(?:\.\d+)?$/', trim($raw))
                        ? $raw
                        : $this->formatCellValue($raw, $format, $symbol);
                }
                $this->writeCsvRow($handle, $totalsRow);
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Format any typed cell value cleanly using pure bcmath helpers (no floats).
     */
    public function formatCellValue(mixed $value, string $format, string $symbol = 'C$'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($format) {
            'currency' => Money::format((string) $value, "{$symbol} ", Money::MONEY_SCALE),
            'quantity' => $this->formatQuantity((string) $value),
            'signed_in' => Money::compare((string) $value, '0', Money::QUANTITY_SCALE) > 0
                ? '+'.$this->formatQuantity((string) $value)
                : '—',
            'signed_out' => Money::compare((string) $value, '0', Money::QUANTITY_SCALE) > 0
                ? '-'.$this->formatQuantity((string) $value)
                : '—',
            'percent' => Money::format((string) $value, '', 1).'%',
            'integer' => number_format((int) $value, 0, '.', ','),
            'datetime' => $this->formatDateTime((string) $value),
            'date' => $this->formatDate((string) $value),
            default => (string) $value,
        };
    }

    private function formatQuantity(string $value): string
    {
        $formatted = Money::format($value, '', Money::QUANTITY_SCALE);
        if (! str_contains($formatted, '.')) {
            return $formatted;
        }

        return rtrim(rtrim($formatted, '0'), '.');
    }

    private function formatDateTime(string $value): string
    {
        try {
            return CarbonImmutable::parse($value)->format('d/m/Y H:i');
        } catch (Throwable) {
            return $value;
        }
    }

    private function formatDate(string $value): string
    {
        try {
            return CarbonImmutable::parse($value)->format('d/m/Y');
        } catch (Throwable) {
            return $value;
        }
    }

    /**
     * @param  resource  $handle
     * @param  list<string>  $row
     */
    private function writeCsvRow($handle, array $row): void
    {
        $sanitized = array_map(fn (string $cell): string => $this->neutralizeCsvFormula($cell), $row);
        fputcsv($handle, $sanitized);
    }

    private function neutralizeCsvFormula(string $cell): string
    {
        if ($cell === '') {
            return '';
        }

        // Allow valid signed numbers and signed quantities (e.g. +12, -5.50, -C$ 10.00)
        if (preg_match('/^[+-]?(?:C\$\s*)?\d/', $cell)) {
            return $cell;
        }

        $firstChar = $cell[0];
        if (in_array($firstChar, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$cell;
        }

        return $cell;
    }

    private function buildFilename(string $type, string $extension): string
    {
        $safeType = preg_replace('/[^a-z0-9_-]/i', '-', strtolower($type)) ?: 'reporte';
        $stamp = CarbonImmutable::now()->format('Ymd-His');

        return "technipos-{$safeType}-{$stamp}.{$extension}";
    }
}
