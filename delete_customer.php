<?php
session_start();
include 'dbrental.php'; // Ensure this file correctly establishes $conn

// Check if user is logged in
if (!isset($_SESSION['userID'])) {
    $_SESSION['message'] = 'You must be logged in to access this page.';
    $_SESSION['message_type'] = 'error';
    header('Location: first_homepage.php');
    exit();
}

$userID = $_SESSION['userID'];
$isManager = false;

// Check if the current user is a manager
$checkManagerSql = "SELECT SUPERVISORID FROM STAFF WHERE UserID = :userID";
$checkStmt = oci_parse($conn, $checkManagerSql);
oci_bind_by_name($checkStmt, ":userID", $userID);
oci_execute($checkStmt);
$row = oci_fetch_assoc($checkStmt);

if ($row && $row['SUPERVISORID'] === null) {
    $isManager = true; // If no supervisor, this is a manager
}
oci_free_statement($checkStmt);

// If not a manager, redirect with an error
if (!$isManager) {
    $_SESSION['message'] = 'Access denied. Only managers can delete customer accounts.';
    $_SESSION['message_type'] = 'error';
    header('Location: staff_homepage.php'); // Or a more appropriate page for staff
    exit();
}

// Handle POST request for deleting a customer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'])) {
    $customerToDeleteID = $_POST['customer_id'];

    // Initialize statement variables to null
    $stmt_check_rentals = null;
    $stmt_delete_receipts = null;
    $stmt_delete_rental_details = null;
    $stmt_delete_rentals = null;
    $stmt_delete_customer = null;
    $stmt_delete_user = null;

    // Transaction management (Note: oci_autocommit(false) removed due to reported error.
    // This means individual DML statements might auto-commit.
    // Ensure your Oracle setup handles transactions correctly without explicit oci_autocommit(false)
    // or investigate your PHP OCI8 extension for full functionality.)
    // oci_autocommit($conn, false); // Removed this line

    try {
        // Step 1: Check for active rentals for the customer
        $sql_check_rentals = "SELECT COUNT(*) AS active_rentals FROM RENTAL WHERE CustomerID = :customerID AND ReturnDate >= SYSDATE";
        $stmt_check_rentals = oci_parse($conn, $sql_check_rentals);
        if (!$stmt_check_rentals) {
            throw new Exception("Failed to parse SQL statement for active rentals check.");
        }
        oci_bind_by_name($stmt_check_rentals, ':customerID', $customerToDeleteID);
        oci_execute($stmt_check_rentals);
        $rental_row = oci_fetch_assoc($stmt_check_rentals);

        if ($rental_row && $rental_row['ACTIVE_RENTALS'] > 0) {
            throw new Exception("Cannot delete customer. There are " . $rental_row['ACTIVE_RENTALS'] . " active rental(s) associated with this account.");
        }

        // Step 2: Delete related records in RECEIPT (if any)
        $sql_delete_receipts = "DELETE FROM RECEIPT WHERE RentID IN (SELECT RentID FROM RENTAL WHERE CustomerID = :customerID)";
        $stmt_delete_receipts = oci_parse($conn, $sql_delete_receipts);
        if (!$stmt_delete_receipts) {
            throw new Exception("Failed to parse SQL statement for deleting receipts.");
        }
        oci_bind_by_name($stmt_delete_receipts, ':customerID', $customerToDeleteID);
        oci_execute($stmt_delete_receipts);

        // Step 3: Delete related records in RENTALDETAIL (if any)
        $sql_delete_rental_details = "DELETE FROM RENTALDETAIL WHERE RentID IN (SELECT RentID FROM RENTAL WHERE CustomerID = :customerID)";
        $stmt_delete_rental_details = oci_parse($conn, $sql_delete_rental_details);
        if (!$stmt_delete_rental_details) {
            throw new Exception("Failed to parse SQL statement for deleting rental details.");
        }
        oci_bind_by_name($stmt_delete_rental_details, ':customerID', $customerToDeleteID);
        oci_execute($stmt_delete_rental_details);

        // Step 4: Delete related records in RENTAL (if any)
        $sql_delete_rentals = "DELETE FROM RENTAL WHERE CustomerID = :customerID";
        $stmt_delete_rentals = oci_parse($conn, $sql_delete_rentals);
        if (!$stmt_delete_rentals) {
            throw new Exception("Failed to parse SQL statement for deleting rentals.");
        }
        oci_bind_by_name($stmt_delete_rentals, ':customerID', $customerToDeleteID);
        oci_execute($stmt_delete_rentals);

        // Step 5: Delete from CUSTOMER table
        $sql_delete_customer = "DELETE FROM CUSTOMER WHERE UserID = :customerID";
        $stmt_delete_customer = oci_parse($conn, $sql_delete_customer);
        if (!$stmt_delete_customer) {
            throw new Exception("Failed to parse SQL statement for deleting customer.");
        }
        oci_bind_by_name($stmt_delete_customer, ':customerID', $customerToDeleteID);
        oci_execute($stmt_delete_customer);

        // Step 6: Finally, delete from USERS table
        $sql_delete_user = "DELETE FROM USERS WHERE UserID = :customerID AND UserCategory = 'Customer'";
        $stmt_delete_user = oci_parse($conn, $sql_delete_user);
        if (!$stmt_delete_user) {
            throw new Exception("Failed to parse SQL statement for deleting user.");
        }
        oci_bind_by_name($stmt_delete_user, ':customerID', $customerToDeleteID);
        oci_execute($stmt_delete_user);

        oci_commit($conn); // Attempt to commit, but be aware of auto-commit behavior
        $_SESSION['message'] = 'Customer account deleted successfully.';
        $_SESSION['message_type'] = 'success';

    } catch (Exception $e) {
        // oci_rollback($conn); // Removed this line
        $_SESSION['message'] = 'Error deleting customer: ' . $e->getMessage();
        $_SESSION['message_type'] = 'error';
    } finally {
        // Free all statements if they are valid resources
        if (is_resource($stmt_check_rentals)) oci_free_statement($stmt_check_rentals);
        if (is_resource($stmt_delete_receipts)) oci_free_statement($stmt_delete_receipts);
        if (is_resource($stmt_delete_rental_details)) oci_free_statement($stmt_delete_rental_details);
        if (is_resource($stmt_delete_rentals)) oci_free_statement($stmt_delete_rentals);
        if (is_resource($stmt_delete_customer)) oci_free_statement($stmt_delete_customer);
        if (is_resource($stmt_delete_user)) oci_free_statement($stmt_delete_user);
        oci_close($conn); // Close connection
    }
} else {
    $_SESSION['message'] = 'Invalid request for customer deletion.';
    $_SESSION['message_type'] = 'error';
}

header('Location: customer_report.php');
exit();
?>
