<?php

namespace App\Mail;

use App\Models\Certificado;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Aviso al cliente de equipos cuya calibración vence pronto o ya venció
 * (RF-13). Un solo correo por destinatario con todos sus equipos.
 */
class VencimientoDeCalibracion extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    /** @param  list<int>  $certificadoIds */
    public function __construct(public array $certificadoIds) {}

    public function envelope(): Envelope
    {
        $certificados = $this->certificados();
        $vencidos = $certificados->filter(fn (Certificado $c) => $c->diasParaVencer() < 0)->count();

        return new Envelope(subject: ($vencidos > 0 ? 'Calibración vencida de sus equipos' : 'Próxima calibración de sus equipos').' · '.config('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.vencimiento-calibracion', with: ['certificados' => $this->certificados()]);
    }

    /** @return Collection<int, Certificado> */
    private function certificados()
    {
        return Certificado::query()->with(['instrumento', 'cliente'])->whereKey($this->certificadoIds)->orderBy('vigente_hasta')->get();
    }
}
