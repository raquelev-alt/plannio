<?php

namespace App\Messaging;

/** MSG-01 · Correo de la plataforma con proveedor intercambiable (Elastic Email, SMTP, SES, Brevo). */
interface MailProvider
{
    /** @return string|null id del mensaje en el proveedor, si lo entrega */
    public function send(string $to, string $subject, string $text, ?string $tenantId = null): ?string;
}
