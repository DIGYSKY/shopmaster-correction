<?php

final class PhpMailAdapter implements MailerInterface
{
    public function send(string $to, string $subject, string $body, array $headers = []): bool
    {
        $headerLines = ['From: ' . EMAIL_FROM];
        foreach ($headers as $key => $value) {
            if (is_int($key)) {
                $headerLines[] = $value;
            } else {
                $headerLines[] = $key . ': ' . $value;
            }
        }
        return mail($to, $subject, $body, implode("\r\n", $headerLines));
    }
}
