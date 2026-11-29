<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';

// Fetch user's name
$sql = "SELECT UserName FROM USERS WHERE UserID = :userID AND UserCategory = 'Staff'";
$sql_result = oci_parse($conn, $sql);
oci_bind_by_name($sql_result, ':userID', $userID);
oci_execute($sql_result);
$row = oci_fetch_assoc($sql_result);
if ($row && isset($row['USERNAME'])) {
    $userName = strtoupper($row['USERNAME']);
}

$branches = [];

if (!isset($conn) || !$conn) {
    error_log("Database connection not established.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    // Fetch Position & SupervisorID
    $staff_sql = "SELECT Position, SupervisorID FROM STAFF WHERE UserID = :userID";
    $staff_stmt = oci_parse($conn, $staff_sql);
    oci_bind_by_name($staff_stmt, ':userID', $userID);
    oci_execute($staff_stmt);
    $staff_row = oci_fetch_assoc($staff_stmt);
    oci_free_statement($staff_stmt);

    $position = $staff_row['POSITION'] ?? null;
    $supervisorID = $staff_row['SUPERVISORID'] ?? null;

    // Determine branch visibility based on position (Manager sees all, Staff sees their own)
    // Assuming STAFF.BranchID exists and is linked to BRANCH.BranchID
    if ($position === 'Manager') { // Managers see all branches
        $sql_branches = "
            SELECT B.BranchName, B.Address, B.City, B.State, U.UserName AS ManagerName
            FROM BRANCH B
            JOIN USERS U ON B.ManagerID = U.UserID
            ORDER BY B.BranchName
        ";
        $stmt_branches = oci_parse($conn, $sql_branches);
    } else { // Regular Staff: show only their assigned branch (assuming STAFF.BranchID is set)
        $sql_branches = "
            SELECT B.BranchName, B.Address, B.City, B.State, U.UserName AS ManagerName
            FROM BRANCH B
            JOIN USERS U ON B.ManagerID = U.UserID
            JOIN STAFF S ON B.BranchID = S.BranchID -- Join to staff table
            WHERE S.UserID = :userID -- Filter by current staff's UserID
        ";
        $stmt_branches = oci_parse($conn, $sql_branches);
        oci_bind_by_name($stmt_branches, ':userID', $userID);
    }

    if ($stmt_branches) {
        $r_branches = oci_execute($stmt_branches);
        if ($r_branches) {
            while ($row_branch = oci_fetch_array($stmt_branches, OCI_ASSOC + OCI_RETURN_NULLS)) {
                $branches[] = $row_branch;
            }
        } else {
            $e = oci_error($stmt_branches);
            echo '<div class="container mx-auto mt-4 p-4 bg-yellow-100 border border-yellow-400 text-yellow-700 rounded-lg" role="alert">Error fetching branch data: ' . htmlentities($e['message']) . '</div>';
        }
        oci_free_statement($stmt_branches);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Staff Homepage</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .dashboard-button {
            @apply bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition;
        }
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

    <main class="flex-grow container mx-auto mt-8 p-4 sm:p-6 lg:p-8">
        <div class="text-center mb-6">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                WELCOME, <?= $userName ?>!
            </h3>
        </div>

        <div class="container mx-auto p-8 bg-white rounded-lg shadow-xl mt-6">
                <p class="text-lg text-gray-600 mb-8 text-center">Select an option below to get started.</p>
                <div class="grid grid-cols-1 md:grid-cols-5 gap-4 justify-center items-center">
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='upload_car.php'">Add Cars</button>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='order_report.php'">Orders</button>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='customer_report.php'">Customer</button>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='reward_point.php'">Reward Point</button>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='supervisor_tools.php'">Supervisor</button>
                    <?php if ($position === 'Manager'): ?>
                    <!-- NEW BUTTON FOR EMPLOYEE LIST - ONLY VISIBLE TO MANAGERS -->
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='employee_list.php'">Employees</button>
                    <?php endif; ?>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='receipt_list.php'">Receipts</button>
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='car_list.php'">Products</button>
                    <?php if ($position === 'Manager'): ?>
                    <!-- NEW BUTTON FOR STATISTICS - ONLY VISIBLE TO MANAGERS -->
                    <button class="dashboard-button bg-[#0b1d3d] text-white py-3 px-6 rounded-lg font-semibold text-lg hover:scale-105 transition" 
                            onclick="window.location.href='statistics_report.php'">Statistics</button>
                    <?php endif; ?>
                </div>
            </div>

        <h2 class="text-2xl font-bold text-[#0b1d3d] mt-8 mb-4">List of Branches</h2>
        <div class="overflow-x-auto bg-white rounded-xl card-shadow">
            <table class="min-w-full table-auto">
                <thead class="bg-[#0b1d3d] text-white">
                    <tr>
                        <th class="px-4 py-3 text-left">Branch Name</th>
                        <th class="px-4 py-3 text-left">Address</th>
                        <th class="px-4 py-3 text-left">City</th>
                        <th class="px-4 py-3 text-left">State</th>
                        <th class="px-4 py-3 text-left">Manager Name</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700">
                    <?php if (!empty($branches)): ?>
                        <?php foreach ($branches as $b): ?>
                            <tr class="border-b">
                                <td class="px-4 py-2"><?= htmlentities($b['BRANCHNAME']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($b['ADDRESS']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($b['CITY']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($b['STATE']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($b['MANAGERNAME']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center px-4 py-2">No branches found or an error occurred.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- Contact Modal -->
    <div id="contactModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
        <div class="bg-white p-8 rounded-lg shadow-lg max-w-md w-full">
            <center><h2 class="text-2xl font-bold mb-4 text-[#0b1d3d]">Contact</h2></center>
            <p class="text-gray-700"><strong>Phone:</strong> +6011-1572 4249</p>
            <p class="text-700"><strong>Email:</strong> klezcar@gmail.com</p>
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
