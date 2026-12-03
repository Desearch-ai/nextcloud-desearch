<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\Desearch\Service;

use OCP\Http\Client\IClientService;
use SensitiveParameter;
use Throwable;

final class SearchClient {
    private const ENDPOINT = 'https://api.desearch.ai/search';
    private const MAX_RESPONSE_BYTES = 1024 * 1024;

    public function __construct(private IClientService $clients) {
    }

    /**
     * @return array{status: int, results?: list<array{url: string, title: string, highlights: list<string>}>}
     */
    public function search(string $query, #[SensitiveParameter] string $key): array {
        try {
            $response = $this->clients->newClient()->post(self::ENDPOINT, [
                'headers' => [
                    'Authorization' => $key,
                    'Accept' => 'application/json',
                    'User-Agent' => 'Desearch-Nextcloud',
                ],
                'json' => ['query' => $query],
                'connect_timeout' => 4,
                'timeout' => 20,
                'http_errors' => false,
                'allow_redirects' => false,
                'progress' => static function ($total, $downloaded): void {
                    if ($total > self::MAX_RESPONSE_BYTES || $downloaded > self::MAX_RESPONSE_BYTES) {
                        throw new \RuntimeException('Search response exceeded the size limit');
                    }
                },
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) {
                return ['status' => match ($status) {
                    401, 403 => 403,
                    429 => 429,
                    default => 502,
                }];
            }

            $body = $response->getBody();
            if (!is_string($body) || strlen($body) > self::MAX_RESPONSE_BYTES) {
                return ['status' => 502];
            }

            $payload = json_decode($body, false, 32, JSON_THROW_ON_ERROR);
            if (!is_array($payload->results ?? null)) {
                return ['status' => 502];
            }
        } catch (Throwable) {
            return ['status' => 502];
        }

        $results = [];
        foreach (array_slice($payload->results, 0, 10) as $item) {
            $url = $item->url ?? null;
            if (!is_string($url) || !$this->safeUrl($url) || str_contains($url, $key)) {
                continue;
            }

            $title = $this->safeText($item->title ?? null, $key, 300);
            $highlights = [];
            if (is_array($item->highlights ?? null)) {
                foreach (array_slice($item->highlights, 0, 3) as $highlight) {
                    $text = $this->safeText($highlight, $key, 1200);
                    if ($text !== '') {
                        $highlights[] = $text;
                    }
                }
            }
            $results[] = [
                'url' => $url,
                'title' => $title === '' ? $url : $title,
                'highlights' => $highlights,
            ];
        }

        return ['status' => 200, 'results' => $results];
    }

    private function safeUrl(string $url): bool {
        if (strlen($url) > 4096 || str_contains($url, '\\')
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);
        return is_array($parts)
            && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && isset($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    private function safeText(mixed $value, #[SensitiveParameter] string $key, int $length): string {
        if (!is_string($value) || str_contains($value, $key)) {
            return '';
        }

        return mb_substr(trim($value), 0, $length);
    }
}
