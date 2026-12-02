<?php

declare(strict_types=1);

namespace SelfUpi\Mail;

use SelfUpi\Core\Config;
use SelfUpi\Core\Logger;

/**
 * Tiny mailer with three drivers:
 *   log  — writes the message to storage/logs (default, zero setup)
 *   mail — PHP's mail()
 *   smtp — direct SMTP over fsockopen, STARTTLS or implicit TLS
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        $driver = Config::string('mail.driver', 'log');

        return match ($driver) {
            'mail' => self::viaMail($to, $subject, $body),
            'smtp' => self::viaSmtp($to, $subject, $body),
            default => self::viaLog($to, $subject, $body),
        };
    }

    private static function viaLog(string $to, string $subject, string $body): bool
    {
        Logger::info('Email (log driver)', ['to' => $to, 'subject' => $subject, 'body' => $body]);

        return true;
    }

    private static function viaMail(string $to, string $subject, string $body): bool
    {
        $from = Config::string('mail.from_address');
        $name = Config::string('mail.from_name');

        $headers = implode("\r\n", [
            'From: ' . self::encodeName($name) . ' <' . $from . '>',
            'Content-Type: text/plain; charset=utf-8',
            'MIME-Version: 1.0',
        ]);

        return @mail($to, self::encodeSubject($subject), $body, $headers);
    }

    private static function viaSmtp(string $to, string $subject, string $body): bool
    {
        $host = Config::string('mail.smtp_host');
        $port = Config::int('mail.smtp_port', 587);
        $secure = Config::string('mail.smtp_secure', 'tls');

        if ($host === '') {
            return self::viaLog($to, $subject, $body);
        }

        $target = ($secure === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
        $socket = @stream_socket_client($target, $errno, $errstr, 15);

        if ($socket === false) {
            Logger::error('SMTP connection failed', ['host' => $host, 'error' => $errstr]);

            return false;
        }

        stream_set_timeout($socket, 15);

        $read = static function () use ($socket): string {
            $data = '';

            while (($line = fgets($socket, 515)) !== false) {
                $data .= $line;

                if (strlen($line) < 4 || $line[3] !== '-') {
                    break;
                }
            }

            return $data;
        };

        $write = static function (string $command) use ($socket, $read): string {
            fwrite($socket, $command . "\r\n");

            return $read();
        };

        $read();
        $from = Config::string('mail.from_address');
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);

        $write('EHLO ' . $domain);

        if ($secure === 'tls') {
            $write('STARTTLS');

            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                Logger::error('SMTP STARTTLS failed', ['host' => $host]);

                return false;
            }

            $write('EHLO ' . $domain);
        }

        $user = Config::string('mail.smtp_user');
        $pass = Config::string('mail.smtp_pass');

        if ($user !== '') {
            $write('AUTH LOGIN');
            $write(base64_encode($user));
            $response = $write(base64_encode($pass));

            if (!str_starts_with($response, '235')) {
                fclose($socket);
                Logger::error('SMTP authentication failed', ['host' => $host]);

                return false;
            }
        }

        $write('MAIL FROM:<' . $from . '>');
        $write('RCPT TO:<' . $to . '>');
        $write('DATA');

        $message = implode("\r\n", [
            'From: ' . self::encodeName(Config::string('mail.from_name')) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeSubject($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=utf-8',
            'Date: ' . gmdate('r'),
            '',
            str_replace("\r\n.", "\r\n..", $body),
            '.',
        ]);

        $response = $write($message);
        $write('QUIT');
        fclose($socket);

        return str_starts_with($response, '250');
    }

    private static function encodeSubject(string $subject): string
    {
        return '=?UTF-8?B?' . base64_encode($subject) . '?=';
    }

    private static function encodeName(string $name): string
    {
        return preg_match('/^[\x20-\x7E]+$/', $name) === 1 ? '"' . addslashes($name) . '"' : self::encodeSubject($name);
    }
}
