<?php

namespace App\Mail;

use App\Models\RegistroPendiente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Illuminate\Queue\SerializesModels;

class CodigoRegistroMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $codigo,
        private int $registroId,
        private string $codigoHash,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Confirma tu correo - ¿Qué Preparamos?',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.codigo-registro',
        );
    }

    public function send($mailer): ?SentMessage
    {
        $solicitud = RegistroPendiente::find($this->registroId);

        if (! $solicitud
            || $solicitud->codigo_expira_en->lessThanOrEqualTo(now())
            || $solicitud->intentos >= RegistroPendiente::MAX_INTENTOS
            || ! hash_equals($solicitud->codigo_hash, $this->codigoHash)) {
            return null;
        }

        return parent::send($mailer);
    }
}
