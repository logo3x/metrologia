<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Envía el correo por Microsoft Graph (`/users/{buzón}/sendMail`) con una
 * aplicación de Entra ID que tiene el permiso de aplicación Mail.Send.
 * Sin SMTP: Microsoft 365 lo tiene apagado por defecto. Graph admite
 * adjuntos de hasta 3 MB en una sola llamada; por eso la copia de
 * seguridad no se adjunta si pesa más.
 */
class MicrosoftGraphTransport extends AbstractTransport
{
    public const GRAPH = 'https://graph.microsoft.com/v1.0';

    /**
     * @param  string  $buzon  Correo del buzón que envía (el remitente).
     */
    public function __construct(
        private string $tenant,
        private string $clientId,
        private string $clientSecret,
        private string $buzon,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $correo = MessageConverter::toEmail($message->getOriginalMessage());

        $mensaje = [
            'subject' => (string) $correo->getSubject(),
            'body' => $correo->getHtmlBody() !== null
                ? ['contentType' => 'HTML', 'content' => (string) $correo->getHtmlBody()]
                : ['contentType' => 'Text', 'content' => (string) $correo->getTextBody()],
            'toRecipients' => $this->destinatarios($correo->getTo()),
            'ccRecipients' => $this->destinatarios($correo->getCc()),
            'bccRecipients' => $this->destinatarios($correo->getBcc()),
            'replyTo' => $this->destinatarios($correo->getReplyTo()),
            'attachments' => array_map(fn (DataPart $adjunto) => [
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $adjunto->getFilename() ?? 'adjunto',
                'contentType' => $adjunto->getContentType(),
                'contentBytes' => base64_encode($adjunto->getBody()),
            ], $correo->getAttachments()),
        ];

        $respuesta = Http::withToken($this->token())
            ->acceptJson()
            ->timeout(60)
            ->post(self::GRAPH.'/users/'.rawurlencode($this->buzon).'/sendMail', [
                'message' => $mensaje,
                'saveToSentItems' => false,
            ]);

        if (! $respuesta->successful()) {
            throw new RuntimeException('Microsoft Graph rechazó el correo ('.$respuesta->status().'): '.($respuesta->json('error.message') ?? $respuesta->body()));
        }
    }

    /** Token de aplicación (client credentials), guardado hasta un minuto antes de vencer. */
    private function token(): string
    {
        $clave = 'graph-token:'.sha1($this->tenant.'|'.$this->clientId);

        if ($token = Cache::get($clave)) {
            return $token;
        }

        $respuesta = Http::asForm()
            ->timeout(30)
            ->post("https://login.microsoftonline.com/{$this->tenant}/oauth2/v2.0/token", [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ]);

        if (! $respuesta->successful() || ! $respuesta->json('access_token')) {
            throw new RuntimeException('No se pudo obtener el token de Microsoft Graph: '.($respuesta->json('error_description') ?? $respuesta->status()));
        }

        Cache::put($clave, $respuesta->json('access_token'), max(60, (int) $respuesta->json('expires_in', 3600) - 60));

        return $respuesta->json('access_token');
    }

    /**
     * @param  list<Address>  $direcciones
     * @return list<array{emailAddress: array{address: string, name?: string}}>
     */
    private function destinatarios(array $direcciones): array
    {
        return array_map(fn (Address $d) => ['emailAddress' => array_filter([
            'address' => $d->getAddress(),
            'name' => $d->getName(),
        ])], $direcciones);
    }

    public function __toString(): string
    {
        return 'graph';
    }
}
