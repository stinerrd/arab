<?php

declare(strict_types=1);

namespace Arab\Audio;

/**
 * Как отдать звук из базы: целиком (200), куском по Range (206), «не
 * изменилось» (304) или «такого куска нет» (416). Без Range Safari звук не
 * играет. Поддерживается один диапазон; несколько через запятую или
 * непонятный заголовок — отдаётся весь файл, это RFC 9110 разрешает.
 *
 * Содержимое за адресом не меняется никогда (ключ синтеза — хеш текста,
 * запись носителя не правится), поэтому кеш браузера — на год.
 */
final class AudioResponse
{
    public const CACHE_CONTROL = 'private, max-age=31536000, immutable';

    /**
     * @param string $etag без кавычек
     * @return array{status: int, offset: int, length: int, headers: array<string, string>}
     *     offset/length — какой кусок тела отдать; length 0 — без тела
     */
    public static function plan(int $size, string $etag, ?string $range, ?string $ifRange = null, ?string $ifNoneMatch = null): array
    {
        $quoted = '"' . $etag . '"';
        $headers = [
            'Content-Type' => 'audio/mpeg',
            'Accept-Ranges' => 'bytes',
            'ETag' => $quoted,
            'Cache-Control' => self::CACHE_CONTROL,
        ];

        if ($ifNoneMatch !== null && self::matchesEtag($ifNoneMatch, $etag)) {
            return ['status' => 304, 'offset' => 0, 'length' => 0, 'headers' => $headers];
        }

        if ($ifRange !== null && trim($ifRange) !== $quoted) {
            $range = null;
        }

        $bounds = $range === null ? null : self::parse($range, $size);

        if ($bounds === false) {
            return [
                'status' => 416,
                'offset' => 0,
                'length' => 0,
                'headers' => $headers + ['Content-Range' => "bytes */{$size}", 'Content-Length' => '0'],
            ];
        }

        if ($bounds === null) {
            return ['status' => 200, 'offset' => 0, 'length' => $size, 'headers' => $headers + ['Content-Length' => (string) $size]];
        }

        [$start, $end] = $bounds;

        return [
            'status' => 206,
            'offset' => $start,
            'length' => $end - $start + 1,
            'headers' => $headers + [
                'Content-Range' => "bytes {$start}-{$end}/{$size}",
                'Content-Length' => (string) ($end - $start + 1),
            ],
        ];
    }

    /**
     * Range: bytes=a-b | a- | -n.
     *
     * @return array{int, int}|false|null [начало, конец] включительно;
     *     false — диапазон за концом файла (416); null — заголовок не понят
     *     или диапазонов несколько: отдать весь файл
     */
    public static function parse(string $header, int $size): array|false|null
    {
        if (preg_match('/^\s*bytes\s*=\s*(\d*)\s*-\s*(\d*)\s*$/i', $header, $m) !== 1 || ($m[1] === '' && $m[2] === '')) {
            return null;
        }

        if ($m[1] === '') {
            $suffix = (int) $m[2];

            if ($suffix === 0 || $size === 0) {
                return false;
            }

            return [max(0, $size - $suffix), $size - 1];
        }

        $start = (int) $m[1];

        if ($m[2] !== '' && (int) $m[2] < $start) {
            return null;
        }

        $end = $m[2] === '' ? $size - 1 : (int) $m[2];

        if ($start >= $size) {
            return false;
        }

        return [$start, min($end, $size - 1)];
    }

    private static function matchesEtag(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $candidate = trim($candidate);

            if ($candidate === '*' || preg_replace('#^W/#', '', $candidate) === '"' . $etag . '"') {
                return true;
            }
        }

        return false;
    }
}
