<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Prueba de que el correo saliente funciona (Configuración y correo:comprobar).
 */
class CorreoDePrueba extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Correo de prueba · '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.correo-de-prueba',
            with: [
                'enviadoPor' => config('mail.default'),
                'fecha' => now()->format('d/m/Y H:i'),
            ],
        );
    }
}
