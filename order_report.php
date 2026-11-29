<?php
session_start();
include 'dbrental.php'; // assumes Oracle connection using oci_connect

// --- Security Check ---
// Ensure user is logged in AND is a Staff member
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    header('Location: first_homepage.php'); // Redirect if not logged in or not staff
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';
$userRole = $_SESSION['role'] ?? 'Staff'; // 'Manager' or 'Staff' - default to Staff if not explicitly set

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

$orders = []; // Array to store order data
$groupedStaff = []; // Array to store staff grouped by branch (BranchID => ['name' => BranchName, 'staff' => [staff_list]])

if (!isset($conn) || !$conn) {
    error_log("Database connection not established in order_report.php.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    // Fetch all active staff members for the dropdown (only if manager) and group by branch ID
    if ($userRole === 'Manager') {
        $sqlAllStaff = "
            SELECT u.UserID, u.UserName, b.BranchID, b.BranchName
            FROM USERS u
            JOIN STAFF s ON u.UserID = s.UserID
            LEFT JOIN BRANCH b ON s.BranchID = b.BranchID
            WHERE u.UserCategory = 'Staff'
              AND s.Position = 'Staff'
              AND s.Status != 'Inactive' -- Added filter for active staff
            ORDER BY b.BranchName ASC NULLS FIRST, u.UserName ASC
        ";
        $stmtAllStaff = oci_parse($conn, $sqlAllStaff);
        if ($stmtAllStaff && oci_execute($stmtAllStaff)) {
            while ($rowStaff = oci_fetch_assoc($stmtAllStaff)) {
                $branchID = $rowStaff['BRANCHID'] ?? 'UNASSIGNED';
                $branchName = $rowStaff['BRANCHNAME'] ?? 'Unassigned Branch';
                if (!isset($groupedStaff[$branchID])) {
                    $groupedStaff[$branchID] = ['name' => $branchName, 'staff' => []];
                }
                $groupedStaff[$branchID]['staff'][] = $rowStaff;
            }
            oci_free_statement($stmtAllStaff);
        } else {
            $e = oci_error($stmtAllStaff ?: $conn);
            error_log("Error fetching all staff data: " . $e['message']);
        }
    }

    $order_query_where = "";
    // If the user is not a Manager, filter orders by their StaffID
    if ($userRole !== 'Manager') {
        $order_query_where = " AND rt.StaffID = :user_id ";
    }

    $query = "
        SELECT
            rt.RentID,
            u.UserName AS CustomerName,
            u.PhoneNum,
            u.UserEmail,
            ca.CarName,
            ca.CarType,
            ca.BranchID AS CarBranchID, -- Added CarBranchID
            rd.Quantity,
            rd.Rate,
            (rd.Quantity * rd.Rate) AS TotalPaid,
            TO_CHAR(rt.RentDate, 'DD-MON-YYYY') AS RentDate,
            TO_CHAR(rt.StartDate, 'DD-MON-YYYY') AS StartDate,
            TO_CHAR(rt.StartHour, 'HH24:MI') AS StartHour,
            TO_CHAR(rt.ReturnDate, 'DD-MON-YYYY') AS ReturnDate,
            TO_CHAR(rt.ReturnHour, 'HH24:MI') AS ReturnHour,
            rt.RentType,
            rt.StaffID AS CurrentStaffID
        FROM USERS u
        JOIN CUSTOMER c ON u.UserID = c.UserID
        JOIN RENTAL rt ON c.UserID = rt.CustomerID
        JOIN RENTALDETAIL rd ON rt.RentID = rd.RentID
        JOIN CAR ca ON rd.CarID = ca.CarID
        WHERE u.UserCategory = 'Customer'
        " . $order_query_where . "
        ORDER BY rt.StartDate DESC
    ";

    $stmt = oci_parse($conn, $query);

    // Bind staff ID if the WHERE clause is active
    if ($userRole !== 'Manager') {
        oci_bind_by_name($stmt, ':user_id', $userID);
    }

    if (!oci_execute($stmt)) {
        $e = oci_error($stmt);
        error_log("Error fetching order data: " . $e['message']);
        echo '<div class="container mx-auto mt-4 p-4 bg-yellow-100 border border-yellow-400 text-yellow-700 rounded-lg" role="alert">Error fetching order data: ' . htmlentities($e['message']) . '</div>';
    } else {
        while ($row = oci_fetch_assoc($stmt)) {
            $orders[] = $row;
        }
    }

    oci_free_statement($stmt);
    // Connection will be closed after POST handling if applicable
}

// Handle Staff Assignment POST Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'assign_staff') {
    $rentID_to_update = $_POST['rent_id'];
    $new_staff_id = $_POST['staff_id'];

    // Re-establish connection if it was closed by initial GET request logic
    if (!isset($conn) || !$conn) {
        include 'dbrental.php';
    }

    $sqlUpdateStaff = "
        UPDATE RENTAL
        SET StaffID = :new_staff_id
        WHERE RentID = :rent_id
    ";
    $stmtUpdateStaff = oci_parse($conn, $sqlUpdateStaff);
    oci_bind_by_name($stmtUpdateStaff, ':new_staff_id', $new_staff_id);
    oci_bind_by_name($stmtUpdateStaff, ':rent_id', $rentID_to_update);

    if (oci_execute($stmtUpdateStaff)) {
        $_SESSION['message'] = "Staff assigned successfully!";
        $_SESSION['message_type'] = "success";
    } else {
        $e = oci_error($stmtUpdateStaff);
        $_SESSION['message'] = "Failed to assign staff: " . htmlentities($e['message']);
        $_SESSION['message_type'] = "error";
    }
    oci_free_statement($stmtUpdateStaff);
    oci_close($conn); // Close connection after POST operation

    // Redirect to prevent form resubmission and display message
    header('Location: order_report.php');
    exit();
}

oci_close($conn); // Ensure connection is closed if no POST request was handled
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Rental Report</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
</head>
<style>
    body {
        font-family: 'Inter', sans-serif;
        background-color:rgb(222, 237, 255);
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
        .message-box.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message-box.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        @keyframes fadeOut {
            0% { opacity: 1; }
            90% { opacity: 1; }
            100% { opacity: 0; display: none; }
        }
</style>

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

    <div class="container-fluid">
        <main class="flex-grow p-10 transition-all duration-300">
            <center><h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                List of Orders
            </h3></center>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="message-box <?= $_SESSION['message_type'] ?> mb-4" id="tempMessageBox">
                    <?= $_SESSION['message'] ?>
                </div>
                <?php
                unset($_SESSION['message']);
                unset($_SESSION['message_type']);
                ?>
            <?php endif; ?>

            <div class="bg-white p-6 rounded-2xl shadow-lg mt-8 border border-gray-200 overflow-x-auto">
                <table class="min-w-full table-auto border border-gray-300 text-sm">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="px-4 py-2">Num</th>
                            <th class="px-4 py-2">Customer Name</th>
                            <th class="px-4 py-2">Phone</th>
                            <th class="px-4 py-2">Email</th>
                            <th class="px-4 py-2">Car Rented</th>
                            <th class="px-4 py-2">Car Type</th>
                            <th class="px-4 py-2">Quantity</th>
                            <th class="px-4 py-2">Rate (RM)</th>
                            <th class="px-4 py-2">Total Paid (RM)</th>
                            <th class="px-4 py-2">Rental Date</th>
                            <th class="px-4 py-2">Start Date</th>
                            <th class="px-4 py-2">Start Hour</th>
                            <th class="px-4 py-2">Return Date</th>
                            <th class="px-4 py-2">Return Hour</th>
                            <th class="px-4 py-2">Rent Type</th>
                            <th class="px-4 py-2">Staff ID</th>
                            <?php if ($userRole === 'Manager'): ?>
                                <th class="px-4 py-2">Assign Staff</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody class="text-gray-800">
                    <?php
                    $bil = 1;
                    $hasRows = false;
                    if (!empty($orders)) {
                        foreach ($orders as $row) {
                            $hasRows = true;
                            $currentCarBranchID = $row['CARBRANCHID']; // Get the branch ID of the car for this order
                            $staffForCurrentBranch = isset($groupedStaff[$currentCarBranchID]) ? $groupedStaff[$currentCarBranchID]['staff'] : [];

                            echo "<tr class='border-b'>";
                            echo "<td class='px-4 py-2'>" . $bil++ . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['CUSTOMERNAME']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['PHONENUM']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['USEREMAIL']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['CARNAME']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['CARTYPE']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['QUANTITY']) . "</td>";
                            echo "<td class='px-4 py-2'>" . number_format($row['RATE'], 2) . "</td>";
                            echo "<td class='px-4 py-2'>" . number_format($row['TOTALPAID'], 2) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['RENTDATE']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['STARTDATE']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['STARTHOUR']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['RETURNDATE']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['RETURNHOUR']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['RENTTYPE']) . "</td>";
                            echo "<td class='px-4 py-2'>" . htmlentities($row['CURRENTSTAFFID'] ?? 'N/A') . "</td>"; // Display current Staff ID
                            if ($userRole === 'Manager') {
                                echo "<td class='px-4 py-2'>";
                                echo "<form method='POST' action='order_report.php' class='flex items-center space-x-2'>";
                                echo "<input type='hidden' name='action' value='assign_staff'>";
                                echo "<input type='hidden' name='rent_id' value='" . htmlentities($row['RENTID']) . "'>";
                                echo "<select name='staff_id' class='p-1 border rounded text-sm'>";
                                echo "<option value=''>-- Select Staff --</option>";
                                // Only show staff from the same branch as the car and are active
                                if (!empty($staffForCurrentBranch)) {
                                    // Display the branch name as an optgroup label
                                    echo "<optgroup label='" . htmlentities($groupedStaff[$currentCarBranchID]['name']) . "'>";
                                    foreach ($staffForCurrentBranch as $staff) {
                                        $selected = ($row['CURRENTSTAFFID'] === $staff['USERID']) ? 'selected' : '';
                                        echo "<option value='" . htmlentities($staff['USERID']) . "' " . $selected . ">" . htmlentities($staff['USERNAME']) . "</option>";
                                    }
                                    echo "</optgroup>";
                                } else {
                                    echo "<option value='' disabled>No active staff in this branch</option>";
                                }
                                echo "</select>";
                                echo "<button type='submit' class='bg-blue-500 text-white px-3 py-1 rounded text-sm hover:bg-blue-600 transition-colors'>Assign</button>";
                                echo "</form>";
                                echo "</td>";
                            }
                            echo "</tr>";
                        }
                    }

                    if (!$hasRows) {
                        echo "<tr><td colspan='" . ($userRole === 'Manager' ? 17 : 16) . "' class='text-center py-4'>No rental data found.</td></tr>";
                    }
                    ?>
                    </tbody>
                </table>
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
                <div class="mt-6 text-center">
                    <button onclick="closeContactModal()" class="bg-[#0b1d3d] text-white px-5 py-2 rounded hover:bg-blue-800">
                        Close
                    </button>
                </div>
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

        document.addEventListener('DOMContentLoaded', () => {
            const tempMessageBox = document.getElementById('tempMessageBox');
            if (tempMessageBox) {
                setTimeout(() => {
                    tempMessageBox.style.display = 'none';
                }, 5000);
            }
        });
    </script>
</body>
</html>