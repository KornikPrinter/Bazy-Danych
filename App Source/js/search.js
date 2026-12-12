import { getItemSuggestions, searchItems } from './api.js';
import { renderItems } from './items.js';

const CSS = {
    container: '.filters-content'
};
const inputs = {
    navbarSearch: document.getElementById('navbar-search'),
    itemsContainer: document.getElementById('items-container'),
    suggestionsContainer: document.querySelectorAll('.suggestions-container')[0]
}

let selectedSuggestion = -1;

// Search and suggestion navigation
inputs.navbarSearch.addEventListener('keydown', async event => {
    const suggestions = inputs.suggestionsContainer.querySelectorAll('.suggestion');

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        if (!suggestions.length) return;

        event.preventDefault();

        selectedSuggestion = event.key === 'ArrowDown'
            ? (selectedSuggestion + 1) % suggestions.length
            : selectedSuggestion === 0
                ? -1
                : selectedSuggestion === -1
                    ? suggestions.length - 1
                    : selectedSuggestion - 1;

        suggestions.forEach((suggestion, index) => {
            suggestion.classList.toggle('active', index === selectedSuggestion);
        });

        return;
    }

    if (event.key !== 'Enter') return;

    event.preventDefault();

    const query = suggestions[selectedSuggestion]?.dataset.name ?? inputs.navbarSearch.value.trim();

    if (!query) return;

    await performSearch(query);
});

// Load suggestions
inputs.navbarSearch.addEventListener('input', updateSuggestions);

// Hide suggestions when input loses focus
inputs.navbarSearch.addEventListener('blur', () => {
    inputs.suggestionsContainer.classList.add('hidden');
});

// Show suggestions when input gets focus or is clicked
inputs.navbarSearch.addEventListener('focus', updateSuggestions);
inputs.navbarSearch.addEventListener('click', updateSuggestions);

inputs.suggestionsContainer.addEventListener('mousedown', event => {
    if (event.target.closest('.suggestion')) {
        event.preventDefault();
    }
});

inputs.suggestionsContainer.addEventListener('click', async event => {
    const suggestion = event.target.closest('.suggestion');

    if (!suggestion) return;

    await performSearch(suggestion.dataset.name);
});

async function performSearch(query) {
    inputs.navbarSearch.value = query;
    selectedSuggestion = -1;
    inputs.suggestionsContainer.classList.add('hidden');

    inputs.suggestionsContainer.querySelector('.suggestion.active')
    ?.classList.remove('active');

    const isHomePage = window.location.pathname === '/';

    if (!isHomePage) {
        window.location.href = `/?search=${encodeURIComponent(query)}`;
        return;
    }

    const items = await searchItems(query);

    document.querySelectorAll(
        `${CSS.container} input[type="checkbox"]:checked`
    ).forEach(checkbox => checkbox.checked = false);

    renderItems(items, inputs.itemsContainer);

    history.replaceState(null, '', window.location.pathname);
}

async function updateSuggestions() {
    const query = inputs.navbarSearch.value.trim();
    selectedSuggestion = -1;

    if (!query) {
        inputs.suggestionsContainer.classList.add('hidden');
        inputs.suggestionsContainer.replaceChildren();
        return;
    }

    const suggestions = await getItemSuggestions(query);

    if (inputs.navbarSearch.value.trim() !== query) return;

    renderSuggestions(suggestions, inputs.suggestionsContainer);
    inputs.suggestionsContainer.classList.toggle('hidden', !suggestions.length);
}

function renderSuggestions(items, container) {
    container.replaceChildren();

    if (!items.length) return;

    const suggestions = document.createElement('div');
    suggestions.classList.add('suggestions');

    for(const item of items) {
        const suggestion = document.createElement('div');
        suggestion.classList.add('suggestion');
        suggestion.dataset.name = item.name;

        const img = document.createElement('img');
        img.src = item.img_path;
        img.alt = item.name;
        if (item.glint)
            img.classList.add('ench');

        const name = document.createElement('span');
        name.textContent = item.name;

        suggestion.append(img, name);
        suggestions.append(suggestion);
    }

    container.append(suggestions);
}

// Restore search from URL
const params = new URLSearchParams(window.location.search);
const query = params.get('search');

if (query) {
    inputs.navbarSearch.value = query;
    performSearch(query);
}
