function createItemCard(item) {
    const article = document.createElement('article');
    article.classList.add('item-card');
    article.dataset.id = item.id;

    const heading = document.createElement('h3');
    heading.classList.add('item-card-name');
    heading.textContent = item.name;

    const img = document.createElement('img');
    img.classList.add('item-card-image');
    img.src = item.img_path;
    img.alt = item.name;

    if (item.glint)
        img.classList.add('ench');

    const table = document.createElement('table');
    table.classList.add('item-card-statistics');

    const tbody = document.createElement('tbody');

    const rows = [
        ['item-card-supply', 'Supply:', item.supply],
        ['item-card-demand', 'Demand:', item.demand],
        ['item-card-buy-price', 'Buy price:', item.buy_price ?? 'N/A'],
        ['item-card-sell-price', 'Sell price:', item.sell_price ?? 'N/A']
    ];

    for (const [className, label, value] of rows) {
        const tr = document.createElement('tr');

        const th = document.createElement('th');
        th.textContent = label;

        const td = document.createElement('td');
        td.classList.add(className);

        if (typeof value === 'number' && value !== 0) {
            td.textContent = value.toLocaleString('en-US');
        }
        else {
            td.classList.add('item-card-na-value');
            td.textContent = value;
        }

        tr.append(th, td);
        tbody.append(tr);
    }

    table.append(tbody);
    article.append(heading, img, table);

    return article;
}

export function renderItems(items, container) {
    container.replaceChildren();

    if (items.length === 0) {
        const message = document.createElement('div')
        const img = document.createElement('img');
        message.classList.add('no-items-found');
        img.src = './images/placeholder.png';
        message.append(img, 'No items found!');
        container.append(message);
        return;
    }

    for (const item of items) {
        container.append(createItemCard(item));
    }
}

export function updateItemCard(itemStats) {
    const article = document.querySelector(
        `#items-container article[data-id="${itemStats.id}"]`
    );

    if (!article) return;

    const cells = [
        ['item-card-supply', itemStats.supply],
        ['item-card-demand', itemStats.demand],
        ['item-card-buy-price', itemStats.buy_price ?? 'N/A'],
        ['item-card-sell-price', itemStats.sell_price ?? 'N/A']
    ];

    for (const [className, value] of cells) {
        const cell = article.querySelector('.' + className);

        const isAvailable = typeof value === 'number' && value !== 0;

        cell.classList.toggle('item-card-na-value', !isAvailable);
        cell.textContent = isAvailable
            ? value.toLocaleString('en-US')
            : value;
    }
}
