<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Etiquetas QR · {{ $labels->count() }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", system-ui, sans-serif; margin: 0; padding: 16px; color: #0f172a; background: #f8fafc; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 14px; }
        .toolbar p { margin: 0; font-size: 13px; color: #475569; }
        .toolbar button, .toolbar a { font: inherit; font-size: 13px; font-weight: 700; border-radius: 10px; padding: 8px 12px; text-decoration: none; }
        .toolbar button { border: 0; background: #0f766e; color: #fff; cursor: pointer; }
        .toolbar a { border: 1px solid #cbd5e1; color: #334155; background: #fff; }
        .sheet {
            display: grid;
            grid-template-columns: repeat(4, 46mm);
            gap: 2.5mm;
            width: 190mm;
            margin: 0 auto;
            background: #fff;
            padding: 4mm;
        }
        .label {
            display: flex;
            align-items: center;
            gap: 1.5mm;
            width: 46mm;
            height: 24mm;
            padding: 1.2mm;
            border: 0.25mm dashed #94a3b8;
            overflow: hidden;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .qr { width: 20mm; height: 20mm; flex: 0 0 20mm; }
        .text { min-width: 0; }
        .serial { margin: 0; font-family: ui-monospace, monospace; font-size: 7pt; font-weight: 800; letter-spacing: 0; color: #9f1239; line-height: 1.15; overflow-wrap: anywhere; }
        .nombre { margin: 1mm 0 0; font-size: 7pt; font-weight: 700; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
        .meta { margin: 0.6mm 0 0; font-size: 6pt; color: #64748b; line-height: 1.15; max-height: 2.4em; overflow: hidden; }
        @page { size: A4; margin: 8mm; }
        @media print {
            body { padding: 0; background: #fff; }
            .toolbar { display: none; }
            .sheet { padding: 0; width: auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Imprimir / PDF</button>
        <a href="{{ $volver }}">Volver</a>
        <p>{{ $labels->count() }} etiqueta(s) en esta hoja. Cabem unas 32 por página A4. Recorte por la línea punteada.</p>
    </div>
    <div class="sheet">
        @foreach($labels as $label)
            <article class="label">
                <img class="qr" src="{{ $label['qrSvg'] }}" alt="QR {{ $label['serial'] }}">
                <div class="text">
                    <p class="serial">{{ $label['serial'] }}</p>
                    <p class="nombre">{{ $label['nombre'] }}</p>
                    <p class="meta">{{ $label['meta'] }}</p>
                </div>
            </article>
        @endforeach
    </div>
</body>
</html>
