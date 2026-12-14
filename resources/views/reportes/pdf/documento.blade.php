<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $result->titulo }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        .brand { font-size: 16px; font-weight: bold; letter-spacing: 1px; color: #b3072d; margin: 0; }
        .sub { color: #64748b; font-size: 9px; margin: 2px 0 10px; }
        h1 { font-size: 14px; margin: 0 0 6px; }
        .meta td { padding: 2px 8px 2px 0; vertical-align: top; }
        .filters { margin: 8px 0 12px; padding: 6px 8px; background: #f8fafc; border: 1px solid #e2e8f0; }
        .summary { margin-bottom: 10px; }
        .summary span { display: inline-block; margin-right: 14px; }
        table.grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.grid th, table.grid td { border: 1px solid #cbd5e1; padding: 4px 5px; text-align: left; vertical-align: top; }
        table.grid th { background: #f1f5f9; font-size: 9px; }
        .trunc { margin: 8px 0; padding: 6px 8px; background: #fff7ed; border: 1px solid #fdba74; color: #9a3412; }
        .section { margin-top: 14px; }
        .section h2 { font-size: 11px; margin: 0 0 6px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        .footer { position: fixed; bottom: -10px; left: 0; right: 0; font-size: 8px; color: #94a3b8; text-align: center; }
    </style>
</head>
<body>
    <p class="brand">INDUMA</p>
    <p class="sub">Sistema de Gestión de Activos Tecnológicos · S.A.S.</p>
    <h1>{{ $result->titulo }}</h1>

    <table class="meta">
        <tr>
            <td><strong>Fecha:</strong> {{ $generado->timezone('America/Bogota')->format('d/m/Y H:i') }} (America/Bogota)</td>
            <td><strong>Usuario:</strong> {{ $usuario }}</td>
        </tr>
    </table>

    @if(!empty($result->appliedFilters))
        <div class="filters">
            <strong>Filtros aplicados:</strong>
            @foreach($result->appliedFilters as $label => $valor)
                {{ $label }}={{ $valor }}@if(!$loop->last); @endif
            @endforeach
        </div>
    @else
        <p class="sub">Sin filtros adicionales.</p>
    @endif

    @if(!empty($result->summary))
        <div class="summary">
            @foreach($result->summary as $k => $v)
                <span><strong>{{ $k }}:</strong> {{ $v }}</span>
            @endforeach
        </div>
    @endif

    @if($result->truncated)
        <div class="trunc">
            Aviso: el detalle se truncó. Mostrando {{ count($result->rows) }} de {{ $result->totalMatched }} fila(s)
            (límite {{ $result->rowLimit }}). Refine filtros o solicite a TI elevar REPORTES_MAX_ROWS.
        </div>
    @endif

    @foreach($result->sections as $section)
        <div class="section">
            <h2>{{ $section['titulo'] }}</h2>
            <table class="grid">
                <thead><tr><th>Concepto</th><th>Valor</th></tr></thead>
                <tbody>
                    @foreach($section['filas'] as [$concepto, $valor])
                        <tr><td>{{ $concepto }}</td><td>{{ $valor }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach

    @if(!empty($result->headers))
        <table class="grid">
            <thead>
                <tr>
                    @foreach($result->headers as $h)
                        <th>{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($result->rows as $row)
                    <tr>
                        @foreach($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ max(1, count($result->headers)) }}">Sin registros para los filtros indicados.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <div class="footer">
        INDUMA · {{ $result->titulo }} · Página <span class="pagenum"></span>
    </div>
    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_text(280, 820, "Pagina {PAGE_NUM} de {PAGE_COUNT}", null, 8, array(0.58,0.64,0.72));
        }
    </script>
</body>
</html>
