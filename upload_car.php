<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

// Fetch logged-in staff name
$sql = "SELECT UserName FROM USERS WHERE UserID = :userID AND UserCategory = 'Staff'";
$sql_result = oci_parse($conn, $sql);
oci_bind_by_name($sql_result, ':userID', $userID);
oci_execute($sql_result);
$row = oci_fetch_assoc($sql_result);
$userName = ($row && isset($row['USERNAME'])) ? strtoupper($row['USERNAME']) : 'STAFF';

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $carID = $_POST['CarID']; // User-inputted CarID
    $carName = $_POST['CarName'];
    $carType = $_POST['CarType'];
    $carRegNum = $_POST['CarRegistrationNum'];
    $capacity = $_POST['Capacity'];
    $hourlyRate = $_POST['HourlyRate'];
    $dailyRate = $_POST['DailyRate'];
    $branchID = $_POST['BranchID'];

    // Handle Image Upload
    $fileName = $_FILES['CarPic']['name'];
    $tmpName = $_FILES['CarPic']['tmp_name'];
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $newFileName = uniqid('car_', true) . "." . $fileExt;
    $targetPath = 'images/' . $newFileName;

    if (move_uploaded_file($tmpName, $targetPath)) {
        $sql = "INSERT INTO CAR (CarID, CarName, CarType, CarPic, CarRegistrationNum, Capacity, HourlyRate, DailyRate, BranchID)
                VALUES (:carID, :carName, :carType, :carPic, :carReg, :capacity, :hourly, :daily, :branch)";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ":carID", $carID);
        oci_bind_by_name($stmt, ":carName", $carName);
        oci_bind_by_name($stmt, ":carType", $carType);
        oci_bind_by_name($stmt, ":carPic", $newFileName);
        oci_bind_by_name($stmt, ":carReg", $carRegNum);
        oci_bind_by_name($stmt, ":capacity", $capacity);
        oci_bind_by_name($stmt, ":hourly", $hourlyRate);
        oci_bind_by_name($stmt, ":daily", $dailyRate);
        oci_bind_by_name($stmt, ":branch", $branchID);

        if (oci_execute($stmt)) {
            // Redirect to car_list.php after successful upload
            echo "<script>alert('Car uploaded successfully!'); window.location.href='car_list.php';</script>";
        } else {
            echo "<script>alert('Database insertion failed!');</script>";
        }
    } else {
        echo "<script>alert('Failed to upload image.');</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Car</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- Google Fonts - Inter -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color:rgb(222, 237, 255); /* Light blue background */
        }
        /* Custom styles for better aesthetics beyond basic Tailwind */
        .nav-button {
            @apply text-white hover:bg-indigo-700 px-4 py-2 rounded-lg font-medium transition duration-300 ease-in-out transform hover:scale-105;
        }
        .dashboard-button {
            @apply bg-purple-600 text-white py-3 px-6 rounded-lg font-semibold text-lg hover:bg-purple-700 transition-colors duration-300 transform hover:scale-105 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:ring-opacity-50;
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

    <!-- Navigation Bar -->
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

    <!-- Dashboard Main Content -->
    <main class="flex-grow container mx-auto mt-8 p-4 sm:p-6 lg:p-8">
        <div class="text-center">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;" 
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'" 
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">Upload New Car
            </h3>
        </div>

    <div class="max-w-xl mx-auto bg-white p-8 rounded-xl shadow-md">
        <form method="POST" enctype="multipart/form-data" class="space-y-4">
    <div>
        <label>Car ID:</label>
        <input name="CarID" maxlength="10" required class="w-full border p-2 rounded" placeholder="e.g. C001">
    </div>
    <div>
        <label>Car Name:</label>
        <input name="CarName" required class="w-full border p-2 rounded" placeholder="e.g. Perodua Myvi">
    </div>
    <div>
    <label>Car Type:</label>
    <select name="CarType" required class="w-full border p-2 rounded">
        <option value="" disabled selected hidden>Choose car type</option>
        <option value="Automatic">Automatic</option>
        <option value="Manual">Manual</option>
    </select>
</div>

    <div>
        <label>Car Registration No:</label>
        <input name="CarRegistrationNum" required class="w-full border p-2 rounded" placeholder="e.g. ABC1234">
    </div>
    <div>
        <label>Capacity:</label>
        <input name="Capacity" type="number" required class="w-full border p-2 rounded" placeholder="e.g. 5">
    </div>
    <div>
        <label>Hourly Rate (RM):</label>
        <input name="HourlyRate" type="number" step="0.01" required class="w-full border p-2 rounded" placeholder="e.g. 10.00">
    </div>
    <div>
        <label>Daily Rate (RM):</label>
        <input name="DailyRate" type="number" step="0.01" required class="w-full border p-2 rounded" placeholder="e.g. 120.00">
    </div>
    <div>
        <label>Branch ID:</label>
        <input name="BranchID" required class="w-full border p-2 rounded" placeholder="e.g. BR001">
    </div>
    <div>
        <label>Car Image:</label>
        <input type="file" name="CarPic" accept="image/*" required class="w-full border p-2 rounded">
    </div>
    <div class="text-center">
        <button type="submit" class="bg-blue-900 text-white px-6 py-3 rounded hover:bg-blue-700">
            Upload Car
        </button>
    </div>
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
