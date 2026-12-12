import { getPurse, getPlayerInventory, getSession } from './api.js';

// CSS classes
const CSS = {
    amountX: 'amount-x',
    amountSuffix: 'amount-suffix',
    ench: 'ench'
};

// Elements with id
const elements = {
    inventoryHeader: document.querySelector('.inventory-header'),
    playerName: document.getElementById('inventory-player-name'),
    playerPurse: document.getElementById('inventory-purse'),
    playerItemCount: document.getElementById('inventory-item-count'),
    hideEmpty: document.getElementById('inventory-hide-empty'),
    search: document.getElementById('inventory-search'),
    sort: document.getElementById('inventory-sort'),
    itemsContainer: document.getElementById('items-container'),
};

// Tooltip
document.body.insertAdjacentHTML('beforeend', `
    <div id="tooltip">
        <span id="tooltip-name"></span>
        <span>
            <span class="${CSS.amountX}">x</span>
            <span id="tooltip-amount"></span>
        </span>
    </div>
`);

const tooltip = Object.assign(
    document.getElementById('tooltip'),
    {
        name: document.getElementById('tooltip-name'),
        amount: document.getElementById('tooltip-amount'),
        delay: 500, // delay in ms
        timer: null
    }
);

async function displayInventory() {

    const session = await getSession();

    if (!session.loggedIn) {
        elements.inventoryHeader.hidden = true;

        const message = document.createElement('div');
        message.classList.add('inventory-message');

        const img = document.createElement('img');
        img.src = './images/placeholder.png';

        message.append(img, 'Please log in to view your inventory!');

        elements.itemsContainer.replaceChildren(message);
        return;
    }

    elements.playerName.textContent = session.playerName + '\'s Inventory';

    const purse = await getPurse();

    elements.playerPurse.textContent = Number(purse ?? 0).toLocaleString('en-US');

    const items = await getPlayerInventory();

    if (!items) return;

    elements.playerItemCount.textContent = `${items.filter(item => item.amount > 0).length}/${items.length}`;

    elements.itemsContainer.innerHTML = '';

    items.forEach(item => {
        const article = document.createElement('article');
        article.classList.add('item');

        if (item.rarity != null)
            article.dataset.rarity = item.rarity;

        if (item.color != null)
            article.dataset.color = item.color;

        const img = document.createElement('img');
        img.src = item.img_path;
        img.alt = item.name;

        if (item.glint)
            img.classList.add(CSS.ench);

        const amount = document.createElement('span');
        const formattedAmount = formatAmount(item.amount);

        amount.innerHTML = `
            <span class="${CSS.amountX}">x</span>
            ${formattedAmount.value}
            <span class="${CSS.amountSuffix}">${formattedAmount.suffix}</span>
        `;

        article.append(img, amount);
        elements.itemsContainer.appendChild(article);

        addItemTooltip(article, item);
        inventoryItems.push({ item, article });
    });
}

// Amount formatting
function formatAmount(amount) {
    if (amount >= 1_000_000_000_000) return { value: (amount / 1_000_000_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'T' };
    if (amount >= 1_000_000_000) return { value: (amount / 1_000_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'B' };
    if (amount >= 1_000_000) return { value: (amount / 1_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'M' };
    if (amount >= 1_000) return { value: (amount / 1_000).toFixed(1).replace(/\.0$/, ''), suffix: 'K' };

    return { value: amount.toString(), suffix: '' };
}

// Position Tooltip
function positionTooltip(x, y) {
    const offset = 12;
    const margin = 5;

    tooltip.style.left = `${Math.min(x + offset, window.innerWidth - tooltip.offsetWidth - margin)}px`;
    tooltip.style.top = `${Math.min(y + offset, window.innerHeight - tooltip.offsetHeight - margin)}px`;
}

// Tooltip
function showItemTooltip(item, x, y) {
    tooltip.name.textContent = item.name;
    tooltip.name.dataset.color = item.color ?? '';

    tooltip.amount.textContent = item.amount.toLocaleString('en-US');

    if (item.color != null)
        tooltip.dataset.color = item.color;
    else
        delete tooltip.dataset.color;

    positionTooltip(x, y);

    tooltip.classList.add('active');
}

function addItemTooltip(article, item) {
    article.addEventListener('mouseenter', e => {
        tooltip.timer = setTimeout(() => {
            showItemTooltip(item, e.clientX, e.clientY);
        }, tooltip.delay);
    });

    article.addEventListener('mousemove', e => {
        if (tooltip.classList.contains('active'))
            positionTooltip(e.clientX, e.clientY);
    });

    article.addEventListener('mouseleave', () => {
        clearTimeout(tooltip.timer);
        tooltip.classList.remove('active');
    });

    article.addEventListener('click', e => {
        clearTimeout(tooltip.timer);
        showItemTooltip(item, e.clientX, e.clientY);
    });
}

// Inventory sorting
const inventoryItems = [];

const rarityOrder = {
    Common: 0,
    Uncommon: 1,
    Rare: 2,
    Epic: 3,
    Legendary: 4,
    Mythic: 5
};

const sortFunctions = {
    'default': (a, b) => 0,
    'name-asc': (a, b) => a.item.name.localeCompare(b.item.name),
    'name-desc': (a, b) => b.item.name.localeCompare(a.item.name),
    'amount-asc': (a, b) => a.item.amount - b.item.amount,
    'amount-desc': (a, b) => b.item.amount - a.item.amount,
    'rarity-asc': (a, b) => (rarityOrder[a.item.rarity] ?? -1) - (rarityOrder[b.item.rarity] ?? -1),
    'rarity-desc': (a, b) => (rarityOrder[b.item.rarity] ?? -1) - (rarityOrder[a.item.rarity] ?? -1)
};

function updateInventory() {
    const search = document.getElementById('inventory-search').value.toLowerCase();
    const sort = document.getElementById('inventory-sort').value;

    const sortedItems = [...inventoryItems];

    sortedItems.sort((a, b) =>
        sortFunctions[sort](a, b) || a.item.id - b.item.id
    );

    const hideEmpty = elements.hideEmpty.checked;

    sortedItems.forEach(({ item, article }) => {
        article.hidden =
        !item.name.toLowerCase().includes(search) ||
        (hideEmpty && item.amount === 0);

        elements.itemsContainer.appendChild(article);
    });
}

elements.sort.value = 'default';

displayInventory();
updateInventory();

elements.hideEmpty.addEventListener('change', updateInventory);
elements.search.addEventListener('input', updateInventory);
elements.sort.addEventListener('change', updateInventory);

