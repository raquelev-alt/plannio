<?php

namespace App\Messaging;

use Illuminate\Support\Facades\Mail;

/**
 * Envía por el «mailer» configurado en MAIL_MAILER: Mailpit (smtp) en desarrollo; en producción Elastic Email
 * por SMTP, o SES/otro cambiando solo variables de entorno. Ningún controlador llama a un proveedor directamente.
 */
final class LaravelMailProvider implements MailProvider
{
    public function send(string $to, string $subject, string $text, ?string $tenantId = null): ?string
    {
        $sent = Mail::raw($text, fn ($m) => $m->to($to)->subject($subject));

        return $sent?->getMessageId();
    }
}
