<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Klezcar Login</title>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            /* Set the background image */
            background-image: url('images/background.svg');
            /* Cover the entire background */
            background-size: cover;
            /* Center the background image */
            background-position: center;
            /* Do not repeat the background image */
            background-repeat: no-repeat;
            /* Ensure the background covers the whole viewport even if content is short */
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
        }

        .auth-container {
            max-width: 450px;
            width: 100%;
            background-color: white;
            padding: 2rem;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        .header-content {
            text-align: center;
            margin-bottom: 2rem;
        }
        .header-content img {
            display: block;
            margin: 0 auto;
            height: 6rem;
            width: auto;
            margin-bottom: 1rem;
        }
        .header-content p {
            color: #4b5563;
            font-size: 0.875rem;
        }

        .tab-container {
            display: flex;
            border-radius: 0.5rem;
            background-color: #bfdbfe;
            padding: 0.25rem;
            margin-bottom: 1.5rem;
        }

        .tab-button {
            flex: 1;
            padding: 0.5rem 1rem;
            text-align: center;
            font-size: 0.875rem;
            font-weight: 600;
            color: #4b5563;
            border-radius: 0.375rem;
            transition: all 200ms ease-in-out;
            background-color: transparent;
            border: none;
            cursor: pointer;
        }

        .tab-button.active {
            background-color: #1e3a8a;
            color: white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        .login-form-group {
            margin-bottom: 1.5rem;
        }
        .login-form-group:last-child {
            margin-bottom: 0;
        }

        .input-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.25rem;
        }
        .input-field {
            display: block;
            width: 100%;
            padding: 0.5rem 1rem;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            font-size: 0.875rem;
            color: #4b5563;
            outline: none;
        }
        .input-field:focus {
            outline: 2px solid transparent;
            outline-offset: 2px;
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
            border-color: #3b82f6;
        }

        .btn-primary {
            background-color: #102c5c;
            border: none;
            width: 100%;
            display: flex;
            justify-content: center;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            font-size: 1rem;
            font-weight: 600;
            color: white;
            outline: none;
            transition: background-color 150ms ease-in-out;
            cursor: pointer;
        }
        .btn-primary:hover {
            background-color: #0b1d3d; /* Darker on hover */
        }
        .btn-primary:focus {
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
        }

        .account-link-container {
            margin-top: 1.5rem;
            text-align: center;
        }
        .account-link-container p {
            font-size: 0.875rem;
            color: #4b5563;
        }
        .link-blue {
            color: #2563eb;
            font-weight: 500;
            border-radius: 0.375rem;
            outline: none;
            text-decoration: none;
        }
        .link-blue:hover {
            color: #1d4ed8;
        }
        .link-blue:focus {
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
        }
    </style>
</head>
<body>

    <div class="auth-container">

        <div class="header-content">
            <img src="images/logo.jpg" alt="Klezcar Logo">
            <p>Cars For Everyone, Anytime & Anywhere.</p>
        </div>

        <div class="tab-container">
            <button id="customerTab" class="tab-button active">
                CUSTOMER
            </button>
            <button id="staffTab" class="tab-button">
                STAFF
            </button>
        </div>

        <div id="loginSection" class="auth-section">
            <form id="loginForm" action="login_user.php" method="post">
                <div class="login-form-group">
                    <label id="userIdLabel" for="userIdLogin" class="input-label">Customer Email</label>
                    <input type="email" id="userIdLogin" name="userId" required class="input-field">
                </div>

                <div class="login-form-group">
                    <label for="passwordLogin" class="input-label">Password</label>
                    <input type="password" id="passwordLogin" name="password" autocomplete="current-password" required class="input-field">
                </div>

                <input type="hidden" id="userType" name="userType" value="customer">

                <div class="login-form-group">
                    <button type="submit" class="btn-primary">
                        Sign in
                    </button>
                </div>
            </form>

            <div id="createAccountSection" class="account-link-container">
                <p>
                    Don't have an account?
                    <a href="signup.php" id="showCreateAccount" class="link-blue">
                        Create Account
                    </a>
                </p>
            </div>
        </div>
    </div>

   <script>
    const customerTab = document.getElementById('customerTab');
    const staffTab = document.getElementById('staffTab');
    const userIdLabel = document.getElementById('userIdLabel');
    const userIdLoginInput = document.getElementById('userIdLogin');
    const userTypeInput = document.getElementById('userType');
    const loginForm = document.getElementById('loginForm');
    const createAccountSection = document.getElementById('createAccountSection'); // Get the new section

    let currentActiveTab = 'customer';

    function updateUserIdField() {
        if (currentActiveTab === 'customer') {
            userIdLabel.textContent = 'Customer Email';
            userIdLoginInput.type = 'email';
            userIdLoginInput.placeholder = 'e.g., example@email.com';
            userTypeInput.value = 'customer';
            createAccountSection.style.display = 'block'; // Show create account for customer
        } else { // staff
            userIdLabel.textContent = 'User ID';
            userIdLoginInput.type = 'text';
            userIdLoginInput.placeholder = 'e.g., TPH001';
            userTypeInput.value = 'staff';
            createAccountSection.style.display = 'none'; // Hide create account for staff
        }
    }

    customerTab.addEventListener('click', () => {
        customerTab.classList.add('active');
        staffTab.classList.remove('active');
        currentActiveTab = 'customer';
        updateUserIdField();
    });

    staffTab.addEventListener('click', () => {
        staffTab.classList.add('active');
        customerTab.classList.remove('active');
        currentActiveTab = 'staff';
        updateUserIdField();
    });

    loginForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        const userId = userIdLoginInput.value;
        const password = document.getElementById('passwordLogin').value;

        if (!userId || !password) {
            alert('Please enter both User ID/Email and password.');
            return;
        }

        try {
            const formData = new FormData(loginForm);
            const response = await fetch(loginForm.action, {
                method: 'POST',
                body: formData
            });


            const result = await response.json();

            if (result.success) {
                alert(result.message);
                if (result.userType === 'Customer') {
                    window.location.href = 'customer_homepage.php';
                } else if (result.userType === 'Staff') {
                    window.location.href = 'staff_homepage.php';
                }
            } else {
                alert(result.message);
            }
        } catch (error) {
            console.error('Login error:', error);
            alert('Login failed. Please try again.');
        }
    });

    updateUserIdField(); // Call on initial load to set correct state
</script>
</body>
</html>
