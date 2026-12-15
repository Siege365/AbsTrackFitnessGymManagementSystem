<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class SafeImageFetcher
{
    private const MAX_BYTES = 5 * 1024 * 1024; // 5 MB

    /**
     * Safely download a remote image URL with SSRF, redirect, TLS, size, and image-byte validation.
     *
     * @return string|false Raw verified image bytes or false if blocked/invalid.
     */
    public static function fetch(string $url): string|false
    {
        if (!self::isSafePublicUrl($url)) {
            return false;
        }

        try {
            $response = Http::timeout(10)
                ->withOptions([
                    'allow_redirects' => false,
                    'verify'          => true,
                ])
                ->withHeaders([
                    'User-Agent' => 'AbsTrack-MediaFetcher/1.0',
                    'Accept'     => 'image/jpeg,image/png,image/gif,image/webp',
                ])
                ->get($url);

            if (!$response->successful()) {
                return false;
            }

            $body = $response->body();
            if ($body === '' || strlen($body) > self::MAX_BYTES) {
                return false;
            }

            // Confirm actual binary payload is a valid raster image
            $imageInfo = @getimagesizefromstring($body);
            if ($imageInfo === false) {
                return false;
            }

            $allowedTypes = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP];
            if (!in_array($imageInfo[2] ?? 0, $allowedTypes, true)) {
                return false;
            }

            return $body;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Validate scheme, host, and ensure every resolved IP is public (blocks localhost, LAN, and cloud metadata IPs).
     */
    public static function isSafePublicUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if (!empty($parsed['user']) || !empty($parsed['pass'])) {
            return false;
        }

        $host = strtolower(trim($parsed['host'], '[]'));
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        // If host is an IP literal, validate directly
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        // Resolve DNS and reject if ANY resolved IP is private/reserved/loopback
        $ips = @gethostbynamel($host);
        if (empty($ips)) {
            return false;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}

