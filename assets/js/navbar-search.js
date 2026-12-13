const navSearch = document.querySelector('#nav-search');
const searchBox = navSearch.elements.q;
const suggestions = document.querySelector('#suggestions');
let searchTimer;
let searchRequest;

function closeSuggestions() {
    clearTimeout(searchTimer);
    searchRequest?.abort();
    suggestions.hidden = true;
}

async function loadSuggestions(term) {
    const request = new AbortController();
    searchRequest = request;
    try {
        const params = new URLSearchParams({ q: term, suggest: '1' });
        const response = await fetch(navSearch.action + '?' + params, { signal: request.signal });
        if (!response.ok) throw new Error();
        const html = await response.text();
        if (request.signal.aborted) return;
        suggestions.innerHTML = html;
    } catch {
        if (request.signal.aborted) return;
        suggestions.textContent = 'Suggestions unavailable. Press Enter to search.';
    }
    suggestions.hidden = false;
}

searchBox.addEventListener('input', function () {
    closeSuggestions();
    const term = searchBox.value.trim();
    if (term.length >= 2) {
        searchTimer = setTimeout(loadSuggestions, 250, term);
    }
});

navSearch.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeSuggestions();
        searchBox.focus();
    }
});
document.addEventListener('click', function (event) {
    if (!navSearch.contains(event.target)) closeSuggestions();
});
navSearch.addEventListener('focusout', function (event) {
    if (!navSearch.contains(event.relatedTarget)) closeSuggestions();
});
