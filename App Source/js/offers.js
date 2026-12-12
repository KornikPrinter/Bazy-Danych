import { getPlayerOffers, getOfferVendors, isPlayerLoggedIn, cancelOffer, claimOffer } from './api.js';

// CSS classes
const CSS = {
    ench: 'ench',
    coins: 'offer-coins-label'
};

// Elements
const elements = {
    offersContainer: document.getElementById('offers-container'),
    buyOfferCounter: document.getElementById('buy-offer-counter'),
    buyOffers: document.getElementById('buy-offers'),
    sellOfferCounter: document.getElementById('sell-offer-counter'),
    sellOffers: document.getElementById('sell-offers')
};

// Load offer templates
const templatesResponse = await fetch('./../html/offer-templates.html');
const templatesHtml = await templatesResponse.text();

const templatesDocument = new DOMParser().parseFromString(
    templatesHtml,
    'text/html'
);

const offerTemplates = {
    buy: templatesDocument.getElementById('buy-offer-template'),
    sell: templatesDocument.getElementById('sell-offer-template'),
    tooltip: templatesDocument.getElementById('offer-tooltip-template'),
    vendor: templatesDocument.getElementById('offer-tooltip-vendor-template'),
    dialog: templatesDocument.getElementById('offer-confirm-dialog-template')
};

const offerElements = {
    image: '[data-id="image"]',
    name: '[data-id="name"]',
    status: '[data-id="status"]',
    price: '[data-id="price"]',
    filled: '[data-id="filled"]',
    unclaimed: '[data-id="unclaimed"]',
    progress: '[data-id="progress"]',
    createdAt: '[data-id="created-at"]',
    cancelButton: '[data-id="cancel-offer"]',
    claimButton: '[data-id="claim-offer"]'
};

// Tooltip
const tooltipCopy = offerTemplates.tooltip.content.cloneNode(true);

const tooltip = Object.assign(
    tooltipCopy.querySelector('.offer-tooltip'),
    {
        name: tooltipCopy.querySelector('[data-id="name"]'),
        type: tooltipCopy.querySelector('[data-id="type"]'),
        market: tooltipCopy.querySelector('[data-id="market"]'),
        marketStatus: tooltipCopy.querySelector('[data-id="market-status"]'),
        marketInfo: tooltipCopy.querySelector('[data-id="market-info"]'),
        bestPrice: tooltipCopy.querySelector('[data-id="best-price"]'),
        betterOffers: tooltipCopy.querySelector('[data-id="better-offers"]'),
        amount: tooltipCopy.querySelector('[data-id="amount"]'),
        filled: tooltipCopy.querySelector('[data-id="filled"]'),
        unclaimed: tooltipCopy.querySelector('[data-id="unclaimed"]'),
        unclaimedAmount: tooltipCopy.querySelector('[data-id="unclaimed-amount"]'),
        unclaimedLabel: tooltipCopy.querySelector('[data-id="unclaimed-label"]'),
        unclaimedCoins: tooltipCopy.querySelector('[data-id="unclaimed-coins"]'),
        price: tooltipCopy.querySelector('[data-id="price"]'),
        vendors: tooltipCopy.querySelector('[data-id="vendors"]'),
        others: tooltipCopy.querySelector('[data-id="others"]'),
        delay: 1000, // delay in ms
        timer: null,
        activeOfferId: null,
        mouseX: 0,
        mouseY: 0
    }
);

document.body.appendChild(tooltip);

// Confirmation dialog
const confirmationDialog = offerTemplates.dialog.content.querySelector('dialog').cloneNode(true);
document.body.appendChild(confirmationDialog);

const confirmationElements = {
    message: confirmationDialog.querySelector('[data-id="message"]'),
    countdown: confirmationDialog.querySelector('[data-id="countdown"]'),
    cancel: confirmationDialog.querySelector('[data-id="dialog-cancel"]'),
    confirm: confirmationDialog.querySelector('[data-id="dialog-confirm"]')
};

// State
let offers = [];
let confirmationTimer = null;
let confirmationAction = null;
let countdown = 10;

const vendorCache = new Map();

function closeConfirmation() {
    clearInterval(confirmationTimer);
    confirmationTimer = null;
    confirmationAction = null;

    confirmationDialog.close();
}

function showConfirmation(message, action) {
    closeConfirmation();

    countdown = 10;
    confirmationAction = action;

    confirmationElements.message.textContent = message;
    confirmationElements.countdown.textContent = `Automatically closes in ${countdown}s`;

    confirmationDialog.showModal();

    confirmationTimer = setInterval(() => {
        countdown--;
        confirmationElements.countdown.textContent = `Automatically closes in ${countdown}s`;

        if (countdown <= 0)
            closeConfirmation();
    }, 1000);
}

confirmationElements.cancel.addEventListener('click', closeConfirmation);

confirmationDialog.addEventListener('cancel', e => {
    e.preventDefault();
    closeConfirmation();
});

confirmationElements.confirm.addEventListener('click', async () => {
    const action = confirmationAction;

    closeConfirmation();

    if (action)
        await action();
});

// Toast message
const toast = document.createElement('div');
toast.className = 'offer-toast';
document.body.appendChild(toast);

let toastTimer = null;

export function showToast(message) {
    clearTimeout(toastTimer);

    toast.textContent = message;
    toast.classList.add('active');

    toastTimer = setTimeout(() => {
        toast.classList.remove('active');
    }, 3000);
}

// Create offer tile
function createOfferTile(offer) {
    const template = offer.type === 'BUY'
        ? offerTemplates.buy
        : offerTemplates.sell;

    const copy = template.content.cloneNode(true);
    const fields = {};

    for (const [key, selector] of Object.entries(offerElements)) {
        fields[key] = copy.querySelector(selector);
    }

    // Item
    fields.image.src = offer.img_path;
    fields.image.alt = offer.name;

    if (offer.glint)
        fields.image.classList.add(CSS.ench);

    fields.name.textContent = offer.name;
    if (offer.status === 'ACTIVE' && offer.is_top_offer) {
        fields.name.dataset.status = 'TOP';
    }
    else if (offer.status === 'FILLED') {
        fields.name.dataset.status = 'FILLED';
    }

    // Offer
    fields.status.textContent = offer.status;
    fields.status.dataset.status = offer.status;
    fields.price.textContent = formatAmountText(offer.price);

    // Filled
    fields.filled.textContent = `${formatAmountText(offer.filled_amount)} / ${formatAmountText(offer.original_amount)}`;

    // Progress bar
    fields.progress.dataset.value = offer.filled_amount;
    fields.progress.dataset.max = offer.original_amount;

    // Created at
    fields.createdAt.textContent = new Date(offer.created_at).toLocaleString();

    // Unclaimed
    fields.unclaimed.textContent = formatAmountText(
        offer.type === 'BUY'
            ? offer.unclaimed_amount
            : offer.unclaimed_amount * offer.price
    );

    fields.unclaimed.closest('.offer-progress-unclaimed').hidden = offer.unclaimed_amount === 0;

    // Actions
    fields.cancelButton.hidden = offer.status !== 'ACTIVE';
    fields.claimButton.hidden = offer.unclaimed_amount === 0;
    fields.cancelButton.closest('.offer-actions').hidden = fields.cancelButton.hidden && fields.claimButton.hidden;

    fields.cancelButton.addEventListener('click', e => {
        e.stopPropagation();

        showConfirmation('Are you sure you want to cancel this offer?', async () => {
            const response = await cancelOffer(offer.id);

            if (response?.success) {
                updateOffer(offer.id, {
                    status: 'CANCELED'
                });

                showToast('Offer canceled successfully');
            }
        });
    });

    fields.claimButton.addEventListener('click', e => {
        e.stopPropagation();

        const isBuy = offer.type === 'BUY';
        const claimType = isBuy ? 'items' : 'coins';

        showConfirmation(`Are you sure you want to collect ${claimType} from this offer?`, async () => {
            const response = await claimOffer(offer.id);

            if (response?.success) {
                updateOffer(offer.id, {
                    unclaimed_amount: 0
                });

                showToast(`${isBuy ? 'Items' : 'Coins'} collected successfully!`);
            }
        });
    });

    // Tooltip
    const tile = copy.querySelector('.offer-tile');
    addOfferTooltip(tile, offer);

    return copy;
}

// Amount formatting
function formatAmount(amount) {
    if (amount >= 1_000_000_000_000) return { value: (amount / 1_000_000_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'T' };
    if (amount >= 1_000_000_000) return { value: (amount / 1_000_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'B' };
    if (amount >= 1_000_000) return { value: (amount / 1_000_000).toFixed(1).replace(/\.0$/, ''), suffix: 'M' };
    if (amount >= 1_000) return { value: (amount / 1_000).toFixed(1).replace(/\.0$/, ''), suffix: 'K' };

    return { value: amount.toString(), suffix: '' };
}

function formatAmountText(amount) {
    const { value, suffix } = formatAmount(Number(amount));
    return `${value}${suffix}`;
}

// Position tooltip
function positionTooltip(x, y) {
    const offset = 12;
    const margin = 5;

    tooltip.style.left = `${Math.min(x + offset, window.innerWidth - tooltip.offsetWidth - margin)}px`;
    tooltip.style.top = `${Math.min(y + offset, window.innerHeight - tooltip.offsetHeight - margin)}px`;
}

// Tooltip
async function showOfferTooltip(offer) {
    tooltip.activeOfferId = offer.id;

    tooltip.name.textContent = offer.name;
    tooltip.type.textContent = offer.type;

    tooltip.type.className = offer.type === 'BUY'
        ? 'offer-type-buy'
        : 'offer-type-sell';

    // Market
    tooltip.market.hidden = offer.status !== 'ACTIVE';

    if (offer.status === 'ACTIVE') {
        tooltip.marketStatus.dataset.status = offer.is_top_offer;

        tooltip.marketStatus.textContent = offer.is_top_offer
            ? 'Top Offer'
            : offer.type === 'BUY'
                ? 'Outbid'
                : 'Undercut';

        tooltip.marketInfo.hidden = offer.is_top_offer;

        if (!offer.is_top_offer) {
            tooltip.bestPrice.textContent = Number(offer.best_price).toLocaleString('en-US');
            tooltip.betterOffers.textContent = `${offer.better_offers_count} (${formatAmountText(offer.better_offers_amount)} items)`;
        }
    }

    tooltip.amount.textContent = Number(offer.original_amount).toLocaleString('en-US');
    tooltip.filled.textContent = Number(offer.filled_amount).toLocaleString('en-US');
    tooltip.price.textContent = Number(offer.price).toLocaleString('en-US');

    if (offer.unclaimed_amount === 0) {
        tooltip.unclaimed.hidden = true;
    }
    else {
        tooltip.unclaimedLabel.textContent = `Unclaimed ${offer.type === 'BUY' ? 'items' : 'coins'}:`;

        tooltip.unclaimedAmount.textContent = offer.type === 'BUY'
            ? Number(offer.unclaimed_amount).toLocaleString('en-US')
            : (offer.unclaimed_amount * offer.price).toLocaleString('en-US');

        tooltip.unclaimedAmount.className = offer.type === 'SELL' ? CSS.coins : '';
        tooltip.unclaimedCoins.textContent = offer.type === 'SELL' ? ' coins' : '';

        tooltip.unclaimed.hidden = false;
    }

    tooltip.vendors.replaceChildren();
    tooltip.others.hidden = true;
    tooltip.others.textContent = '';

    tooltip.activeOfferId = offer.id;
    tooltip.classList.add('active');

    let data = vendorCache.get(offer.id);

    if (!data) {
        tooltip.vendors.textContent = 'Loading...';
        data = await getOfferVendors(offer.id);

        if (!data) {
            if (tooltip.activeOfferId === offer.id)
                tooltip.vendors.textContent = 'Unable to load vendors.';

            return;
        }

        vendorCache.set(offer.id, data);
    }

    // Ignore outdated requests
    if (tooltip.activeOfferId !== offer.id) return;

    tooltip.vendors.replaceChildren();

    data.vendors.forEach(vendor => {
        const fragment = offerTemplates.vendor.content.cloneNode(true);

        fragment.querySelector('[data-id="player"]').textContent = `${Number(vendor.amount).toLocaleString('en-US')}x ${vendor.player_name}`;

        fragment.querySelector('[data-id="time"]').textContent = formatTimeAgo(vendor.last_trade_at);

        tooltip.vendors.appendChild(fragment);
    });

    tooltip.others.hidden = data.others === 0;
    tooltip.others.textContent = `+${data.others} others`;

    positionTooltip(tooltip.mouseX, tooltip.mouseY);
}

function addOfferTooltip(tile, offer) {
    tile.addEventListener('mouseenter', () => {
        clearTimeout(tooltip.timer);

        tooltip.activeOfferId = null;
        tooltip.classList.remove('active');

        tooltip.timer = setTimeout(() => {
            showOfferTooltip(offer);
        }, tooltip.delay);
    });

    tile.addEventListener('mousemove', e => {
        tooltip.mouseX = e.clientX;
        tooltip.mouseY = e.clientY;
        positionTooltip(e.clientX, e.clientY);
    });

    tile.addEventListener('mouseleave', () => {
        clearTimeout(tooltip.timer);
        tooltip.activeOfferId = null;
        tooltip.classList.remove('active');
    });

    tile.addEventListener('click', () => {
        clearTimeout(tooltip.timer);
        showOfferTooltip(offer);
    });
}

// Time formatting
function formatTimeAgo(date) {
    const seconds = Math.floor((Date.now() - new Date(date).getTime()) / 1000);

    if (seconds < 60) return `${seconds}s ago`;
    if (seconds < 3600) return `${Math.floor(seconds / 60)}m ago`;
    if (seconds < 86400) return `${Math.floor(seconds / 3600)}h ago`;

    return `${Math.floor(seconds / 86400)}d ago`;
}

// Render offers
function renderOffers() {
    const buyOffers = offers.filter(offer => offer.type === 'BUY');
    const sellOffers = offers.filter(offer => offer.type === 'SELL');

    elements.buyOfferCounter.textContent = `${buyOffers.length}`;
    elements.sellOfferCounter.textContent = `${sellOffers.length}`;

    const buyFragment = document.createDocumentFragment();
    const sellFragment = document.createDocumentFragment();

    buyOffers.forEach(offer => buyFragment.append(createOfferTile(offer)));
    sellOffers.forEach(offer => sellFragment.append(createOfferTile(offer)));

    elements.buyOffers.replaceChildren(buyFragment);
    elements.sellOffers.replaceChildren(sellFragment);
}

// Update offer
function updateOffer(offerId, updates) {
    const offer = offers.find(offer => offer.id === offerId);
    if (!offer) return;

    Object.assign(offer, updates);

    offers = offers.filter(offer =>
    offer.status === 'ACTIVE' || offer.unclaimed_amount > 0
    );

    renderOffers();
}

// Display offers
async function displayOffers() {

    if (!await isPlayerLoggedIn()) {

        const message = document.createElement('div');
        message.classList.add('inventory-message');

        const img = document.createElement('img');
        img.src = './images/placeholder.png';

        message.append(img, 'Please log in to view your offers!');

        elements.offersContainer.replaceChildren(message);
        return;
    }

    const data = await getPlayerOffers();
    if (!data) return;

    offers = data;
    offers.sort((a, b) => new Date(a.created_at) - new Date(b.created_at));

    renderOffers();
}

displayOffers();
