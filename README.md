# Desearch for Nextcloud

Search the web from Nextcloud using your own Desearch API key. The app displays result titles, links, and available highlights.

## Prerequisites

- A Nextcloud 35 server with a writable custom apps directory and outbound HTTPS access to `api.desearch.ai`. The QA environment runs Nextcloud 35.0.3.
- A [Desearch API key](https://www.desearch.ai/docs/guide/introduction/api-keys). Consult [Desearch pricing](https://www.desearch.ai/pricing) for API usage.
- Git and gzip to build from source. Docker, Python 3, Node.js, curl, and shasum to run the QA suite.

## Build and install

Build the versioned archive from the checked-out Git commit.

```sh
tools/package.sh
```

Set `NEXTCLOUD_APPS_DIR` to your writable apps directory. Extract the archive there with the filesystem permissions your Nextcloud installation uses.

```sh
tar -xzf dist/desearch-0.1.0.tar.gz -C "$NEXTCLOUD_APPS_DIR"
```

From the Nextcloud server directory, run these `occ` commands as the Nextcloud web server user.

```sh
php occ app:enable desearch
```

## Configure and search

1. Sign in to Nextcloud and open **Desearch** from the app menu.
2. Read the disclosure above the search field and review the [Desearch Terms of Service](https://www.desearch.ai/terms) and [Privacy Policy](https://www.desearch.ai/privacy).
3. Expand **Desearch API key**, enter your key, and select **Save key**.
4. Enter a query and select **Search**. Your Nextcloud server sends the typed query and your API key to Desearch over HTTPS.
5. To replace your key, enter a new one and select **Save key**. To clear it from your account, select **Remove key**.

Nextcloud encrypts the key in your account configuration. The app does not store query history. Disabling or removing the app clears its saved keys for all users.

```sh
php occ app:disable desearch
php occ app:remove desearch
```

## Verify

Run the suite from the source checkout. It uses a fresh, loopback-only Docker container based on the pinned Nextcloud 35.0.3 image. Set `DOCKER_CONTEXT` if your local Docker engine uses a named context.

```sh
tools/qa.sh
```

The suite checks the package, installation, HTTP routes, credential lifecycle, and fixture responses. It also checks the live rejection of a synthetic key. To add a live search, provide a valid test key through the `DESEARCH_QA_API_KEY` environment variable. The suite makes one search with that key and clears it from the test instance.

## License

[GNU Affero General Public License v3.0 or later](COPYING).
