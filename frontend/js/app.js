// ==========================================
// 1. STATE & HELPERS
// ==========================================
// API_BASE_URL dan storageUrl() didefinisikan di js/config.js

let currentUser = null;
let currentContacts = [];
let selectedContact = null;
let editingContactId = null; // null = mode tambah, angka = mode edit

const AVATAR_CLASSES = ['avatar-one', 'avatar-two', 'avatar-three', 'avatar-four'];
const POLL_INTERVAL_MS = 3000;
const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
const MAX_IMAGE_SIZE = 5 * 1024 * 1024; // 5 MB

// Membungkus fetch + JSON. body boleh objek (dikirim JSON) atau FormData.
async function apiRequest(path, method = 'GET', body = null) {

    const options = {
        method: method,
        credentials: 'same-origin',
        headers: {}
    };

    if (body instanceof FormData) {
        options.body = body; // Content-Type multipart diatur otomatis oleh browser
    } else if (body !== null) {
        options.headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    const response = await fetch(`${API_BASE_URL}${path}`, options);
    const result = await response.json();

    return { ok: response.ok, status: response.status, result: result };
}

// LAZY LOADING: gambar baru diunduh saat elemennya mendekati layar (viewport).
// Sebelum itu <img> hanya berisi data-src dan placeholder abu-abu (class "lazy").
const lazyObserver = ('IntersectionObserver' in window)
    ? new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) {
                return;
            }

            const image = entry.target;
            lazyObserver.unobserve(image);
            image.src = image.dataset.src;
        });
    }, { rootMargin: '150px' })
    : null;

function lazyImage(image, src) {
    image.decoding = 'async';

    if (lazyObserver === null) {
        image.src = src; // browser lama: muat langsung
        return image;
    }

    image.classList.add('lazy');
    image.dataset.src = src;
    image.addEventListener('load', function () {
        image.classList.remove('lazy');
    }, { once: true });
    lazyObserver.observe(image);

    return image;
}

function firstLetter(text) {
    return (text || 'U').trim().charAt(0).toUpperCase() || 'U';
}

// Menampilkan foto bila ada, jika tidak huruf pertama nama
function setAvatar(element, name, picturePath) {
    element.textContent = '';

    if (picturePath) {
        const image = document.createElement('img');
        image.alt = name || 'avatar';
        lazyImage(image, storageUrl(picturePath));
        element.appendChild(image);
        return;
    }

    element.textContent = firstLetter(name);
}

// Validasi di sisi klien (server tetap memvalidasi ulang)
function validateName(name) {
    if (name === '') {
        return 'Name is required.';
    }

    if (/\d/.test(name)) {
        return 'Name must not contain numbers.';
    }

    if (!/^\p{L}[\p{L}\s.'\-]*$/u.test(name)) {
        return "Name may only contain letters, spaces, '.', ''' and '-'.";
    }

    return null;
}

function validatePhone(phone) {
    const clean = phone.replace(/[\s\-()]/g, '');

    if (/\p{L}/u.test(clean)) {
        return 'Phone number must not contain letters.';
    }

    if (!/^\+?[0-9]{8,15}$/.test(clean)) {
        return 'Phone number must contain 8-15 digits (optionally starting with +).';
    }

    return null;
}


// Format waktu di daftar kontak (gaya WhatsApp):
// hari ini = jam, kemarin = "Yesterday", selain itu = tanggal
function formatContactTime(createdAt) {
    if (!createdAt) {
        return '';
    }

    const pad = number => String(number).padStart(2, '0');
    const now = new Date();
    const yesterday = new Date(now.getTime() - 24 * 60 * 60 * 1000);
    const toDateKey = date =>
        `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

    // createdAt berformat "YYYY-MM-DD HH:MM:SS"
    const datePart = createdAt.slice(0, 10);

    if (datePart === toDateKey(now)) {
        return createdAt.slice(11, 16);
    }

    if (datePart === toDateKey(yesterday)) {
        return 'Yesterday';
    }

    return `${datePart.slice(8, 10)}/${datePart.slice(5, 7)}/${datePart.slice(0, 4)}`;
}

// Teks pratinjau pesan terakhir di bawah nama kontak
function lastMessagePreview(contact) {
    const last = contact.last_message;

    if (!last) {
        return contact.phone || '';
    }

    const prefix = last.from_me ? 'You: ' : '';

    if (last.has_image) {
        return prefix + '\u{1F4F7} ' + (last.text || 'Photo');
    }

    return prefix + last.text;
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

        currentUser = result.data;

        document.getElementById('myProfileName').textContent =
            currentUser.name || 'User';

        document.getElementById('myProfilePhone').textContent =
            currentUser.phone || '';

        setAvatar(
            document.getElementById('myAvatar'),
            currentUser.name,
            currentUser.profile_picture
        );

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
    const notifyButton = document.getElementById('notifyButton');
    const notifyTestButton = document.getElementById('notifyTestButton');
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
    const imageButton = document.getElementById('imageButton');
    const imageInput = document.getElementById('imageInput');

    // Image preview modal
    const imageModal = document.getElementById('imageModal');
    const imagePreview = document.getElementById('imagePreview');
    const imageCaptionInput = document.getElementById('imageCaption');
    const imageModalResult = document.getElementById('imageModalResult');
    const closeImageModalButton = document.getElementById('closeImageModal');
    const cancelImageButton = document.getElementById('cancelImageButton');
    const sendImageButton = document.getElementById('sendImageButton');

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

    // State percakapan
    let lastMessageId = 0;
    let pollTimer = null;
    let isFetching = false;
    let isLoadingContacts = false;
    let pendingImageFile = null;

    loadContacts();

    // Daftar kontak diperbarui berkala agar pesan terakhir & badge belum dibaca selalu baru
    setInterval(() => loadContacts(true), POLL_INTERVAL_MS);


    // ======================================
    // 4. READ - LOAD CONTACTS
    // ======================================

    async function loadContacts(silent = false) {

        if (isLoadingContacts) {
            return;
        }

        isLoadingContacts = true;

        if (!silent) {
            contactList.innerHTML = '<div class="contact-loading">Loading contacts...</div>';
        }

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

            // Kontak yang sedang dibuka: pakai data terbaru dari server
            if (selectedContact) {
                const fresh = currentContacts.find(c => c.id === selectedContact.id);
                if (fresh) {
                    selectedContact = fresh;
                }
            }

            renderContacts(filterContacts());

        } catch (error) {
            console.error('Load contacts error:', error);

            if (!silent) {
                contactList.innerHTML =
                    '<div class="contact-loading">Failed to load contacts.</div>';
            }

        } finally {
            isLoadingContacts = false;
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
    // 5. DISPLAY CONTACTS (gaya WhatsApp)
    // ======================================
    // Urut dari percakapan terbaru. Di bawah nama: pesan terakhir.
    // Di kanan: jam pesan terakhir + badge jumlah pesan belum dibaca.

    function renderContacts(contacts) {

        contactList.innerHTML = '';

        if (contacts.length === 0) {
            contactList.innerHTML = currentContacts.length === 0
                ? '<div class="contact-loading">No contacts yet. Click + to add one.</div>'
                : '<div class="contact-loading">No contacts match your search.</div>';
            return;
        }

        const sorted = [...contacts].sort((a, b) => {
            const timeA = a.last_message ? a.last_message.created_at : '';
            const timeB = b.last_message ? b.last_message.created_at : '';

            if (timeA !== timeB) {
                return timeA < timeB ? 1 : -1;
            }

            return (a.contact_name || '').localeCompare(b.contact_name || '');
        });

        sorted.forEach((contact, index) => {

            const isActive = selectedContact && selectedContact.id === contact.id;

            // Kontak yang sedang dibuka dan terlihat dianggap sudah dibaca
            const unreadCount = (isActive && !document.hidden)
                ? 0
                : (contact.unread_count || 0);

            const contactElement = document.createElement('div');
            contactElement.className = 'contact';

            if (isActive) {
                contactElement.classList.add('active');
            }

            const avatarElement = document.createElement('div');
            avatarElement.className = `avatar ${AVATAR_CLASSES[index % AVATAR_CLASSES.length]}`;
            avatarElement.textContent = firstLetter(contact.contact_name);

            const contactInfo = document.createElement('div');
            contactInfo.className = 'contact-info';

            const nameElement = document.createElement('h4');
            nameElement.textContent = contact.contact_name || 'Unknown';

            const previewElement = document.createElement('p');
            previewElement.textContent = lastMessagePreview(contact);

            contactInfo.appendChild(nameElement);
            contactInfo.appendChild(previewElement);

            contactElement.appendChild(avatarElement);
            contactElement.appendChild(contactInfo);

            // Kolom kanan: jam + badge belum dibaca
            if (contact.last_message) {
                const metaElement = document.createElement('div');
                metaElement.className = 'contact-meta';

                if (unreadCount > 0) {
                    metaElement.classList.add('has-unread');
                }

                const timeElement = document.createElement('span');
                timeElement.textContent = formatContactTime(contact.last_message.created_at);
                metaElement.appendChild(timeElement);

                if (unreadCount > 0) {
                    const badgeElement = document.createElement('span');
                    badgeElement.className = 'unread';
                    badgeElement.textContent = unreadCount > 99 ? '99+' : String(unreadCount);
                    metaElement.appendChild(badgeElement);
                }

                contactElement.appendChild(metaElement);
            }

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

        const isSameContact = selectedContact && selectedContact.id === contact.id;

        selectedContact = contact;

        renderContacts(filterContacts());

        chatName.textContent = contact.contact_name || 'Unknown';
        chatAvatar.textContent = firstLetter(contact.contact_name);
        chatStatus.textContent = contact.phone || '';

        messageInput.disabled = false;
        sendButton.disabled = false;
        imageButton.disabled = false;
        editContactButton.hidden = false;
        deleteContactButton.hidden = false;

        // Percakapan hanya dimuat ulang jika pindah ke kontak lain
        if (!isSameContact) {
            startConversation();
        }
    }

    function clearSelection() {

        stopPolling();

        selectedContact = null;
        lastMessageId = 0;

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
        imageButton.disabled = true;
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

        const clientError = validateName(contactName) || validatePhone(phone);

        if (clientError) {
            contactFormResult.textContent = clientError;
            return;
        }

        const isEditing = editingContactId !== null;

        submitContactButton.disabled = true;
        contactFormResult.textContent = isEditing ? 'Saving...' : 'Checking number...';

        try {
            const payload = { contact_name: contactName, phone: phone };

            const { ok, status, result } = isEditing
                ? await apiRequest(`/contacts/${editingContactId}`, 'PUT', payload)
                : await apiRequest('/contacts', 'POST', payload);

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                // Termasuk 404 "Phone number is not registered"
                contactFormResult.textContent =
                    result.message || 'Failed to save contact.';
                submitContactButton.disabled = false;
                return;
            }

            const savedId = result.data.id;
            const wasSelected = isEditing && selectedContact && selectedContact.id === savedId;

            closeContactModal();
            await loadContacts();

            // Perbarui header chat jika kontak yang sedang dibuka diedit
            if (wasSelected) {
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
    // 10. MESSAGES - RECEIVE (LOAD + POLLING)
    // ======================================

    function startConversation() {

        stopPolling();

        lastMessageId = 0;

        messageArea.innerHTML = `
            <div class="empty-chat">
                <p>Loading messages...</p>
            </div>
        `;

        fetchMessages(true);

        pollTimer = setInterval(() => fetchMessages(false), POLL_INTERVAL_MS);
    }

    function stopPolling() {
        if (pollTimer !== null) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }

    // Mengambil pesan baru (setelah lastMessageId) dan menambahkannya ke layar
    async function fetchMessages(isInitialLoad) {

        if (!selectedContact || isFetching) {
            return;
        }

        const contactAtRequest = selectedContact;
        isFetching = true;

        try {
            const { ok, status, result } = await apiRequest(
                `/chat/messages?contact_id=${contactAtRequest.id}&after_id=${lastMessageId}&mark_read=${document.hidden ? 0 : 1}`
            );

            // Pengguna sudah pindah kontak selagi menunggu response
            if (!selectedContact || selectedContact.id !== contactAtRequest.id) {
                return;
            }

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                // mis. 404: nomor kontak sudah tidak punya akun
                stopPolling();
                messageArea.innerHTML = '';

                const errorElement = document.createElement('div');
                errorElement.className = 'empty-chat';
                const errorText = document.createElement('p');
                errorText.textContent = result.message || 'Unable to load messages.';
                errorElement.appendChild(errorText);
                messageArea.appendChild(errorElement);

                messageInput.disabled = true;
                sendButton.disabled = true;
                imageButton.disabled = true;
                return;
            }

            const messages = result.data || [];

            if (isInitialLoad) {
                messageArea.innerHTML = '';
            }

            if (messages.length > 0) {
                appendMessages(messages);
            } else if (isInitialLoad) {
                messageArea.innerHTML = `
                    <div class="empty-chat">
                        <p>No messages yet. Start a conversation!</p>
                    </div>
                `;
            }

        } catch (error) {
            // Gagal sesaat (jaringan): coba lagi pada polling berikutnya
            console.error('Fetch messages error:', error);

        } finally {
            isFetching = false;
        }
    }

    function appendMessages(messages) {

        const emptyState = messageArea.querySelector('.empty-chat');
        if (emptyState) {
            emptyState.remove();
        }

        // Auto-scroll hanya jika pengguna sedang berada di bagian bawah
        const nearBottom =
            messageArea.scrollHeight - messageArea.scrollTop - messageArea.clientHeight < 80;

        messages.forEach(message => {
            messageArea.appendChild(buildMessageElement(message));
            lastMessageId = Math.max(lastMessageId, Number(message.id));
        });

        if (nearBottom) {
            messageArea.scrollTop = messageArea.scrollHeight;
        }
    }

    function buildMessageElement(message) {

        const isSent = String(message.user_id) === String(currentUser.id);

        const messageElement = document.createElement('div');
        messageElement.classList.add('message', isSent ? 'sent' : 'received');

        const bubble = document.createElement('div');
        bubble.className = 'message-bubble';

        // Gambar baru diambil dari database lewat endpoint (hanya pengirim & penerima);
        // message.image (path file) hanya untuk pesan lama sebelum fitur ini.
        if (message.has_image || message.image) {
            const imageElement = document.createElement('img');
            imageElement.alt = 'Sent image';
            lazyImage(imageElement, message.has_image
                ? `${API_BASE_URL}/chat/images/${message.id}`
                : storageUrl(message.image));
            bubble.appendChild(imageElement);
        }

        if (message.message) {
            const textElement = document.createElement('p');
            textElement.textContent = message.message;
            bubble.appendChild(textElement);
        }

        const timeElement = document.createElement('span');
        // created_at berformat "YYYY-MM-DD HH:MM:SS" -> tampilkan "HH:MM"
        timeElement.textContent = (message.created_at || '').slice(11, 16);

        bubble.appendChild(timeElement);
        messageElement.appendChild(bubble);

        return messageElement;
    }


    // ======================================
    // 11. MESSAGES - SEND
    // ======================================

    async function sendMessage() {

        const message = messageInput.value.trim();

        if (message === '' || !selectedContact) {
            return;
        }

        sendButton.disabled = true;

        try {
            const { ok, status, result } = await apiRequest(
                '/chat/messages',
                'POST',
                { contact_id: selectedContact.id, message: message }
            );

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                alert(result.message || 'Failed to send message.');
                return;
            }

            messageInput.value = '';

            // Ambil pesan dari server agar tampilan = data tersimpan
            await fetchMessages(false);
            messageArea.scrollTop = messageArea.scrollHeight;

            loadContacts(true);

        } catch (error) {
            console.error('Send message error:', error);
            alert('Unable to connect to the server. Please try again.');

        } finally {
            sendButton.disabled = !selectedContact;
            messageInput.focus();
        }
    }

    sendButton.addEventListener('click', sendMessage);

    messageInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            sendMessage();
        }
    });


    // ======================================
    // 12. MESSAGES - SEND IMAGE (dengan pratinjau & keterangan)
    // ======================================

    imageButton.addEventListener('click', function () {
        imageInput.click();
    });

    // Memilih file -> tampilkan pratinjau + kolom keterangan, belum dikirim
    imageInput.addEventListener('change', function () {

        const file = imageInput.files[0];
        imageInput.value = ''; // agar file yang sama bisa dipilih lagi

        if (!file || !selectedContact) {
            return;
        }

        if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
            alert('Only image files (JPG, PNG, GIF, WEBP) can be sent.');
            return;
        }

        if (file.size > MAX_IMAGE_SIZE) {
            alert('Image must be 5 MB or smaller.');
            return;
        }

        openImageModal(file);
    });

    function openImageModal(file) {
        pendingImageFile = file;

        imagePreview.src = URL.createObjectURL(file);
        imageCaptionInput.value = messageInput.value.trim(); // teks yang sudah diketik ikut jadi keterangan
        imageModalResult.textContent = '';
        sendImageButton.disabled = false;

        imageModal.classList.add('show');
        imageCaptionInput.focus();
    }

    function closeImageModal() {
        imageModal.classList.remove('show');

        if (imagePreview.src) {
            URL.revokeObjectURL(imagePreview.src);
        }

        imagePreview.removeAttribute('src');
        imageCaptionInput.value = '';
        imageModalResult.textContent = '';
        pendingImageFile = null;
    }

    closeImageModalButton.addEventListener('click', closeImageModal);
    cancelImageButton.addEventListener('click', closeImageModal);

    imageModal.addEventListener('click', function (event) {
        if (event.target === imageModal) {
            closeImageModal();
        }
    });

    imageCaptionInput.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            submitImage();
        }
    });

    sendImageButton.addEventListener('click', submitImage);

    async function submitImage() {

        if (!pendingImageFile || !selectedContact) {
            return;
        }

        const formData = new FormData();
        formData.append('contact_id', selectedContact.id);
        formData.append('image', pendingImageFile);
        formData.append('message', imageCaptionInput.value.trim()); // keterangan (opsional)

        sendImageButton.disabled = true;
        imageModalResult.textContent = 'Sending...';

        try {
            const { ok, status, result } = await apiRequest('/chat/image', 'POST', formData);

            if (status === 401) {
                window.location.replace('login.html');
                return;
            }

            if (!ok) {
                imageModalResult.textContent = result.message || 'Failed to send image.';
                sendImageButton.disabled = false;
                return;
            }

            messageInput.value = '';

            closeImageModal();

            await fetchMessages(false);
            messageArea.scrollTop = messageArea.scrollHeight;

            loadContacts(true);

        } catch (error) {
            console.error('Send image error:', error);

            imageModalResult.textContent =
                'Unable to connect to the server. Please try again.';
            sendImageButton.disabled = false;
        }
    }

    // Saat tab kembali aktif: ambil pesan baru dan tandai dibaca
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            fetchMessages(false);
            loadContacts(true);
        }
    });


    // ======================================
    // 13. LOGOUT
    // ======================================

    serenePush.bindButtons(notifyButton, notifyTestButton);

    logoutButton.addEventListener('click', async function () {

        if (!confirm('Are you sure you want to logout?')) {
            return;
        }

        logoutButton.disabled = true;

        try {
            // Perangkat ini berhenti menerima notifikasi akun ini sebelum sesi berakhir
            await serenePush.unregister();

            const { ok, result } = await apiRequest('/logout', 'POST');

            if (!ok) {
                throw new Error(result.message || 'Logout failed.');
            }

            stopPolling();
            sessionStorage.removeItem('currentUser');

            window.location.replace('login.html');

        } catch (error) {
            console.error('Logout error:', error);

            alert('Unable to logout. Please try again.');

            logoutButton.disabled = false;
        }
    });


    // ======================================
    // 14. DELETE ACCOUNT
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

            stopPolling();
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
// 15. START APPLICATION
// ==========================================

checkSession();
