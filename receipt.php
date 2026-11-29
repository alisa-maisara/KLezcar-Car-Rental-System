<?php
session_start();
include("dbrental.php");

$receiptIDFromURL = $_GET['receipt_id'] ?? null;
$details = $_SESSION['receipt_details'] ?? null;
$userID = $_SESSION['userID'] ?? null;

// Determine user category for redirection logic
$userCategory = '';
if ($userID) {
    $sql_user_category = "SELECT UserCategory FROM USERS WHERE UserID = :userID";
    $stmt_user_category = oci_parse($conn, $sql_user_category);
    oci_bind_by_name($stmt_user_category, ":userID", $userID);
    oci_execute($stmt_user_category);
    if ($row = oci_fetch_assoc($stmt_user_category)) {
        $userCategory = $row['USERCATEGORY'];
    }
    oci_free_statement($stmt_user_category);
}

// Determine the back button URL based on user category
$backButtonUrl = 'customer_homepage.php'; // Default for safety
if (strtolower($userCategory) === 'staff') {
    $backButtonUrl = 'receipt_list.php';
} else { // Assume customer or any other category should go to profile
    $backButtonUrl = 'profile.php';
}

// Determine navigation URLs based on user category
$dashboardUrl = (strtolower($userCategory) === 'staff') ? 'staff_homepage.php' : 'customer_homepage.php';
$profileUrl = (strtolower($userCategory) === 'staff') ? 'staff_profile.php' : 'profile.php';


// Determine how receipt data will be loaded
if ($receiptIDFromURL) {
    // Case 1: ReceiptID is in the URL, fetch from DB
    $sql_fetch_receipt = "
        SELECT
            r.CarName,
            rec.ReceiptTotalAmount AS TotalAmount,
            rec.ReceiptDate,
            rec.PaymentMethod,
            rec.ReceiptID,
            cust.TierName,
            rent.RentID
        FROM
            RECEIPT rec
        JOIN
            RENTAL rent ON rec.RentID = rent.RentID
        JOIN
            RENTALDETAIL rd ON rent.RentID = rd.RentID
        JOIN
            CAR r ON rd.CarID = r.CarID
        JOIN
            CUSTOMER cust ON rent.CustomerID = cust.UserID
        WHERE
            rec.ReceiptID = :receiptID
            -- Removed: AND cust.UserID = :userID -- This line was causing staff redirection issues
    ";
    $stmt_fetch_receipt = oci_parse($conn, $sql_fetch_receipt);
    oci_bind_by_name($stmt_fetch_receipt, ":receiptID", $receiptIDFromURL);
    // No longer bind :userID here as it's removed from the query
    oci_execute($stmt_fetch_receipt);

    $fetchedReceipt = oci_fetch_assoc($stmt_fetch_receipt);
    oci_free_statement($stmt_fetch_receipt);

    if (!$fetchedReceipt) {
        // If receipt not found, redirect (no longer checking if it belongs to logged-in user for staff)
        header("Location: " . $dashboardUrl); // Redirect to appropriate dashboard
        exit();
    }

    // Populate $details and tierName from fetched data
    $details = [
        'carName' => $fetchedReceipt['CARNAME'],
        'totalAmount' => $fetchedReceipt['TOTALAMOUNT'],
        'receiptDate' => $fetchedReceipt['RECEIPTDATE'],
        'paymentMethod' => $fetchedReceipt['PAYMENTMETHOD'],
        'rentID' => $fetchedReceipt['RENTID']
    ];
    $tierName = strtolower($fetchedReceipt['TIERNAME']);

    // Calculate discount for display (assuming it was applied at the time of transaction)
    $discountPercentage = 0.00;
    switch ($tierName) {
        case 'gold':
            $discountPercentage = 0.12;
            break;
        case 'silver':
            $discountPercentage = 0.07;
            break;
        // No discount for bronze or default
        default:
            $discountPercentage = 0.00;
            break;
    }

    // To calculate the original 'ItemPrice' before discount, we need to reverse the discount calculation
    // finalTotalAmount = rawTotal - (rawTotal * discountPercentage)
    // finalTotalAmount = rawTotal * (1 - discountPercentage)
    // rawTotal = finalTotalAmount / (1 - discountPercentage)
    $finalTotalAmount = $fetchedReceipt['TOTALAMOUNT'];
    // Handle division by zero if discountPercentage is 1.0 (shouldn't happen with current values)
    $rawTotal = ($discountPercentage < 1.0) ? $finalTotalAmount / (1 - $discountPercentage) : $finalTotalAmount;
    $totalDiscount = $rawTotal * $discountPercentage;

    // Use fetched ReceiptID from DB for consistency
    $receiptID = $fetchedReceipt['RECEIPTID'];

} elseif ($details) {
    // Case 2: Data is in session (newly generated receipt)
    // Initialize discount
    $discountPercentage = 0.00;
    $tierName = '';

    // Fetch TierName from Oracle DB
    if ($userID) {
        $sql = "SELECT TIERNAME FROM CUSTOMER WHERE USERID = :userID";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ":userID", $userID);
        oci_execute($stmt);
        if ($row = oci_fetch_assoc($stmt)) {
            $tierName = strtolower($row['TIERNAME']);
            switch ($tierName) {
                case 'gold':
                    $discountPercentage = 0.12;
                    break;
                case 'silver':
                    $discountPercentage = 0.07;
                    break;
                case 'bronze':
                default:
                    $discountPercentage = 0.00;
                    break;
            }
        }
        oci_free_statement($stmt);
    }

    $rawTotal = $details['totalAmount']; // This is the original total before discount from session
    $totalDiscount = $rawTotal * $discountPercentage;
    $finalTotalAmount = $rawTotal - $totalDiscount;

    // --- CRITICAL CHANGE FOR RECEIPTID GENERATION ---
    // Step 1: Get the numerically largest ID from RECEIPTID
    $lastNumericID = 0; // Initialize $lastNumericID. If no receipts, it will stay 0.

    // SQL query to get the maximum numeric part of ReceiptID
    $sqlMaxID = "SELECT MAX(TO_NUMBER(SUBSTR(RECEIPTID, 3))) AS MAX_NUM_ID FROM RECEIPT WHERE SUBSTR(RECEIPTID, 1, 2) = 'RC'";
    $stmtMaxID = oci_parse($conn, $sqlMaxID);
    oci_execute($stmtMaxID);

    if ($row = oci_fetch_assoc($stmtMaxID)) {
        if ($row['MAX_NUM_ID'] !== null) {
            $lastNumericID = intval($row['MAX_NUM_ID']);
        }
    }
    oci_free_statement($stmtMaxID);

    // Step 2: Generate new ReceiptID by adding 1 to the largest numeric ID found.
    $newID = $lastNumericID + 1;
    $receiptID = 'RC' . $newID;
    // --- END CRITICAL CHANGE ---

    // Assemble receipt data for insertion
    $receiptDataToInsert = [
        'CarName' => $details['carName'],
        'ItemPrice' => $rawTotal, // This is the original price before discount
        'Discount' => $totalDiscount,
        'ReceiptTotalAmount' => $finalTotalAmount,
        'ReceiptDate' => date('Y-m-d'),
        'PaymentMethod' => $details['paymentMethod'] .
                            ($details['paymentMethod'] === 'Online Banking' ? ' (' . $details['bankName'] . ')' : ''),
        'ReceiptID' => $receiptID,
        'RentID' => $details['rentID']
    ];

    // Step 3: Insert into RECEIPT table
    $sqlInsertReceipt = "INSERT INTO RECEIPT (ReceiptID, ReceiptDate, ReceiptTotalAmount, PaymentMethod, RentID)
                         VALUES (:receiptID, TO_DATE(:receiptDate, 'YYYY-MM-DD'), :receiptTotalAmount, :paymentMethod, :rentID)";
    $stmtInsert = oci_parse($conn, $sqlInsertReceipt);
    oci_bind_by_name($stmtInsert, ":receiptID", $receiptDataToInsert['ReceiptID']);
    oci_bind_by_name($stmtInsert, ":receiptDate", $receiptDataToInsert['ReceiptDate']);
    oci_bind_by_name($stmtInsert, ":receiptTotalAmount", $receiptDataToInsert['ReceiptTotalAmount']);
    oci_bind_by_name($stmtInsert, ":paymentMethod", $receiptDataToInsert['PaymentMethod']);
    oci_bind_by_name($stmtInsert, ":rentID", $receiptDataToInsert['RentID']);

    $success = oci_execute($stmtInsert, OCI_COMMIT_ON_SUCCESS);
    if (!$success) {
        $e = oci_error($stmtInsert);
        error_log("RECEIPT INSERT ERROR: " . $e['message']);
        // Consider a fallback or error message to the user
    }
    oci_free_statement($stmtInsert);

    // Update $receiptData for display based on newly inserted data
    $receiptData = $receiptDataToInsert;

    // Optionally clear session after insertion
    unset($_SESSION['receipt_details']);

} else {
    // Case 3: No data to display, redirect to homepage
    header("Location: " . $dashboardUrl); // Redirect to appropriate dashboard
    exit();
}

oci_close($conn);

// Prepare $receiptData for display regardless of how it was loaded
$receiptData = [
    'CarName' => $details['carName'],
    'ItemPrice' => $rawTotal, // This is the pre-discount total for display
    'Discount' => $totalDiscount,
    'ReceiptTotalAmount' => $finalTotalAmount,
    'ReceiptDate' => $details['receiptDate'] ?? date('Y-m-d'), // Use fetched date or current date
    'PaymentMethod' => $details['paymentMethod'],
    'ReceiptID' => $receiptID,
    'RentID' => $details['rentID']
];

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Successful</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
        }
        .checkmark-circle {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background-color: #d1fae5;
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 auto 20px;
        }
        .checkmark-icon {
            width: 30px;
            height: 30px;
            color: #10b981;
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
                <a href="<?= htmlspecialchars($dashboardUrl); ?>">
                    <img src="images/logoss.png" alt="Logo" class="w-15 h-15">
                </a>
            </div>
            <div class="flex items-center space-x-6">
                <a href="<?= htmlspecialchars($dashboardUrl); ?>" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Dashboard
                </a>
                <a href="<?= htmlspecialchars($profileUrl); ?>" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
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

    <main class="flex-grow container mx-auto mt-8 p-4 sm:p-6 lg:p-8 flex justify-center">
       <?php
$jsonReceipt = htmlspecialchars(json_encode($receiptData, JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
?>
<div class="max-w-md w-full bg-white p-8 rounded-lg shadow-xl text-center"
     data-receipt-content="<?= $jsonReceipt ?>">



            <div class="checkmark-circle">
                <svg class="checkmark-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>

            <h1 class="text-2xl font-semibold text-gray-800 mb-2">Payment Successful</h1>
            <p class="text-gray-600 mb-8">Your car rental was successfully booked.</p>

            <div class="bg-gray-50 p-6 rounded-lg mb-6">
                <div class="flex justify-between mb-2">
                    <span>Car Name</span>
                    <span class="font-medium"><?= htmlspecialchars($receiptData['CarName']); ?></span>
                </div>
                <div class="flex justify-between mb-2">
                    <span>Rental Price</span>
                    <span class="font-medium">RM<?= number_format($receiptData['ItemPrice'], 2); ?></span>
                </div>
                <div class="flex justify-between mb-4">
                    <span>Discount</span>
                    <span class="font-medium text-red-500">-RM<?= number_format($receiptData['Discount'], 2); ?></span>
                </div>
                <hr class="mb-4">
                <div class="flex justify-between">
                    <span class="text-lg font-semibold">Total</span>
                    <span class="text-lg font-bold">RM<?= number_format($receiptData['ReceiptTotalAmount'], 2); ?></span>
                </div>
            </div>

            <div class="text-left text-gray-700 mb-8">
                <div class="flex justify-between mb-2">
                    <span>Date</span>
                    <span class="font-medium"><?= $receiptData['ReceiptDate']; ?></span>
                </div>
                <div class="flex justify-between mb-2">
                    <span>Payment Method</span>
                    <span class="font-medium"><?= htmlspecialchars($receiptData['PaymentMethod']); ?></span>
                </div>
                <div class="flex justify-between">
                    <span>Receipt ID</span>
                    <span class="font-medium"><?= htmlspecialchars($receiptData['ReceiptID']); ?></span>
                </div>
            </div>

            <div class="space-y-4">
                <button id="downloadReceiptBtn"
                        class="w-full flex items-center justify-center px-6 py-3 text-white bg-gray-800 hover:bg-gray-900 rounded-md shadow-sm">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                    </svg>
                    Download Receipt
                </button>
                <a href="<?= htmlspecialchars($backButtonUrl); ?>"
                   class="w-full flex items-center justify-center px-6 py-3 border border-gray-300 text-gray-700 bg-white hover:bg-gray-50 rounded-md shadow-sm">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    Back
                </a>
            </div>
        </div>
    </main>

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
    document.addEventListener('DOMContentLoaded', function () {
        const downloadBtn = document.getElementById('downloadReceiptBtn');
        const receiptContainer = document.querySelector('[data-receipt-content]');

        if (!downloadBtn) {
            console.error('Download button not found!');
            return;
        }

        if (!receiptContainer) {
            console.error('Receipt container not found!');
            return;
        }

        downloadBtn.addEventListener('click', function () {
            try {
                const dataAttr = receiptContainer.getAttribute('data-receipt-content');
                if (!dataAttr) {
                    console.error('No data-receipt-content found!');
                    alert('Unable to download: Receipt data is missing.');
                    return;
                }

                const receiptData = JSON.parse(dataAttr);

                let content = "--- Car Rental Receipt ---\n\n";
                content += `Car Name: ${receiptData.CarName}\n`;
                content += `Rental Price: RM${parseFloat(receiptData.ItemPrice).toFixed(2)}\n`; // Ensure parsing as float
                content += `Discount: -RM${parseFloat(receiptData.Discount).toFixed(2)}\n`; // Ensure parsing as float
                content += `Total: RM${parseFloat(receiptData.ReceiptTotalAmount).toFixed(2)}\n\n`; // Ensure parsing as float
                content += `Date: ${receiptData.ReceiptDate}\n`;
                content += `Payment Method: ${receiptData.PaymentMethod}\n`;
                content += `Receipt ID: ${receiptData.ReceiptID}\n\n`;
                content += `Thank you for your business!`;

                const blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
                const url = URL.createObjectURL(blob);

                const a = document.createElement('a');
                a.href = url;
                a.download = "car_rental_receipt.txt";
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                URL.revokeObjectURL(url);
            } catch (e) {
                console.error("Error generating receipt for download:", e);
                alert("An error occurred while preparing the receipt for download.");
            }
        });
    });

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