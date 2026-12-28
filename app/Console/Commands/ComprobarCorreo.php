<?php

namespace App\Console\Commands;

use App\Mail\CorreoDePrueba;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Throwable;

#[Signature('correo:comprobar {para : Correo al que se envía la prueba}')]
#[Description('Envía un correo de prueba en el momento (sin la cola) y muestra el error si falla')]
class ComprobarCorreo extends Command
{
    public function handle(): int
    {
        $para = (string) $this->argument('para');

        if (Validator::make(['para' => $para], ['para' => ['email']])->fails()) {
            $this->error("{$para} no es un correo válido.");

            return self::FAILURE;
        }

        $this->line('Enviando por «'.config('mail.default').'» desde '.config('mail.from.address').'…');

        try {
            Mail::to($para)->send(new CorreoDePrueba);
        } catch (Throwable $e) {
            $this->error('No salió: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Correo de prueba enviado a {$para}.");

        return self::SUCCESS;
    }
}
