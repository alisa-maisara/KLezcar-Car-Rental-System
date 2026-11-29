<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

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

if (!$basicUser || $basicUser['USERCATEGORY'] !== 'Customer') {
    header('Location: first_homepage.php');
    exit();
}

$userName = strtoupper($basicUser['USERNAME']);
$userEmail = $basicUser['USEREMAIL'];
$userPhone = $basicUser['PHONENUM'];
$userCategory = $basicUser['USERCATEGORY'];

$sql_customer_details = "
    SELECT
        NRIC,
        driverLicense,
        selfie,
        tiername,
        rewardPoint -- Added rewardPoint
    FROM
        CUSTOMER
    WHERE
        UserID = :userID
";
$statement_customer_details = oci_parse($conn, $sql_customer_details);
oci_bind_by_name($statement_customer_details, ':userID', $userID);
oci_execute($statement_customer_details);
$customerDetails = oci_fetch_assoc($statement_customer_details);
oci_free_statement($statement_customer_details);

$nric = $customerDetails['NRIC'] ?? null;
$driverLicense = $customerDetails['DRIVERLICENSE'] ?? null;
$selfie = $customerDetails['SELFIE'] ?? null;
$tierName = $customerDetails['TIERNAME'] ?? 'No tier assigned';
$rewardPoint = $customerDetails['REWARDPOINT'] ?? 0; // Added rewardPoint

$message = $_SESSION['message'] ?? '';
$messageType = $_SESSION['message_type'] ?? '';
unset($_SESSION['message']);
unset($_SESSION['message_type']);

$sql_rental_history = "
    SELECT
        RC.ReceiptID,
        c.CarID,
        c.CarName,
        c.CarRegistrationNum,
        r.RentDate,
        r.StartDate,
        r.StartHour,
        r.ReturnDate,
        r.ReturnHour,
        rc.ReceiptTotalAmount,
        b.BranchName
    FROM
        RENTAL r
    JOIN
        CUSTOMER cust ON r.CustomerID = cust.UserID
    JOIN
        RENTALDETAIL rd ON r.RentID = rd.RentID
    JOIN
        CAR c ON rd.CarID = c.CarID
    LEFT JOIN
        RECEIPT rc ON r.RentID = rc.RentID
    JOIN
        BRANCH b ON c.BranchID = b.BranchID
    WHERE
        cust.UserID = :userID
    ORDER BY
        TO_NUMBER(SUBSTR(RC.ReceiptID, 3)) ASC
";
$statement_rental_history = oci_parse($conn, $sql_rental_history);
oci_bind_by_name($statement_rental_history, ':userID', $userID);
oci_execute($statement_rental_history);

$rentalHistory = [];
while ($row = oci_fetch_assoc($statement_rental_history)) {
    $startHour = (int)$row['STARTHOUR'];
    $returnHour = (int)$row['RETURNHOUR'];

    if ($startHour < 0 || $startHour > 23) $startHour = 0;
    if ($returnHour < 0 || $returnHour > 23) $returnHour = 0;

    $rentDateStr = $row['RENTDATE'];
    $startDateTimeStr = $row['STARTDATE'] . ' ' . sprintf('%02d:00:00', $startHour);
    $returnDateTimeStr = $row['RETURNDATE'] . ' ' . sprintf('%02d:00:00', $returnHour);

    $rentDateTime = DateTime::createFromFormat('d-M-Y', $rentDateStr);
    $startDateTime = DateTime::createFromFormat('d-M-Y H:i:s', $startDateTimeStr);
    $returnDateTime = DateTime::createFromFormat('d-M-Y H:i:s', $returnDateTimeStr);

    if ($rentDateTime === false) {
        $rentDateTime = DateTime::createFromFormat('d-M-y', $rentDateStr);
    }
    if ($startDateTime === false || $returnDateTime === false) {
        $startDateTime = DateTime::createFromFormat('d-M-y H:i:s', $startDateTimeStr);
        $returnDateTime = DateTime::createFromFormat('d-M-y H:i:s', $returnDateTimeStr);
    }

    if ($rentDateTime === false) {
        error_log("Failed to parse RentDate: {$rentDateStr}");
        $formattedRentDate = htmlspecialchars($row['RENTDATE']);
    } else {
        $formattedRentDate = strtoupper($rentDateTime->format('d-M-y'));
    }

    if ($startDateTime === false || $returnDateTime === false) {
        error_log("Failed to parse date/time for rental history. Start: {$startDateTimeStr}, Return: {$returnDateTimeStr}");
        continue;
    }

    $interval = $startDateTime->diff($returnDateTime);
    $totalHours = ($interval->days * 24 + $interval->h);
    if ($startDateTime > $returnDateTime) $totalHours = 0;

    $totalDays = floor($totalHours / 24);
    $remainingHours = $totalHours % 24;

    $durationString = '';
    if ($totalDays > 0) $durationString .= $totalDays . ' day' . ($totalDays > 1 ? 's' : '');
    if ($remainingHours > 0) {
        if ($durationString !== '') $durationString .= ', ';
        $durationString .= $remainingHours . ' hour' . ($remainingHours > 1 ? 's' : '');
    }
    if ($totalDays === 0 && $remainingHours === 0) $durationString = '0 hours';

    $rentalHistory[] = [
        'ReceiptID' => $row['RECEIPTID'],
        'CarID' => $row['CARID'], // Added CarID
        'CarName' => $row['CARNAME'],
        'CarRegistrationNum' => $row['CARREGISTRATIONNUM'],
        'RentDate' => $formattedRentDate,
        'StartDate' => strtoupper($startDateTime->format('d-M-y')),
        'StartTime' => strtoupper($startDateTime->format('h:i A')),
        'ReturnDate' => strtoupper($returnDateTime->format('d-M-y')),
        'ReturnTime' => strtoupper($returnDateTime->format('h:i A')),
        'TotalCost' => $row['RECEIPTTOTALAMOUNT'],
        'BranchName' => $row['BRANCHNAME'],
        'TotalDuration' => $durationString
    ];
}

oci_free_statement($statement_rental_history);
oci_close($conn);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Profile</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow { box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06); }
        .action-button { background-color: #1a73e8; color: white; padding: 8px 12px; border-radius: 6px; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: background-color 0.2s ease-in-out; }
        .action-button:hover { background-color: #0b1d3d; }
        .selfie-img { max-width: 150px; max-height: 150px; border-radius: 8px; object-fit: cover; cursor: pointer; }
        .no-data { color: #ef4444; font-style: italic; cursor: pointer; }
        .display-value { cursor: pointer; }
        .message-box { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); padding: 15px 30px; border-radius: 8px; font-weight: bold; z-index: 1000; box-shadow: 0 4px 6px rgba(0,0,0,0.1); animation: fadeOut 5s forwards; }
        .message-box.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message-box.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        @keyframes fadeOut { 0% { opacity: 1; } 90% { opacity: 1; } 100% { opacity: 0; display: none; } }
        .confirm-modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background-color: rgba(0, 0, 0, 0.5); display: flex; justify-content: center; align-items: center; z-index: 1000; display: none; }
        .confirm-modal-content { background-color: white; padding: 2rem; border-radius: 0.5rem; width: 90%; max-width: 400px; box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1); text-align: center; }
        .confirm-modal-buttons { display: flex; justify-content: space-between; margin-top: 1.5rem; }
        .confirm-modal-btn { padding: 0.5rem 1rem; border-radius: 0.25rem; cursor: pointer; font-weight: 500; transition: background-color 0.2s ease-in-out; }
        .confirm-modal-btn.primary { background-color: #dc2626; color: white; }
        .confirm-modal-btn.primary:hover { background-color: #b91c1c; }
        .confirm-modal-btn.secondary { background-color: #e5e7eb; color: #4b5563; }
        .confirm-modal-btn.secondary:hover { background-color: #d1d5db; }
        .profile-heading-hover:hover { text-shadow: 0 0 5px #0b1d3d; color: #ffffff; }
        .receipt-link { color: #2563eb; text-decoration: underline; font-weight: 500; }
        .receipt-link:hover { color: #1d4ed8; }
        .table-striped tbody tr:nth-of-type(odd) { background-color: #f3f4f6; }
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

    <div class="container-fluid">
        <main class="flex-grow p-10 transition-all duration-300">
            <center><h3 style="font-family: Arial Black; font-size: 50px; color: #0b1d3d; text-shadow: 1px 1px #000;"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                Profile
            </h3></center>

        <?php if (!empty($message)): ?>
            <div class="message-box <?php echo htmlspecialchars($messageType); ?>" id="tempMessageBox">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="max-w-6xl mx-auto bg-white p-8 rounded-xl card-shadow border border-gray-200 mb-12">
            <h2 class="text-3xl font-bold text-gray-900 mb-6 text-center">User Details</h2>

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
                    <p class="text-gray-600 font-semibold w-1/3">Membership Tier:</p>
                    <div class="w-2/3 flex items-center">
                        <span class="text-gray-800 font-medium
                            <?php
                                if (isset($customerDetails['TIERNAME'])) {
                                echo match(strtolower($customerDetails['TIERNAME'])) {
                                    'gold' => 'text-yellow-600 font-bold',
                                    'silver' => 'text-gray-400 font-bold',
                                    'platinum' => 'text-blue-600 font-bold',
                                    'diamond' => 'text-purple-600 font-bold',
                                    default => ''
                                    };
                                }
                            ?>">
                            <?php echo htmlspecialchars($customerDetails['TIERNAME'] ?? 'Standard'); ?>
                        </span>
                    </div>
                </div>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Reward Points:</p>
                    <p class="text-gray-800 font-medium w-2/3"><?php echo htmlspecialchars($rewardPoint); ?></p>
                </div>
                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Phone Number:</p>
                    <div class="w-2/3 flex items-center">
                        <span class="display-value mr-2" id="phoneDisplayValue" onclick="showPhoneForm()"><?php echo htmlspecialchars($userPhone); ?></span>
                        <button onclick="showPhoneForm()" class="action-button">Update Phone</button>

                        <form id="phoneForm" action="update_phone.php" method="POST" class="hidden ml-2 flex items-center">
                            <input type="text" name="phone_input" value="<?php echo htmlspecialchars($userPhone ?? ''); ?>"
                                class="border rounded-md p-2 w-full max-w-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Enter Phone Number">
                            <button type="button" onclick="confirmUpdate('phone')"
                                class="ml-2 bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600 transition-colors">Save</button>
                            <button type="button" onclick="hidePhoneForm()"
                                class="ml-2 bg-gray-300 text-gray-800 py-2 px-4 rounded-md hover:bg-gray-400 transition-colors">Cancel</button>
                        </form>
                    </div>
                </div>

                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">NRIC:</p>
                    <div class="w-2/3 flex items-center">
                        <?php if (empty($nric) || $nric === 'NO DATA'): ?>
                            <span class="no-data display-value mr-2" id="nricDisplayValue" onclick="showNricForm()">No data found</span>
                            <button onclick="showNricForm()" class="action-button">Add NRIC</button>
                        <?php else: ?>
                            <span class="display-value mr-20" id="nricDisplayValue"><?php echo htmlspecialchars($nric); ?></span>
                        <?php endif; ?>

                        <?php if (empty($nric) || $nric === 'NO DATA'): ?>
                            <form id="nricForm" action="update_nric.php" method="POST" class="hidden ml-2 flex items-center">
                                <input type="text" name="nric_input" value="<?php echo htmlspecialchars($nric ?? ''); ?>"
                                    class="border rounded-md p-2 w-full max-w-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Enter NRIC">
                               <button type="button" onclick="confirmAdd('nric')"
                                    class="ml-2 bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600 transition-colors">Save</button>
                                <button type="button" onclick="hideNricForm()"
                                    class="ml-2 bg-gray-300 text-gray-800 py-2 px-4 rounded-md hover:bg-gray-400 transition-colors">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex items-center border-b border-gray-200 pb-2">
                    <p class="text-gray-600 font-semibold w-1/3">Driver License:</p>
                    <div class="w-2/3 flex items-center">
                        <?php if (empty($driverLicense) || $driverLicense === 'NO DATA'): ?>
                            <span class="no-data display-value mr-2" id="driverLicenseDisplayValue" onclick="showDriverLicenseForm()">No data found</span>
                            <button onclick="showDriverLicenseForm()" class="action-button">Add Driver License</button>
                        <?php else: ?>
                            <span class="display-value mr-21" id="driverLicenseDisplayValue"><?php echo htmlspecialchars($driverLicense); ?></span>
                        <?php endif; ?>

                        <?php if (empty($driverLicense) || $driverLicense === 'NO DATA'): ?>
                            <form id="driverLicenseForm" action="update_driver_license.php" method="POST" class="hidden ml-2 flex items-center">
                                <input type="text" name="driver_license_input" value="<?php echo htmlspecialchars($driverLicense ?? ''); ?>"
                                    class="border rounded-md p-2 w-full max-w-xs focus:outline-none focus:ring-2 focus:ring-blue-500" placeholder="Enter Driver License">
                               <button type="button" onclick="confirmAdd('driver_license')"
                                    class="ml-2 bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600 transition-colors">Save</button>
                                <button type="button" onclick="hideDriverLicenseForm()"
                                    class="ml-2 bg-gray-300 text-gray-800 py-2 px-4 rounded-md hover:bg-gray-400 transition-colors">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="flex items-center">
                    <p class="text-gray-600 font-semibold w-1/3">Selfie:</p>
                    <div class="w-2/3 flex items-center">
                        <?php if (!empty($selfie) && $selfie !== 'NO DATA' && file_exists('uploads/selfies/' . $selfie)): ?>
                            <img src="uploads/selfies/<?php echo htmlspecialchars($selfie); ?>" alt="Selfie" class="selfie-img mr-2" id="selfieDisplayImage" onclick="showSelfieForm()">
                            <button onclick="showSelfieForm()" class="action-button">Update Selfie</button>
                        <?php else: ?>
                            <span class="no-data display-value mr-2" id="selfieDisplayImage" onclick="showSelfieForm()">No selfie uploaded</span>
                            <button onclick="showSelfieForm()" class="action-button">Upload Selfie</button>
                        <?php endif; ?>

                        <form id="selfieForm" action="upload_selfie.php" method="POST" enctype="multipart/form-data" class="hidden ml-2 flex items-center">
                            <input type="file" name="selfie_file" accept="image/*"
                                class="border rounded-md p-2 w-full max-w-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <button type="button" onclick="confirmUpload('selfie')"
                                class="ml-2 bg-blue-500 text-white py-2 px-4 rounded-md hover:bg-blue-600 transition-colors">Upload</button>
                            <button type="button" onclick="hideSelfieForm()"
                                class="ml-2 bg-gray-300 text-gray-800 py-2 px-4 rounded-md hover:bg-gray-400 transition-colors">Cancel</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Removed Delete Account button and related div -->
        </div>

        <div class="max-w-6xl mx-auto bg-white p-8 rounded-xl card-shadow border border-gray-200 mt-8">
            <h2 class="text-3xl font-bold text-gray-900 mb-6 text-center">Car Rental History</h2>
            <?php if (!empty($rentalHistory)): ?>
                <div class="overflow-x-auto">
                    <table class="min-w-full bg-white border-collapse table-auto text-left text-sm table-striped">
                        <thead class="bg-gray-100 border-b border-gray-200">
                            <tr>
                                <th class="py-3 px-4 text-gray-600 uppercase font-semibold text-sm">Receipt ID</th>
                                <th class="py-3 px-4 text-gray-600 uppercase font-semibold text-sm">Car Name</th>
                                <th class="py-3 px-4 text-gray-600 uppercase font-semibold text-sm">Rent Date</th>
                                <th class="py-3 px-4 text-gray-600 uppercase font-semibold text-sm">Total Amount</th>
                            </tr>
                        </thead>
                        <tbody class="text-gray-700">
                            <?php foreach ($rentalHistory as $rental): ?>
                                <tr class="border-b border-gray-200 hover:bg-gray-50">
                                    <td class="py-3 px-4">
                                        <a href="receipt.php?receipt_id=<?php echo urlencode($rental['ReceiptID']); ?>" class="receipt-link">
                                            <?php echo htmlspecialchars($rental['ReceiptID']); ?>
                                        </a>
                                    </td>
                                    <td class="py-3 px-4"><?php echo htmlspecialchars($rental['CarName']); ?></td>
                                    <td class="py-3 px-4"><?php echo htmlspecialchars($rental['RentDate']); ?></td>
                                    <td class="py-3 px-4">RM <?php echo htmlspecialchars(number_format($rental['TotalCost'], 2)); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-center text-gray-600 text-lg">No rental history found.</p>
            <?php endif; ?>
        </div>
    </main>

    <div id="messageBox" class="fixed inset-0 bg-gray-900 bg-opacity-50 flex items-center justify-center p-4 hidden z-50">
        <div class="bg-white p-8 rounded-lg shadow-xl max-w-sm w-full text-center">
            <h3 id="messageBoxTitle" class="text-2xl font-bold mb-4 text-gray-800"></h3>
            <p id="messageBoxContent" class="text-gray-700 mb-6"></p>
            <button id="messageBoxConfirmBtn" class="confirm-modal-btn primary hidden">
                Confirm
            </button>
            <button id="messageBoxOkBtn" class="confirm-modal-btn secondary">
                OK
            </button>
        </div>
    </div>

    <!-- Removed deleteConfirmBox div -->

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
        }

        function closeMessageBox() {
            document.getElementById('messageBox').classList.add('hidden');
        }

        document.addEventListener('DOMContentLoaded', () => {
            const tempMessageBox = document.getElementById('tempMessageBox');
            if (tempMessageBox) {
                setTimeout(() => {
                    tempMessageBox.style.display = 'none';
                }, 5000);
            }
        });

        function showPhoneForm() {
            document.getElementById('phoneDisplayValue').classList.add('hidden');
            document.querySelector('#phoneDisplayValue + button').classList.add('hidden');
            document.getElementById('phoneForm').classList.remove('hidden');
        }
        function hidePhoneForm() {
            document.getElementById('phoneDisplayValue').classList.remove('hidden');
            document.querySelector('#phoneDisplayValue + button').classList.remove('hidden');
            document.getElementById('phoneForm').classList.add('hidden');
        }

        function showNricForm() {
            document.getElementById('nricDisplayValue').classList.add('hidden');
            document.querySelector('#nricDisplayValue + button').classList.add('hidden');
            document.getElementById('nricForm').classList.remove('hidden');
        }
        function hideNricForm() {
            document.getElementById('nricDisplayValue').classList.remove('hidden');
            document.querySelector('#nricDisplayValue + button').classList.remove('hidden');
            document.getElementById('nricForm').classList.add('hidden');
        }

        function showDriverLicenseForm() {
            document.getElementById('driverLicenseDisplayValue').classList.add('hidden');
            document.querySelector('#driverLicenseDisplayValue + button').classList.add('hidden');
            document.getElementById('driverLicenseForm').classList.remove('hidden');
        }
        function hideDriverLicenseForm() {
            document.getElementById('driverLicenseDisplayValue').classList.remove('hidden');
            document.querySelector('#driverLicenseDisplayValue + button').classList.remove('hidden');
            document.getElementById('driverLicenseForm').classList.add('hidden');
        }

        function showSelfieForm() {
            document.getElementById('selfieDisplayImage').classList.add('hidden');
            document.querySelector('#selfieDisplayImage + button').classList.add('hidden');
            document.getElementById('selfieForm').classList.remove('hidden');
        }
        function hideSelfieForm() {
            document.getElementById('selfieDisplayImage').classList.remove('hidden');
            document.querySelector('#selfieDisplayImage + button').classList.remove('hidden');
            document.getElementById('selfieForm').classList.add('hidden');
        }

        function confirmUpdate(formType) {
            let title = '';
            let message = '';
            let formId = '';

            if (formType === 'phone') {
                title = 'Confirm Phone Update';
                message = 'Are you sure you want to update your phone number?';
                formId = 'phoneForm';
            }

            showMessageBox(title, message, true, (confirmed) => {
                if (confirmed) {
                    document.getElementById(formId).submit();
                }
            });
        }

        function confirmAdd(formType) {
            let title = '';
            let message = '';
            let formId = '';

            if (formType === 'nric') {
                title = 'Confirm Add NRIC';
                message = 'Are you sure you want to add this NRIC? You cannot change it later.';
                formId = 'nricForm';
            } else if (formType === 'driver_license') {
                title = 'Confirm Add Driver License';
                message = 'Are you sure you want to add this Driver License? You cannot change it later.';
                formId = 'driverLicenseForm';
            }

            showMessageBox(title, message, true, (confirmed) => {
                if (confirmed) {
                    document.getElementById(formId).submit();
                }
            });
        }

        function confirmUpload(formType) {
            let title = '';
            let message = '';
            let formId = '';

            if (formType === 'selfie') {
                title = 'Confirm Selfie Upload';
                message = 'Are you sure you want to upload/update your selfie?';
                formId = 'selfieForm';
            }

            showMessageBox(title, message, true, (confirmed) => {
                if (confirmed) {
                    document.getElementById(formId).submit();
                }
            });
        }

        function handleLogout() {
            showMessageBox(
                "Confirm Logout",
                "Are you sure you want to log out?",
                true,
                (confirmed) => {
                    if (confirmed) {
                        window.location.href = 'logout_user.php';
                    }
                }
            );
        }

        function openContactModal() {
            document.getElementById('contactModal').classList.remove('hidden');
            document.getElementById('contactModal').classList.add('flex');
        }
        function closeContactModal() {
            document.getElementById('contactModal').classList.add('hidden');
            document.getElementById('contactModal').classList.remove('flex');
        }

        // Removed showDeleteConfirm(), hideDeleteConfirm(), and submitDeleteAccount() functions
    </script>
</body>
</html>
