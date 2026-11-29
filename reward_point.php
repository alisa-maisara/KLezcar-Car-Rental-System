<?php
    session_start();
    include("dbrental.php");

    if (!isset($_SESSION['userID'])) {
        header('Location: first_homepage.php');
        exit();
    }

    $userID = $_SESSION['userID'];

    $sql = "SELECT UserName FROM USERS WHERE UserID = :userID AND UserCategory = 'Staff'";
    $sql_result = oci_parse($conn, $sql);
    oci_bind_by_name($sql_result, ':userID', $userID);
    oci_execute($sql_result);
    $row = oci_fetch_assoc($sql_result);

    if ($row && isset($row['USERNAME'])) {
        $userName = strtoupper($row['USERNAME']);
    }

    $customers_data = []; // This will store all fetched and processed rows

    $sql_fetch_rentals = "SELECT rd.RentID, rd.Rate, rd.Quantity, r.ReceiptTotalAmount, re.RentType
                            FROM RENTALDETAIL rd
                            JOIN RECEIPT r ON rd.RentID = r.RentID
                            JOIN RENTAL re ON rd.RentID = re.RentID";

    $statement = oci_parse($conn, $sql_fetch_rentals);
    oci_execute($statement);

    while ($row = oci_fetch_assoc($statement)) {
        $rate = $row['RATE'];
        $qty = $row['QUANTITY'];
        $total = $row['RECEIPTTOTALAMOUNT'];
        $rentType = strtoupper($row['RENTTYPE']);
        $points = floor($total * 0.1);

        // Determine tier based on points
        $tier = ($points >= 100) ? "Gold" : (($points >= 50) ? "Silver" : "Bronze");

        // Add calculated tier and points to the row data
        $row['CALCULATED_POINTS'] = $points;
        $row['CALCULATED_TIER'] = $tier;
        $customers_data[] = $row;
    }
    oci_free_statement($statement);
    oci_close($conn); // Close connection after fetching all data

    // Custom sorting function for tiers: Gold, Silver, Bronze
    usort($customers_data, function($a, $b) {
        $tierOrder = [
            "Gold" => 1,
            "Silver" => 2,
            "Bronze" => 3
        ];

        $tierA = $tierOrder[$a['CALCULATED_TIER']] ?? 99; // Default to a high number for unknown tiers
        $tierB = $tierOrder[$b['CALCULATED_TIER']] ?? 99;

        // Primary sort by tier
        if ($tierA !== $tierB) {
            return $tierA <=> $tierB;
        }

        // Secondary sort by RentID for consistent ordering within the same tier
        return $a['RENTID'] <=> $b['RENTID'];
    });
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Reward Points Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
        }
        .table thead {
            background-color: #AEC6CF;
            color: #343a40;
        }
        .table th, .table td {
            padding: 12px 20px;
            vertical-align: middle;
            border-color: #e0e0e0;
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

    <!-- Navigation -->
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

    <!-- Main Container -->
    <div class="container mx-auto px-4 py-8">
        <center><h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
            onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
            onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">Customer Reward Point
        </h3></center>

        <!-- White Card Container for Table -->
        <div class="bg-white p-6 rounded-2xl shadow-lg border border-gray-200 max-w-7xl mx-auto overflow-x-auto">
            <table class="table w-full text-center border-collapse">
                <thead class="table-dark">
                    <tr>
                        <th class="border px-4 py-2">Rent ID</th>
                        <th class="border px-4 py-2">Rate (RM)</th>
                        <th class="border px-4 py-2">Per Hour</th>
                        <th class="border px-4 py-2">Per Day</th>
                        <th class="border px-4 py-2">Total Amount (RM)</th>
                        <th class="border px-4 py-2">Reward Points</th>
                        <th class="border px-4 py-2">Tier</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if (!empty($customers_data)) {
                        foreach ($customers_data as $row) {
                            $rate = $row['RATE'];
                            $qty = $row['QUANTITY'];
                            $total = $row['RECEIPTTOTALAMOUNT'];
                            $rentType = strtoupper($row['RENTTYPE']);
                            $points = $row['CALCULATED_POINTS']; // Use the pre-calculated points
                            $tier = $row['CALCULATED_TIER'];     // Use the pre-calculated tier

                            $hourlyQty = ($rentType == 'HOURLY') ? $qty : '-';
                            $dailyQty = ($rentType == 'DAILY') ? $qty : '-';

                            // Badge color
                            $badgeColor = '';
                            switch ($tier) {
                                case 'Gold':
                                    $badgeColor = "bg-yellow-300 text-yellow-900";
                                    break;
                                case 'Silver':
                                    $badgeColor = "bg-gray-300 text-gray-900";
                                    break;
                                case 'Bronze':
                                    $badgeColor = "bg-orange-300 text-orange-900";
                                    break;
                                default:
                                    $badgeColor = "bg-blue-300 text-blue-900"; // Default color for unexpected tiers
                                    break;
                            }

                            echo "<tr>
                                <td class='border px-4 py-2'>{$row['RENTID']}</td>
                                <td class='border px-4 py-2'>RM{$rate}</td>
                                <td class='border px-4 py-2'>{$hourlyQty}</td>
                                <td class='border px-4 py-2'>{$dailyQty}</td>
                                <td class='border px-4 py-2'>RM{$total}</td>
                                <td class='border px-4 py-2'>{$points}</td>
                                <td class='border px-4 py-2'>
                                    <span class='px-3 py-1 rounded-full text-sm font-semibold {$badgeColor}'>{$tier}</span>
                                </td>
                              </tr>";
                        }
                    } else {
                        echo "<tr><td colspan='7' class='border px-4 py-2 text-center'>No reward point data found.</td></tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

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
