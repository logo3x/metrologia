<?php

namespace App\Mail;

use App\Support\Acreditacion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Aviso a administración: la acreditación ONAC está por vencer o venció. */
class AcreditacionPorVencer extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        $dias = Acreditacion::diasParaVencer();

        return new Envelope(subject: ($dias !== null && $dias < 0
            ? 'Acreditación ONAC vencida'
            : 'Acreditación ONAC por vencer').' · '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.acreditacion-por-vencer',
            with: [
                'numero' => Acreditacion::numero(),
                'norma' => Acreditacion::norma(),
                'vencimiento' => Acreditacion::vencimiento(),
                'dias' => Acreditacion::diasParaVencer(),
            ],
        );
    }
}
