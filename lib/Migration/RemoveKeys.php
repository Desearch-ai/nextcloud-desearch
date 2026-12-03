<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace OCA\Desearch\Migration;

use OCA\Desearch\Service\ApiKeyStore;
use OCP\Config\IUserConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

final class RemoveKeys implements IRepairStep {
    public function __construct(private IUserConfig $config) {
    }

    public function getName(): string {
        return 'Remove stored Desearch API keys';
    }

    public function run(IOutput $output): void {
        $this->config->deleteApp(ApiKeyStore::APP_ID);
    }
}
