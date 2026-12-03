<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use OCP\Config\IUserConfig;
use OCP\Security\ICrypto;
use OCP\Server;

require '/var/www/html/lib/base.php';

$config = Server::get(IUserConfig::class);
if (($argv[1] ?? '') === 'empty') {
    if ($config->getUserIds('desearch') !== []) {
        throw new RuntimeException('Desearch user data remained after cleanup');
    }
    echo "PASS storage: no Desearch user data remains\n";
    exit;
}

$key = getenv('NC_QA_CANARY');
$stored = $config->getValueString('qa_alice', 'desearch', 'api_key', '', true);
$flags = $config->getValueFlags('qa_alice', 'desearch', 'api_key', true);
if ($key === false || $stored === '' || str_contains($stored, $key)
    || Server::get(ICrypto::class)->decrypt($stored) !== $key
    || ($flags & IUserConfig::FLAG_SENSITIVE) === 0
    || $config->getUserIds('desearch') !== ['qa_alice']) {
    throw new RuntimeException('Encrypted, per-user credential storage check failed');
}

echo "PASS storage: encrypted replacement key belongs only to its signed-in owner\n";
