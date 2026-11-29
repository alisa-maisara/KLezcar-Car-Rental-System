<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

// Fetch UserName for header (optional)
$sql = "SELECT UserName FROM USERS WHERE UserID = :userID AND UserCategory = 'Staff'";
$sql_result = oci_parse($conn, $sql);
oci_bind_by_name($sql_result, ':userID', $userID);
oci_execute($sql_result);
$row = oci_fetch_assoc($sql_result);

$userName = isset($row['USERNAME']) ? strtoupper($row['USERNAME']) : '';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Manager Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
      body {
        font-family: 'Inter', sans-serif;
        background-color: rgb(222, 237, 255);
      }
      .card-shadow {
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1),
                    0 2px 4px -1px rgba(0, 0, 0, 0.06);
      }
      .sidebar-hidden #sidebar {
        display: none;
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

    <main class="flex-grow p-10 transition-all duration-300">
        <div class="text-center mb-8">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                Staff With Supervisor
            </h3>
        </div>

        <?php
        $staffWithSupervisor = [];

        if (!isset($conn) || !$conn) {
            echo '<div class="alert alert-danger mb-4" role="alert">Database connection not established. Please check dbrental.php.</div>';
        } else {
            // Check if user is a manager
            $check_manager_sql = "SELECT MANAGERID FROM BRANCH WHERE MANAGERID = :userID AND MANAGERID IS NOT NULL";
            $check_manager_stmt = oci_parse($conn, $check_manager_sql);
            oci_bind_by_name($check_manager_stmt, ':userID', $userID);
            oci_execute($check_manager_stmt);

            $isManager = oci_fetch($check_manager_stmt); // true if user is a manager
            oci_free_statement($check_manager_stmt);

            if ($isManager) {
                // Manager: fetch all staff with supervisor
                $sql_staff = "
                    SELECT U.UserName, S.Position, S.SupervisorID
                    FROM USERS U
                    JOIN STAFF S ON U.UserID = S.UserID
                    WHERE S.SupervisorID IS NOT NULL
                    ORDER BY U.UserName
                ";
                $stmt_staff = oci_parse($conn, $sql_staff);
            } else {
                // Staff: fetch only their own supervisor
                $sql_staff = "
                    SELECT U.UserName, S.Position, S.SupervisorID
                    FROM USERS U
                    JOIN STAFF S ON U.UserID = S.UserID
                    WHERE S.UserID = :userID AND S.SupervisorID IS NOT NULL
                ";
                $stmt_staff = oci_parse($conn, $sql_staff);
                oci_bind_by_name($stmt_staff, ':userID', $userID);
            }

            if ($stmt_staff && oci_execute($stmt_staff)) {
                while ($row_staff = oci_fetch_array($stmt_staff, OCI_ASSOC + OCI_RETURN_NULLS)) {
                    $staffWithSupervisor[] = $row_staff;
                }
                oci_free_statement($stmt_staff);
            } else {
                $e = oci_error($stmt_staff);
                echo '<div class="alert alert-warning mb-4" role="alert">Error fetching staff data: ' . htmlentities($e['message']) . '</div>';
            }
        }
        ?>

        <div class="overflow-x-auto bg-white rounded-xl card-shadow">
            <table class="min-w-full table-auto">
                <thead class="bg-[#0b1d3d] text-white">
                    <tr>
                        <th class="px-4 py-3 text-left">Staff Name</th>
                        <th class="px-4 py-3 text-left">Position</th>
                        <th class="px-4 py-3 text-left">Supervisor ID</th>
                    </tr>
                </thead>
                <tbody class="text-gray-700">
                    <?php if (!empty($staffWithSupervisor)): ?>
                        <?php foreach ($staffWithSupervisor as $s): ?>
                            <tr class="border-b">
                                <td class="px-4 py-2"><?= htmlentities($s['USERNAME']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($s['POSITION']) ?></td>
                                <td class="px-4 py-2"><?= htmlentities($s['SUPERVISORID']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="3" class="text-center px-4 py-2">No staff with supervisors found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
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
    const toggleSidebar = document.getElementById('toggleSidebar');
    const mainLayout = document.getElementById('mainLayout');

    window.addEventListener('DOMContentLoaded', () => {
        if (mainLayout) {
            mainLayout.classList.add('sidebar-hidden');
        }
    });

    if (toggleSidebar && mainLayout) {
        toggleSidebar.addEventListener('click', () => {
            mainLayout.classList.toggle('sidebar-hidden');
        });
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
