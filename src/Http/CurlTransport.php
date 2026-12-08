<?php

declare(strict_types=1);

namespace NodecodeAi\Http;

use NodecodeAi\Exception\TransportException;

/**
 * Dependency-free PHP cURL HTTP transport with strict TLS verification,
 * HTTP/HTTPS protocol restriction, and redirect refusal.
 */
final class CurlTransport implements HttpTransportInterface
{
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutSeconds = 60
    ): HttpResponse {
        if (!function_exists('curl_init')) {
            throw new TransportException('PHP cURL extension (ext-curl) is required by Nodecode AI.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new TransportException('Failed to initialize cURL session.');
        }

        $responseHeaders = [];
        $formattedHeaders = [];
        foreach ($headers as $name => $value) {
            $formattedHeaders[] = $name . ': ' . $value;
        }

        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT => min(15, max(3, $timeoutSeconds)),
            CURLOPT_TIMEOUT => max(5, $timeoutSeconds),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => $formattedHeaders,
            CURLOPT_USERAGENT => 'OmekaS-NodecodeAi/1.0.0',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                $len = strlen($headerLine);
                $parts = explode(':', $headerLine, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return $len;
            },
        ];

        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'http,https';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);
        $rawBody = curl_exec($ch);

        if ($rawBody === false) {
            $error = curl_error($ch);
            $errno = curl_errno($ch);
            unset($ch);
            throw new TransportException(sprintf('HTTP transport error (%d): %s', $errno, $error));
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        unset($ch);

        return new HttpResponse($statusCode, (string) $rawBody, $responseHeaders);
    }
}
