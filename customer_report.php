<?php
session_start();
include 'dbrental.php';

// --- Security Check ---
// Ensure user is logged in AND is a Staff member
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    header('Location: first_homepage.php'); // Redirect if not logged in or not staff
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';
// Use the role stored in session, which is set during login (e.g., 'Manager', 'Staff')
$userRole = $_SESSION['role'] ?? 'Staff';

// Fetch user's name for the navigation bar
$sql_user_name = "SELECT UserName FROM USERS WHERE UserID = :userID";
$stmt_user_name = oci_parse($conn, $sql_user_name);
oci_bind_by_name($stmt_user_name, ':userID', $userID);
oci_execute($stmt_user_name);
$row_user_name = oci_fetch_assoc($stmt_user_name);
if ($row_user_name && isset($row_user_name['USERNAME'])) {
    $userName = strtoupper($row_user_name['USERNAME']);
}
oci_free_statement($stmt_user_name);

$customers = []; // Array to store customer data

if (!isset($conn) || !$conn) {
    error_log("Database connection not established in customer_report.php.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    $query = "";
    $bind_user_id = false;

    if ($userRole === 'Manager') {
        // Manager sees all customers
        $query = "
            SELECT u.UserID, u.UserName, u.PhoneNum, u.UserEmail, c.Selfie
            FROM USERS u
            JOIN CUSTOMER c ON u.UserID = c.UserID
            WHERE u.UserCategory = 'Customer'
            ORDER BY u.UserName ASC
        ";
    } else {
        // Staff sees customers assigned to their handled rentals
        $query = "
            SELECT DISTINCT u.UserID, u.UserName, u.PhoneNum, u.UserEmail, c.Selfie
            FROM USERS u
            JOIN CUSTOMER c ON u.UserID = c.UserID
            JOIN RENTAL rt ON u.UserID = rt.CustomerID -- Join with RENTAL table
            WHERE u.UserCategory = 'Customer'
            AND rt.StaffID = :currentStaffID -- Filter by logged-in staff ID
            ORDER BY u.UserName ASC
        ";
        $bind_user_id = true;
    }

    $stmt = oci_parse($conn, $query);

    if (!$stmt) {
        $e = oci_error($conn);
        echo "<tr><td colspan='6' class='text-center py-4'>Error parsing SQL: " . htmlentities($e['message']) . "</td></tr>";
    } else {
        if ($bind_user_id) {
            oci_bind_by_name($stmt, ':currentStaffID', $userID);
        }

        $r = oci_execute($stmt);
        if (!$r) {
            $e = oci_error($stmt);
            error_log("Error executing SQL in customer_report.php: " . $e['message']);
            echo "<tr><td colspan='6' class='text-center py-4'>Error executing SQL: " . htmlentities($e['message']) . "</td></tr>";
        } else {
            while ($row = oci_fetch_assoc($stmt)) {
                $customers[] = $row;
            }
        }
        oci_free_statement($stmt);
    }
    oci_close($conn);
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer List Report</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
        }
        .content-shadow {
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.08);
        }
        .selfie-thumbnail {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 8px;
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

    <main class="flex-grow p-10">
        <div class="text-center mb-8">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                List of Customers
            </h3>
        </div>

        <div class="bg-white p-6 rounded-2xl content-shadow mt-8 max-w-4xl mx-auto">
            <div class="overflow-x-auto">
                <table class="w-full text-left table-auto">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="px-4 py-3">Num</th>
                            <th class="px-4 py-3">Customer Name</th>
                            <th class="px-4 py-3">Phone</th>
                            <th class="px-4 py-3">Email</th>
                            <th class="px-4 py-3">Selfie</th>
                            <?php if ($userRole === 'Manager'): ?>
                                <th class="px-4 py-3">Action</th> <!-- New column for delete button -->
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $bil = 1;
                    $hasRows = false;
                    if (!empty($customers)) {
                        foreach ($customers as $row) {
                            $hasRows = true;
                            // Prepend 'uploads/selfies/' to the selfie filename
                            $selfiePath = !empty($row['SELFIE']) && $row['SELFIE'] !== 'NO DATA' && file_exists('uploads/selfies/' . $row['SELFIE']) ? htmlspecialchars('uploads/selfies/' . $row['SELFIE']) : 'https://placehold.co/50x50/cccccc/333333?text=No+Selfie';
                            echo "<tr class='border-b border-gray-200 hover:bg-gray-50'>
                                <td class='px-4 py-2'>" . $bil++ . "</td>
                                <td class='px-4 py-2'>" . htmlentities($row['USERNAME']) . "</td>
                                <td class='px-4 py-2'>" . htmlentities($row['PHONENUM']) . "</td>
                                <td class='px-4 py-2'>" . htmlentities($row['USEREMAIL']) . "</td>
                                <td class='px-4 py-2'>
                                    <img src='" . $selfiePath . "' alt='Selfie' class='selfie-thumbnail'>
                                </td>";
                            if ($userRole === 'Manager') {
                                echo "<td class='px-4 py-2'>
                                        <button onclick=\"confirmDeleteCustomer('" . htmlentities($row['USERID']) . "', '" . htmlentities($row['USERNAME']) . "')\" class='bg-red-500 text-white px-3 py-1 rounded-md hover:bg-red-600 transition-colors duration-200'>Delete</button>
                                      </td>";
                            }
                            echo "</tr>";
                        }
                    }

                    if (!$hasRows) {
                        echo "<tr><td colspan='" . ($userRole === 'Manager' ? 6 : 5) . "' class='text-center py-4'>No customer data found.</td></tr>";
                    }
                    ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Hidden form for deleting customer -->
    <form id="deleteCustomerForm" action="delete_customer.php" method="POST" class="hidden">
        <input type="hidden" name="customer_id" id="deleteCustomerId">
    </form>

    <!-- Contact Modal -->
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

        // Function to confirm customer deletion
        function confirmDeleteCustomer(customerId, customerName) {
            showMessageBox(
                "Confirm Deletion",
                `Are you sure you want to delete customer '${customerName}'? This action cannot be undone.`,
                true, // This is a confirmation dialog
                (confirmed) => {
                    if (confirmed) {
                        document.getElementById('deleteCustomerId').value = customerId;
                        document.getElementById('deleteCustomerForm').submit();
                    }
                }
            );
        }
    </script>
</body>
</html>
