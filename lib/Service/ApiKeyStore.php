<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\Desearch\Service;

use OCP\Config\IUserConfig;
use OCP\Security\ICrypto;
use SensitiveParameter;

final class ApiKeyStore {
    public const APP_ID = 'desearch';
    private const CONFIG_KEY = 'api_key';

    public function __construct(
        private IUserConfig $config,
        private ICrypto $crypto,
    ) {
    }

    public function hasKey(string $userId): bool {
        return $this->config->hasKey($userId, self::APP_ID, self::CONFIG_KEY, true);
    }

    public function read(string $userId): string {
        $encrypted = $this->config->getValueString($userId, self::APP_ID, self::CONFIG_KEY, '', true);
        return $encrypted === '' ? '' : $this->crypto->decrypt($encrypted);
    }

    public function save(string $userId, #[SensitiveParameter] string $key): void {
        $this->config->setValueString(
            $userId,
            self::APP_ID,
            self::CONFIG_KEY,
            $this->crypto->encrypt($key),
            true,
            IUserConfig::FLAG_SENSITIVE | IUserConfig::FLAG_INTERNAL,
        );
    }

    public function remove(string $userId): void {
        $this->config->deleteUserConfig($userId, self::APP_ID, self::CONFIG_KEY);
    }
}
