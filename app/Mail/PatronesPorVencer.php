<?php

namespace App\Mail;

use App\Models\Patron;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Lista de patrones vencidos o por vencer (RF-07). */
class PatronesPorVencer extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  list<int>  $patronIds */
    public function __construct(public array $patronIds) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Patrones vencidos o por vencer · '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.patrones-por-vencer',
            with: ['patrones' => Patron::query()->whereKey($this->patronIds)->orderBy('fecha_vencimiento')->get()],
        );
    }
}
