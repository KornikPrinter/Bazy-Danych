import { getSession, getPlayerHistory } from './api.js';

const elements = {
    historyPage: document.getElementById('history-page'),
    playerName: document.getElementById('history-player-name'),
    summary: document.getElementById('history-summary'),
    item: document.getElementById('history-item'),
    type: document.getElementById('history-type'),
    player: document.getElementById('history-player'),
    from: document.getElementById('history-from'),
    to: document.getElementById('history-to'),
    grouped: document.getElementById('history-grouped'),
    reset: document.getElementById('history-reset'),
    content: document.getElementById('history-content'),
    pageInfo: document.getElementById('history-page-info'),
    pageNumber: document.getElementById('history-page-number'),
    first: document.getElementById('history-first'),
    prev: document.getElementById('history-prev'),
    next: document.getElementById('history-next'),
    last: document.getElementById('history-last')
};

const PAGE_SIZE = 100;
let page = 1;
let debounceTimer = null;
let requestToken = 0;
let lastResult = null;

const number = value => Number(value || 0).toLocaleString('en-US');
const dateTime = value => {
    if (!value) return '-';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '-' : date.toLocaleString();
};
const escapeText = value => String(value ?? '');

function showMessage(message) {
    const div = document.createElement('div');
    div.className = 'history-message';
    div.textContent = message;
    elements.content.replaceChildren(div);
}

function itemCell(row) {
    const span = document.createElement('span');
    span.className = 'history-item';
    if (row.img_path) {
        const img = document.createElement('img');
        img.src = row.img_path;
        img.alt = row.item_name;
        img.loading = 'lazy';
        if (row.glint) img.classList.add('ench');
        span.append(img);
    }
    const name = document.createElement('span');
    name.textContent = row.item_name || 'Unknown item';
    span.append(name);
    return span;
}

function buildTradeTable(trades) {
    const wrap = document.createElement('div');
    wrap.className = 'history-table-wrap';
    const table = document.createElement('table');
    table.className = 'history-table';
    table.innerHTML = `
        <thead><tr>
            <th>Date</th><th>Type</th><th>Other player</th><th>Item</th>
            <th>Amount</th><th>Unit price</th><th>Total</th><th>Trade ID</th>
        </tr></thead>`;
    const tbody = document.createElement('tbody');

    trades.forEach(row => {
        const tr = document.createElement('tr');
        const typeLabels = {
            INSTA_BUY: 'Insta buy', INSTA_SELL: 'Insta sell',
            BUY_OFFER: 'Buy offer', SELL_OFFER: 'Sell offer'
        };
        const direction = typeLabels[row.transaction_type] || (row.direction === 'BUY' ? 'Bought' : 'Sold');
        const cells = [
            dateTime(row.happened_at),
            direction,
            row.other_player_name || 'Unknown',
            null,
            number(row.amount),
            number(row.price),
            number(Number(row.amount) * Number(row.price)),
            `#${row.trade_id}`
        ];
        cells.forEach((value, index) => {
            const td = document.createElement('td');
            if (index === 3) td.append(itemCell(row));
            else {
                td.textContent = value;
                if (index === 1) td.className = `history-direction ${row.direction.toLowerCase()}`;
                if (index === 4) td.classList.add('history-amount');
                if (index === 5 || index === 6) td.classList.add('history-coins');
            }
            tr.append(td);
        });
        tbody.append(tr);
    });
    table.append(tbody);
    wrap.append(table);
    return wrap;
}

function renderFlat(rows) {
    if (!rows.length) {
        showMessage('No transactions match the selected filters.');
        return;
    }
    elements.content.replaceChildren(buildTradeTable(rows));
}

function renderGrouped(groups) {
    if (!groups.length) {
        showMessage('No offers or transactions match the selected filters.');
        return;
    }
    const fragment = document.createDocumentFragment();
    const instantTrades = [];
    const offerGroups = [];

    groups.forEach(group => {
        if (group.is_instant) instantTrades.push(...(group.trades || []));
        else offerGroups.push(group);
    });

    if (instantTrades.length) {
        const section = document.createElement('section');
        section.className = 'history-instant-section';
        const heading = document.createElement('h3');
        heading.textContent = 'Instant transactions';
        section.append(heading, buildTradeTable(instantTrades));
        fragment.append(section);
    }

    offerGroups.forEach(group => {
        const details = document.createElement('details');
        details.className = 'history-offer';
        const summary = document.createElement('summary');
        const main = document.createElement('div');
        main.className = 'history-offer-main';
        if (group.img_path) {
            const img = document.createElement('img');
            img.src = group.img_path;
            img.alt = group.item_name;
            img.loading = 'lazy';
            if (group.glint) img.classList.add('ench');
            main.append(img);
        }
        const title = document.createElement('strong');
        title.textContent = `Offer #${group.offer_id}`;
        main.append(title);

        const meta = document.createElement('div');
        meta.className = 'history-offer-meta';
        const type = document.createElement('span');
        type.textContent = group.offer_type === 'BUY' ? 'Buy offer' : 'Sell offer';
        const item = document.createElement('span');
        item.textContent = group.item_name || 'Unknown item';
        const created = document.createElement('span');
        created.textContent = `Listed: ${dateTime(group.offer_created_at)}`;
        meta.append(type, item, created);

        const stats = document.createElement('div');
        stats.className = 'history-offer-stats';
        const total = document.createElement('span');
        total.textContent = `${number(group.trade_count)} trades`;
        const amount = document.createElement('span');
        amount.textContent = `${number(group.total_amount)} items`;
        const status = document.createElement('span');
        status.className = `history-offer-status ${(group.offer_status || 'active').toLowerCase()}`;
        status.textContent = group.offer_status || 'Unknown';
        stats.append(total, amount, status);

        summary.append(main, meta, stats);
        const body = document.createElement('div');
        body.className = 'history-offer-trades';
        body.append(buildTradeTable(group.trades));
        details.append(summary, body);
        fragment.append(details);
    });
    elements.content.replaceChildren(fragment);
}

function updatePagination(result) {
    const pages = Math.max(1, Number(result.pages || 1));
    elements.pageNumber.textContent = `Page ${page} / ${pages}`;
    elements.pageInfo.textContent = `${number(result.total)} ${elements.grouped.checked ? 'offers/groups' : 'transactions'} · ${PAGE_SIZE} per page`;
    elements.first.disabled = elements.prev.disabled = page <= 1;
    elements.last.disabled = elements.next.disabled = page >= pages;
    elements.summary.textContent = `${number(result.total)} ${elements.grouped.checked ? 'offers/groups' : 'transactions'} found`;
}

async function loadHistory() {
    const token = ++requestToken;
    elements.content.setAttribute('aria-busy', 'true');
    showMessage('Loading history...');

    const result = await getPlayerHistory({
        page,
        limit: PAGE_SIZE,
        grouped: elements.grouped.checked,
        item: elements.item.value.trim(),
        type: elements.type.value,
        player: elements.player.value.trim(),
        date_from: elements.from.value,
        date_to: elements.to.value
    });

    if (token !== requestToken) return;
    elements.content.removeAttribute('aria-busy');

    if (!result || result.success === false) {
        showMessage(result?.message || 'Unable to load transaction history.');
        return;
    }

    lastResult = result;
    if (elements.grouped.checked) renderGrouped(result.groups || []);
    else renderFlat(result.trades || []);
    updatePagination(result);
}

function filtersChanged() {
    page = 1;
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(loadHistory, 250);
}

async function init() {
    const session = await getSession();

    if (!session.loggedIn) {
        const message = document.createElement('div');
        message.classList.add('inventory-message');

        const img = document.createElement('img');
        img.src = './images/placeholder.png';

        message.append(img, 'Please log in to view your inventory!');

        elements.historyPage.classList.add('history-page-message', 'scroll');
        elements.historyPage.replaceChildren(message);
        return;
    }

    elements.playerName.textContent = `${session.playerName}'s Transaction History`;
    loadHistory();
}

[elements.item, elements.player].forEach(input => input.addEventListener('input', filtersChanged));
[elements.type, elements.from, elements.to, elements.grouped].forEach(input => input.addEventListener('change', filtersChanged));

elements.reset.addEventListener('click', () => {
    elements.item.value = '';
    elements.type.value = 'ALL';
    elements.player.value = '';
    elements.from.value = '';
    elements.to.value = '';
    elements.grouped.checked = false;
    filtersChanged();
});

elements.first.addEventListener('click', () => { page = 1; loadHistory(); });
elements.prev.addEventListener('click', () => { if (page > 1) { page--; loadHistory(); } });
elements.next.addEventListener('click', () => {
    const pages = Number(lastResult?.pages || 1);
    if (page < pages) { page++; loadHistory(); }
});
elements.last.addEventListener('click', () => {
    page = Number(lastResult?.pages || 1);
    loadHistory();
});

init();
