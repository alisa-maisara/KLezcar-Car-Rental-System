<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

// Function to check if Customer Record Exists (copied from profile.php)
function customerRecordExists($conn, $userID) {
    $sql_check_customer = "SELECT COUNT(*) AS COUNT FROM CUSTOMER WHERE UserID = :userID";
    $statement_check = oci_parse($conn, $sql_check_customer);
    oci_bind_by_name($statement_check, ':userID', $userID);
    oci_execute($statement_check);
    $row = oci_fetch_assoc($statement_check);
    $exists = ($row['COUNT'] > 0);
    oci_free_statement($statement_check);
    return $exists;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uploadDir = 'uploads/selfies/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true); // Create directory if it doesn't exist
    }

    $newSelfiePath = null;
    if (isset($_FILES['selfie_file']) && $_FILES['selfie_file']['error'] === UPLOAD_ERR_OK) {
        $fileTmpPath = $_FILES['selfie_file']['tmp_name'];
        $fileName = basename($_FILES['selfie_file']['name']);
        $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'gif'];

        if (in_array($fileExt, $allowedExt)) {
            $newFileName = uniqid('selfie_') . '.' . $fileExt;
            $newSelfiePath = $uploadDir . $newFileName;

            if (!move_uploaded_file($fileTmpPath, $newSelfiePath)) {
                $_SESSION['message'] = "Failed to move uploaded file.";
                $_SESSION['message_type'] = "error";
                oci_close($conn);
                header('Location: profile.php');
                exit();
            }
        } else {
            $_SESSION['message'] = "Invalid file type. Only JPG, JPEG, PNG, GIF allowed.";
            $_SESSION['message_type'] = "error";
            oci_close($conn);
            header('Location: profile.php');
            exit();
        }
    } else {
        $_SESSION['message'] = "No selfie file uploaded or an error occurred.";
        $_SESSION['message_type'] = "error";
        oci_close($conn);
        header('Location: profile.php');
        exit();
    }

    if ($newSelfiePath) {
        $customerExists = customerRecordExists($conn, $userID);

        // Fetch default values if customer record doesn't exist yet
        $currentCustomerDetailsForInsert = [];
        if ($customerExists) {
            $sql_get_current = "SELECT NRIC, DriverLicense, Selfie FROM CUSTOMER WHERE UserID = :userID";
            $stmt_get_current = oci_parse($conn, $sql_get_current);
            oci_bind_by_name($stmt_get_current, ':userID', $userID);
            oci_execute($stmt_get_current);
            $currentCustomerDetailsForInsert = oci_fetch_assoc($stmt_get_current);
            oci_free_statement($stmt_get_current);
        }
        $defaultNric = $currentCustomerDetailsForInsert['NRIC'] ?? 'NO DATA';
        $defaultDriverLicense = $currentCustomerDetailsForInsert['DRIVERLICENSE'] ?? 'NO DATA';

        if ($customerExists) {
            $sql = "UPDATE CUSTOMER SET Selfie = :newSelfiePath WHERE UserID = :userID";
            $stmt = oci_parse($conn, $sql);
            oci_bind_by_name($stmt, ':newSelfiePath', $newSelfiePath);
            oci_bind_by_name($stmt, ':userID', $userID);
        } else {
            // If customer record doesn't exist, insert a new one with default values for other fields
            $sql = "INSERT INTO CUSTOMER (UserID, NRIC, DriverLicense, Selfie)
                    VALUES (:userID, :nric, :driverLicense, :newSelfiePath)";
            $stmt = oci_parse($conn, $sql);
            oci_bind_by_name($stmt, ':userID', $userID);
            oci_bind_by_name($stmt, ':nric', $defaultNric);
            oci_bind_by_name($stmt, ':driverLicense', $defaultDriverLicense);
            oci_bind_by_name($stmt, ':newSelfiePath', $newSelfiePath);
        }

        $success = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);

        if ($success) {
            $_SESSION['message'] = "Selfie updated successfully!";
            $_SESSION['message_type'] = "success";
        } else {
            $e = oci_error($stmt);
            error_log("Oracle Selfie operation error: " . $e['message']);
            $_SESSION['message'] = "Failed to update Selfie: " . $e['message'];
            $_SESSION['message_type'] = "error";
        }
        oci_free_statement($stmt);
    }
} else {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['message_type'] = "error";
}

oci_close($conn);
header('Location: profile.php');
exit();
?>
