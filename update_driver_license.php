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
    $newDriverLicense = $_POST['driver_license_input'] ?? '';
    $newDriverLicense = trim($newDriverLicense);

    // Fetch default values if customer record doesn't exist yet
    $currentCustomerDetailsForInsert = [];
    if (customerRecordExists($conn, $userID)) {
        $sql_get_current = "SELECT NRIC, DriverLicense, Selfie FROM CUSTOMER WHERE UserID = :userID";
        $stmt_get_current = oci_parse($conn, $sql_get_current);
        oci_bind_by_name($stmt_get_current, ':userID', $userID);
        oci_execute($stmt_get_current);
        $currentCustomerDetailsForInsert = oci_fetch_assoc($stmt_get_current);
        oci_free_statement($stmt_get_current);
    }
    $defaultNric = $currentCustomerDetailsForInsert['NRIC'] ?? 'NO DATA';
    $defaultSelfie = $currentCustomerDetailsForInsert['SELFIE'] ?? 'NO DATA';

    if (!empty($newDriverLicense)) {
        $customerExists = customerRecordExists($conn, $userID);

        $currentDriverLicenseFromDB = null;
        if ($customerExists) {
            $sql_get_driver_license = "SELECT DriverLicense FROM CUSTOMER WHERE UserID = :userID";
            $stmt_get_driver_license = oci_parse($conn, $sql_get_driver_license);
            oci_bind_by_name($stmt_get_driver_license, ':userID', $userID);
            oci_execute($stmt_get_driver_license);
            $driverLicenseRow = oci_fetch_assoc($stmt_get_driver_license);
            $currentDriverLicenseFromDB = $driverLicenseRow['DRIVERLICENSE'] ?? null;
            oci_free_statement($stmt_get_driver_license);
        }

        if (empty($currentDriverLicenseFromDB) || $currentDriverLicenseFromDB === 'NO DATA') {
            if ($customerExists) {
                $sql = "UPDATE CUSTOMER SET DriverLicense = :newDriverLicense WHERE UserID = :userID";
                $stmt = oci_parse($conn, $sql);
                oci_bind_by_name($stmt, ':newDriverLicense', $newDriverLicense);
                oci_bind_by_name($stmt, ':userID', $userID);
            } else {
                // If customer record doesn't exist, insert a new one with default values for other fields
                $sql = "INSERT INTO CUSTOMER (UserID, NRIC, DriverLicense, Selfie)
                        VALUES (:userID, :nric, :newDriverLicense, :selfie)";
                $stmt = oci_parse($conn, $sql);
                oci_bind_by_name($stmt, ':userID', $userID);
                oci_bind_by_name($stmt, ':nric', $defaultNric);
                oci_bind_by_name($stmt, ':newDriverLicense', $newDriverLicense);
                oci_bind_by_name($stmt, ':selfie', $defaultSelfie);
            }

            $success = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);

            if ($success) {
                $_SESSION['message'] = "Driver License added successfully!";
                $_SESSION['message_type'] = "success";
            } else {
                $e = oci_error($stmt);
                error_log("Oracle Driver License operation error: " . $e['message']);
                $_SESSION['message'] = "Failed to add Driver License: " . $e['message'];
                $_SESSION['message_type'] = "error";
            }
            oci_free_statement($stmt);
        } else {
            $_SESSION['message'] = "Driver License already exists and cannot be changed.";
            $_SESSION['message_type'] = "error";
        }
    } else {
        $_SESSION['message'] = "Driver License cannot be empty.";
        $_SESSION['message_type'] = "error";
    }
} else {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['message_type'] = "error";
}

oci_close($conn);
header('Location: profile.php');
exit();
?>
