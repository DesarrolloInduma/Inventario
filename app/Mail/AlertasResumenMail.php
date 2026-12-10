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
            markdown: 'emails.alertas-resumen',
            with: [
                'resumen' => $this->resumen,
            ],
        );
    }
}
