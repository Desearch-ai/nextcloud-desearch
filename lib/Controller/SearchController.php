<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\Desearch\Controller;

use OCA\Desearch\Service\ApiKeyStore;
use OCA\Desearch\Service\SearchClient;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Throwable;

final class SearchController extends Controller {
    private const CACHE_HEADERS = ['Cache-Control' => 'no-store'];

    public function __construct(
        IRequest $request,
        private IUserSession $session,
        private IURLGenerator $urls,
        private IL10N $l10n,
        private ApiKeyStore $keys,
        private SearchClient $client,
    ) {
        parent::__construct(ApiKeyStore::APP_ID, $request);
    }

    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): TemplateResponse {
        return new TemplateResponse(ApiKeyStore::APP_ID, 'search', [
            'configured' => $this->keys->hasKey($this->userId()),
            'searchUrl' => $this->urls->linkToRoute('desearch.search.search'),
            'keyUrl' => $this->urls->linkToRoute('desearch.search.saveKey'),
        ], headers: self::CACHE_HEADERS);
    }

    #[NoAdminRequired]
    public function saveKey(): JSONResponse {
        $key = $this->request->post['key'] ?? null;
        if ($this->hasQueryString() || !is_string($key) || preg_match('/\A[\x21-\x7e]{1,512}\z/', $key) !== 1) {
            return $this->response(['message' => $this->l10n->t('Enter a valid Desearch API key.')], 400);
        }

        try {
            $this->keys->save($this->userId(), $key);
        } catch (Throwable) {
            return $this->response(['message' => $this->l10n->t('Could not save the API key.')], 500);
        }

        return $this->response(['message' => $this->l10n->t('API key saved.')]);
    }

    #[NoAdminRequired]
    public function removeKey(): JSONResponse {
        try {
            $this->keys->remove($this->userId());
        } catch (Throwable) {
            return $this->response(['message' => $this->l10n->t('Could not remove the API key.')], 500);
        }

        return $this->response(['message' => $this->l10n->t('API key removed.')]);
    }

    #[NoAdminRequired]
    public function search(): JSONResponse {
        $query = $this->request->post['query'] ?? null;
        if ($this->hasQueryString() || !is_string($query) || strlen($query) > 2000
            || !mb_check_encoding($query, 'UTF-8')) {
            return $this->invalidQuery();
        }
        $query = trim($query);
        if (mb_strlen($query) > 500 || preg_match('/[^\p{Z}\s]/u', $query) !== 1
            || preg_match('/[\x00-\x1f\x7f]/', $query) === 1) {
            return $this->invalidQuery();
        }

        try {
            $key = $this->keys->read($this->userId());
        } catch (Throwable) {
            return $this->response(['message' => $this->l10n->t('Could not read the API key. Save it again and retry.')], 500);
        }
        if ($key === '') {
            return $this->response(['message' => $this->l10n->t('Save a Desearch API key before searching.')], 409);
        }

        $result = $this->client->search($query, $key);
        return match ($result['status']) {
            200 => $this->response(['results' => $result['results']]),
            403 => $this->response(['message' => $this->l10n->t('Desearch rejected the API key. Check it and try again.')], 403),
            429 => $this->response(['message' => $this->l10n->t('Desearch limited this request. Try again later.')], 429),
            default => $this->response(['message' => $this->l10n->t('Desearch could not complete the search. Try again later.')], 502),
        };
    }

    private function invalidQuery(): JSONResponse {
        return $this->response(['message' => $this->l10n->t('Enter a search query of 1 to 500 characters.')], 400);
    }

    private function hasQueryString(): bool {
        return (string)$this->request->getServer('QUERY_STRING') !== '';
    }

    private function userId(): string {
        // The AppFramework requires an authenticated session for every route in this controller.
        return $this->session->getUser()->getUID();
    }

    private function response(array $payload, int $status = 200): JSONResponse {
        return new JSONResponse($payload, $status, self::CACHE_HEADERS);
    }
}
