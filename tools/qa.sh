#!/bin/sh
# SPDX-License-Identifier: AGPL-3.0-or-later

set -eu
cd "$(git rev-parse --show-toplevel)"

docker_engine() {
    if [ -n "${DOCKER_CONTEXT:-}" ]; then
        docker --context "$DOCKER_CONTEXT" "$@"
    else
        docker "$@"
    fi
}

container_exec() {
    docker_engine exec -i -u www-data "$container" "$@"
}

image='nextcloud:35.0.3-apache@sha256:8b59ac6b521409e84ae084429f1cc9e4b381aa39d836ac38f7a03e9fb913fd9f'
printf 'Source %s %s\n' "$(git branch --show-current)" "$(git rev-parse HEAD)"
printf 'Image %s\n' "$image"
git diff HEAD --check
node --check js/search.js
archive=$(tools/package.sh)
first_hash=$(shasum -a 256 "$archive")
tools/package.sh >/dev/null
test "$first_hash" = "$(shasum -a 256 "$archive")"
gzip -t "$archive"
tar -tzf "$archive" | awk '
    !/^desearch\// || /^desearch\/(tests|tools|dist|\.git)(\/|$)/ { bad = 1 }
    /^desearch\/appinfo\/info\.xml$/ { manifest = 1 }
    /^desearch\/COPYING$/ { license = 1 }
    END { exit bad || !manifest || !license }
'
printf 'PASS package: reproducible archive %s\n' "$first_hash"

container=$(docker_engine run -d -p 127.0.0.1::80 "$image")
trap 'docker_engine rm -fv "$container" >/dev/null' EXIT
trap 'exit 1' HUP INT TERM
NC_QA_PASSWORD=$(python3 -c 'import secrets; print(secrets.token_urlsafe(24))')
NC_QA_CANARY="desearch-fixture-$(python3 -c 'import secrets; print(secrets.token_hex(24))')"
NC_QA_URL="http://$(docker_engine port "$container" 80/tcp)"
export NC_QA_PASSWORD NC_QA_CANARY NC_QA_URL

attempt=0
until curl --noproxy '*' --max-time 3 -fsS "$NC_QA_URL/status.php" >/dev/null 2>&1; do
    attempt=$((attempt + 1))
    test "$attempt" -lt 90
    sleep 2
done

container_exec php occ maintenance:install --database=sqlite --admin-user=qa_admin --admin-pass="$NC_QA_PASSWORD"
container_exec php occ config:system:set trusted_domains 1 --value="${NC_QA_URL#http://}"
container_exec php occ config:system:set overwrite.cli.url --value="$NC_QA_URL"
for qa_user in qa_alice qa_bob; do
    docker_engine exec -u www-data -e OC_PASS="$NC_QA_PASSWORD" "$container" php occ user:add --password-from-env "$qa_user"
done
container_exec php occ status
docker_engine exec "$container" php -v | sed -n '1p'
docker_engine exec "$container" apache2 -v | sed -n '1p'
docker_engine image inspect "$image" --format 'Runtime image {{.Id}} {{.Os}}/{{.Architecture}}'
printf 'Runtime container %s\n' "$container"

container_exec tar -xzf - -C /var/www/html/custom_apps < "$archive"
container_exec sh -ec 'find custom_apps/desearch -type f -name "*.php" -print0 | xargs -0 -n 1 php -l'
container_exec php -r '
    $manifest = new DOMDocument();
    if (!$manifest->load("custom_apps/desearch/appinfo/info.xml") || !$manifest->schemaValidate("resources/app-info.xsd")) {
        exit(1);
    }
    echo "PASS manifest: pinned Nextcloud app-info.xsd\n";
'
container_exec php occ app:enable desearch
container_exec php < tests/search-client.php
python3 tests/http-routes.py routes
docker_engine exec -i -u www-data -e NC_QA_CANARY="$NC_QA_CANARY" "$container" php < tests/storage.php

container_exec php occ app:disable desearch
container_exec php -- empty < tests/storage.php
python3 tests/http-routes.py disabled
container_exec php occ app:enable desearch
python3 tests/http-routes.py prepare-uninstall
container_exec php occ app:remove desearch
container_exec php -- empty < tests/storage.php
container_exec test ! -d /var/www/html/custom_apps/desearch
python3 tests/http-routes.py disabled

{
    gzip -dc "$archive"
    docker_engine logs "$container" 2>&1
    container_exec cat /var/www/html/data/nextcloud.log
} | python3 tests/http-routes.py scan
printf 'PASS Nextcloud QA suite\n'
