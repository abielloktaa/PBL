<?php
// Helper URL media (mendukung URL penuh Cloudinary dan fallback path lokal sementara)

if (!defined('MEDIA_HERO_GALON_URL')) {
    define('MEDIA_HERO_GALON_URL', 'https://res.cloudinary.com/ixi2liig/image/upload/v1797934613/pbl/assets/galon.webp');
}

function media_has_image($value): bool
{
    if (!is_string($value)) {
        return false;
    }
    $trimmed = trim($value);
    if ($trimmed === '' || stripos($trimmed, 'dummy') !== false) {
        return false;
    }
    return true;
}

function media_url($value, string $local_prefix = '../poto/', string $transform = ''): string
{
    if (!media_has_image($value)) {
        return '';
    }
    $trimmed = trim((string) $value);
    if (preg_match('#^https?://#i', $trimmed) === 1) {
        $transform = trim($transform, '/');
        if ($transform !== '' && strpos($trimmed, 'res.cloudinary.com/') !== false && strpos($trimmed, '/upload/') !== false) {
            return preg_replace('#/upload/(?!' . preg_quote($transform, '#') . '/)#', '/upload/' . $transform . '/', $trimmed, 1);
        }
        return $trimmed;
    }
    return rtrim($local_prefix, '/') . '/' . ltrim($trimmed, '/');
}
