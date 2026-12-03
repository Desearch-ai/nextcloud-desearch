# SPDX-License-Identifier: AGPL-3.0-or-later

import json
import os
import sys
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPCookieProcessor, ProxyHandler, Request, build_opener

BASE = os.environ["NC_QA_URL"]
PASSWORD = os.environ["NC_QA_PASSWORD"]
CANARY = os.environ["NC_QA_CANARY"]
LIVE_KEY = os.environ.get("DESEARCH_QA_API_KEY", "")
APP = "/index.php/apps/desearch/"
JSON_HEADERS = {"Accept": "application/json", "Content-Type": "application/json"}


class Page(HTMLParser):
    token = ""
    configured = None

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == "head":
            self.token = attrs.get("data-requesttoken", "")
        if attrs.get("id") == "desearch-page":
            self.configured = attrs.get("data-configured") == "true"


class Session:
    def __init__(self, user=None):
        self.client = build_opener(ProxyHandler({}), HTTPCookieProcessor(CookieJar()))
        self.token = ""
        if user:
            login = "/login"
            page = Page()
            page.feed(self.client.open(BASE + login, timeout=100).read().decode())
            assert page.token, "Nextcloud login token missing"
            fields = urlencode(dict(user=user, password=PASSWORD, requesttoken=page.token, redirect_url=APP))
            req = Request(BASE + login, data=fields.encode(), headers={"Origin": BASE, "Referer": BASE + login})
            with self.client.open(req, timeout=100) as response:
                body = response.read()
                assert response.url == BASE + APP, "Nextcloud login did not reach the app"
                self.check_page(body)

    def inspect(self, expected):
        with self.client.open(BASE + APP, timeout=90) as response:
            assert "no-store" in response.headers.get("Cache-Control", ""), "App page cache header missing"
            assert self.check_page(response.read()) is expected, "App key state mismatch"

    def check_page(self, body):
        page = Page()
        page.feed(body.decode())
        assert page.token and page.configured is not None, "Authenticated Desearch page missing"
        for link in ("/terms", "/privacy"):
            assert ("https://www.desearch.ai" + link).encode() in body, "Disclosure link missing"
        self.token = page.token
        reject_leaks(body)
        return page.configured

    def call(self, method, route, value=None, csrf=True):
        headers = dict(JSON_HEADERS)
        if csrf:
            headers["requesttoken"] = self.token
        data = json.dumps(value).encode() if value is not None else None
        req = Request(BASE + APP + route, data=data, headers=headers, method=method)
        try:
            response = self.client.open(req, timeout=90)
        except HTTPError as error:
            response = error
        with response:
            body = response.read()
            reject_leaks(body)
            return response.status, json.loads(body), response.headers.get("Cache-Control", "")

    def expect(self, status, method, route, value=None):
        actual, payload, cache = self.call(method, route, value)
        assert actual == status, f"{method} {route.split('?')[0]} expected {status}, received {actual}"
        assert "no-store" in cache, "App response cache header missing"
        return payload


def reject_leaks(body):
    for key in (CANARY, LIVE_KEY):
        if key and key.encode() in body:
            raise AssertionError("An API credential was exposed")


if sys.argv[1] == "scan":
    reject_leaks(sys.stdin.buffer.read())
    print("PASS canary scan: no tested credential in logs or packaged files")
    sys.exit(0)

if sys.argv[1] == "disabled":
    try:
        build_opener(ProxyHandler({})).open(BASE + APP, timeout=90)
    except HTTPError as error:
        assert error.code == 404, "Disabled app route did not return 404"
    else:
        raise AssertionError("Disabled app is reachable")
    print("PASS HTTP: disabled app route returns 404")
    sys.exit(0)

alice = Session("qa_alice")
bob = Session("qa_bob")
for session in (alice, bob):
    session.inspect(False)

if sys.argv[1] == "prepare-uninstall":
    for session in (alice, bob):
        session.expect(200, "POST", "api-key", {"key": CANARY})
        session.inspect(True)
    print("PASS HTTP: clean re-enable and credentials saved for both users before uninstall")
    sys.exit(0)

for method, route, value in (
    ("POST", "api-key", {"key": CANARY}),
    ("POST", "search", {"query": "Nextcloud documentation"}),
    ("DELETE", "api-key", None),
):
    anonymous, _, _ = Session().call(method, route, value, csrf=False)
    assert anonymous == 401, f"Unexpected anonymous HTTP status {anonymous}"
    missing_csrf, _, _ = alice.call(method, route, value, csrf=False)
    assert missing_csrf == 412, f"Unexpected missing-CSRF HTTP status {missing_csrf}"
print("PASS HTTP: anonymous and missing-CSRF requests rejected on all app actions")

for invalid in ("", " \t", "a" * 501, "\u2003", "line\nbreak", ["Nextcloud"], None):
    alice.expect(400, "POST", "search", {"query": invalid})
for invalid in ("", "contains space", "line\nbreak", ["key"], "k" * 513):
    alice.expect(400, "POST", "api-key", {"key": invalid})
alice.expect(400, "POST", "search?query=ignored", {"query": "Nextcloud documentation"})
alice.expect(400, "POST", "api-key?other=ignored", {"key": CANARY})
alice.expect(409, "POST", "search", {"query": "Nextcloud documentation"})
print("PASS HTTP: query and key validation, body-based input, and missing-key state")

alice.expect(200, "POST", "api-key", {"key": "synthetic-initial-key"})
alice.expect(200, "POST", "api-key", {"key": CANARY})
alice.inspect(True)
bob.inspect(False)
bob.expect(409, "POST", "search", {"query": "Nextcloud documentation", "uid": "qa_alice"})
bob.expect(200, "POST", "api-key", {"key": "synthetic-other-user-key"})
bob.expect(200, "DELETE", "api-key")
bob.expect(200, "DELETE", "api-key")
bob.inspect(False)
alice.inspect(True)
print("PASS HTTP: replacement, owner-scoped key visibility, and idempotent removal")

rejected = alice.expect(403, "POST", "search", {"query": "Nextcloud documentation"})
assert rejected == {"message": "Desearch rejected the API key. Check it and try again."}, "Unsafe authentication error"
print("PASS live HTTP: Desearch rejected a synthetic key with a sanitized error")

if LIVE_KEY:
    alice.expect(200, "POST", "api-key", {"key": LIVE_KEY})
    try:
        live = alice.expect(200, "POST", "search", {"query": "Nextcloud file sharing documentation"})
        assert isinstance(live["results"], list) and live["results"], "The live query returned no results"
        for result in live["results"]:
            assert result["title"] and result["url"].startswith(("https://", "http://"))
            assert isinstance(result["highlights"], list)
        print("PASS live HTTP: authenticated Desearch web search returned structured results")
    finally:
        alice.expect(200, "DELETE", "api-key")
        alice.expect(200, "POST", "api-key", {"key": CANARY})
