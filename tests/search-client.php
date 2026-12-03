<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use OCA\Desearch\Service\SearchClient;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Server;
use Psr\Http\Message\RequestInterface;

require '/var/www/html/lib/base.php';
require '/var/www/html/custom_apps/desearch/lib/Service/SearchClient.php';

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    echo "PASS fixture: $message\n";
}

$key = bin2hex(random_bytes(24));
$query = 'Nextcloud file sharing documentation';
$body = ['results' => [
    ['url' => 'https://docs.nextcloud.com/', 'title' => '<b>Documentation</b>', 'highlights' => ['<em>Guide</em>', 1, $key]],
    ['url' => 'http://example.org/', 'title' => '', 'highlights' => []],
    ['url' => 'ftp://example.org/', 'title' => 'Invalid protocol'],
    ['url' => '//example.org/', 'title' => 'Missing protocol'],
    ['url' => 'https://example.org@another.example/', 'title' => 'User info'],
    ['url' => 'https://example.org/\\path', 'title' => 'Backslash'],
    ['url' => "https://example.org/$key", 'title' => 'Credential echo'],
    ['url' => 'https://example.com/', 'title' => "Rejected $key", 'highlights' => ['Independent source']],
    ['url' => 'https://example.com/has space', 'title' => 'Whitespace'],
    false,
], 'meta' => ['notices' => [$key]], 'summary' => ['text' => $key]];
$calls = 0;
$queue = new MockHandler([
    new Response(200, [], json_encode($body, JSON_THROW_ON_ERROR)),
    new Response(200, [], '{"results":[]}'),
    new Response(200, [], '{"results":{}}'),
    new Response(200, [], '{invalid json'),
    new Response(200, [], str_repeat(' ', 1024 * 1024 + 1)),
    new Response(401, [], $key),
    new Response(403, [], $key),
    new Response(429, ['Retry-After' => '3'], $key),
    new Response(503, [], $key),
    new Response(307, ['Location' => 'https://example.org/'], $key),
    new RuntimeException("Synthetic transport failure $key"),
]);

$handler = static function (RequestInterface $request, array $options) use ($key, $query, $queue, &$calls) {
    ++$calls;
    $expected = ($request->getMethod() === 'POST'
        && (string)$request->getUri() === 'https://api.desearch.ai/search'
        && $request->getHeaderLine('Authorization') === $key
        && $request->getHeaderLine('Content-Type') === 'application/json'
        && $request->getHeaderLine('User-Agent') === 'Desearch-Nextcloud'
        && json_decode((string)$request->getBody(), true) === ['query' => $query]
        && $options['timeout'] === 20 && $options['connect_timeout'] === 4
        && $options['allow_redirects'] === false && $options['http_errors'] === false);
    if (!$expected) {
        throw new RuntimeException('Unexpected request contract');
    }
    return $queue($request, $options);
};
$clients = new class (Server::get(IClientService::class), $handler) implements IClientService {
    public function __construct(private IClientService $delegate, private Closure $handler) {
    }

    public function newClient(?callable $handler = null): IClient {
        return $this->delegate->newClient($this->handler);
    }
};
$client = new SearchClient($clients);

$result = $client->search($query, $key);
check($result === ['status' => 200, 'results' => [
    ['url' => 'https://docs.nextcloud.com/', 'title' => '<b>Documentation</b>', 'highlights' => ['<em>Guide</em>']],
    ['url' => 'http://example.org/', 'title' => 'http://example.org/', 'highlights' => []],
    ['url' => 'https://example.com/', 'title' => 'https://example.com/', 'highlights' => ['Independent source']],
]], 'fixed POST request, minimal JSON, bounded timeouts, safe URL filtering and credential redaction');
check($client->search($query, $key) === ['status' => 200, 'results' => []], 'empty results');
foreach ([
    'invalid result schema' => 502,
    'malformed JSON response' => 502,
    'oversized response' => 502,
    '401 authentication rejection' => 403,
    '403 authentication rejection' => 403,
    '429 rate limit' => 429,
    '503 upstream outage' => 502,
    'redirect rejected' => 502,
    'transport exception' => 502,
] as $label => $status) {
    check($client->search($query, $key) === ['status' => $status], $label . ' with no upstream body');
}
check($calls === 11 && count($queue) === 0, 'one upstream attempt per search');
