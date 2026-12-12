export async function getTags() {
    try {
        const response = await fetch('/php/get_tags.php');

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return [];
    }
}

export async function getItems(filters = {}) {
    try {

        const response = await fetch('/php/get_items.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ filters })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return [];
    }
}

export async function getItemStats(itemId) {
    try {
        const response = await fetch('/php/get_items.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ id: itemId })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();
    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getItemSuggestions(query) {
    try {
        const response = await fetch('/php/get_items.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ suggestions: query })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();
    }
    catch (error) {
        console.error('Request failed:', error);
        return [];
    }
}

export async function searchItems(query) {
    try {
        const response = await fetch('/php/get_items.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ search: query })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return [];
    }
}

export async function getTopOffers(itemId) {
    try {
        const response = await fetch('/php/get_top_offers.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ item_id: itemId })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return { buy: [], sell: [] };
    }
}

export async function getPurse() {
    try {
        const response = await fetch('/php/get_user_data.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'get_purse' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return (await response.json()).data;

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getPlayerItems(itemId = null) {
    try {
        const response = await fetch('/php/get_user_data.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'get_items', item_id: itemId })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return (await response.json()).data;

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getPlayerInventory() {
    try {
        const response = await fetch('/php/get_user_data.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'get_inventory' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return (await response.json()).data;

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function isPlayerLoggedIn() {
    try {
        const response = await fetch('/php/player_session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'check' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getSession() {
    try {
        const response = await fetch('/php/player_session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'getSession' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getCsrfToken() {
    try {
        const response = await fetch('/php/player_session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'getCsrfToken' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function logoutPlayer(csrfToken = null) {
    try {
        const response = await fetch('/php/player_session.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'logout',
                csrf_token: csrfToken
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function loginPlayer(name, password) {
    try {
        const response = await fetch('/php/player_auth.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                name: name,
                password: password
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getPlayerOffers() {
    try {
        const response = await fetch('/php/offers.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ action: 'getOffers' })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function getOfferVendors(offerId) {
    try {
        const response = await fetch('/php/offers.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'getOfferVendors',
                offer_id: offerId
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function cancelOffer(offerId) {
    try {
        const response = await fetch('/php/offers.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'cancelOffer',
                offer_id: offerId
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}

export async function claimOffer(offerId) {
    try {
        const response = await fetch('/php/offers.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'claimOffer',
                offer_id: offerId
            })
        });

        if (!response.ok) {
            throw new Error(`HTTP error: ${response.status}`);
        }

        return await response.json();

    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}


export async function getPlayerHistory(filters = {}) {
    try {
        const response = await fetch('/php/history.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(filters)
        });

        const data = await response.json();
        if (!response.ok) return data;
        return data;
    }
    catch (error) {
        console.error('Request failed:', error);
        return null;
    }
}
