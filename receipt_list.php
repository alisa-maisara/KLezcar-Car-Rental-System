<?php
session_start();
include("dbrental.php"); // Include your database connection

// --- Security Check ---
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    header('Location: first_homepage.php'); // Redirect if not logged in or not staff
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';
$userRole = $_SESSION['role'] ?? 'Staff'; // 'Manager' or 'Staff'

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

$receipts = [];

if (!isset($conn) || !$conn) {
    error_log("Database connection not established in receipt_list.php.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    $receipt_query_where = "";
    if ($userRole !== 'Manager') {
        // Only show receipts where logged-in staff was the handling staff
        $receipt_query_where = " WHERE R.StaffID = :user_id ";
    }

    $sql_receipts = "
        SELECT
            REC.ReceiptID AS \"ReceiptId\",
            TO_CHAR(REC.ReceiptDate, 'DD-MON-YYYY') AS \"ReceiptDate\",
            REC.ReceiptTotalAmount AS \"ReceiptTotalAmount\",
            REC.PaymentMethod AS \"PaymentMethod\",
            R.RentID AS \"RentId\",
            R.RentType AS \"RentType\",
            TO_CHAR(R.StartDate, 'DD-MON-YYYY') AS \"StartDate\",
            TO_CHAR(R.ReturnDate, 'DD-MON-YYYY') AS \"ReturnDate\",
            TO_CHAR(R.StartHour, 'HH24:MI') AS \"StartTime\",
            TO_CHAR(R.ReturnHour, 'HH24:MI') AS \"ReturnTime\",
            U.UserName AS \"CustomerName\",
            S.UserName AS \"StaffName\",
            B.BranchName AS \"BranchName\",
            CAR.CarName AS \"CarName\",
            CAR.CarRegistrationNum AS \"CarRegistrationNum\",
            RD.Rate AS \"Rate\",
            RD.Quantity AS \"Quantity\"
        FROM
            RECEIPT REC
        JOIN RENTAL R ON REC.RentID = R.RentID
        JOIN RENTALDETAIL RD ON R.RentID = RD.RentID
        JOIN USERS U ON R.CustomerID = U.UserID
        JOIN USERS S ON R.StaffID = S.UserID
        JOIN BRANCH B ON R.BranchID = B.BranchID
        JOIN CAR CAR ON RD.CarID = CAR.CarID
        " . $receipt_query_where . "
        ORDER BY TO_NUMBER(SUBSTR(REC.ReceiptID, 3)) ASC
    ";

    $stmt_receipts = oci_parse($conn, $sql_receipts);

    // Bind staff ID if not manager
    if ($userRole !== 'Manager') {
        oci_bind_by_name($stmt_receipts, ':user_id', $userID);
    }

    if (!oci_execute($stmt_receipts)) {
        $e = oci_error($stmt_receipts);
        error_log("Error fetching receipt data: " . $e['message']);
        echo '<div class="container mx-auto mt-4 p-4 bg-yellow-100 border border-yellow-400 text-yellow-700 rounded-lg" role="alert">Error fetching receipt data: ' . htmlentities($e['message']) . '</div>';
    } else {
        while ($row_receipt = oci_fetch_array($stmt_receipts, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $receipts[] = $row_receipt;
        }
    }

    oci_free_statement($stmt_receipts);
    oci_close($conn);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt List - Klezcar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
        th, td { white-space: nowrap; }
        .receipt-link {
            color: #2563eb; /* Tailwind blue-600 */
            text-decoration: underline;
            font-weight: 500;
        }
        .receipt-link:hover {
            color: #1d4ed8; /* Tailwind blue-700 */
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
                List of Receipts
            </h3>
        </div>

        <div class="container mx-auto p-8 bg-white rounded-lg shadow-xl mt-6">
            <div class="overflow-x-auto bg-white rounded-xl card-shadow">
                <table class="min-w-full table-auto">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="px-4 py-3 text-left">Receipt ID</th>
                            <th class="px-4 py-3 text-left">Receipt Date</th>
                            <th class="px-4 py-3 text-left">Payment Method</th>
                            <th class="px-4 py-3 text-left">Total Amount</th>
                            <th class="px-4 py-3 text-left">Rent ID</th>
                            <th class="px-4 py-3 text-left">Rent Type</th>
                            <th class="px-4 py-3 text-left">Start Date</th>
                            <th class="px-4 py-3 text-left">Return Date</th>
                            <th class="px-4 py-3 text-left">Start Time</th>
                            <th class="px-4 py-3 text-left">Return Time</th>
                            <th class="px-4 py-3 text-left">Customer</th>
                            <th class="px-4 py-3 text-left">Staff</th>
                            <th class="px-4 py-3 text-left">Branch</th>
                            <th class="px-4 py-3 text-left">Car Name</th>
                            <th class="px-4 py-3 text-left">Car Reg. No.</th>
                            <th class="px-4 py-3 text-left">Rate</th>
                            <th class="px-4 py-3 text-left">Quantity</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-700">
                        <?php if (!empty($receipts)): ?>
                            <?php foreach ($receipts as $rec): ?>
                                <tr class="border-b">
                                    <td class="px-4 py-2">
                                        <a href="receipt.php?receipt_id=<?= htmlentities($rec['ReceiptId']) ?>" class="receipt-link">
                                            <?= htmlentities($rec['ReceiptId']) ?>
                                        </a>
                                    </td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['ReceiptDate']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['PaymentMethod']) ?></td>
                                    <td class="px-4 py-2">RM <?= htmlentities(number_format($rec['ReceiptTotalAmount'], 2)) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['RentId']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['RentType']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['StartDate']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['ReturnDate']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['StartTime']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['ReturnTime']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['CustomerName']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['StaffName']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['BranchName']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['CarName']) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['CarRegistrationNum']) ?></td>
                                    <td class="px-4 py-2">RM <?= htmlentities(number_format($rec['Rate'], 2)) ?></td>
                                    <td class="px-4 py-2"><?= htmlentities($rec['Quantity']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="17" class="text-center px-4 py-2">No receipts found or an error occurred.</td></tr>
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
            <p class="text-gray-700"><strong>Facebook:</strong> KLezcar.com</p>
            <p class="text-gray-700"><strong>TikTok:</strong> @Klezcar</p>
            <div class="mt-6 text-right">
                <center><button onclick="closeContactModal()" class="bg-[#0b1d3d] text-white px-5 py-2 rounded hover:bg-blue-800">Close</button></center>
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
