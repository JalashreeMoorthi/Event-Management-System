// Authentication JavaScript

document.addEventListener('DOMContentLoaded', function() {
    const loginTab = document.querySelector('[data-tab="login"]');
    const registerTab = document.querySelector('[data-tab="register"]');
    const loginForm = document.getElementById('login-form');
    const registerForm = document.getElementById('register-form');
    const loginFormElement = document.getElementById('login-form-element');
    const registerFormElement = document.getElementById('register-form-element');
    const messageDiv = document.getElementById('auth-message');

    // Tab switching
    loginTab.addEventListener('click', () => {
        loginTab.classList.add('active');
        registerTab.classList.remove('active');
        loginForm.classList.add('active');
        registerForm.classList.remove('active');
        clearMessage();
    });

    registerTab.addEventListener('click', () => {
        registerTab.classList.add('active');
        loginTab.classList.remove('active');
        registerForm.classList.add('active');
        loginForm.classList.remove('active');
        clearMessage();
    });

    // Login form submission
    loginFormElement.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearMessage();

        const username = document.getElementById('login-username').value;
        const password = document.getElementById('login-password').value;

        try {
            const formData = new FormData();
            formData.append('action', 'login');
            formData.append('username', username);
            formData.append('password', password);

            const response = await fetch('api/auth.php', {
                method: 'POST',
                body: formData
            });
            const data = await safeJson(response);

            if (data.success) {
                showMessage('Login successful! Redirecting...', 'success');
                setTimeout(() => {
                    window.location.href = 'index.php';
                }, 1000);
            } else {
                showMessage(data.message || 'Login failed', 'error');
            }
        } catch (error) {
            console.error('Login error:', error);
            showMessage('An error occurred. Please try again. Check console for details.', 'error');
        }
    });

    // Register form submission
    registerFormElement.addEventListener('submit', async (e) => {
        e.preventDefault();
        clearMessage();

        const fullName = document.getElementById('register-full-name').value;
        const username = document.getElementById('register-username').value;
        const email = document.getElementById('register-email').value;
        const password = document.getElementById('register-password').value;

        if (password.length < 6) {
            showMessage('Password must be at least 6 characters long', 'error');
            return;
        }

        try {
            const formData = new FormData();
            formData.append('action', 'register');
            formData.append('full_name', fullName);
            formData.append('username', username);
            formData.append('email', email);
            formData.append('password', password);

            const response = await fetch('api/auth.php', {
                method: 'POST',
                body: formData
            });
            const data = await safeJson(response);

            if (data.success) {
                showMessage('Registration successful! Please login.', 'success');
                setTimeout(() => {
                    loginTab.click();
                    registerFormElement.reset();
                }, 1500);
            } else {
                showMessage(data.message || 'Registration failed', 'error');
            }
        } catch (error) {
            showMessage('An error occurred. Please try again.', 'error');
            console.error('Registration error:', error);
        }
    });

    function showMessage(message, type) {
        messageDiv.textContent = message;
        messageDiv.className = `message ${type}`;
    }

    function clearMessage() {
        messageDiv.textContent = '';
        messageDiv.className = 'message';
    }

    // Gracefully handle non-JSON error responses
    async function safeJson(response) {
        const text = await response.text();
        try {
            return JSON.parse(text);
        } catch (err) {
            console.error('Server response (non-JSON):', text);
            console.error('Parse error:', err);
            // Try to extract meaningful error message
            if (text.includes('Database connection')) {
                return { success: false, message: 'Database connection error. Please check your database configuration.' };
            }
            return { success: false, message: 'Server error: ' + text.slice(0, 120) };
        }
    }
});


