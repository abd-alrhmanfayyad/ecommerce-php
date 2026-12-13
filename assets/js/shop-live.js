const form = document.querySelector('#shop-filters');
const results = document.querySelector('#shop-results');
// The navbar is the only visible keyword input on Shop.
const keyword = document.querySelector('#nav-search input[name="q"]');
keyword.value = form.elements.q.value;
let timer;
let controller;

async function updateResults() {
    controller?.abort();
    const error = document.querySelector('#shop-error');
    error.textContent = '';
    form.elements.q.value = keyword.value.trim();
    if (!form.checkValidity()) {
        error.textContent = 'Use prices from 0 to 1,000,000 with up to two decimal places.';
        return;
    }

    const request = new AbortController();
    controller = request;

    // Only include active filters. Newest is the default and each search starts on page 1.
    const params = new URLSearchParams();
    const fields = new FormData(form);
    for (const [name, value] of fields) {
        if (value === '') continue;
        if (name === 'sort' && value === 'newest') continue;
        params.append(name, value);
    }

    const query = params.toString();
    const url = query ? form.action + '?' + query : form.action;
    params.set('partial', '1');

    results.style.opacity = '0.5';
    try {
        const response = await fetch(form.action + '?' + params, { signal: request.signal });
        if (!response.ok) {
            throw new Error();
        }

        const html = await response.text();
        if (request.signal.aborted) {
            return;
        }

        const sorting = document.activeElement.id === 'sort';
        results.innerHTML = html;
        if (sorting) document.querySelector('#sort').focus({ preventScroll: true });
        history.replaceState(null, '', url);
    } catch {
        if (!request.signal.aborted) error.textContent = 'Could not refresh results. Check your connection and try again.';
    } finally {
        if (controller === request) {
            results.style.opacity = '1';
            controller = null;
        }
    }
}

// Wait until typing pauses. Radio and sort changes apply immediately.
function scheduleResults() {
    clearTimeout(timer);
    controller?.abort();
    timer = setTimeout(updateResults, 300);
}

function applyFilters(event) {
    event.preventDefault();
    clearTimeout(timer);
    updateResults();
}

keyword.addEventListener('input', scheduleResults);
keyword.form.addEventListener('submit', function (event) {
    keyword.blur();
    applyFilters(event);
});
form.addEventListener('submit', applyFilters);
form.addEventListener('input', function (event) {
    if (event.target.type === 'radio') {
        applyFilters(event);
    } else {
        scheduleResults();
    }
});

// The sort select belongs to the filter form and lives in the refreshed toolbar.
results.addEventListener('change', function (event) {
    if (event.target.id === 'sort') applyFilters(event);
});

document.querySelector('#clear-filters').addEventListener('click', function (event) {
    keyword.value = '';
    form.querySelector('input[name="category"][value=""]').checked = true;
    form.elements.min.value = '';
    form.elements.max.value = '';
    form.elements.sort.value = 'newest';
    applyFilters(event);
});
