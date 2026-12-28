<?php

namespace App\Mail;

use App\Models\OrdenTrabajo;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso al cliente de que sus instrumentos entraron al laboratorio, con el
 * código de rastreo de la orden (RF-04).
 */
class OrdenRecibida extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public OrdenTrabajo $orden)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Recibimos sus instrumentos · {$this->orden->codigo}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.orden-recibida',
            with: [
                'items' => $this->orden->items()->with('instrumento')->get(),
            ],
        );
    }
}
