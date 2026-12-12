import { getTags, getItems } from './api.js';
import { renderItems } from './items.js';

let URLhasSearch = new URLSearchParams(window.location.search).has('search');

// CSS classes
const CSS = {
    container: '.filters-content',
    group: 'filter-group',
    option: 'filter-option',
    expand: 'filter-expand',
    collapsed: 'collapsed'
};
const inputs = {
    filtersApply: document.getElementById('filters-apply'),
    filtersReset: document.getElementById('filters-reset'),
    itemsContainer: document.getElementById('items-container')
};

// Build tag tree
function buildTagTree(tags) {
    const trees = new Map();

    for (const tag of tags) {
        if (!trees.has(tag.type)) {
            trees.set(tag.type, {
                roots: [],
                nodes: new Map()
            });
        }

        trees.get(tag.type).nodes.set(tag.id, {
            ...tag,
            children: []
        });
    }

    for (const { roots, nodes } of trees.values()) {
        for (const node of nodes.values()) {
            const parent = nodes.get(node.parent_id);

            if (parent) {
                parent.children.push(node);
            } else {
                roots.push(node);
            }
        }
    }

    return new Map(
        [...trees].map(([type, { roots }]) => [type, roots])
    );
}

// Recursive tag list rendering
function renderTagNodes(tags, parentElement) {
    for (const tag of tags) {
        const li = document.createElement('li');

        const label = document.createElement('label');
        label.classList.add(CSS.option);
        label.dataset.text = tag.name;
        label.dataset.color = tag.color;

        const checkbox = document.createElement('input');
        checkbox.type = 'checkbox';
        checkbox.value = tag.id;

        label.append(checkbox, document.createTextNode(tag.name));
        li.append(label);

        if (tag.children.length > 0) {
            const button = document.createElement('button');

            button.type = 'button';
            button.classList.add(CSS.expand);
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-label', `Expand ${tag.name}`);

            button.innerHTML = `
                <svg viewBox="0 0 16 16" aria-hidden="true">
                    <polygon points="7,3 8,2 14,8 8,14 7,13 12,8"/>
                </svg>
            `;

            li.append(button);

            const children = document.createElement('ul');
            children.classList.add(CSS.collapsed);

            renderTagNodes(tag.children, children);

            li.append(children);
        }

        parentElement.append(li);
    }
}

function renderTagTree(tags) {
    const ul = document.createElement('ul');

    renderTagNodes(tags, ul);

    return ul;
}

// getting value of selected filters with grouping by type
function getSelectedFilters() {
    const filters = {};

    const groups = document.getElementsByClassName(CSS.group);

    for (const group of groups) {
        const type = group.dataset.type;

        const checkboxes = group.querySelectorAll(
            'input[type="checkbox"]:checked'
        );

        const ids = Array.from(checkboxes, checkbox => Number(checkbox.value));

        if (ids.length > 0) {
            filters[type] = ids;
        }
    }

    return filters;
}

async function applyFilters() {
    const filters = getSelectedFilters();
    const items = await getItems(filters);

    renderItems(items, inputs.itemsContainer);
}


// Filter initialization

document.addEventListener('DOMContentLoaded', async () => {

    const container = document.querySelector(CSS.container);

    // Filter expansion handler

    container.addEventListener('click', event => {
        const button = event.target.closest(`.${CSS.expand}`);
        if (!button) return;

        const ul = button.nextElementSibling;
        if (!ul || ul.tagName !== 'UL') return;

        ul.classList.toggle(CSS.collapsed);

        const expanded = !ul.classList.contains(CSS.collapsed);

        button.setAttribute('aria-expanded', String(expanded));
    });

    // Filter build pipeline

    const tags = await getTags();
    const trees = buildTagTree(tags);

    for (const [type, nodes] of trees) {
        const group = document.createElement('div');
        group.classList.add(CSS.group);
        group.dataset.type = type;

        const heading = document.createElement('h3');
        heading.textContent = type.charAt(0).toUpperCase() + type.slice(1).toLowerCase();

        group.append(
            heading,
            renderTagTree(nodes)
        );

        container.append(group);
    }

    // Reset buton

    inputs.filtersReset.addEventListener('click', () => {
        const checkboxes = document.querySelectorAll(
            `${CSS.container} input[type="checkbox"]:checked`
        );

        checkboxes.forEach(checkbox => {
            checkbox.checked = false;
        });

        applyFilters();
    });

    // Apply button

    inputs.filtersApply.addEventListener('click', applyFilters);

    if (!URLhasSearch)
        applyFilters();
});
