// ==========================================
// 1. STATE & HELPERS
// ==========================================
// API_BASE_URL didefinisikan di js/config.js

let currentContacts = [];
let selectedContact = null;
let editingContactId = null; // null = mode tambah, angka = mode edit

const AVATAR_CLASSES = ['avatar-one', 'avatar-two', 'avatar-three', 'avatar-four'];

// Membungkus fetch + JSON agar pemanggilan API lebih ringkas
async function apiRequest(path, method = 'GET', body = null) {

    const options = {
        method: method,
        credentials: 'same-origin',
        headers: {}
    };

    if (body !== null) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    const response = await fetch(`${API_BASE_URL}${path}`, options);
    const result = await response.json();

    return { ok: response.ok, status: response.status, result: result };
}

function firstLetter(text) {
    return (text || 'U').trim().charAt(0).toUpperCase() || 'U';
}


// ==========================================
// 2. CHECK LOGIN SESSION
// ==========================================

async function checkSession() {
    document.body.style.visibility = 'hidden';

    try {
        const { ok, result } = await apiRequest('/me');

        if (!ok) {
            window.location.replace('login.html');
            return;
        }

        document.getElementById('myProfileName').textContent =
            result.data.name || 'User';

        document.getElementById('myProfilePhone').textContent =
            result.data.phone || '';

        document.getElementById('myAvatar').textContent =
            firstLetter(result.data.name);

        document.body.style.visibility = 'visible';

        initializeApp();

    } catch (error) {
        console.error('Session verification error:', error);

        alert('Unable to verify your login session. Please sign in again.');

        window.location.replace('login.html');
    }
}


// ==========================================
// 3. INITIALIZE APPLICATION
// ==========================================

function initializeApp() {

    // Sidebar
    const contactList = document.getElementById('contactList');
    const searchInput = document.getElementById('contactSearch');
    const addContactButton = document.getElementById('addContactButton');
    const logoutButton = document.getElementById('logoutButton');
    const deleteAccountButton = document.getElementById('deleteAccountButton');

    // Chat header
    const chatName = document.getElementById('chatUserName');
    const chatAvatar = document.getElementById('chatAvatar');
    const chatStatus = document.getElementById('chatUserStatus');
    const editContactButton = document.getElementById('editContactButton');
    const deleteContactButton = document.getElementById('deleteContactButton');

    // Chat body
    const messageArea = document.getElementById('messageArea');
    const messageInput = document.getElementById('messageInput');
    const sendButton = document.getElementById('sendButton');

    // Contact modal
    const contactModal = document.getElementById('contactModal');
    const contactModalTitle = document.getElementById('contactModalTitle');
    const contactForm = document.getElementById('contactForm');
    const contactNameInput = document.getElementById('contactName');
    const contactPhoneInput = document.getElementById('contactPhone');
    const contactFormResult = document.getElementById('contactFormResult');
    const closeContactModalButton = document.getElementById('closeContactModal');
    const cancelContactButton = document.getElementById('cancelContactButton');
    const submitContactButton = document.getElementById('submitContactButton');

    // Delete account modal
    const deleteAccountModal = document.getElementById('deleteAccountModal');
    const deleteAccountForm = document.getElementById('deleteAccountForm');
    const deletePasswordInput = document.getElementById('deletePassword');
    const deleteAccountResult = document.getElementById('deleteAccountResult');
    const closeDeleteAccountButton = document.getElementById('closeDeleteAccountModal');
    const cancelDeleteAccountButton = document.getElementById('cancelDeleteAccountButton');
    const submitDeleteAccountButton = document.getElementById('submitDeleteAccountButton');

    loadContacts();


    // ======================================
    // 4. READ - LOAD CONTACTS
    // ======================================

    async function loadContacts() {

        contactList.innerHTML = '<div class="contact-loading">Loading contacts...</div>';

        try {
            const { ok, status, result } = await apiRequest('/contacts');

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                throw new Error(result.message || 'Failed to load contacts');
            }

            currentContacts = result.data || [];

            renderContacts(filterContacts());

        } catch (error) {
            console.error('Load contacts error:', error);

            contactList.innerHTML =
                '<div class="contact-loading">Failed to load contacts.</div>';
        }
    }

    function filterContacts() {
        const keyword = searchInput.value.toLowerCase().trim();

        return currentContacts.filter(contact => {
            const name = (contact.contact_name || '').toLowerCase();
            const phone = (contact.phone || '').toLowerCase();

            return name.includes(keyword) || phone.includes(keyword);
        });
    }


    // ======================================
    // 5. DISPLAY CONTACTS
    // ======================================

    function renderContacts(contacts) {

        contactList.innerHTML = '';

        if (contacts.length === 0) {
            contactList.innerHTML = currentContacts.length === 0
                ? '<div class="contact-loading">No contacts yet. Click + to add one.</div>'
                : '<div class="contact-loading">No contacts match your search.</div>';
            return;
        }

        contacts.forEach((contact, index) => {

            const contactElement = document.createElement('div');
            contactElement.className = 'contact';

            if (selectedContact && selectedContact.id === contact.id) {
                contactElement.classList.add('active');
            }

            const avatarElement = document.createElement('div');
            avatarElement.className = `avatar ${AVATAR_CLASSES[index % AVATAR_CLASSES.length]}`;
            avatarElement.textContent = firstLetter(contact.contact_name);

            const contactInfo = document.createElement('div');
            contactInfo.className = 'contact-info';

            const nameElement = document.createElement('h4');
            nameElement.textContent = contact.contact_name || 'Unknown';

            const phoneElement = document.createElement('p');
            phoneElement.textContent = contact.phone || '';

            contactInfo.appendChild(nameElement);
            contactInfo.appendChild(phoneElement);

            contactElement.appendChild(avatarElement);
            contactElement.appendChild(contactInfo);

            contactElement.addEventListener('click', function () {
                selectContact(contact);
            });

            contactList.appendChild(contactElement);
        });
    }


    // ======================================
    // 6. SELECT CONTACT
    // ======================================

    function selectContact(contact) {

        selectedContact = contact;

        renderContacts(filterContacts());

        chatName.textContent = contact.contact_name || 'Unknown';
        chatAvatar.textContent = firstLetter(contact.contact_name);
        chatStatus.textContent = contact.phone || '';

        messageArea.innerHTML = `
            <div class="date-divider">
                <span>Conversation</span>
            </div>

            <div class="empty-chat">
                <p>No messages yet. Start a conversation!</p>
            </div>
        `;

        messageInput.disabled = false;
        sendButton.disabled = false;
        editContactButton.hidden = false;
        deleteContactButton.hidden = false;
    }

    function clearSelection() {

        selectedContact = null;

        chatName.textContent = 'Select a contact';
        chatAvatar.textContent = '?';
        chatStatus.textContent = 'No conversation selected';

        messageArea.innerHTML = `
            <div class="empty-chat">
                <p>Select a contact to start a conversation.</p>
            </div>
        `;

        messageInput.value = '';
        messageInput.disabled = true;
        sendButton.disabled = true;
        editContactButton.hidden = true;
        deleteContactButton.hidden = true;
    }


    // ======================================
    // 7. SEARCH CONTACTS
    // ======================================

    searchInput.addEventListener('input', function () {
        renderContacts(filterContacts());
    });


    // ======================================
    // 8. CREATE / UPDATE CONTACT (MODAL)
    // ======================================

    function openContactModal(contact = null) {

        editingContactId = contact ? contact.id : null;

        contactModalTitle.textContent = contact ? 'Edit Contact' : 'Add Contact';
        submitContactButton.textContent = contact ? 'Save Changes' : 'Add Contact';

        contactNameInput.value = contact ? contact.contact_name : '';
        contactPhoneInput.value = contact ? contact.phone : '';
        contactFormResult.textContent = '';
        submitContactButton.disabled = false;

        contactModal.classList.add('show');
        contactNameInput.focus();
    }

    function closeContactModal() {
        contactModal.classList.remove('show');
        contactForm.reset();
        contactFormResult.textContent = '';
        editingContactId = null;
    }

    addContactButton.addEventListener('click', () => openContactModal());
    editContactButton.addEventListener('click', () => openContactModal(selectedContact));
    closeContactModalButton.addEventListener('click', closeContactModal);
    cancelContactButton.addEventListener('click', closeContactModal);

    contactModal.addEventListener('click', function (event) {
        if (event.target === contactModal) {
            closeContactModal();
        }
    });

    contactForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        const contactName = contactNameInput.value.trim();
        const phone = contactPhoneInput.value.trim();

        if (contactName === '' || phone === '') {
            contactFormResult.textContent = 'Please enter a name and a phone number.';
            return;
        }

        const isEditing = editingContactId !== null;

        submitContactButton.disabled = true;
        contactFormResult.textContent = isEditing ? 'Saving...' : 'Adding...';

        try {
            const { ok, status, result } = isEditing
                ? await apiRequest(`/contacts/${editingContactId}`, 'PUT',
                    { contact_name: contactName, phone: phone })
                : await apiRequest('/contacts', 'POST',
                    { contact_name: contactName, phone: phone });

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                contactFormResult.textContent =
                    result.message || 'Failed to save contact.';
                submitContactButton.disabled = false;
                return;
            }

            const savedId = result.data.id;

            closeContactModal();
            await loadContacts();

            // Perbarui header chat jika kontak yang sedang dibuka diedit
            if (isEditing && selectedContact && selectedContact.id === savedId) {
                const updated = currentContacts.find(c => c.id === savedId);
                if (updated) {
                    selectContact(updated);
                }
            }

        } catch (error) {
            console.error('Save contact error:', error);

            contactFormResult.textContent =
                'Unable to connect to the server. Please try again.';
            submitContactButton.disabled = false;
        }
    });


    // ======================================
    // 9. DELETE CONTACT
    // ======================================

    deleteContactButton.addEventListener('click', async function () {

        if (!selectedContact) {
            return;
        }

        const confirmation = confirm(
            `Delete contact "${selectedContact.contact_name}"?`
        );

        if (!confirmation) {
            return;
        }

        try {
            const { ok, status, result } =
                await apiRequest(`/contacts/${selectedContact.id}`, 'DELETE');

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                alert(result.message || 'Failed to delete contact.');
                return;
            }

            clearSelection();
            await loadContacts();

        } catch (error) {
            console.error('Delete contact error:', error);
            alert('Unable to connect to the server. Please try again.');
        }
    });


    // ======================================
    // 10. SEND MESSAGE (SEMENTARA - Kriteria 3)
    // ======================================
    // Saat ini pesan hanya ditampilkan di layar.
    // Pengiriman ke server (POST /api/chat/messages) dikerjakan di Kriteria 3.

    function sendMessage() {

        const message = messageInput.value.trim();

        if (message === '' || !selectedContact) {
            return;
        }

        const messageElement = document.createElement('div');
        messageElement.classList.add('message', 'sent');

        const bubble = document.createElement('div');
        bubble.className = 'message-bubble';

        const textElement = document.createElement('p');
        textElement.textContent = message;

        const timeElement = document.createElement('span');
        timeElement.textContent = new Date().toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit'
        });

        bubble.appendChild(textElement);
        bubble.appendChild(timeElement);
        messageElement.appendChild(bubble);

        const emptyState = messageArea.querySelector('.empty-chat');
        if (emptyState) {
            emptyState.remove();
        }

        messageArea.appendChild(messageElement);
        messageArea.scrollTop = messageArea.scrollHeight;

        messageInput.value = '';
    }

    sendButton.addEventListener('click', sendMessage);

    messageInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            sendMessage();
        }
    });


    // ======================================
    // 11. LOGOUT
    // ======================================

    logoutButton.addEventListener('click', async function () {

        if (!confirm('Are you sure you want to logout?')) {
            return;
        }

        logoutButton.disabled = true;

        try {
            const { ok, result } = await apiRequest('/logout', 'POST');

            if (!ok) {
                throw new Error(result.message || 'Logout failed.');
            }

            sessionStorage.removeItem('currentUser');

            window.location.replace('login.html');

        } catch (error) {
            console.error('Logout error:', error);

            alert('Unable to logout. Please try again.');

            logoutButton.disabled = false;
        }
    });


    // ======================================
    // 12. DELETE ACCOUNT
    // ======================================

    function openDeleteAccountModal() {
        deletePasswordInput.value = '';
        deleteAccountResult.textContent = '';
        submitDeleteAccountButton.disabled = false;
        deleteAccountModal.classList.add('show');
        deletePasswordInput.focus();
    }

    function closeDeleteAccountModal() {
        deleteAccountModal.classList.remove('show');
        deleteAccountForm.reset();
        deleteAccountResult.textContent = '';
    }

    deleteAccountButton.addEventListener('click', openDeleteAccountModal);
    closeDeleteAccountButton.addEventListener('click', closeDeleteAccountModal);
    cancelDeleteAccountButton.addEventListener('click', closeDeleteAccountModal);

    deleteAccountModal.addEventListener('click', function (event) {
        if (event.target === deleteAccountModal) {
            closeDeleteAccountModal();
        }
    });

    deleteAccountForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        const password = deletePasswordInput.value;

        if (password === '') {
            deleteAccountResult.textContent = 'Please enter your password.';
            return;
        }

        submitDeleteAccountButton.disabled = true;
        deleteAccountResult.textContent = 'Deleting account...';

        try {
            const { ok, result } =
                await apiRequest('/users/me', 'DELETE', { password: password });

            if (!ok) {
                deleteAccountResult.textContent =
                    result.message || 'Failed to delete account.';
                submitDeleteAccountButton.disabled = false;
                return;
            }

            sessionStorage.removeItem('currentUser');

            alert('Your account has been deleted.');

            window.location.replace('register.html');

        } catch (error) {
            console.error('Delete account error:', error);

            deleteAccountResult.textContent =
                'Unable to connect to the server. Please try again.';
            submitDeleteAccountButton.disabled = false;
        }
    });

}


// ==========================================
// 13. START APPLICATION
// ==========================================

checkSession();
