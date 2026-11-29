<?php
session_start();
include("dbrental.php"); // Include your database connection

// --- Security Check ---
// Ensure user is logged in AND specifically has the 'Manager' role
if (!isset($_SESSION['userID']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Manager') {
    // If not logged in, or role is not set, or role is not 'Manager', redirect
    header('Location: first_homepage.php'); // Redirect to login page or an unauthorized access page
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest'; // Default
$userRole = $_SESSION['role']; // Get the specific role (now guaranteed to be 'Manager' if they pass the check)

// Fetch user's name from USERS table
$sql_user_name = "SELECT UserName FROM USERS WHERE UserID = :userID";
$stmt_user_name = oci_parse($conn, $sql_user_name);
oci_bind_by_name($stmt_user_name, ':userID', $userID);
oci_execute($stmt_user_name);
$row_user_name = oci_fetch_assoc($stmt_user_name);
if ($row_user_name && isset($row_user_name['USERNAME'])) {
    $userName = strtoupper($row_user_name['USERNAME']);
}
oci_free_statement($stmt_user_name);

$employees = []; // Array to store employee data

if (!isset($conn) || !$conn) {
    error_log("Database connection not established in employee_list.php.");
    // Display an error message to the user
} else {
    // --- Fetch Employees ---
    // This query fetches employees. For a manager, it typically fetches all staff.
    $sql_employees = "
        SELECT
            U.UserID,
            U.UserName,
            U.UserEmail,
            S.Position,
            S.SupervisorID
            -- Assuming you have a BranchID in STAFF and a BRANCHES table
            -- If you want to display BranchName, you'll need to join with BRANCHES table
            -- Example: B.BranchName
        FROM
            USERS U
        JOIN
            STAFF S ON U.UserID = S.UserID
        WHERE
            U.UserCategory = 'Staff' -- Ensure only staff accounts are listed
        ORDER BY
            U.UserName
    ";

    $stmt_employees = oci_parse($conn, $sql_employees);
    if (!oci_execute($stmt_employees)) {
        $e = oci_error($stmt_employees);
        error_log("Error fetching employee data: " . $e['message']);
        // Display user-friendly error message
    } else {
        while ($row_employee = oci_fetch_array($stmt_employees, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $employees[] = $row_employee;
        }
    }
    oci_free_statement($stmt_employees);
    oci_close($conn); // Close connection after all queries
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee List - Klezcar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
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
            background-color: #dc2626; /* Red for delete */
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
            <div class="flex items-center">
                <a href="customer_homepage.php">
                    <img src="images/logoss.png" alt="Logo" class="w-15 h-15">
                </a>
            </div>
            <div class="flex items-center space-x-6">
                <a href="staff_homepage.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Dashboard
                </a>
                <a href="staff_profile.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Profile
                </a>
                <a href="#" onclick="openContactModal()" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Contact
                </a>
                <button onclick="handleLogout()" class="text-white hover:text-red-300 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Log Out
                </button>
            </div>
        </div>
    </nav>

    <main class="flex-grow p-10 transition-all duration-300">
        <div class="text-center mb-8">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                List of Employees
            </h3>
        </div>

        <div class="container mx-auto p-8 bg-white rounded-lg shadow-xl mt-6">
            <?php if ($userRole === 'Manager'): ?>
                <div class="flex justify-end mb-4">
                    <a href="add_staff.php" class="bg-blue-500 text-white px-4 py-2 rounded-md hover:bg-blue-600 transition-colors duration-200">Add New Staff</a>
                </div>
            <?php endif; ?>

            <div class="overflow-x-auto bg-white rounded-xl card-shadow">
                <table class="min-w-full table-auto">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="px-4 py-3 text-left">User ID</th>
                            <th class="px-4 py-3 text-left">Name</th>
                            <th class="px-4 py-3 text-left">Email</th>
                            <th class="px-4 py-3 text-left">Position</th>
                            <th class="px-4 py-3 text-left">Supervisor ID</th>
                            <!-- <th class="px-4 py-3 text-left">Branch</th> -->
                            <?php if ($userRole === 'Manager'): ?>
                                <th class="px-4 py-3 text-left">Action</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="text-gray-700">
                        <?php if (!empty($employees)): ?>
                            <?php foreach ($employees as $emp): ?>
                                <tr class="border-b">
                                    <td class="px-4 py-2"><?= htmlentities($emp['USERID']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($emp['USERNAME']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($emp['USEREMAIL']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($emp['POSITION']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($emp['SUPERVISORID'] ?? 'N/A') ?></td>
                                    <!-- <td class="px-4 py-2"><?= htmlentities($emp['BRANCHNAME'] ?? 'N/A') ?></td> -->
                                    <?php if ($userRole === 'Manager'): ?>
                                        <td class="px-4 py-2">
                                            <a href="details_employee.php?userID=<?= htmlentities($emp['USERID']) ?>" class="bg-blue-500 text-white px-3 py-1 rounded-md hover:bg-blue-600 transition-colors duration-200">View Details</a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="<?= ($userRole === 'Manager' ? 6 : 5) ?>" class="text-center px-4 py-2">No employees found or an error occurred.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Contact Modal (same as your staff_homepage.php) -->
    <div id="contactModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-white p-8 rounded-lg shadow-lg max-w-md w-full">
            <center><h2 class="text-2xl font-bold mb-4 text-[#0b1d3d]">Contact</h2></center>
            <p class="text-gray-700"><strong>Phone:</strong> +6011-1572 4249</p>
            <p class="text-gray-700"><strong>Email:</strong> klezcar@gmail.com</p>
            <p class="text-gray-700"><strong>Instagram:</strong> @klezcar</p>
            <p class="text-gray-700"><strong>Facebook:</strong> KLezcar.com</p>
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
