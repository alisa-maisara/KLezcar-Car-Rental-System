<?php
session_start();
include("dbrental.php"); // Ensure this file correctly establishes $conn

// --- Security Check ---
// Ensure user is logged in AND specifically has the 'Manager' role
if (!isset($_SESSION['userID']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Manager') {
    $_SESSION['message'] = 'Access denied. Only managers can add staff accounts.';
    $_SESSION['message_type'] = 'error';
    header('Location: first_homepage.php'); // Redirect to login page or an unauthorized access page
    exit();
}

$currentManagerID = $_SESSION['userID'];
$message = $_SESSION['message'] ?? '';
$messageType = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);

$branches = [];
$supervisors = [];

if (isset($conn) && $conn) {
    // Fetch Branches for dropdown
    $sql_branches = "SELECT BranchID, BranchName FROM BRANCH ORDER BY BranchName";
    $stmt_branches = oci_parse($conn, $sql_branches);
    oci_execute($stmt_branches);
    while ($row = oci_fetch_assoc($stmt_branches)) {
        $branches[] = $row;
    }
    oci_free_statement($stmt_branches);

    // Fetch Supervisors (Managers) for dropdown
    $sql_supervisors = "
        SELECT U.UserID, U.UserName
        FROM USERS U
        JOIN STAFF S ON U.UserID = S.UserID
        WHERE S.Position = 'Manager'
        ORDER BY U.UserName
    ";
    $stmt_supervisors = oci_parse($conn, $sql_supervisors);
    oci_execute($stmt_supervisors);
    while ($row = oci_fetch_assoc($stmt_supervisors)) {
        $supervisors[] = $row;
    }
    oci_free_statement($stmt_supervisors);
} else {
    $message = "Database connection failed.";
    $messageType = "error";
}


// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userName = trim($_POST['userName']); // Removed strtoupper()
    $userEmail = trim($_POST['userEmail']);
    $password = $_POST['password']; // In a real app, hash this password!
    $phoneNum = trim($_POST['phoneNum']);
    $position = trim($_POST['position']);
    $branchID = trim($_POST['branchID']);
    $supervisorID = !empty($_POST['supervisorID']) ? trim($_POST['supervisorID']) : null;

    // Basic validation
    if (empty($userName) || empty($userEmail) || empty($password) || empty($phoneNum) || empty($position) || empty($branchID)) {
        $_SESSION['message'] = 'All fields except Supervisor ID are required.';
        $_SESSION['message_type'] = 'error';
        header('Location: add_staff.php');
        exit();
    }

    // Validate email format
    if (!filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['message'] = 'Invalid email format.';
        $_SESSION['message_type'] = 'error';
        header('Location: add_staff.php');
        exit();
    }

    try {
        // Generate new UserID
        $sql_max_id = "SELECT MAX(TO_NUMBER(SUBSTR(UserID, 4))) AS MaxID FROM USERS WHERE SUBSTR(UserID, 1, 3) = 'STF'";
        $stmt_max_id = oci_parse($conn, $sql_max_id);
        oci_execute($stmt_max_id);
        $maxIdRow = oci_fetch_assoc($stmt_max_id);
        oci_free_statement($stmt_max_id);

        $nextIdNum = ($maxIdRow['MAXID'] ?? 0) + 1;
        $newUserID = 'STF' . str_pad($nextIdNum, 3, '0', STR_PAD_LEFT); // e.g., STF001

        // Insert into USERS table
        $sql_insert_user = "
            INSERT INTO USERS (UserID, UserName, UserEmail, Password, PhoneNum, UserCategory)
            VALUES (:userID, :userName, :userEmail, :password, :phoneNum, 'Staff')
        ";
        $stmt_insert_user = oci_parse($conn, $sql_insert_user);
        oci_bind_by_name($stmt_insert_user, ':userID', $newUserID);
        oci_bind_by_name($stmt_insert_user, ':userName', $userName);
        oci_bind_by_name($stmt_insert_user, ':userEmail', $userEmail);
        oci_bind_by_name($stmt_insert_user, ':password', $password);
        oci_bind_by_name($stmt_insert_user, ':phoneNum', $phoneNum);
        oci_execute($stmt_insert_user);
        oci_free_statement($stmt_insert_user);

        // Insert into STAFF table
        $sql_insert_staff = "
            INSERT INTO STAFF (UserID, Position, SupervisorID, BranchID)
            VALUES (:userID, :position, :supervisorID, :branchID)
        ";
        $stmt_insert_staff = oci_parse($conn, $sql_insert_staff);
        oci_bind_by_name($stmt_insert_staff, ':userID', $newUserID);
        oci_bind_by_name($stmt_insert_staff, ':position', $position);
        oci_bind_by_name($stmt_insert_staff, ':supervisorID', $supervisorID);
        oci_bind_by_name($stmt_insert_staff, ':branchID', $branchID);
        oci_execute($stmt_insert_staff);
        oci_free_statement($stmt_insert_staff);

        oci_commit($conn); // Attempt to commit, but be aware of auto-commit behavior
        $_SESSION['message'] = 'New staff member added successfully!';
        $_SESSION['message_type'] = 'success';
        header('Location: employee_list.php'); // Redirect to employee list
        exit();

    } catch (Exception $e) {
        oci_rollback($conn); // Attempt to rollback, but be aware of auto-commit behavior
        $_SESSION['message'] = 'Error adding staff: ' . $e->getMessage();
        $_SESSION['message_type'] = 'error';
        header('Location: add_staff.php'); // Redirect back to add staff page with error
        exit();
    } finally {
        oci_close($conn); // Close connection after transaction
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New Staff - Klezcar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        .message-box {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            padding: 15px 30px;
            border-radius: 8px;
            font-weight: bold;
            z-index: 1000;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            animation: fadeOut 5s forwards;
        }
        .message-box.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .message-box.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        @keyframes fadeOut {
            0% { opacity: 1; }
            90% { opacity: 1; }
            100% { opacity: 0; display: none; }
        }
        .confirm-modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            display: none; /* Hidden by default */
        }
        .confirm-modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 0.5rem;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .confirm-modal-buttons {
            display: flex;
            justify-content: space-between;
            margin-top: 1.5rem;
        }
        .confirm-modal-btn {
            padding: 0.5rem 1rem;
            border-radius: 0.25rem;
            cursor: pointer;
            font-weight: 500;
            transition: background-color 0.2s ease-in-out;
        }
        .confirm-modal-btn.primary {
            background-color: #dc2626;
            color: white;
        }
        .confirm-modal-btn.primary:hover {
            background-color: #b91c1c;
        }
        .confirm-modal-btn.secondary {
            background-color: #e5e7eb;
            color: #4b5563;
        }
        .confirm-modal-btn.secondary:hover {
            background-color: #d1d5db;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col">

    <nav class="bg-[#0b1d3d] p-4 shadow-lg rounded-b-lg">
        <div class="container mx-auto flex justify-between items-center">
            <a href="staff_homepage.php">
                <img src="images/logoss.png" alt="Logo" class="w-15 h-15">
            </a>
            <div class="flex items-center space-x-6">
                <a href="staff_profile.php" class="text-white font-bold text-2xl">Profile</a>
                <a href="#" onclick="openContactModal()" class="text-white font-bold text-2xl">Contact</a>
                <button onclick="handleLogout()" class="text-white font-bold text-2xl">Log Out</button>
            </div>
        </div>
    </nav>

    <main class="flex-grow p-10 transition-all duration-300">
        <div class="text-center mb-8">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                Add New Staff
            </h3>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo htmlspecialchars($messageType); ?>" id="tempMessageBox">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="container mx-auto p-8 bg-white rounded-lg shadow-xl mt-6 max-w-lg">
            <form action="add_staff.php" method="POST" class="space-y-6">
                <div>
                    <label for="userName" class="block text-gray-700 text-sm font-bold mb-2">Staff Name:</label>
                    <input type="text" id="userName" name="userName" required
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <label for="userEmail" class="block text-gray-700 text-sm font-bold mb-2">Email:</label>
                    <input type="email" id="userEmail" name="userEmail" required
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <label for="password" class="block text-gray-700 text-sm font-bold mb-2">Password:</label>
                    <input type="password" id="password" name="password" required
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <label for="phoneNum" class="block text-gray-700 text-sm font-bold mb-2">Phone Number:</label>
                    <input type="text" id="phoneNum" name="phoneNum" required
                           class="shadow appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                </div>
                <div>
                    <label for="position" class="block text-gray-700 text-sm font-bold mb-2">Position:</label>
                    <select id="position" name="position" required
                            class="shadow border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                        <option value="Staff">Staff</option>
                        <option value="Manager">Manager</option>
                    </select>
                </div>
                <div>
                    <label for="branchID" class="block text-gray-700 text-sm font-bold mb-2">Branch:</label>
                    <select id="branchID" name="branchID" required
                            class="shadow border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                        <?php if (!empty($branches)): ?>
                            <?php foreach ($branches as $branch): ?>
                                <option value="<?= htmlspecialchars($branch['BRANCHID']) ?>"><?= htmlspecialchars($branch['BRANCHNAME']) ?></option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="">No branches available</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div>
                    <label for="supervisorID" class="block text-gray-700 text-sm font-bold mb-2">Supervisor (Optional):</label>
                    <select id="supervisorID" name="supervisorID"
                            class="shadow border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline">
                        <option value="">None</option>
                        <?php if (!empty($supervisors)): ?>
                            <?php foreach ($supervisors as $supervisor): ?>
                                <option value="<?= htmlspecialchars($supervisor['USERID']) ?>"><?= htmlspecialchars($supervisor['USERNAME']) ?> (<?= htmlspecialchars($supervisor['USERID']) ?>)</option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="">No supervisors available</option>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="flex items-center justify-between mt-6">
                    <button type="submit" class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded focus:outline-none focus:shadow-outline transition-colors duration-200">
                        Add Staff
                    </button>
                    <a href="employee_list.php" class="inline-block align-baseline font-bold text-sm text-blue-500 hover:text-blue-800">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </main>

    <!-- Contact Modal (same as your staff_homepage.php) -->
    <div id="contactModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-white p-8 rounded-lg shadow-lg max-w-md w-full">
            <center><h2 class="text-2xl font-bold mb-4 text-[#0b1d3d]">Contact</h2></center>
            <p class="text-gray-700"><strong>Phone:</strong> +6011-1572 4249</p>
            <p class="text-gray-700"><strong>Email:</strong> klezcar@gmail.com</p>
            <p class="text-gray-700"><strong>Instagram:</strong> @klezcar</p>
            <p class="text-700"><strong>Facebook:</strong> KLezcar.com</p>
            <p class="text-gray-700"><strong>TikTok:</strong> @Klezcar</p>
            <div class="mt-6 text-right">
                <center><button onclick="closeContactModal()" class="bg-[#0b1d3d] text-white px-5 py-2 rounded hover:bg-blue-800">
                    Close
                </button></center>
            </div>
        </div>
    </div>

    <!-- Custom Message Box for Alerts/Confirms -->
    <div id="messageBox" class="confirm-modal-overlay">
        <div class="confirm-modal-content">
            <h3 id="messageBoxTitle" class="text-2xl font-bold mb-4 text-gray-800"></h3>
            <p id="messageBoxContent" class="text-gray-700 mb-6"></p>
            <div class="confirm-modal-buttons">
                <button id="messageBoxConfirmBtn" class="confirm-modal-btn primary hidden">
                    Confirm
                </button>
                <button id="messageBoxOkBtn" class="confirm-modal-btn secondary">
                    OK
                </button>
            </div>
        </div>
    </div>

    <script>
        // Function to display messages in a custom box instead of alert/confirm
        function showMessageBox(title, message, isConfirm = false, callback = null) {
            const messageBox = document.getElementById('messageBox');
            document.getElementById('messageBoxTitle').innerText = title;
            document.getElementById('messageBoxContent').innerText = message;
            const okBtn = document.getElementById('messageBoxOkBtn');
            const confirmBtn = document.getElementById('messageBoxConfirmBtn');

            if (isConfirm) {
                okBtn.innerText = 'Cancel';
                okBtn.onclick = () => {
                    closeMessageBox();
                    if (callback) callback(false);
                };
                confirmBtn.classList.remove('hidden');
                confirmBtn.onclick = () => {
                    closeMessageBox();
                    if (callback) callback(true);
                };
            } else {
                okBtn.innerText = 'OK';
                okBtn.onclick = closeMessageBox;
                confirmBtn.classList.add('hidden');
            }
            messageBox.classList.remove('hidden');
            messageBox.classList.add('flex'); // Ensure it's displayed as flex
        }

        // Function to close the custom message box
        function closeMessageBox() {
            document.getElementById('messageBox').classList.add('hidden');
            document.getElementById('messageBox').classList.remove('flex');
        }

        // Auto-hide temporary message box
        document.addEventListener('DOMContentLoaded', () => {
            const tempMessageBox = document.getElementById('tempMessageBox');
            if (tempMessageBox) {
                setTimeout(() => {
                    tempMessageBox.style.display = 'none';
                }, 5000); // Hide after 5 seconds
            }
        });

        // Handle Log Out button click using custom message box
        function handleLogout() {
            showMessageBox(
                "Confirm Logout",
                "Are you sure you want to log out?",
                true, // This is a confirmation dialog
                (confirmed) => {
                    if (confirmed) {
                        window.location.href = 'logout_user.php';
                    }
                }
            );
        }

        // Contact Modal functions
        function openContactModal() {
            document.getElementById('contactModal').classList.remove('hidden');
            document.getElementById('contactModal').classList.add('flex');
        }
        function closeContactModal() {
            document.getElementById('contactModal').classList.add('hidden');
            document.getElementById('contactModal').classList.remove('flex');
        }
    </script>
</body>
</html>
