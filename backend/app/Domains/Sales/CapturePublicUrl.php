<?php

namespace App\Domains\Sales;

final class CapturePublicUrl
{
    public static function base(): string
    {
        $url = rtrim((string) config('payments.capture_public_url'), '/');
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        $privateIpv4 = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            && preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.)/', $host);
        abort_unless($parts && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['query']) && ! isset($parts['fragment'])
            && ($parts['path'] ?? '') === '' && ! in_array($host, ['', 'localhost', '127.0.0.1', '::1'], true)
            && (($parts['scheme'] ?? '') === 'https' || (($parts['scheme'] ?? '') === 'http' && $privateIpv4 && app()->environment('local', 'testing'))),
            409, 'Configura NEXORA_CAPTURE_URL con una URL HTTPS accesible desde el telefono o una IPv4 privada de desarrollo.');

        return $url;
    }
}
