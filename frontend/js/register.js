const registerForm = document.getElementById('registerForm');

const nameInput = document.getElementById('name');
const phoneInput = document.getElementById('phone');
const passwordInput = document.getElementById('password');
const profilePictureInput = document.getElementById('profilePicture');

const registerResult = document.getElementById('registerResult');

registerForm.addEventListener('submit', async function (event) {
    event.preventDefault();

    const name = nameInput.value.trim();
    const phone = phoneInput.value.trim();
    const password = passwordInput.value;
    const profilePicture = profilePictureInput.value.trim();

    if (!name || !phone || !password) {
        registerResult.textContent = 'Please complete all required fields.';
        return;
    }

    if (password.length < 6) {
        registerResult.textContent = 'Password must be at least 6 characters.';
        return;
    }

    registerResult.textContent = 'Registering...';

    try {
        const response = await fetch(
            `${API_BASE_URL}/users`,
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    name: name,
                    phone: phone,
                    password: password,
                    profile_picture: profilePicture
                })
            }
        );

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
