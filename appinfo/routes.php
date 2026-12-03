<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

return [
    'routes' => [
        ['name' => 'search#index', 'url' => '/', 'verb' => 'GET'],
        ['name' => 'search#search', 'url' => '/search', 'verb' => 'POST'],
        ['name' => 'search#saveKey', 'url' => '/api-key', 'verb' => 'POST'],
        ['name' => 'search#removeKey', 'url' => '/api-key', 'verb' => 'DELETE'],
    ],
];
