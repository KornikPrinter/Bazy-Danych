import { getTopOffers, getItemStats, getPurse, getPlayerItems, isPlayerLoggedIn } from './api.js';
import { updateItemCard } from './items.js';

// Transaction configuration

const previewFields = {
    'instant-buy': {
        total_quantity: 'total-quantity',
        total_cost: 'total-cost',
        average_price: 'average-price'
    },
    'instant-sell': {
        total_quantity: 'total-quantity',
        total_revenue: 'total-revenue',
        average_price: 'average-price'
    },
    'buy-offer': {
        total_quantity: 'total-quantity',
        price: 'price-per-each',
        reserved_coins: 'reserved-coins'
    },
    'sell-offer': {
        total_quantity: 'total-quantity',
        price: 'price-per-each',
        potential_revenue: 'potential-revenue'
    }
};

const transactionEndpoints = {
    'instant-buy': {
        preview: 'instant_buy_preview.php',
        confirm: 'instant_buy_confirm.php'
    },
    'instant-sell': {
        preview: 'instant_sell_preview.php',
        confirm: 'instant_sell_confirm.php'
    },
    'buy-offer': {
        preview: 'buy_offer_preview.php',
        confirm: 'buy_offer_confirm.php'
    },
    'sell-offer': {
        preview: 'sell_offer_preview.php',
        confirm: 'sell_offer_confirm.php'
    }
};


// State

let transactionCsrfToken = null;
let selectedItemId = null;
let topOffers = {
    buy: [],
    sell: []
};
let userData = {
    purse: 0,
    itemAmount: 0
};

// Load HTML and initialize dialog

const response = await fetch('./../html/item-dialog.html');
const html = await response.text();

document.body.insertAdjacentHTML('beforeend', html);

const templatesResponse = await fetch('./../html/item-dialog-templates.html');
const templatesHtml = await templatesResponse.text();

const templatesDocument = new DOMParser().parseFromString(
    templatesHtml,
    'text/html'
);

const dialog = {
    main: document.getElementById('item-dialog'),
    itemImage: document.getElementById('dialog-item-image'),
    title: document.getElementById('dialog-title'),
    close: document.getElementById('dialog-close'),

    instaBuy: document.getElementById('dialog-insta-buy'),
    instaSell: document.getElementById('dialog-insta-sell'),
    buyOffer: document.getElementById('dialog-buy-offer'),
    sellOffer: document.getElementById('dialog-sell-offer'),

    topBuyOffers: document.getElementById('dialog-top-buy-offers'),
    topSellOffers: document.getElementById('dialog-top-sell-offers'),

    actions: document.getElementById('dialog-actions'),
    content: document.getElementById('dialog-content'),

    userInfo: document.getElementById('dialog-user-info'),
    userItems: document.getElementById('dialog-user-items'),
    userPurse: document.getElementById('dialog-user-purse'),

    dialogMessage: document.getElementById('dialog-message')
};

// Dialog messages

function handleBackendResponse(data) {
    if (data.type === 'warning' || data.type === 'success') {
        dialog.dialogMessage.textContent = data.message;
        dialog.dialogMessage.dataset.type = data.type;
        dialog.dialogMessage.hidden = false;
    }
    else {
        console.error(data);
    }
}

function hideDialogMessage() {
    dialog.dialogMessage.hidden = true;
}

// Top offers

const offerRowTemplate = document.createElement('tr');
offerRowTemplate.append(
    document.createElement('td'),
    document.createElement('td')
);

function renderTopOffers(container, offers) {
    const fragment = document.createDocumentFragment();

    const row = offerRowTemplate.cloneNode(true);
    const cells = row.querySelectorAll('td');

    if (offers.length === 0) {
        row.classList.add('dialog-top-offers-not-available');
        cells[0].colSpan = 2;
        cells[0].textContent = 'Not Available';
        cells[1].remove();

        fragment.append(row);
    }
    else {
        cells[0].textContent = 'Price per each';
        cells[1].textContent = 'Total amount';

        fragment.append(row.cloneNode(true));

        row.classList.add('dialog-top-offers-offer');

        for (const offer of offers) {
            const offerRow = row.cloneNode(true);
            const offerCells = offerRow.querySelectorAll('td');

            offerCells[0].textContent = offer.price.toLocaleString('en-US');
            offerCells[1].textContent = offer.amount.toLocaleString('en-US');

            fragment.append(offerRow);
        }
    }

    container.replaceChildren(fragment);
}

// Transaction preview

async function previewTransaction(form) {
    transactionCsrfToken = null;

    const type = form.name;
    const endpoint = transactionEndpoints[type]?.preview;

    if (!endpoint) return;

    const formData = new FormData(form);
    formData.set('item_id', selectedItemId);

    const response = await fetch(`./../php/${endpoint}`, {
        method: 'POST',
        body: formData
    });

    const data = await response.json();

    if (!response.ok || !data.success) {
        const error = new Error(data.message || 'Transaction preview failed.');
        error.type = data.type;
        throw error;
    }

    transactionCsrfToken = data.csrf_token;

    for (const [field, id] of Object.entries(previewFields[type])) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = data[field].toLocaleString('en-US');
        }
    }
}

// Transaction confirm

async function confirmTransaction(form) {
    const type = form.name;
    const endpoint = transactionEndpoints[type]?.confirm;

    if (!endpoint || !transactionCsrfToken) {
        throw new Error('Prepare a new transaction preview.');
    }

    const formData = new FormData();
    formData.set('csrf_token', transactionCsrfToken);

    const response = await fetch(`./../php/${endpoint}`, {
        method: 'POST',
        body: formData
    });

    const data = await response.json();

    if (!response.ok || !data.success) {
        const error = new Error(data.message || 'Transaction confirmation failed.');
        error.type = data.type;
        throw error;
    }

    transactionCsrfToken = null;

    return data;
}

// Get new top offers

async function refreshTopOffers(itemId) {
    const offers = await getTopOffers(itemId);

    if (selectedItemId !== itemId) return false;

    topOffers = {
        buy: offers.buy ?? [],
        sell: offers.sell ?? []
    };

    renderTopOffers(dialog.topBuyOffers, topOffers.buy);
    renderTopOffers(dialog.topSellOffers, topOffers.sell);

    return true;
}

async function refreshUserData(itemId) {
    if (!await isPlayerLoggedIn()) {
        dialog.userInfo.hidden = true;
        return;
    }
    dialog.userInfo.hidden = false;

    const [purse, amount] = await Promise.all([
        getPurse(),
        getPlayerItems(itemId)
    ]);

    if (selectedItemId !== itemId) return;

    userData = {
        purse: Number(purse ?? 0),
        itemAmount: Number(amount ?? 0)
    }

    dialog.userPurse.textContent = userData.purse.toLocaleString('en-US');
    dialog.userItems.textContent = userData.itemAmount.toLocaleString('en-US');
}

// Update item statistics

async function refreshItemData(itemId) {
    const [offersUpdated, itemStats] = await Promise.all([
        refreshTopOffers(itemId),
        getItemStats(itemId)
    ]);

    if (!offersUpdated || !itemStats || selectedItemId !== itemId) return;

    updateItemCard(itemStats);
}

// Check if user is logged in

async function checkLoginBeforeAction() {
    if (await isPlayerLoggedIn()) return true;

    handleBackendResponse({
        type: 'warning',
        message: 'You must be logged in to perform any action!'
    });

    return false;
}

// Template handling

function loadTemplate(templateId) {
    const template = templatesDocument.getElementById(templateId);

    if (!template) return;

    hideDialogMessage();

    transactionCsrfToken = null;

    dialog.content.replaceChildren(
        template.content.cloneNode(true)
    );

    dialog.actions.hidden = true;
    dialog.content.hidden = false;

    const views = dialog.content.querySelectorAll('.dialog-content-view');

    function showView(index) {
        views.forEach((view, i) => {
            view.hidden = i !== index;
        });
    }

    const form = views[0]?.querySelector('form');

    form?.addEventListener('input', () => {
        transactionCsrfToken = null;
    });

    form?.addEventListener('submit', async event => {
        event.preventDefault();

        try {
            await previewTransaction(form);
            hideDialogMessage();
            showView(1);
        }
        catch (error) {
            handleBackendResponse(error);
        }
    });

    views.forEach((view, index) => {
        view.querySelector('.dialog-content-return')?.addEventListener('click', () => {
            if (index === 0) {
                returnToMain();
            }
            else {
                transactionCsrfToken = null;
                showView(index - 1);
            }
        });
    });

    const cancelButton = views[1]?.querySelector('[data-action="cancel-transaction"]');

    cancelButton?.addEventListener('click', () => {
        returnToMain();
    });

    const confirmButton = views[1]?.querySelector('[data-action="confirm-transaction"]');

    confirmButton?.addEventListener('click', async () => {
        confirmButton.disabled = true;

        try {
            const data = await confirmTransaction(form);

            await Promise.all([
                refreshItemData(selectedItemId),
                refreshUserData(selectedItemId)
            ]);

            returnToMain();

            handleBackendResponse(data);
        }
        catch (error) {
            handleBackendResponse(error);
        }
        finally {
            confirmButton.disabled = false;
        }
    });
}

function returnToMain() {
    transactionCsrfToken = null;

    hideDialogMessage();

    dialog.content.replaceChildren();
    dialog.content.hidden = true;
    dialog.actions.hidden = false;
}

// Event listeners

document.getElementById('items-container').addEventListener('click', async event => {
    const article = event.target.closest('article');

    if (!article) return;

    const img = article.querySelector('img');

    dialog.itemImage.src = img.src;
    dialog.itemImage.classList.toggle('ench', img.classList.contains('ench'));
    dialog.itemImage.alt = img.alt;
    dialog.title.textContent = article.querySelector('h3').textContent;

    const itemId = selectedItemId = Number(article.dataset.id);

    transactionCsrfToken = null;

    await refreshUserData(itemId);

    if (!await refreshTopOffers(itemId)) return;

    dialog.main.showModal();
});

dialog.close.addEventListener('click', () => {
    returnToMain();
    dialog.main.close();
});

// Event listeners for action buttons

// Instant Buy button
dialog.instaBuy.addEventListener('click', async () => {
    if (!await checkLoginBeforeAction()) return;

    hideDialogMessage();

    if (topOffers.sell.length === 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'There are no Sell Offers for this product!'
        });

        return;
    }
    if (userData.purse <= 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'You don\'t have enough Coins!'
        });

        return;
    }

    loadTemplate('instant-buy-template');
});

// Instant Sell button
dialog.instaSell.addEventListener('click', async () => {
    if (!await checkLoginBeforeAction()) return;

    hideDialogMessage();

    if (topOffers.buy.length === 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'There are no Buy Offers for this product!'
        });

        return;
    }
    if (userData.itemAmount <= 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'You don\'t have enough Items!'
        });

        return;
    }

    loadTemplate('instant-sell-template');
});

// Buy Offer button
dialog.buyOffer.addEventListener('click', async () => {
    if (!await checkLoginBeforeAction()) return;

    hideDialogMessage();

    if (userData.purse <= 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'You don\'t have enough Coins!'
        });

        return;
    }

    loadTemplate('buy-offer-template');
});

// Sell Offer button
dialog.sellOffer.addEventListener('click', async () => {
    if (!await checkLoginBeforeAction()) return;

    hideDialogMessage();

    if (userData.itemAmount <= 0) {
        handleBackendResponse({
            type: 'warning',
            message: 'You don\'t have enough Items!'
        });

        return;
    }

    loadTemplate('sell-offer-template');
});
