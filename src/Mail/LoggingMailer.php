<?php

final class LoggingMailer implements MailerInterface
{
    public function __construct(private MailerInterface $inner) {}

    public function send(string $to, string $subject, string $body, array $headers = []): bool
    {
        $ok = $this->inner->send($to, $subject, $body, $headers);
        if (!$ok) {
            logErreur('Échec envoi email', $to . ' | ' . $subject);
        }
        return $ok;
    }
}
