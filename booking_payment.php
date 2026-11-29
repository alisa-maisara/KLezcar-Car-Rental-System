<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header("Location: first_homepage.php");
    exit();
}

$userID = $_SESSION['userID']; // Get the logged-in UserID (Customer ID)
$rentID = isset($_GET['rentID']) ? htmlspecialchars($_GET['rentID']) : null;
$errors = [];
$success = false;

$carName = '';
$rate = 0;
$totalAmount = 0;
$rentType = '';
$startDateFormatted = '';
$returnDateFormatted = '';
$startHourFormatted = '';
$returnHourFormatted = '';
$rentalDuration = '';

if (isset($_GET['cancel']) && $_GET['cancel'] === 'true') {
    // If payment is cancelled, redirect back to customer homepage
    header("Location: customer_homepage.php");
    exit();
}

if ($rentID) {
    // Fetch rental details for display and calculation
    $sql = "SELECT rd.Rate, c.CarName, r.RENTTYPE,
                    r.STARTDATE, r.RETURNDATE,
                    TO_CHAR(r.STARTDATE, 'DD-MON-YYYY') AS START_DATE_FORMATTED,
                    TO_CHAR(r.RETURNDATE, 'DD-MON-YYYY') AS RETURN_DATE_FORMATTED,
                    TO_CHAR(r.STARTHOUR, 'HH24:MI') AS START_HOUR_FORMATTED,
                    TO_CHAR(r.RETURNHOUR, 'HH24:MI') AS RETURN_HOUR_FORMATTED
            FROM RENTALDETAIL rd
            JOIN CAR c ON rd.CarID = c.CarID
            JOIN RENTAL r ON rd.RentID = r.RentID
            WHERE rd.RentID = :rentID";
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':rentID', $rentID);
    oci_execute($stmt);
    $rentalDetails = oci_fetch_assoc($stmt);
    oci_free_statement($stmt);

    if ($rentalDetails) {
        $carName = $rentalDetails['CARNAME'];
        $rate = $rentalDetails['RATE'];
        $rentType = $rentalDetails['RENTTYPE'];
        $startDateFormatted = $rentalDetails['START_DATE_FORMATTED'];
        $returnDateFormatted = $rentalDetails['RETURN_DATE_FORMATTED'];
        $startHourFormatted = $rentalDetails['START_HOUR_FORMATTED'];
        $returnHourFormatted = $rentalDetails['RETURN_HOUR_FORMATTED'];

        try {
            // Calculate rental duration and total amount
            $startDateTime = new DateTime($rentalDetails['STARTDATE'] . ' ' . $startHourFormatted);
            $returnDateTime = new DateTime($rentalDetails['RETURNDATE'] . ' ' . $returnHourFormatted);
            $interval = $startDateTime->diff($returnDateTime);

            if ($rentType === 'Hourly') {
                $hours = $interval->days * 24 + $interval->h + $interval->i / 60;
                $hours = round($hours, 2);
                $rentalDuration = "{$hours} hour(s)";
                $totalAmount = round($rate * $hours, 2);
            } else { // Daily
                $days = $interval->days;
                $days = max($days, 1); // Ensure at least 1 day for daily rentals
                $rentalDuration = "{$days} day(s)";
                $totalAmount = $rate * $days;
            }
        } catch (Exception $e) {
            $errors[] = "Error calculating rental duration: " . $e->getMessage();
            $rentalDuration = '';
        }

    } else {
        $errors[] = "Rental details not found for RentID: " . $rentID;
    }
} else {
    $errors[] = "No RentID provided.";
}

// Handle form submission for payment
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $paymentMethod = $_POST['paymentMethod'] ?? '';
    $bankName = $_POST['bankName'] ?? '';

    if (empty($paymentMethod)) {
        $errors[] = "Please select a payment method.";
    }

    if ($paymentMethod === 'Online Banking' && empty($bankName)) {
        $errors[] = "Please select a bank.";
    }

    if (empty($errors)) {
        // Start a transaction for atomicity
        oci_execute(oci_parse($conn, 'SET TRANSACTION NAME \'ProcessPayment\''));
        oci_execute(oci_parse($conn, 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE'));

        try {
            // 1. Insert into RECEIPT table
            // Generate new ReceiptID
            $id_query = oci_parse($conn, "SELECT MAX(TO_NUMBER(SUBSTR(ReceiptID, 4))) + 1 FROM RECEIPT WHERE ReceiptID LIKE 'REC%'");
            oci_execute($id_query);
            $row = oci_fetch_array($id_query);
            $next_id_num = $row[0] ?: 1;
            $receiptID = 'REC' . str_pad($next_id_num, 3, '0', STR_PAD_LEFT);

            $sql_insert_receipt = "INSERT INTO RECEIPT (ReceiptID, RentID, ReceiptDate, PaymentMethod, BankName, ReceiptTotalAmount)
                                   VALUES (:receiptID_bv, :rentID_bv, SYSDATE, :paymentMethod_bv, :bankName_bv, :totalAmount_bv)";
            $stmt_insert_receipt = oci_parse($conn, $sql_insert_receipt);
            oci_bind_by_name($stmt_insert_receipt, ':receiptID_bv', $receiptID);
            oci_bind_by_name($stmt_insert_receipt, ':rentID_bv', $rentID);
            oci_bind_by_name($stmt_insert_receipt, ':paymentMethod_bv', $paymentMethod);
            oci_bind_by_name($stmt_insert_receipt, ':bankName_bv', $bankName);
            oci_bind_by_name($stmt_insert_receipt, ':totalAmount_bv', $totalAmount);
            oci_execute($stmt_insert_receipt, OCI_NO_AUTO_COMMIT); // Execute as part of transaction
            oci_free_statement($stmt_insert_receipt);

            // 2. Update RENTAL status to 'COMPLETED' (or 'PAID')
            $sql_update_rental_status = "UPDATE RENTAL SET RentalStatus = 'COMPLETED' WHERE RentID = :rentID_bv";
            $stmt_update_rental_status = oci_parse($conn, $sql_update_rental_status);
            oci_bind_by_name($stmt_update_rental_status, ':rentID_bv', $rentID);
            oci_execute($stmt_update_rental_status, OCI_NO_AUTO_COMMIT);
            oci_free_statement($stmt_update_rental_status);

            // 3. Calculate and Update Reward Points in CUSTOMER table
            $rewardPointsEarned = floor($totalAmount * 0.1); // Calculate points

            // Fetch current reward points and tier
            $sql_fetch_customer_rp = "SELECT RewardPoint, TierName FROM CUSTOMER WHERE UserID = :userID_bv";
            $stmt_fetch_customer_rp = oci_parse($conn, $sql_fetch_customer_rp);
            oci_bind_by_name($stmt_fetch_customer_rp, ':userID_bv', $userID);
            oci_execute($stmt_fetch_customer_rp);
            $customer_rp_row = oci_fetch_assoc($stmt_fetch_customer_rp);
            oci_free_statement($stmt_fetch_customer_rp);

            $currentRewardPoints = (float)($customer_rp_row['REWARDPOINT'] ?? 0);
            $newTotalRewardPoints = $currentRewardPoints + $rewardPointsEarned;

            // Determine new tier based on new total reward points
            $newTierName = 'Bronze';
            if ($newTotalRewardPoints >= 100) {
                $newTierName = 'Gold';
            } elseif ($newTotalRewardPoints >= 50) {
                $newTierName = 'Silver';
            }

            // Update CUSTOMER table with new reward points and tier
            $sql_update_customer_rp = "UPDATE CUSTOMER SET RewardPoint = :newRewardPoint_bv, TierName = :newTierName_bv WHERE UserID = :userID_bv";
            $stmt_update_customer_rp = oci_parse($conn, $sql_update_customer_rp);
            oci_bind_by_name($stmt_update_customer_rp, ':newRewardPoint_bv', $newTotalRewardPoints);
            oci_bind_by_name($stmt_update_customer_rp, ':newTierName_bv', $newTierName);
            oci_bind_by_name($stmt_update_customer_rp, ':userID_bv', $userID);
            oci_execute($stmt_update_customer_rp, OCI_NO_AUTO_COMMIT);
            oci_free_statement($stmt_update_customer_rp);

            oci_commit($conn); // Commit the transaction if all successful
            $success = true;

            // Store receipt details in session for receipt.php
            $_SESSION['receipt_details'] = [
                'receiptID' => $receiptID, // Pass the generated ReceiptID
                'rentID' => $rentID,
                'carName' => $carName,
                'rate' => $rate,
                'totalAmount' => $totalAmount,
                'rentalDuration' => $rentalDuration,
                'paymentMethod' => $paymentMethod,
                'bankName' => ($paymentMethod === 'Online Banking' ? $bankName : 'N/A')
            ];
            $_SESSION['payment_success'] = true;

        } catch (Exception $e) {
            oci_rollback($conn); // Rollback on any error
            $errors[] = "Payment processing failed: " . $e->getMessage();
            $success = false;
        } finally {
            // Close connection
            if (isset($conn) && is_resource($conn)) {
                oci_close($conn);
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Booking Payment</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-blue-50 min-h-screen flex flex-col">

<nav class="bg-[#0b1d3d] p-4 shadow-lg rounded-b-lg">
    <div class="container mx-auto flex justify-between items-center">
        <a href="customer_homepage.php">
            <img src="images/logoss.png" alt="Logo" class="w-15 h-15">
        </a>
        <div class="flex items-center space-x-6">
            <a href="customer_homepage.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">Dashboard</a>
            <a href="profile.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">Profile</a>
            <a href="#" onclick="openContactModal()" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">Contact</a>
            <button onclick="handleLogout()" class="text-white hover:text-red-300 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">Log Out</button>
        </div>
    </div>
</nav>

<main class="flex-grow container mx-auto p-6">
    <div class="max-w-2xl mx-auto bg-white p-8 rounded shadow-lg">
        <h2 class="text-3xl font-bold text-center text-[#0b1d3d] mb-4">Booking Payment</h2>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-100 text-red-700 p-4 rounded mb-4">
                <?= implode('<br>', $errors) ?>
            </div>
        <?php endif; ?>

        <?php if ($rentID && empty($errors)): ?>
            <form method="POST">
                <p class="mb-4 text-lg">You are about to pay for: <strong><?= htmlspecialchars($carName) ?></strong></p>
                <p class="mb-4 text-lg">Rental Type: <strong><?= htmlspecialchars($rentType) ?></strong></p>
                <p class="mb-4 text-lg">Rental Period: <strong><?= htmlspecialchars($startDateFormatted) ?> <?= htmlspecialchars($startHourFormatted) ?> - <?= htmlspecialchars($returnDateFormatted) ?> <?= htmlspecialchars($returnHourFormatted) ?></strong></p>
                <p class="mb-4 text-lg">Rental Rate: <strong>RM<?= number_format($rate, 2) ?> per <?= $rentType === 'Hourly' ? 'hour' : 'day' ?></strong></p>
                <p class="mb-4 text-lg">Rental Duration: <strong><?= htmlspecialchars($rentalDuration) ?></strong></p>
                <p class="mb-4 text-lg">Total Amount: <strong>RM<?= number_format($totalAmount, 2) ?></strong></p>

                <label class="block mb-2 font-semibold">Payment Method</label>
                <select name="paymentMethod" id="paymentMethod" onchange="toggleBankDropdown()" class="w-full mb-4 p-2 border rounded" required>
                    <option value="">-- Choose --</option>
                    <option value="Credit Card" <?= ($_POST['paymentMethod'] ?? '') === 'Credit Card' ? 'selected' : '' ?>>Credit Card</option>
                    <option value="Debit Card" <?= ($_POST['paymentMethod'] ?? '') === 'Debit Card' ? 'selected' : '' ?>>Debit Card</option>
                    <option value="Online Banking" <?= ($_POST['paymentMethod'] ?? '') === 'Online Banking' ? 'selected' : '' ?>>Online Banking</option>
                    <option value="Cash" <?= ($_POST['paymentMethod'] ?? '') === 'Cash' ? 'selected' : '' ?>>Cash</option>
                </select>

                <div id="bankDropdown" style="display: <?= (isset($_POST['paymentMethod']) && $_POST['paymentMethod'] === 'Online Banking') ? 'block' : 'none' ?>;">
                    <label class="block mb-2 font-semibold">Select Bank</label>
                    <select name="bankName" class="w-full mb-4 p-2 border rounded">
                        <option value="">-- Select Bank --</option>
                        <?php
                        $banks = [
                            "Maybank", "CIMB", "RHB Bank", "Public Bank", "Hong Leong Bank",
                            "Bank Islam", "Bank Rakyat", "Ambank", "UOB Malaysia", "HSBC Bank Malaysia",
                            "OCBC Bank", "Standard Chartered", "Affin Bank", "Agrobank", "Al-Rajhi Bank"
                        ];
                        foreach ($banks as $bank) {
                            $selected = (($_POST['bankName'] ?? '') === $bank) ? 'selected' : '';
                            echo "<option value=\"$bank\" $selected>$bank</option>";
                        }
                        ?>
                    </select>
                </div>

                <div class="flex justify-between mt-4">
                    <button type="submit" class="bg-[#0b1d3d] text-white px-6 py-3 rounded hover:bg-blue-700">
                        Done Payment
                    </button>
                    <a href="?cancel=true" class="text-red-600 font-semibold hover:underline px-6 py-3">
                        Cancel Payment
                    </a>
                </div>
            </form>
        <?php else: ?>
            <div class="text-red-700 p-4 rounded mb-4">
                No rental information available to process payment. Please go back and select a car.
                <br><a href="customer_homepage.php" class="text-blue-600 underline mt-2">Back to Homepage</a>
            </div>
        <?php endif; ?>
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
            <center><button onclick="closeContactModal()" class="bg-[#0b1d3d] text-white px-5 py-2 rounded hover:bg-blue-800">
                Close
            </button></center>
        </div>
    </div>
</div>

<?php if (isset($_SESSION['payment_success']) && $_SESSION['payment_success']): ?>
    <script>
        window.location.href = 'receipt.php';
    </script>
    <?php unset($_SESSION['payment_success']); ?>
<?php endif; ?>

<script>
    function toggleBankDropdown() {
        const paymentMethod = document.getElementById('paymentMethod').value;
        const bankDropdown = document.getElementById('bankDropdown');
        // Hide bank dropdown if payment method is not 'Online Banking'
        if (paymentMethod === 'Online Banking') {
            bankDropdown.style.display = 'block';
        } else {
            bankDropdown.style.display = 'none';
            // Optionally clear selected bank if it's not online banking
            const bankSelect = bankDropdown.querySelector('select[name="bankName"]');
            if (bankSelect) {
                bankSelect.value = '';
            }
        }
    }

    function openContactModal() {
        document.getElementById('contactModal').classList.remove('hidden');
        document.getElementById('contactModal').classList.add('flex');
    }

    function closeContactModal() {
        document.getElementById('contactModal').classList.add('hidden');
        document.getElementById('contactModal').classList.remove('flex');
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

    // Call toggleBankDropdown on page load to set initial state
    document.addEventListener('DOMContentLoaded', toggleBankDropdown);
</script>

</body>
</html>
