<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $report['title'] ?? 'Reporte Comercial' }} — TechNiPos</title>
    <style>
        @page {
            margin: 16mm 14mm 18mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5pt;
            color: #272D2A;
            line-height: 1.4;
        }

        .top-accent {
            height: 4px;
            background-color: #193B32;
            margin-bottom: 12px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border-bottom: 1px solid #D6D1C6;
            padding-bottom: 10px;
        }

        .header-table td {
            vertical-align: top;
            padding-bottom: 10px;
        }

        .brand-kicker {
            font-size: 7.5pt;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: #193B32;
            font-weight: bold;
            margin-bottom: 3px;
        }

        .report-title {
            font-size: 15pt;
            font-weight: bold;
            color: #193B32;
            margin: 0 0 3px 0;
        }

        .report-subtitle {
            font-size: 8pt;
            color: #5B635F;
            margin: 0;
        }

        .meta-box {
            text-align: right;
            font-size: 7.8pt;
            color: #4A524E;
        }

        .meta-box strong {
            color: #272D2A;
        }

        .kpi-strip {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            background-color: #F4F1E9;
            border-top: 1px solid #D6D1C6;
            border-bottom: 1px solid #D6D1C6;
        }

        .kpi-strip td {
            padding: 8px 10px;
            border-right: 1px solid #DFDAD0;
            vertical-align: top;
        }

        .kpi-strip td:last-child {
            border-right: none;
        }

        .kpi-label {
            font-size: 6.8pt;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #5B635F;
            margin-bottom: 3px;
        }

        .kpi-value {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 11pt;
            font-weight: bold;
            color: #193B32;
            margin-bottom: 2px;
        }

        .kpi-sub {
            font-size: 7pt;
            color: #6B736E;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }

        .data-table thead th {
            background-color: #193B32;
            color: #F4F1E9;
            font-size: 7pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            padding: 6px 6px;
            border-bottom: 2px solid #122B24;
            white-space: nowrap;
        }

        .data-table tbody td {
            padding: 5px 6px;
            border-bottom: 1px solid #E3DFD5;
            font-size: 7.8pt;
            vertical-align: middle;
        }

        .data-table tbody tr:nth-child(even) {
            background-color: #FAF9F5;
        }

        .data-table tfoot td {
            padding: 6px 6px;
            border-top: 1.5px solid #193B32;
            border-bottom: 1.5px solid #193B32;
            background-color: #F4F1E9;
            font-weight: bold;
            font-size: 8pt;
            color: #193B32;
        }

        .text-left { text-align: left; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }

        .mono {
            font-family: DejaVu Sans Mono, monospace;
            white-space: nowrap;
        }

        .signed-in {
            color: #1E6B47;
            font-weight: bold;
        }

        .signed-out {
            color: #B43434;
            font-weight: bold;
        }

        .empty-note {
            padding: 20px;
            text-align: center;
            color: #6B736E;
            border: 1px dashed #D6D1C6;
            background-color: #FAF9F5;
            margin-top: 10px;
        }

        .footer {
            position: fixed;
            bottom: -10mm;
            left: 0;
            right: 0;
            border-top: 1px solid #DFDAD0;
            padding-top: 5px;
            font-size: 7pt;
            color: #6B736E;
        }

        .footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .page-num:after {
            content: "Página " counter(page);
        }
    </style>
</head>
<body>
    <div class="top-accent"></div>

    @yield('content')

    <div class="footer">
        <table class="footer-table">
            <tr>
                <td class="text-left">TechNiPos · {{ $business->name }} · Documento generado el {{ $generatedAt }}</td>
                <td class="text-right"><span class="page-num"></span></td>
            </tr>
        </table>
    </div>
</body>
</html>
