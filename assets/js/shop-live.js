const form = document.querySelector('#shop-filters');
const results = document.querySelector('#shop-results');
let timer;
let controller;

async function updateResults() {
    // The same browser checks as the Apply button (price pattern): show the browser's message and don't search
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    controller?.abort();
    const request = new AbortController();
    controller = request;

    const params = new URLSearchParams(new FormData(form));
    for (const [name, value] of new URLSearchParams(params)) {
        if (value === '') {
            params.delete(name);
        }
    }
    params.delete('page');
    // The server uses Newest when the URL has no sort filter.
    if (params.get('sort') === 'newest') {
        params.delete('sort');
    }

    const query = params.toString();
    const url = query ? form.action + '?' + query : form.action;
    params.set('partial', '1');

    results.style.opacity = '0.5';
    try {
        const response = await fetch(form.action + '?' + params, { signal: request.signal });
        if (!response.ok) {
            return;
        }

        const html = await response.text();
        if (request.signal.aborted) {
            return;
        }

        results.innerHTML = html;
        history.replaceState(null, '', url);
    } catch {
        // Leave the current results in place so the customer can still use Apply.
    } finally {
        if (controller === request) {
            results.style.opacity = '1';
            controller = null;
        }
    }
}

document.querySelector('#q').addEventListener('input', () => {
    clearTimeout(timer);
    // Cancel now so old results cannot appear during the typing delay.
    controller?.abort();
    timer = setTimeout(updateResults, 300);
});

form.addEventListener('change', (event) => {
    if (event.target.matches('#category, #sort, #min, #max')) {
        clearTimeout(timer);
        updateResults();
    }
});