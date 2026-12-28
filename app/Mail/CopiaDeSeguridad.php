<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Number;

/**
 * La copia de seguridad más reciente, adjunta si cabe en el correo.
 */
class CopiaDeSeguridad extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $disco,
        public string $ruta,
        public string $fecha,
        public float $bytes,
        public bool $adjuntar,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Copia de seguridad del '.$this->fecha.' · '.config('app.name'),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.copia-de-seguridad',
            with: [
                'tamano' => Number::fileSize($this->bytes, precision: 1),
                'archivo' => basename($this->ruta),
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        if (! $this->adjuntar) {
            return [];
        }

        return [
            Attachment::fromStorageDisk($this->disco, $this->ruta)
                ->as(basename($this->ruta))
                ->withMime('application/zip'),
        ];
    }
}
