@extends('reports.layout')

@section('content')
    <table class="header-table">
        <tr>
            <td style="width: 62%;">
                <div class="brand-kicker">TechNiPos · Gestión Comercial</div>
                <h1 class="report-title">{{ $report['title'] }}</h1>
                <p class="report-subtitle">{{ $report['subtitle'] }}</p>
            </td>
            <td style="width: 38%;" class="meta-box">
                <div><strong>Comercio:</strong> {{ $business->name }}</div>
                @if (!empty($business->tax_id))
                    <div><strong>RUC / ID:</strong> <span class="mono">{{ $business->tax_id }}</span></div>
                @endif
                <div><strong>Sucursal:</strong> {{ $branchName }}</div>
                @if (($report['period']['uses_date_range'] ?? true) === true)
                    <div>
                        <strong>Período:</strong>
                        <span class="mono">{{ $report['period']['from'] }}</span> al
                        <span class="mono">{{ $report['period']['to'] }}</span>
                    </div>
                @else
                    <div><strong>Fecha de corte:</strong> <span class="mono">{{ $generatedAt }}</span></div>
                @endif
                <div><strong>Generado por:</strong> {{ $generatedBy }}</div>
            </td>
        </tr>
    </table>

    @if (!empty($summary))
        <table class="kpi-strip">
            <tr>
                @foreach ($summary as $kpi)
                    <td style="width: {{ round(100 / max(1, count($summary)), 2) }}%;">
                        <div class="kpi-label">{{ $kpi['label'] }}</div>
                        <div class="kpi-value">{{ $kpi['value'] }}</div>
                        @if (!empty($kpi['subvalue']))
                            <div class="kpi-sub">{{ $kpi['subvalue'] }}</div>
                        @endif
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    @if (empty($rows))
        <div class="empty-note">
            No se encontraron registros para los filtros seleccionados en este reporte.
        </div>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    @foreach ($columns as $col)
                        @php
                            $align = $col['align'] ?? 'left';
                        @endphp
                        <th class="text-{{ $align }}">{{ $col['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($columns as $col)
                            @php
                                $key = $col['key'];
                                $align = $col['align'] ?? 'left';
                                $fmt = $col['format'] ?? 'text';
                                $isMono = in_array($fmt, ['currency', 'quantity', 'signed_in', 'signed_out', 'percent', 'integer', 'mono', 'date', 'datetime'], true);
                                $val = $row[$key] ?? '—';
                                $extraClass = '';
                                if ($fmt === 'signed_in' && $val !== '—') {
                                    $extraClass = ' signed-in';
                                } elseif ($fmt === 'signed_out' && $val !== '—') {
                                    $extraClass = ' signed-out';
                                }
                            @endphp
                            <td class="text-{{ $align }}{{ $isMono ? ' mono' : '' }}{{ $extraClass }}">
                                {{ $val }}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
            @if (!empty($totals))
                <tfoot>
                    <tr>
                        @foreach ($columns as $col)
                            @php
                                $key = $col['key'];
                                $align = $col['align'] ?? 'left';
                                $fmt = $col['format'] ?? 'text';
                                $isMono = in_array($fmt, ['currency', 'quantity', 'signed_in', 'signed_out', 'percent', 'integer'], true);
                            @endphp
                            <td class="text-{{ $align }}{{ $isMono ? ' mono' : '' }}">
                                {{ $totals[$key] ?? '' }}
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif
@endsection
