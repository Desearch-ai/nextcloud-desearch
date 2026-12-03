<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

script('desearch', 'search');
style('desearch', 'search');
$configured = $_['configured'];
?>

<div id="desearch-page"
     data-search-url="<?php p($_['searchUrl']); ?>"
     data-key-url="<?php p($_['keyUrl']); ?>"
     data-missing-key="<?php p($l->t('Save a Desearch API key before searching.')); ?>"
     data-generic-error="<?php p($l->t('The request failed. Reload the page and try again.')); ?>"
     data-empty-results="<?php p($l->t('No results found.')); ?>"
     data-searching="<?php p($l->t('Searching…')); ?>"
     data-results-ready="<?php p($l->t('Search results are ready.')); ?>"
     data-configured="<?php p($configured ? 'true' : 'false'); ?>">
    <h1>Desearch</h1>
    <p><?php p($l->t('When you select Search, Nextcloud sends your typed query to Desearch using your API key.')); ?>
        <a href="https://www.desearch.ai/terms" target="_blank" rel="noopener noreferrer"><?php p($l->t('Terms of Service')); ?></a>
        ·
        <a href="https://www.desearch.ai/privacy" target="_blank" rel="noopener noreferrer"><?php p($l->t('Privacy Policy')); ?></a>
    </p>

    <form id="desearch-search-form" method="post">
        <label for="desearch-query"><?php p($l->t('Search the web')); ?></label>
        <div class="desearch-form-row">
            <input id="desearch-query" type="search" maxlength="500" required autocomplete="off">
            <button type="submit" class="primary"><?php p($l->t('Search')); ?></button>
        </div>
    </form>
    <p id="desearch-search-status" role="status"></p>

    <details id="desearch-key-settings" <?php if (!$configured) { ?>open<?php } ?>>
        <summary><?php p($l->t('Desearch API key')); ?></summary>
        <p>
            <a href="https://www.desearch.ai/docs/guide/introduction/api-keys" target="_blank" rel="noopener noreferrer"><?php p($l->t('Get an API key')); ?></a>
            ·
            <a href="https://www.desearch.ai/pricing" target="_blank" rel="noopener noreferrer"><?php p($l->t('API pricing')); ?></a>
        </p>
        <form id="desearch-key-form" method="post">
            <label for="desearch-api-key"><?php p($l->t('Enter or replace your API key')); ?></label>
            <div class="desearch-form-row">
                <input id="desearch-api-key" type="password" maxlength="512" required
                       autocomplete="new-password" spellcheck="false" autocapitalize="off">
                <button type="submit"><?php p($l->t('Save key')); ?></button>
                <button type="button" id="desearch-remove-key" <?php if (!$configured) { ?>disabled<?php } ?>><?php p($l->t('Remove key')); ?></button>
            </div>
        </form>
        <p id="desearch-key-status" role="status">
            <?php p($configured ? $l->t('An API key is saved for your account.') : $l->t('No API key saved.')); ?>
        </p>
    </details>

    <noscript><p><?php p($l->t('Enable JavaScript to configure and search with Desearch.')); ?></p></noscript>

    <section id="desearch-results" aria-labelledby="desearch-results-title" hidden>
        <h2 id="desearch-results-title"><?php p($l->t('Search results')); ?></h2>
        <ol id="desearch-result-list"></ol>
    </section>
</div>
