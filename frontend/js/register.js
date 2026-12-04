const registerForm = document.getElementById('registerForm');

const nameInput = document.getElementById('name');
const phoneInput = document.getElementById('phone');
const passwordInput = document.getElementById('password');
const profilePictureInput = document.getElementById('profilePicture');

const registerResult = document.getElementById('registerResult');

const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
const MAX_IMAGE_SIZE = 5 * 1024 * 1024; // 5 MB

// Validasi di sisi klien (server tetap memvalidasi ulang)
function validateName(name) {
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

function validateImage(file) {
    if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
        return 'Profile picture must be an image file (JPG, PNG, GIF, or WEBP).';
    }

    if (file.size > MAX_IMAGE_SIZE) {
        return 'Profile picture must be 5 MB or smaller.';
    }

    return null;
}

registerForm.addEventListener('submit', async function (event) {
    event.preventDefault();

    const name = nameInput.value.trim();
    const phone = phoneInput.value.trim();
    const password = passwordInput.value;
    const profilePicture = profilePictureInput.files[0] || null;

    if (!name || !phone || !password) {
        registerResult.textContent = 'Please complete all required fields.';
        return;
    }

    const clientError =
        validateName(name) ||
        validatePhone(phone) ||
        (password.length < 6 ? 'Password must be at least 6 characters.' : null) ||
        (profilePicture ? validateImage(profilePicture) : null);

    if (clientError) {
        registerResult.textContent = clientError;
        return;
    }

    registerResult.textContent = 'Registering...';

    // FormData: dikirim sebagai multipart/form-data (Content-Type diatur browser)
    const formData = new FormData();
    formData.append('name', name);
    formData.append('phone', phone);
    formData.append('password', password);

    if (profilePicture) {
        formData.append('profile_picture', profilePicture);
    }

    try {
        const response = await fetch(`${API_BASE_URL}/users`, {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (!response.ok) {
            registerResult.textContent =
                result.message || 'Registration failed.';
            return;
        }

        registerResult.textContent =
            'Registration successful! You can now sign in.';

        registerForm.reset();

    } catch (error) {
        console.error('Registration error:', error);

        registerResult.textContent =
            'Unable to connect to the server. Please try again.';
    }
});
