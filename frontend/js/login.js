const loginForm = document.getElementById('loginForm');

const phoneInput = document.getElementById('phone');
const loginResult = document.getElementById('loginResult');

loginForm.addEventListener('submit', async function (event) {
    event.preventDefault();

    const phone = phoneInput.value.trim();

    // Meminta password dari form
    const passwordInput = document.getElementById('password');
    const password = passwordInput.value;

    // Validasi input
    if (!phone || !password) {
        loginResult.textContent =
            'Please enter your phone number and password.';
        return;
    }

    loginResult.textContent = 'Signing in...';

    try {
        const response = await fetch(
            `${API_BASE_URL}/login`,
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    phone: phone,
                    password: password
                })
            }
        );

        const result = await response.json();

        if (!response.ok) {
            loginResult.textContent =
                result.message || 'Login failed.';
            return;
        }

        // Menyimpan informasi pengguna sementara
        sessionStorage.setItem(
            'currentUser',
            JSON.stringify(result.data)
        );

        loginResult.textContent = 'Login successful!';

        // Masuk ke halaman chat
        window.location.href = 'chat.html';

    } catch (error) {
        console.error('Login error:', error);

        loginResult.textContent =
            'Unable to connect to the server. Please try again.';
    }
});
