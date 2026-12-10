<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AlertasResumenMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string,mixed>  $resumen
     */
    public function __construct(public array $resumen)
    {
    }

    public function envelope(): Envelope
    {
        $total = (int) ($this->resumen['total'] ?? 0);

        return new Envelope(
            subject: "[Inventario INDUMA] {$total} alerta(s) activas",
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->buildHtml(),
        );
    }

    private function buildHtml(): string
    {
        $total = (int) ($this->resumen['total'] ?? 0);
        $criticas = (int) ($this->resumen['criticas'] ?? 0);
        $avisos = (int) ($this->resumen['avisos'] ?? 0);
        $items = collect($this->resumen['items'] ?? [])->take(40);

        $rows = $items->map(function (array $item) {
            $sev = $item['severidad'] === 'critica' ? 'Crítica' : 'Aviso';
            $serial = e($item['serial'] ?? '');
            $titulo = e($item['titulo'] ?? '');
            $detalle = e($item['detalle'] ?? '');

            return "<tr><td style='padding:6px 8px;border-bottom:1px solid #e2e8f0'>{$sev}</td>"
                ."<td style='padding:6px 8px;border-bottom:1px solid #e2e8f0'><code>{$serial}</code></td>"
                ."<td style='padding:6px 8px;border-bottom:1px solid #e2e8f0'><strong>{$titulo}</strong><br><span style='color:#64748b'>{$detalle}</span></td></tr>";
        })->implode('');

        return '<div style="font-family:Segoe UI,Arial,sans-serif;color:#0f172a">'
            .'<h2 style="margin:0 0 8px">Centro de alertas · Inventario INDUMA</h2>'
            ."<p style='margin:0 0 16px;color:#475569'>{$total} alerta(s): {$criticas} crítica(s), {$avisos} aviso(s).</p>"
            .'<table style="width:100%;border-collapse:collapse;font-size:14px">'
            .'<thead><tr style="background:#f8fafc;text-align:left">'
            .'<th style="padding:8px">Severidad</th><th style="padding:8px">Serial</th><th style="padding:8px">Detalle</th>'
            .'</tr></thead><tbody>'.$rows.'</tbody></table>'
            .'<p style="margin-top:16px;font-size:12px;color:#94a3b8">Revise el centro de alertas en la aplicación para el listado completo.</p>'
            .'</div>';
    }
}
