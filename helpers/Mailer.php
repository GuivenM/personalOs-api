<?php
declare(strict_types=1);

namespace Helpers;

/** Sends plain-text emails with PHP's built-in mail(). */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $to = str_replace(["\r", "\n"], '', $to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;

        $from = str_replace(["\r", "\n", '<', '>'], '', (string)(CFG['mail']['from'] ?? ''));
        $name = str_replace(["\r", "\n", '<', '>'], '', (string)(CFG['mail']['name'] ?? 'Personal OS'));

        $headers = [
            'From: ' . self::encode($name) . " <$from>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];

        $ok = @mail($to, self::encode(str_replace(["\r", "\n"], ' ', $subject)), $body, implode("\r\n", $headers));
        if (!$ok) error_log('Mailer: mail() failed for ' . $to);
        return $ok;
    }

    /** RFC 2047 encoding so accents survive in headers. */
    private static function encode(string $text): string
    {
        return preg_match('/[^\x20-\x7E]/', $text) ? '=?UTF-8?B?' . base64_encode($text) . '?=' : $text;
    }
}
