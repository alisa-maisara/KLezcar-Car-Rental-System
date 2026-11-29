<?php
    session_start();
    include("dbrental.php"); // Ensure this file correctly establishes $conn

    // Redirect if user is not logged in
    if (!isset($_SESSION['userID'])) {
        header('Location: first_homepage.php');
        exit();
    }

    $userID = $_SESSION['userID'];
    $userName = 'Guest';
    $userEmail = '';
    $userPhone = '';
    $userCategory = '';
    $position = 'N/A';
    $supervisorID = 'N/A';
    $supervisorName = 'N/A';
    $staffBranches = []; // To store branches related to this staff member

    // Fetch basic user details and verify staff category
    $sql_basic_user = "
        SELECT
            UserName,
            UserEmail,
            PHONENUM,
            UserCategory
        FROM
            USERS
        WHERE
            UserID = :userID
    ";
    $statement_basic_user = oci_parse($conn, $sql_basic_user);
    oci_bind_by_name($statement_basic_user, ':userID', $userID);
    oci_execute($statement_basic_user);
    $basicUser = oci_fetch_assoc($statement_basic_user);
    oci_free_statement($statement_basic_user);

    // If user is not found or not a staff member, redirect
    if (!$basicUser || $basicUser['USERCATEGORY'] !== 'Staff') {
        header('Location: first_homepage.php');
        exit();
    }

    $userName = strtoupper($basicUser['USERNAME']);
    $userEmail = $basicUser['USEREMAIL'];
    $userPhone = $basicUser['PHONENUM'];
    $userCategory = $basicUser['USERCATEGORY']; // Should be 'Staff' here

    // Fetch staff-specific details (Position, SupervisorID)
    $staff_sql = "SELECT Position, SupervisorID FROM STAFF WHERE UserID = :userID";
    $staff_stmt = oci_parse($conn, $staff_sql);
    oci_bind_by_name($staff_stmt, ':userID', $userID);
    $r_staff = oci_execute($staff_stmt);
    $staff_row = oci_fetch_assoc($staff_stmt);
    oci_free_statement($staff_stmt);

    if ($r_staff && $staff_row) {
        $position = $staff_row['POSITION'];
        $supervisorID = $staff_row['SUPERVISORID'];

        // If a supervisor exists, fetch their name
        if ($supervisorID) {
            $sql_supervisor_name = "SELECT UserName FROM USERS WHERE UserID = :supervisorID";
            $stmt_supervisor_name = oci_parse($conn, $sql_supervisor_name);
            oci_bind_by_name($stmt_supervisor_name, ':supervisorID', $supervisorID);
            oci_execute($stmt_supervisor_name);
            $supervisor_row = oci_fetch_assoc($stmt_supervisor_name);
            if ($supervisor_row) {
                $supervisorName = $supervisor_row['USERNAME'];
            }
            oci_free_statement($stmt_supervisor_name);
        }

        // Determine which branches to display based on staff position
        if ($position === 'Staff') {
            // Regular staff: show the branch managed by their supervisor
            if ($supervisorID) {
                $sql_staff_branch = "
                    SELECT B.BranchName, B.Address, B.City, B.State, U.UserName AS ManagerName
                    FROM BRANCH B
                    JOIN USERS U ON B.ManagerID = U.UserID
                    WHERE B.ManagerID = :supervisorID
                ";
                $stmt_staff_branch = oci_parse($conn, $sql_staff_branch);
                oci_bind_by_name($stmt_staff_branch, ':supervisorID', $supervisorID);
                oci_execute($stmt_staff_branch);
                while ($row_branch = oci_fetch_array($stmt_staff_branch, OCI_ASSOC + OCI_RETURN_NULLS)) {
                    $staffBranches[] = $row_branch;
                }
                oci_free_statement($stmt_staff_branch);
            }
        } elseif ($position === 'Manager') {
            // Manager: show the branch(es) they manage
            $sql_manager_branches = "
                SELECT B.BranchName, B.Address, B.City, B.State, U.UserName AS ManagerName
                FROM BRANCH B
                JOIN USERS U ON B.ManagerID = U.UserID
                WHERE B.ManagerID = :userID
                ORDER BY B.BranchName
            ";
            $stmt_manager_branches = oci_parse($conn, $sql_manager_branches);
            oci_bind_by_name($stmt_manager_branches, ':userID', $userID);
            oci_execute($stmt_manager_branches);
            while ($row_branch = oci_fetch_array($stmt_manager_branches, OCI_ASSOC + OCI_RETURN_NULLS)) {
                $staffBranches[] = $row_branch;
            }
            oci_free_statement($stmt_manager_branches);
        }
        // For other positions (e.g., Admin), you might show all branches or no specific branches.
        // As per the staff_homepage, we are showing all branches for Manager/Admin.
        // For this profile page, let's keep it specific to their direct association.
    } else {
        error_log("No staff record found for UserID: " . $userID);
    }

    oci_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Profile</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: rgb(222, 237, 255);
        }
        .card-shadow {
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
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
        /* Custom style for the profile heading hover effect */
        .profile-heading-hover:hover {
            text-shadow: 0 0 5px #0b1d3d;
            color: #ffffff;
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

    <main class="flex-grow container mx-auto mt-8 p-4 sm:p-6 lg:p-8">
        <div class="text-center mb-6">
            <h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                Staff Profile
            </h3>
        </div>

        <div class="max-w-4xl mx-auto bg-white p-8 rounded-xl card-shadow border border-gray-200 mb-12">
            <h2 class="text-3xl font-bold text-gray-900 mb-6 text-center">Staff Details</h2>

            <div class="space-y-4">
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Username:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($userName); ?></p>
                </div>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Email:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($userEmail); ?></p>
                </div>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Phone Number:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($userPhone); ?></p>
                </div>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Position:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($position); ?></p>
                </div>
                <?php if ($position === 'Staff' && $supervisorName !== 'N/A'): ?>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Supervisor:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($supervisorName); ?></p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Staff Branches Section (if applicable) -->
        <?php if (!empty($staffBranches)): ?>
        <div class="max-w-4xl mx-auto bg-white p-8 rounded-xl card-shadow border border-gray-200 mt-12 mb-12">
            <h2 class="text-3xl font-bold text-gray-900 mb-6 text-center">
                <?php echo ($position === 'Manager') ? 'Managed Branches' : 'Your Branch'; ?>
            </h2>
            <div class="overflow-x-auto">
                <table class="min-w-full bg-white">
                    <thead class="bg-[#0b1d3d] text-white">
                        <tr>
                            <th class="py-3 px-4 text-left">Branch Name</th>
                            <th class="py-3 px-4 text-left">Address</th>
                            <th class="py-3 px-4 text-left">City</th>
                            <th class="py-3 px-4 text-left">State</th>
                            <th class="py-3 px-4 text-left">Manager Name</th>
                        </tr>
                    </thead>
                    <tbody class="text-gray-700">
                        <?php foreach ($staffBranches as $branch): ?>
                            <tr class="border-b border-gray-200 hover:bg-gray-50">
                                <td class="py-3 px-4"><?= htmlentities($branch['BRANCHNAME']) ?></td>
                                <td class="py-3 px-4"><?= htmlentities($branch['ADDRESS']) ?></td>
                                <td class="py-3 px-4"><?= htmlentities($branch['CITY']) ?></td>
                                <td class="py-3 px-4"><?= htmlentities($branch['STATE']) ?></td>
                                <td class="py-3 px-4"><?= htmlentities($branch['MANAGERNAME']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php elseif ($position === 'Staff' && $supervisorID === null): ?>
            <div class="max-w-4xl mx-auto bg-white p-8 rounded-xl card-shadow border border-gray-200 mt-12 mb-12">
                <p class="text-center text-gray-600 py-4">This staff member is not currently assigned to a branch or does not have a supervisor linked to a branch.</p>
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
