<?php
session_start();
include("dbrental.php"); // Include your database connection

// --- Security Check ---
// Ensure user is logged in AND is a Staff member
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    header('Location: first_homepage.php'); // Redirect if not logged in or not staff
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';
$userRole = $_SESSION['role'] ?? 'Staff'; // 'Manager' or 'Staff' - default to Staff if not explicitly set

// Fetch user's name
$sql_user_name = "SELECT UserName FROM USERS WHERE UserID = :userID";
$stmt_user_name = oci_parse($conn, $sql_user_name);
oci_bind_by_name($stmt_user_name, ':userID', $userID);
oci_execute($stmt_user_name);
$row_user_name = oci_fetch_assoc($stmt_user_name);
if ($row_user_name && isset($row_user_name['USERNAME'])) {
    $userName = strtoupper($row_user_name['USERNAME']);
}
oci_free_statement($stmt_user_name);

$cars = []; // Array to store car data

// Handle messages from delete_car.php
$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);


if (!isset($conn) || !$conn) {
    error_log("Database connection not established in car_list.php.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    $car_query_where = "";
    $bind_branch_id = false;

    // Determine if the logged-in staff is a Manager or regular Staff
    // First, get the staff's position and branch if they are not a manager
    if ($userRole !== 'Manager') {
        $sql_staff_info = "SELECT Position, BranchID FROM STAFF WHERE UserID = :userID";
        $stmt_staff_info = oci_parse($conn, $sql_staff_info);
        oci_bind_by_name($stmt_staff_info, ':userID', $userID);
        oci_execute($stmt_staff_info);
        $staff_info = oci_fetch_assoc($stmt_staff_info);
        oci_free_statement($stmt_staff_info);

        if ($staff_info && $staff_info['POSITION'] === 'Staff') {
            // If it's a regular staff, filter by their branch
            $car_query_where = " WHERE C.BranchID = :staffBranchID ";
            $bind_branch_id = true;
            $staffBranchID = $staff_info['BRANCHID'];
        }
        // If position is not 'Staff' (e.g., 'Manager' or unassigned), they see all, so no WHERE clause needed.
        // However, the $userRole check at the top already handles 'Manager' directly.
    }


    // Fetch all cars with their branch names
    $sql_cars = "
        SELECT
            C.CarID,
            C.CarName,
            C.CarType,
            C.CarRegistrationNum,
            C.Capacity,
            C.HourlyRate,
            C.DailyRate,
            B.BranchName
        FROM
            CAR C
        JOIN
            BRANCH B ON C.BranchID = B.BranchID
        " . $car_query_where . "
        ORDER BY
            TO_NUMBER(SUBSTR(C.CarID, 2)) ASC -- Order by numeric part of CarID, starting from the 2nd character
    ";

    $stmt_cars = oci_parse($conn, $sql_cars);

    // Bind branch ID if the WHERE clause is active
    if ($bind_branch_id) {
        oci_bind_by_name($stmt_cars, ':staffBranchID', $staffBranchID);
    }


    if (!oci_execute($stmt_cars)) {
        $e = oci_error($stmt_cars);
        error_log("Error fetching car data: " . $e['message']);
        echo '<div class="container mx-auto mt-4 p-4 bg-yellow-100 border border-yellow-400 text-yellow-700 rounded-lg" role="alert">Error fetching car data: ' . htmlentities($e['message']) . '</div>';
    } else {
        while ($row_car = oci_fetch_array($stmt_cars, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $cars[] = $row_car;
        }
    }

    oci_free_statement($stmt_cars);
    oci_close($conn);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Car List - Klezcar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
        th, td { white-space: nowrap; }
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
                List of Cars
            </h3>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo htmlspecialchars($message_type); ?>" id="tempMessageBox">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="container mx-auto p-8 bg-white rounded-lg shadow-xl mt-6">
            <div class="overflow-x-auto bg-white rounded-xl card-shadow">
                <table class="min-w-full table-auto">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="px-4 py-3 text-left">Car ID</th>
                            <th class="px-4 py-3 text-left">Car Name</th>
                            <th class="px-4 py-3 text-left">Type</th>
                            <th class="px-4 py-3 text-left">Registration No.</th>
                            <th class="px-4 py-3 text-left">Capacity</th>
                            <th class="px-4 py-3 text-left">Hourly Rate</th>
                            <th class="px-4 py-3 text-left">Daily Rate</th>
                            <th class="px-4 py-3 text-left">Branch</th>
                            <th class="px-4 py-3 text-left">Actions</th> <!-- New column header for actions -->
                        </tr>
                    </thead>
                    <tbody class="text-gray-700">
                        <?php if (!empty($cars)): ?>
                            <?php foreach ($cars as $car): ?>
                                <tr class="border-b">
                                    <td class="px-4 py-2"><?= htmlentities($car['CARID']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($car['CARNAME']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($car['CARTYPE']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($car['CARREGISTRATIONNUM']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($car['CAPACITY']) ?></td>
                                    <td class="px-4 py-2">RM <?= htmlentities(number_format($car['HOURLYRATE'], 2)) ?></td>
                                    <td class="px-4 py-2">RM <?= htmlentities(number_format($car['DAILYRATE'], 2)) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($car['BRANCHNAME']) ?></td>
                                    <td class="px-4 py-2">
                                        <form action="delete_car.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this car? This action cannot be undone.');">
                                            <input type="hidden" name="car_id" value="<?= htmlentities($car['CARID']) ?>">
                                            <button type="submit" class="bg-red-500 text-white px-3 py-1 rounded hover:bg-red-600 transition-colors">
                                                Delete
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="9" class="text-center px-4 py-2">No car data found or an error occurred.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Contact Modal -->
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
