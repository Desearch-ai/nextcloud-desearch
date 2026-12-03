// SPDX-License-Identifier: AGPL-3.0-or-later

;(() => {
    const page = document.getElementById('desearch-page')
    const searchForm = document.getElementById('desearch-search-form')
    const searchInput = document.getElementById('desearch-query')
    const searchStatus = document.getElementById('desearch-search-status')
    const keySettings = document.getElementById('desearch-key-settings')
    const keyForm = document.getElementById('desearch-key-form')
    const keyInput = document.getElementById('desearch-api-key')
    const keyStatus = document.getElementById('desearch-key-status')
    const saveKey = keyForm.querySelector('button[type=submit]')
    const removeKey = document.getElementById('desearch-remove-key')
    const results = document.getElementById('desearch-results')
    const resultList = document.getElementById('desearch-result-list')
    let configured = page.dataset.configured === 'true'

    async function request(url, method, data) {
        let response
        let payload
        try {
            response = await fetch(url, {
                method,
                credentials: 'same-origin',
                redirect: 'error',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'requesttoken': window.OC?.requestToken ?? document.head.dataset.requesttoken,
                },
                body: data === undefined ? undefined : JSON.stringify(data),
            })
            payload = await response.json()
        } catch {
            throw new Error(page.dataset.genericError)
        }
        if (!response.ok) {
            throw new Error(typeof payload.message === 'string' ? payload.message : '')
        }
        return payload
    }

    function renderResults(items) {
        for (const item of items) {
            const row = document.createElement('li')
            const link = document.createElement('a')
            link.href = item.url
            link.target = '_blank'
            link.rel = 'noopener noreferrer'
            link.textContent = item.title
            row.append(link)
            for (const highlight of item.highlights) {
                const paragraph = document.createElement('p')
                paragraph.textContent = highlight
                row.append(paragraph)
            }
            resultList.append(row)
        }
        results.hidden = items.length === 0
    }

    searchForm.addEventListener('submit', async (event) => {
        event.preventDefault()
        if (!configured) {
            searchStatus.textContent = page.dataset.missingKey
            keySettings.open = true
            keyInput.focus()
            return
        }

        const button = searchForm.querySelector('button')
        button.disabled = true
        results.hidden = true
        resultList.replaceChildren()
        searchStatus.textContent = page.dataset.searching
        try {
            const payload = await request(page.dataset.searchUrl, 'POST', {query: searchInput.value})
            renderResults(payload.results)
            searchStatus.textContent = payload.results.length === 0 ? page.dataset.emptyResults : page.dataset.resultsReady
        } catch (error) {
            searchStatus.textContent = error.message || page.dataset.genericError
        } finally {
            button.disabled = false
        }
    })

    async function updateKey(method, data) {
        saveKey.disabled = true
        removeKey.disabled = true
        keyStatus.textContent = ''
        try {
            const payload = await request(page.dataset.keyUrl, method, data)
            configured = method === 'POST'
            keyStatus.textContent = payload.message
        } catch (error) {
            keyStatus.textContent = error.message || page.dataset.genericError
        } finally {
            saveKey.disabled = false
            removeKey.disabled = !configured
        }
    }

    keyForm.addEventListener('submit', (event) => {
        event.preventDefault()
        const key = keyInput.value
        keyInput.value = ''
        void updateKey('POST', {key})
    })

    removeKey.addEventListener('click', () => {
        keyInput.value = ''
        void updateKey('DELETE')
    })
})()
