<?php
session_start();
include("dbrental.php");

$carDetails = null;
$errors = [];
$selectedStaffID = null;

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];
$carID = isset($_GET['carID']) ? htmlspecialchars($_GET['carID']) : null;

if ($carID) {
    $sql = "SELECT c.CarID, c.CarName, c.HourlyRate, c.DailyRate, b.BranchID, b.BranchName
            FROM CAR c
            JOIN BRANCH b ON c.BranchID = b.BranchID
            WHERE c.CarID = :carID";
    $statement = oci_parse($conn, $sql);
    if ($statement) {
        oci_bind_by_name($statement, ':carID', $carID);
        oci_execute($statement);
        $carDetails = oci_fetch_assoc($statement);
        oci_free_statement($statement);

        if (!$carDetails) {
            $errors[] = "Car not found.";
            $carID = null;
        }
    }
} else {
    $errors[] = "No car selected.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $carDetails && empty($errors)) {
    $rentType = $_POST['rentType'] ?? '';
    $startDateStr = $_POST['startDate'] ?? '';
    $returnDateStr = $_POST['returnDate'] ?? '';
    $startHourStr = $_POST['startHour'] ?? '';
    $returnHourStr = $_POST['returnHour'] ?? '';

    if (empty($rentType) || empty($startDateStr) || empty($returnDateStr) || empty($startHourStr) || empty($returnHourStr)) {
        $errors[] = "Please fill in all required fields.";
    }

    if (empty($errors)) {
        $sqlGenerateRentID = "SELECT NVL(MAX(RentID), 0) + 1 AS NEXTID FROM RENTAL";
        $stmtGenerateRentID = oci_parse($conn, $sqlGenerateRentID);
        if ($stmtGenerateRentID && oci_execute($stmtGenerateRentID)) {
            $rowRentID = oci_fetch_assoc($stmtGenerateRentID);
            $rentID = $rowRentID['NEXTID'] ?? null;
            oci_free_statement($stmtGenerateRentID);
        } else {
            $e = oci_error($stmtGenerateRentID ?: $conn);
            $errors[] = "Error getting Rent ID: " . htmlentities($e['message']);
        }

        if (!empty($rentID)) {
            $rentalRate = ($rentType === 'Hourly') ? $carDetails['HOURLYRATE'] : $carDetails['DAILYRATE'];

            $sqlInsertRental = "
                INSERT INTO RENTAL (RENTID, RENTDATE, RENTTYPE, STARTDATE, RETURNDATE, STARTHOUR, RETURNHOUR, CUSTOMERID, BRANCHID, STAFFID)
                VALUES (:rentID, SYSDATE, :rentType,
                        TO_DATE(:startDate, 'YYYY-MM-DD'),
                        TO_DATE(:returnDate, 'YYYY-MM-DD'),
                        TO_DATE(:startHour, 'HH24:MI'),
                        TO_DATE(:returnHour, 'HH24:MI'),
                        :customerID, :branchID, NULL)";
            $stmtInsertRental = oci_parse($conn, $sqlInsertRental);
            if ($stmtInsertRental) {
                oci_bind_by_name($stmtInsertRental, ':rentID', $rentID);
                oci_bind_by_name($stmtInsertRental, ':rentType', $rentType);
                oci_bind_by_name($stmtInsertRental, ':startDate', $startDateStr);
                oci_bind_by_name($stmtInsertRental, ':returnDate', $returnDateStr);
                oci_bind_by_name($stmtInsertRental, ':startHour', $startHourStr);
                oci_bind_by_name($stmtInsertRental, ':returnHour', $returnHourStr);
                oci_bind_by_name($stmtInsertRental, ':customerID', $userID);
                oci_bind_by_name($stmtInsertRental, ':branchID', $carDetails['BRANCHID']);

                if (oci_execute($stmtInsertRental)) {
                    if ($rentType === 'Daily') {
                        $startDate = new DateTime($startDateStr);
                        $returnDate = new DateTime($returnDateStr);
                        $quantity = $startDate->diff($returnDate)->days + 1;
                    } else {
                        $quantity = 1;
                    }

                    $sqlInsertDetail = "INSERT INTO RENTALDETAIL (RENTID, CARID, RATE, QUANTITY) VALUES (:rentID, :carID, :rate, :quantity)";
                    $stmtInsertDetail = oci_parse($conn, $sqlInsertDetail);
                    if ($stmtInsertDetail) {
                        oci_bind_by_name($stmtInsertDetail, ':rentID', $rentID);
                        oci_bind_by_name($stmtInsertDetail, ':carID', $carID);
                        oci_bind_by_name($stmtInsertDetail, ':rate', $rentalRate);
                        oci_bind_by_name($stmtInsertDetail, ':quantity', $quantity);

                        if (oci_execute($stmtInsertDetail)) {
                            header("Location: booking_payment.php?rentID=" . urlencode($rentID));
                            exit();
                        } else {
                            $errors[] = "Error adding rental details.";
                        }
                    }
                } else {
                    $errors[] = "Error inserting into RENTAL.";
                }
            }
        }
    }
}
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Book Car</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
        }
        .confirm-modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: rgba(0, 0, 0, 0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        .confirm-modal-content {
            background-color: white;
            padding: 2rem;
            border-radius: 0.5rem;
            width: 90%;
            max-width: 400px;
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
        }
        .confirm-modal-btn.primary {
            background-color: #dc2626;
            color: white;
        }
        .confirm-modal-btn.secondary {
            background-color: #e5e7eb;
            color: #4b5563;
        }
    </style>
</head>
<body class="bg-blue-100 min-h-screen flex flex-col">

<nav class="bg-[#0b1d3d] p-4 shadow-lg rounded-b-lg">
    <div class="container mx-auto flex justify-between items-center">
        <div>
            <a href="customer_homepage.php"><img src="images/logoss.png" alt="Logo" class="w-15 h-15"></a>
        </div>
        <div class="flex items-center space-x-6">
            <a href="customer_homepage.php" class="text-white font-bold text-2xl hover:text-blue-200">Dashboard</a>
            <a href="profile.php" class="text-white font-bold text-2xl hover:text-blue-200">Profile</a>
            <a href="#" onclick="openContactModal()" class="text-white font-bold text-2xl hover:text-blue-200">Contact</a>
            <button onclick="handleLogout()" class="text-white font-bold text-2xl hover:text-red-300">Log Out</button>
        </div>
    </div>
</nav>

<main class="container mx-auto flex-grow p-6">
    <div class="max-w-2xl mx-auto bg-white p-8 rounded shadow-lg">
        <h2 class="text-3xl font-bold text-center text-[#0b1d3d] mb-4">
            Book: <?= htmlspecialchars($carDetails['CARNAME'] ?? 'Unknown Car') ?>
        </h2>
        <p class="text-center text-gray-700 mb-2">
            Branch: <?= htmlspecialchars($carDetails['BRANCHNAME'] ?? 'N/A') ?>
        </p>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-100 text-red-700 p-4 rounded mb-4"><?= implode('<br>', $errors) ?></div>
        <?php endif; ?>

        <form method="POST">
            <label class="block mb-2 font-semibold text-gray-700">Rental Type</label>
            <select name="rentType" required class="w-full mb-4 p-2 border rounded">
                <option value="">-- Select Type --</option>
                <option value="Hourly" <?= ($_POST['rentType'] ?? '') === 'Hourly' ? 'selected' : '' ?>>Hourly</option>
                <option value="Daily" <?= ($_POST['rentType'] ?? '') === 'Daily' ? 'selected' : '' ?>>Daily</option>
            </select>

            <label class="block mb-2 font-semibold text-gray-700">Start Date</label>
            <input type="date" name="startDate" required value="<?= $_POST['startDate'] ?? '' ?>" class="w-full mb-4 p-2 border rounded">

            <label class="block mb-2 font-semibold text-gray-700">Return Date</label>
            <input type="date" name="returnDate" required value="<?= $_POST['returnDate'] ?? '' ?>" class="w-full mb-4 p-2 border rounded">

            <label class="block mb-2 font-semibold text-gray-700">Start Time</label>
            <input type="time" name="startHour" required value="<?= $_POST['startHour'] ?? '' ?>" class="w-full mb-4 p-2 border rounded">

            <label class="block mb-2 font-semibold text-gray-700">Return Time</label>
            <input type="time" name="returnHour" required value="<?= $_POST['returnHour'] ?? '' ?>" class="w-full mb-4 p-2 border rounded">

            <div class="flex justify-between">
                <button type="submit" class="bg-[#0b1d3d] text-white px-6 py-2 rounded hover:bg-blue-700">Confirm Booking</button>
                <button type="button" onclick="confirmCancel()" class="text-blue-500 font-semibold hover:underline mt-2">Cancel</button>
            </div>
        </form>
    </div>
</main>

<!-- Contact Modal -->
<div id="contactModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50">
    <div class="bg-white p-8 rounded-lg shadow-lg max-w-md w-full">
        <h2 class="text-2xl font-bold mb-4 text-center text-[#0b1d3d]">Contact</h2>
        <p class="text-gray-700"><strong>Phone:</strong> +6011-1572 4249</p>
        <p class="text-gray-700"><strong>Email:</strong> klezcar@gmail.com</p>
        <p class="text-gray-700"><strong>Instagram:</strong> @klezcar</p>
        <p class="text-gray-700"><strong>Facebook:</strong> KLezcar.com</p>
        <p class="text-gray-700"><strong>TikTok:</strong> @Klezcar</p>
        <div class="mt-6 text-center">
            <button onclick="closeContactModal()" class="bg-[#0b1d3d] text-white px-5 py-2 rounded hover:bg-blue-800">Close</button>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div id="messageBox" class="confirm-modal-overlay">
    <div class="confirm-modal-content">
        <h3 id="messageBoxTitle" class="text-2xl font-bold mb-4 text-gray-800"></h3>
        <p id="messageBoxContent" class="text-gray-700 mb-6"></p>
        <div class="confirm-modal-buttons">
            <button id="messageBoxConfirmBtn" class="confirm-modal-btn primary hidden">Confirm</button>
            <button id="messageBoxOkBtn" class="confirm-modal-btn secondary">OK</button>
        </div>
    </div>
</div>

<script>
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
    messageBox.classList.add('flex');
}

function closeMessageBox() {
    const messageBox = document.getElementById('messageBox');
    messageBox.classList.add('hidden');
    messageBox.classList.remove('flex');
}

function handleLogout() {
    showMessageBox("Confirm Logout", "Are you sure you want to log out?", true, (confirmed) => {
        if (confirmed) {
            window.location.href = 'logout_user.php';
        }
    });
}

function openContactModal() {
    document.getElementById('contactModal').classList.remove('hidden');
    document.getElementById('contactModal').classList.add('flex');
}

function closeContactModal() {
    document.getElementById('contactModal').classList.add('hidden');
    document.getElementById('contactModal').classList.remove('flex');
}

function confirmCancel() {
    showMessageBox(
        "Cancel Booking",
        "Are you sure you want to cancel this booking? All entered data will be lost.",
        true,
        (confirmed) => {
            if (confirmed) {
                window.location.href = 'customer_homepage.php';
            }
        }
    );
}
</script>

</body>
</html>
