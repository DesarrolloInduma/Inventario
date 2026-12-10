<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Etiqueta {{ $hardware->Hw_Serial }}</title>
    <style>
        body { font-family: ui-sans-serif, system-ui, sans-serif; margin: 0; padding: 24px; color: #0f172a; }
        .card { width: 360px; border: 1px solid #e2e8f0; border-radius: 16px; padding: 20px; }
        .serial { font-family: ui-monospace, monospace; font-size: 12px; letter-spacing: .06em; color: #b3072d; font-weight: 700; }
        h1 { font-size: 18px; margin: 6px 0 4px; }
        .meta { font-size: 12px; color: #64748b; margin: 0 0 16px; }
        .qr { display: block; width: 180px; height: 180px; margin: 0 auto 12px; }
        .url { font-size: 10px; word-break: break-all; color: #94a3b8; text-align: center; }
        .actions { margin-top: 16px; }
        @media print {
            .actions { display: none; }
            body { padding: 0; }
            .card { border: none; }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="serial">{{ $hardware->Hw_Serial }}</div>
        <h1>{{ $hardware->Hw_Nombre }}</h1>
        <p class="meta">{{ $hardware->tipo->Nombre ?? 'Equipo' }} · {{ trim(($hardware->modelo?->marca?->Nombre ?? '').' '.($hardware->modelo?->Nombre ?? '')) ?: 'Sin modelo' }}</p>
        <img class="qr" src="{{ $qrSvg }}" alt="QR {{ $hardware->Hw_Serial }}">
        <p class="url">{{ $qrUrl }}</p>
    </div>
    <div class="actions">
        <button onclick="window.print()">Imprimir / PDF</button>
        <a href="{{ route('hardware.show', $hardware->Hw_Serial) }}">Volver al detalle</a>
    </div>
</body>
</html>