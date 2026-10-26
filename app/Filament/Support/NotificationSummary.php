<?php

namespace App\Filament\Support;

use Illuminate\Support\Str;

/** A text-only presentation of both existing and newly delivered notifications. */
final class NotificationSummary
{
    public static function message(array $data): string
    {
        $title = self::text($data['title'] ?? '');
        $body = self::text($data['body'] ?? '');

        // Keep row counts and failures without repeating the export title and body.
        if (preg_match('/^Export(.*?) selesai, ([\d,.]+) baris berhasil diekspor\.(?: ([\d,.]+) baris gagal diekspor\.)?$/u', $body, $matches)) {
            return 'Ekspor'.$matches[1].' selesai · '.$matches[2].' baris'
                .(isset($matches[3]) ? ' · '.$matches[3].' gagal' : '');
        }

        $message = $body === '' ? $title : ($title === '' || Str::startsWith($body, rtrim($title, '.')) ? $body : rtrim($title, '.').'. '.$body);

        return Str::limit($message ?: 'Notifikasi baru', 160, preserveWords: true);
    }

    public static function destination(array $data): ?string
    {
        // An explicit destination takes precedence over legacy action links.
        $candidates = [$data['url'] ?? null, data_get($data, 'viewData.url')];
        self::collectLinks($data['actions'] ?? [], $candidates);

        foreach ($candidates as $url) {
            if (! self::isInternalUrl($url)) {
                continue;
            }

            $parts = parse_url($url);

            $path = rawurldecode($parts['path'] ?? '');
            if (preg_match('~/(?:exports|imports)/[^/]+/(?:failed-rows/)?download(?:/|$)~i', $path)
                || preg_match('~\.(?:csv|xlsx?|pdf|zip)$~i', $path)) {
                continue;
            }

            return $url;
        }

        return null;
    }

    /** Preserve native export/import downloads without making the message itself a download link. */
    public static function downloads(array $data): array
    {
        $candidates = [$data['url'] ?? null, data_get($data, 'viewData.url')];
        self::collectLinks($data['actions'] ?? [], $candidates, includeDownloads: true);
        $links = [];
        foreach ($candidates as $url) {
            if (! self::isInternalUrl($url)) {
                continue;
            }
            $parts = parse_url($url);
            $path = rawurldecode($parts['path'] ?? '');
            if (! preg_match('~/(?:exports|imports)/[0-9]+/(?:failed-rows/)?download/?$~i', $path)) {
                continue;
            }
            parse_str($parts['query'] ?? '', $query);
            $label = match ($query['format'] ?? null) {
                'csv' => 'Unduh CSV',
                'xlsx' => 'Unduh XLSX',
                default => 'Unduh file',
            };
            $links[$url] = ['url' => $url, 'label' => str_contains($path, '/failed-rows/') ? 'Unduh baris gagal' : $label];
        }

        return array_values($links);
    }

    private static function isInternalUrl(mixed $url): bool
    {
        if (! is_string($url) || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['host'])) {
            return in_array($parts['scheme'] ?? '', ['https', 'http'], true)
                && strtolower($parts['host']) === strtolower(request()->getHost());
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//');
    }

    private static function collectLinks(array $actions, array &$candidates, bool $includeDownloads = false): void
    {
        foreach ($actions as $action) {
            if (! is_array($action)) {
                continue;
            }

            if ($includeDownloads || ! str_contains(strtolower($action['name'] ?? ''), 'download')) {
                $candidates[] = $action['url'] ?? null;
            }

            self::collectLinks($action['actions'] ?? [], $candidates, $includeDownloads);
        }
    }

    private static function text(mixed $value): string
    {
        return Str::squish(html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
