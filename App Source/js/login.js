import { loginPlayer, getSession, isPlayerLoggedIn, getCsrfToken, logoutPlayer } from './api.js';

const form = document.getElementById('login-form');
const usernameInput = document.getElementById('username');
const passwordInput = document.getElementById('password');
const passwordToggle = document.getElementById('password-toggle');
const loginSubmit = document.getElementById('login-submit');
const formMessage = document.getElementById('form-message');
const loggedInPanel = document.getElementById('logged-in-panel');
const loggedInName = document.getElementById('logged-in-name');
const logoutButton = document.getElementById('logout-button');
const logoutMessage = document.getElementById('logout-message');
const loginTitle = document.getElementById('login-title');
const loginDescription = document.getElementById('login-description');

function showMessage(element, message, isError = true) {
    element.textContent = message;
    element.hidden = !message;
    element.classList.toggle('success', !isError);
    element.classList.toggle('error', isError);
}

// API payloads may expose the player name under different session field names.
function getPlayerName(session) {
    if (!session || typeof session !== 'object') return '';

    const direct = [
        session.player_name,
        session.username,
        session.name,
        session.playerName,
        session.player?.name,
        session.player?.username,
        session.data?.player_name,
        session.data?.username,
        session.data?.name,
        session.data?.player?.name
    ].find(value => typeof value === 'string' && value.trim());

    return direct ? direct.trim() : '';
}

function sessionIsActive(session) {
    if (!session || typeof session !== 'object') return false;

    if (session.logged_in === true || session.loggedIn === true ||
        session.is_logged_in === true || session.isLoggedIn === true ||
        session.authenticated === true) {
        return true;
    }
    if (session.data && session.data !== session && sessionIsActive(session.data)) {
        return true;
    }

    // Some endpoints return the session data directly, with a player identifier.
    return Boolean(
        session.player_id || session.playerId ||
        session.player_name || session.username ||
        session.player?.id || session.player?.name
    );
}

function extractCsrfToken(result) {
    if (typeof result === 'string') return result;
    if (!result || typeof result !== 'object') return null;

    return result.csrf_token ??
        result.csrfToken ??
        result.token ??
        result.data?.csrf_token ??
        result.data?.csrfToken ??
        result.data?.token ??
        null;
}

function setLoggedIn(name) {
    const displayName = name || 'Logged in player';

    form.hidden = true;
    loggedInPanel.hidden = false;
    loggedInName.textContent = displayName;
    loginTitle.textContent = 'Welcome';
    loginDescription.textContent = 'You are successfully signed in to bazar.';
    showMessage(formMessage, '');
    showMessage(logoutMessage, '');
}

function setLoggedOut() {
    form.hidden = false;
    loggedInPanel.hidden = true;
    loggedInName.textContent = '';
    loginTitle.textContent = 'Log in';
    loginDescription.textContent = 'Sign in to continue to your marketplace account.';
    passwordInput.value = '';
}

async function restoreSession() {
    try {
        const session = await getSession();

        if (sessionIsActive(session)) {
            setLoggedIn(getPlayerName(session));
            return;
        }

        // Fallback for installations where check returns the authoritative login state.
        const check = await isPlayerLoggedIn();
        const active = check === true ||
            check?.logged_in === true ||
            check?.loggedIn === true ||
            check?.is_logged_in === true ||
            check?.isLoggedIn === true ||
            check?.data?.logged_in === true ||
            check?.data?.loggedIn === true;

        if (active) {
            setLoggedIn(getPlayerName(session) || getPlayerName(check));
        } else {
            setLoggedOut();
        }
    } catch (error) {
        console.error('Could not restore player session:', error);
        setLoggedOut();
        showMessage(formMessage, 'Could not check your login session. Please try again.');
    }
}

form.addEventListener('submit', async event => {
    event.preventDefault();

    const username = usernameInput.value.trim();
    const password = passwordInput.value;

    if (!username || !password) {
        showMessage(formMessage, 'Please enter your username and password.');
        return;
    }

    loginSubmit.disabled = true;
    loginSubmit.textContent = 'LOGGING IN...';
    showMessage(formMessage, '');

    try {
        const result = await loginPlayer(username, password);

        if (!result || result.success !== true) {
            showMessage(formMessage, result?.message || 'Login failed. Check your username and password.');
            return;
        }

        // Read the PHP session to display the canonical account name.
        const session = await getSession();
        setLoggedIn(getPlayerName(session) || username);
        passwordInput.value = '';
    }
    catch (error) {
        console.error('Login failed:', error);
        showMessage(formMessage, 'A server error occurred while logging in. Please try again.');
    }
    finally {
        loginSubmit.disabled = false;
        loginSubmit.textContent = 'LOG IN';
    }
});

passwordToggle.addEventListener('click', () => {
    const reveal = passwordInput.type === 'password';
    passwordInput.type = reveal ? 'text' : 'password';
    passwordToggle.textContent = reveal ? 'HIDE' : 'SHOW';
    passwordToggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
    passwordToggle.setAttribute('aria-pressed', String(reveal));
});

logoutButton.addEventListener('click', async () => {
    logoutButton.disabled = true;
    logoutButton.textContent = 'LOGGING OUT...';
    showMessage(logoutMessage, '');

    try {
        const csrfResult = await getCsrfToken();
        const csrfToken = extractCsrfToken(csrfResult);

        if (!csrfToken) {
            showMessage(logoutMessage, 'Could not obtain the security token. Please refresh and try again.');
            return;
        }

        const result = await logoutPlayer(csrfToken);

        if (!result || result.success !== true) {
            showMessage(logoutMessage, result?.message || 'Logout failed. Please try again.');
            return;
        }

        setLoggedOut();
        usernameInput.value = '';
        showMessage(formMessage, 'You have been logged out.', false);
    }
    catch (error) {
        console.error('Logout failed:', error);
        showMessage(logoutMessage, 'A server error occurred while logging out. Please try again.');
    }
    finally {
        logoutButton.disabled = false;
        logoutButton.textContent = 'LOG OUT';
    }
});

restoreSession();
