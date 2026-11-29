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
    $newNric = $_POST['nric_input'] ?? '';
    $newNric = trim($newNric);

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
    $defaultDriverLicense = $currentCustomerDetailsForInsert['DRIVERLICENSE'] ?? 'NO DATA';
    $defaultSelfie = $currentCustomerDetailsForInsert['SELFIE'] ?? 'NO DATA';

    if (!empty($newNric)) {
        $customerExists = customerRecordExists($conn, $userID);

        $currentNricFromDB = null;
        if ($customerExists) {
            $sql_get_nric = "SELECT NRIC FROM CUSTOMER WHERE UserID = :userID";
            $stmt_get_nric = oci_parse($conn, $sql_get_nric);
            oci_bind_by_name($stmt_get_nric, ':userID', $userID);
            oci_execute($stmt_get_nric);
            $nricRow = oci_fetch_assoc($stmt_get_nric);
            $currentNricFromDB = $nricRow['NRIC'] ?? null;
            oci_free_statement($stmt_get_nric);
        }

        if (empty($currentNricFromDB) || $currentNricFromDB === 'NO DATA') {
            if ($customerExists) {
                $sql = "UPDATE CUSTOMER SET NRIC = :newNric WHERE UserID = :userID";
                $stmt = oci_parse($conn, $sql);
                oci_bind_by_name($stmt, ':newNric', $newNric);
                oci_bind_by_name($stmt, ':userID', $userID);
            } else {
                // If customer record doesn't exist, insert a new one with default values for other fields
                $sql = "INSERT INTO CUSTOMER (UserID, NRIC, DriverLicense, Selfie)
                        VALUES (:userID, :newNric, :driverLicense, :selfie)";
                $stmt = oci_parse($conn, $sql);
                oci_bind_by_name($stmt, ':userID', $userID);
                oci_bind_by_name($stmt, ':newNric', $newNric);
                oci_bind_by_name($stmt, ':driverLicense', $defaultDriverLicense);
                oci_bind_by_name($stmt, ':selfie', $defaultSelfie);
            }

            $success = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);

            if ($success) {
                $_SESSION['message'] = "NRIC added successfully!";
                $_SESSION['message_type'] = "success";
            } else {
                $e = oci_error($stmt);
                error_log("Oracle NRIC operation error: " . $e['message']);
                $_SESSION['message'] = "Failed to add NRIC: " . $e['message'];
                $_SESSION['message_type'] = "error";
            }
            oci_free_statement($stmt);
        } else {
            $_SESSION['message'] = "NRIC already exists and cannot be changed.";
            $_SESSION['message_type'] = "error";
        }
    } else {
        $_SESSION['message'] = "NRIC cannot be empty.";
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
