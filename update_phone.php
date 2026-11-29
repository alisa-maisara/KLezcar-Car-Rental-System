<?php
session_start();
include("dbrental.php");

if (!isset($_SESSION['userID'])) {
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPhoneNum = $_POST['phone_input'] ?? '';
    $newPhoneNum = trim($newPhoneNum);

    if (!empty($newPhoneNum)) {
        $sql = "UPDATE USERS SET PHONENUM = :newPhoneNum WHERE UserID = :userID";
        $stmt = oci_parse($conn, $sql);
        oci_bind_by_name($stmt, ':newPhoneNum', $newPhoneNum);
        oci_bind_by_name($stmt, ':userID', $userID);

        $success = oci_execute($stmt, OCI_COMMIT_ON_SUCCESS);

        if ($success) {
            $_SESSION['message'] = "Phone number updated successfully!";
            $_SESSION['message_type'] = "success";
        } else {
            $e = oci_error($stmt);
            error_log("Oracle phone number update error: " . $e['message']);
            $_SESSION['message'] = "Failed to update phone number: " . $e['message'];
            $_SESSION['message_type'] = "error";
        }
        oci_free_statement($stmt);
    } else {
        $_SESSION['message'] = "Phone number cannot be empty.";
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
