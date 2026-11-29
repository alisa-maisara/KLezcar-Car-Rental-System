<?php
session_start();
include("dbrental.php");

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $_POST['username'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $phone = $_POST['phone'];
    $nric = $_POST['nric'];
    $driverLicense = $_POST['driverLicense'];

    // Initialize selfie file path
    $selfieFileName = NULL; // Will store the filename if upload is successful

    // Handle Selfie File Upload
    if (isset($_FILES['selfieFile']) && $_FILES['selfieFile']['error'] === UPLOAD_ERR_OK) {
        $target_dir = "uploads/selfies/";
        // Ensure the directory exists
        if (!is_dir($target_dir)) {
            mkdir($target_dir, 0777, true);
        }

        $imageFileType = strtolower(pathinfo($_FILES['selfieFile']['name'], PATHINFO_EXTENSION));
        // Generate a unique file name to prevent overwrites
        $newFileName = uniqid('selfie_', true) . "." . $imageFileType;
        $target_file = $target_dir . $newFileName;
        $uploadOk = 1;

        // Check file size (e.g., 5MB limit)
        if ($_FILES['selfieFile']['size'] > 5000000) {
            $error = "Sorry, your selfie file is too large (max 5MB).";
            $uploadOk = 0;
        }

        // Allow certain file formats
        if($imageFileType != "jpg" && $imageFileType != "png" && $imageFileType != "jpeg") {
            $error = "Sorry, only JPG, JPEG, & PNG selfie files are allowed.";
            $uploadOk = 0;
        }

        if ($uploadOk == 1) {
            if (move_uploaded_file($_FILES["selfieFile"]["tmp_name"], $target_file)) {
                $selfieFileName = $newFileName; // Store just the filename for database
            } else {
                $error = "Error uploading selfie file.";
            }
        }
    } else if ($_FILES['selfieFile']['error'] !== UPLOAD_ERR_NO_FILE) {
        // Handle other upload errors (e.g., UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE)
        $error = "Selfie file upload error: " . $_FILES['selfieFile']['error'];
    }

    // Only proceed if no file upload errors occurred
    if (empty($error)) {
        // Start a transaction for data consistency
        oci_execute(oci_parse($conn, 'SET TRANSACTION NAME \'RegisterCustomer\''));
        oci_execute(oci_parse($conn, 'SET TRANSACTION ISOLATION LEVEL SERIALIZABLE'));

        try {
            // Generate customer ID
            $id_query = oci_parse($conn, "SELECT NVL(MAX(TO_NUMBER(SUBSTR(USERID, 4))), 0) + 1 FROM USERS WHERE USERID LIKE 'CUS%'");
            if (!oci_execute($id_query)) {
                throw new Exception("Failed to generate User ID: " . oci_error($id_query)['message']);
            }
            $row = oci_fetch_array($id_query);
            $next_id_num = $row[0] ?: 1; // Default to 1 if no existing 'CUS' IDs
            $userid = 'CUS' . str_pad($next_id_num, 3, '0', STR_PAD_LEFT); // Pad with leading zeros (e.g., CUS001)
            oci_free_statement($id_query);

            // Check if email already exists
            $check_email_query = oci_parse($conn, "SELECT COUNT(*) FROM USERS WHERE USEREMAIL = :email_bv");
            oci_bind_by_name($check_email_query, ":email_bv", $email);
            if (!oci_execute($check_email_query)) {
                throw new Exception("Failed to check email existence: " . oci_error($check_email_query)['message']);
            }
            $email_exists = oci_fetch_array($check_email_query)[0];
            oci_free_statement($check_email_query);

            if ($email_exists > 0) {
                $error = "Email already registered. Please use a different email or login.";
                oci_rollback($conn); // Rollback if email exists
            } else {
                // Insert new user into USERS table
                $sql_users = "INSERT INTO USERS (USERID, USERNAME, USEREMAIL, PASSWORD, PHONENUM, USERCATEGORY)
                              VALUES (:userid_bv, :username_bv, :email_bv, :password_bv, :phone_bv, 'Customer')";
                $stmt_users = oci_parse($conn, $sql_users);

                oci_bind_by_name($stmt_users, ":userid_bv", $userid);
                oci_bind_by_name($stmt_users, ":username_bv", $username);
                oci_bind_by_name($stmt_users, ":email_bv", $email);
                oci_bind_by_name($stmt_users, ":password_bv", $password); // Consider hashing passwords for security!
                oci_bind_by_name($stmt_users, ":phone_bv", $phone);

                if (!oci_execute($stmt_users, OCI_NO_AUTO_COMMIT)) { // Use OCI_NO_AUTO_COMMIT for transactions
                    $e = oci_error($stmt_users);
                    throw new Exception("Failed to insert into USERS table: " . $e['message']);
                }
                oci_free_statement($stmt_users);

                // Insert new customer into CUSTOMER table with all required fields
                $sql_customer = "INSERT INTO CUSTOMER (USERID, NRIC, DRIVERLICENSE, SELFIE, REWARDPOINT, TIERNAME)
                                 VALUES (:userid_bv, :nric_bv, :driverLicense_bv, :selfie_bv, 0, 'Bronze')"; // Default values for RewardPoint and TierName
                $stmt_customer = oci_parse($conn, $sql_customer);
                oci_bind_by_name($stmt_customer, ":userid_bv", $userid);
                oci_bind_by_name($stmt_customer, ":nric_bv", $nric);
                oci_bind_by_name($stmt_customer, ":driverLicense_bv", $driverLicense);
                oci_bind_by_name($stmt_customer, ":selfie_bv", $selfieFileName); // Bind the generated selfie filename

                if (!oci_execute($stmt_customer, OCI_NO_AUTO_COMMIT)) { // Use OCI_NO_AUTO_COMMIT for transactions
                    $e = oci_error($stmt_customer);
                    throw new Exception("Failed to insert into CUSTOMER table: " . $e['message']);
                }
                oci_free_statement($stmt_customer);

                // If both inserts are successful, commit the transaction
                oci_commit($conn);
                $message = "Registration successful! You can now log in.";
            }
        } catch (Exception $e) {
            oci_rollback($conn); // Rollback on any exception
            $error = "Registration failed: " . htmlspecialchars($e->getMessage());
            error_log("Signup error: " . $e->getMessage()); // Log the error for debugging
        } finally {
            // Close connection in finally block to ensure it's always closed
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Klezcar Signup</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #e0e7ff;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            padding: 20px;
            box-sizing: border-box;
        }

        .auth-container {
            max-width: 450px;
            width: 100%;
            background-color: white;
            padding: 2rem;
            border-radius: 1rem;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }

        .header-content {
            text-align: center;
            margin-bottom: 2rem;
        }
        .header-content img {
            display: block;
            margin: 0 auto;
            height: 1.5rem;
            width: auto;
            margin-bottom: 1rem;
        }
        .header-content h2 {
            font-size: 1.5rem;
            color: #1f2937;
            margin-bottom: 0.5rem;
        }
        .header-content p {
            color: #4b5563;
            font-size: 0.875rem;
        }

        .tab-container {
            display: flex;
            border-radius: 0.5rem;
            background-color: #bfdbfe;
            padding: 0.25rem;
            margin-bottom: 1.5rem;
        }

        .tab-button {
            flex: 1;
            padding: 0.5rem 1rem;
            text-align: center;
            font-size: 0.875rem;
            font-weight: 600;
            color: #4b5563;
            border-radius: 0.375rem;
            transition: all 200ms ease-in-out;
            background-color: transparent;
            border: none;
            cursor: pointer;
        }

        .tab-button.active {
            background-color: #1e3a8a;
            color: white;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        .login-form-group {
            margin-bottom: 1.5rem;
        }
        .login-form-group:last-child {
            margin-bottom: 0;
        }

        .input-label {
            display: block;
            font-size: 0.875rem;
            font-weight: 500;
            color: #374151;
            margin-bottom: 0.25rem;
        }
        .input-field {
            display: block;
            width: 90%;
            padding: 0.5rem 1rem;
            border: 1px solid #d1d5db;
            border-radius: 0.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            font-size: 0.875rem;
            color: #4b5563;
            outline: none;
        }
        .input-field:focus {
            outline: 2px solid transparent;
            outline-offset: 2px;
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
            border-color: #3b82f6;
        }

        .btn-primary {
            background-color: #102c5c;
            border: none;
            width: 100%;
            display: flex;
            justify-content: center;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            font-size: 1rem;
            font-weight: 600;
            color: white;
            outline: none;
            transition: background-color 150ms ease-in-out;
            cursor: pointer;
        }
        .btn-primary:hover {
            background-color: #0b1d3d; /* Darker on hover */
        }
        .btn-primary:focus {
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
        }

        .account-link-container {
            margin-top: 1.5rem;
            text-align: center;
        }
        .account-link-container p {
            font-size: 0.875rem;
            color: #4b5563;
        }
        .link-blue {
            color: #2563eb;
            font-weight: 500;
            border-radius: 0.375rem;
            outline: none;
            text-decoration: none;
        }
        .link-blue:hover {
            color: #1d4ed8;
        }
        .link-blue:focus {
            box-shadow: 0 0 0 2px #bfdbfe, 0 0 0 4px #60a5fa;
        }

        .message {
            color: #155724;
            background-color: #d4edda;
            border-color: #c3e6cb;
            padding: 0.75rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: 0.25rem;
            text-align: center;
        }

        .error {
            color: #721c24;
            background-color: #f8d7da;
            border-color: #f5c6cb;
            padding: 0.75rem 1.25rem;
            margin-bottom: 1rem;
            border: 1px solid transparent;
            border-radius: 0.25rem;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="header-content">
            <h2>Create Your Klezcar Account</h2>
        </div>

        <?php if (!empty($message)): ?>
            <div class="message"><?= $message ?></div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="error"><?= $error ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
            <div class="login-form-group">
                <label for="username" class="input-label">Full Name</label>
                <input type="text" id="username" name="username" class="input-field" placeholder="Enter your full name" required>
            </div>
            <div class="login-form-group">
                <label for="email" class="input-label">Email Address</label>
                <input type="email" id="email" name="email" class="input-field" placeholder="Enter your email address" required>
            </div>
            <div class="login-form-group">
                <label for="password" class="input-label">Password</label>
                <input type="password" id="password" name="password" class="input-field" placeholder="Create a strong password" required>
            </div>
            <div class="login-form-group">
                <label for="phone" class="input-label">Phone Number</label>
                <input type="text" id="phone" name="phone" class="input-field" placeholder="Enter your phone number" required>
            </div>
            <div class="login-form-group">
                <label for="nric" class="input-label">NRIC</label>
                <input type="text" id="nric" name="nric" class="input-field" placeholder="Enter your NRIC" required>
            </div>
            <div class="login-form-group">
                <label for="driverLicense" class="input-label">Driver License Number</label>
                <input type="text" id="driverLicense" name="driverLicense" class="input-field" placeholder="Enter your Driver License Number" required>
            </div>
            <div class="login-form-group">
                <label for="selfieFile" class="input-label">Selfie Photo</label>
                <input type="file" id="selfieFile" name="selfieFile" accept="image/jpeg, image/png" class="input-field" required>
                <p class="text-xs text-gray-500 mt-1">Accepted formats: JPG, JPEG, PNG. Max size: 5MB.</p>
            </div>
            <button type="submit" class="btn-primary">Register Account</button>
        </form>

        <div class="account-link-container">
            <p>Already have an account? <a href="first_homepage.php" class="link-blue">Login here</a></p>
        </div>
    </div>
</body>
</html>
