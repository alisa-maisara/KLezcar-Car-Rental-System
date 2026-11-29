<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

// Get user name
$sql = "SELECT UserName FROM USERS WHERE UserID = :userID AND UserCategory = 'Customer'";
$sql_result = oci_parse($conn, $sql);
oci_bind_by_name($sql_result, ':userID', $userID);
oci_execute($sql_result);
$row = oci_fetch_assoc($sql_result);
$userName = ($row && isset($row['USERNAME'])) ? strtoupper($row['USERNAME']) : 'Customer';

// Search logic
$searchTerm = '';
$bindSearch = false;
if (isset($_GET['search']) && trim($_GET['search']) !== '') {
    $searchTerm = trim($_GET['search']);
    $bindSearch = true;
}

if ($bindSearch) {
    $sql = "SELECT c.CarID, c.CarName, c.CarType, c.CarRegistrationNum, c.Capacity, c.HourlyRate, c.DailyRate, c.CarPic, b.BranchName
            FROM CAR c
            JOIN BRANCH b ON c.BranchID = b.BranchID
            WHERE LOWER(c.CarName) LIKE :search OR LOWER(c.CarType) LIKE :search
            ORDER BY c.CarID";
} else {
    $sql = "SELECT c.CarID, c.CarName, c.CarType, c.CarRegistrationNum, c.Capacity, c.HourlyRate, c.DailyRate, c.CarPic, b.BranchName
            FROM CAR c
            JOIN BRANCH b ON c.BranchID = b.BranchID
            ORDER BY c.CarID";
}

$statement = oci_parse($conn, $sql);
if ($bindSearch) {
    $searchPattern = "%" . strtolower($searchTerm) . "%";
    oci_bind_by_name($statement, ":search", $searchPattern);
}
oci_execute($statement);

$cars = [];
while ($row = oci_fetch_assoc($statement)) {
    $cars[] = $row;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Customer Homepage</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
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
                <a href="customer_homepage.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Dashboard
                </a>
                <a href="profile.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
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
    <div class="text-center">
        <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;">
            WELCOME, <?php echo $userName; ?>!
        </h3>
    </div>

    <h1 class="text-4xl font-extrabold text-gray-800 mb-8 text-center">Available Cars</h1>

    <form method="GET" action="customer_homepage.php" class="mb-10 max-w-md mx-auto flex gap-2">
        <input type="text" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>"
               placeholder="Search cars by name or type..."
               class="w-full border border-gray-300 rounded-lg px-4 py-3 focus:outline-none focus:ring-2 focus:ring-blue-500">

        <button type="submit"
                class="bg-[#0b1d3d] text-white px-6 py-3 rounded-lg hover:bg-blue-700 transition-colors">
            Search
        </button>

        <a href="customer_homepage.php"
           class="bg-gray-500 text-white px-6 py-3 rounded-lg hover:bg-gray-700 transition-colors">
            Clear
        </a>
    </form>

    <?php if (count($cars) === 0): ?>
        <p class="text-center text-xl text-gray-700">No cars found.</p>
    <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-8">
            <?php foreach ($cars as $row):
                $carID = $row['CARID']; 
                $carName = $row['CARNAME'];
                $carType = $row['CARTYPE'];
                $regNum = $row['CARREGISTRATIONNUM'];
                $capacity = $row['CAPACITY'];
                $hourlyRate = $row['HOURLYRATE'];
                $dailyRate = $row['DAILYRATE'];
                $branchName = $row['BRANCHNAME'];
                $carPic = $row['CARPIC'];

                $imagePath = (!empty($carPic) && file_exists(__DIR__ . "/images/" . $carPic)) ? "images/" . $carPic : 'images/default.jpg';
                ?>
                <div class="bg-white rounded-xl overflow-hidden shadow-md hover:shadow-xl transition duration-300">
                    <img src="<?php echo $imagePath; ?>" alt="Car Image" class="w-full h-48 object-cover">
                    <div class="p-5">
                        <h2 class="text-xl font-bold text-gray-900 mb-2"><?php echo htmlspecialchars($carName); ?></h2>
                        <p class="text-gray-700">Type: <?php echo htmlspecialchars($carType); ?></p>
                        <p class="text-gray-700">Reg No: <?php echo htmlspecialchars($regNum); ?></p>
                        <p class="text-gray-700">Capacity: <?php echo htmlspecialchars($capacity); ?> persons</p>
                        <p class="text-gray-700">Branch: <?php echo htmlspecialchars($branchName); ?></p>
                        <div class="mt-4 flex justify-between text-blue-600 font-semibold">
                            <span>RM<?php echo number_format($hourlyRate, 2); ?>/hour</span>
                            <span>RM<?php echo number_format($dailyRate, 2); ?>/day</span>
                        </div>
                        <a href="booking.php?carID=<?php echo urlencode($carID); ?>" class="block mt-4 bg-[#0b1d3d] text-white py-3 rounded-lg font-semibold text-center hover:bg-blue-800">
                            Rent Now
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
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
