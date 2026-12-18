import {

    state,

    login,

    logout,

    loadPickupRequests

} from './model.js';


// ==========================================
// DOM ELEMENTS
// ==========================================

const $ = id => document.getElementById(id);

const loginSection = $('loginSection');
const dashboardSection = $('dashboardSection');

const loginForm = $('loginForm');
const loginBtn = $('loginBtn');
const logoutBtn = $('logoutBtn');
const refreshBtn = $('refreshBtn');

const loginMessage = $('loginMessage');
const message = $('message');

const welcomeName = $('welcomeName');
const requestRows = $('requestRows');

let sessionVersion = 0;


// ==========================================
// DISPLAY MESSAGE
// ==========================================

function showMessage(element, text, type = '') {

    element.textContent = text;

    element.className = `message ${type}`;

}


// ==========================================
// SHOW LOGIN
// ==========================================

function showLogin() {

    loginSection.hidden = false;

    dashboardSection.hidden = true;

    logoutBtn.hidden = true;

    requestRows.replaceChildren();

    loginForm.reset();

    welcomeName.textContent = 'Welcome, Passenger';

    showMessage(message, '');

    showMessage(loginMessage, '');

}


// ==========================================
// SHOW DASHBOARD
// ==========================================

function showDashboard() {

    loginSection.hidden = true;

    dashboardSection.hidden = false;

    logoutBtn.hidden = false;

    welcomeName.textContent =
        `Welcome, ${state.user.full_name}`;

}


// ==========================================
// RENDER PICKUP REQUESTS
// ==========================================

function renderRequests(requests) {

    requestRows.replaceChildren();

    if (requests.length === 0) {

        const row = document.createElement('tr');

        const cell = document.createElement('td');

        cell.colSpan = 6;

        cell.className = 'empty-row';

        cell.textContent = 'No pickup requests found.';

        row.appendChild(cell);

        requestRows.appendChild(row);

        return;

    }

    requests.forEach(request => {

        const row = document.createElement('tr');

        const values = [

            request.request_id,

            request.trip_id,

            request.passenger_id,

            request.pickup_address,

            request.number_of_seats,

            request.request_status

        ];

        values.forEach(value => {

            const cell = document.createElement('td');

            cell.textContent = value ?? 'N/A';

            row.appendChild(cell);

        });

        requestRows.appendChild(row);

    });

}


// ==========================================
// LOAD PICKUP REQUESTS
// ==========================================

async function controlLoadRequests() {

    if (!state.token) return;

    const currentSession = sessionVersion;

    refreshBtn.disabled = true;

    showMessage(message, 'Loading pickup requests...');

    try {

        const requests = await loadPickupRequests();

        if (currentSession !== sessionVersion) return;

        renderRequests(requests);

        showMessage(

            message,

            `${requests.length} pickup request(s) retrieved successfully.`,

            'success'

        );

    } catch (error) {

        if (currentSession !== sessionVersion) return;

        if (error.status === 401 || error.status === 403) {

            sessionVersion++;

            logout();

            showLogin();

            showMessage(

                loginMessage,

                'Your session is no longer authorized. Please sign in again.',

                'error'

            );

            return;

        }

        showMessage(message, error.message, 'error');

    } finally {

        refreshBtn.disabled = false;

    }

}


// ==========================================
// LOGIN CONTROLLER
// ==========================================

async function controlLogin(event) {

    event.preventDefault();

    const email = $('email').value.trim();

    const password = $('password').value;

    loginBtn.disabled = true;

    loginBtn.textContent = 'Signing in...';

    showMessage(loginMessage, '');

    try {

        await login(email, password);

        sessionVersion++;

        loginForm.reset();

        showDashboard();

        await controlLoadRequests();

    } catch (error) {

        showMessage(

            loginMessage,

            error.message,

            'error'

        );

    } finally {

        loginBtn.disabled = false;

        loginBtn.textContent = 'Sign In';

    }

}


// ==========================================
// LOGOUT CONTROLLER
// ==========================================

function controlLogout() {

    sessionVersion++;

    logout();

    showLogin();

    showMessage(

        loginMessage,

        'You have been logged out successfully.',

        'success'

    );

}


// ==========================================
// EVENT LISTENERS
// ==========================================

loginForm.addEventListener('submit', controlLogin);

logoutBtn.addEventListener('click', controlLogout);

refreshBtn.addEventListener('click', controlLoadRequests);


// ==========================================
// INITIALIZATION
// ==========================================

showLogin();