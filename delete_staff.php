<?php
session_start();
include 'dbrental.php'; // Ensure this file correctly establishes $conn

// Check if user is logged in and is a Manager
if (!isset($_SESSION['userID']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'Manager') {
    $_SESSION['message'] = 'Access denied. Only managers can delete staff accounts.';
    $_SESSION['message_type'] = 'error';
    header('Location: first_homepage.php'); // Redirect to login or unauthorized page
    exit();
}

// Handle POST request for deleting a staff member
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['staff_id'])) {
    $staffToDeleteID = $_POST['staff_id'];

    // Initialize statement variables to null
    $stmt_check_staff_position = null;
    $stmt_update_subordinates = null;
    $stmt_delete_staff = null;
    $stmt_delete_user = null;

    try {
        // Prevent a manager from deleting themselves (optional but recommended)
        if ($staffToDeleteID === $_SESSION['userID']) {
            throw new Exception("You cannot delete your own manager account.");
        }

        // Check if the staff member to be deleted is a manager
        $sql_check_staff_position = "SELECT Position FROM STAFF WHERE UserID = :staffID";
        $stmt_check_staff_position = oci_parse($conn, $sql_check_staff_position);
        if (!$stmt_check_staff_position) {
            throw new Exception("Failed to parse SQL statement for staff position check.");
        }
        oci_bind_by_name($stmt_check_staff_position, ':staffID', $staffToDeleteID);
        oci_execute($stmt_check_staff_position);
        $staff_position_row = oci_fetch_assoc($stmt_check_staff_position);
        // No need to free statement here, it will be freed in finally block

        if ($staff_position_row && $staff_position_row['POSITION'] === 'Manager') {
            throw new Exception("Cannot delete another manager account directly from this interface.");
        }

        // Step 1: Update any staff members who report to the deleted staff (if applicable)
        // This assumes SupervisorID can be NULL or re-assigned. Here, we set to NULL.
        $sql_update_subordinates = "UPDATE STAFF SET SupervisorID = NULL WHERE SupervisorID = :staffID";
        $stmt_update_subordinates = oci_parse($conn, $sql_update_subordinates);
        if (!$stmt_update_subordinates) {
            throw new Exception("Failed to parse SQL statement for updating subordinates.");
        }
        oci_bind_by_name($stmt_update_subordinates, ':staffID', $staffToDeleteID);
        oci_execute($stmt_update_subordinates);

        // Step 2: Delete from STAFF table
        $sql_delete_staff = "DELETE FROM STAFF WHERE UserID = :staffID";
        $stmt_delete_staff = oci_parse($conn, $sql_delete_staff);
        if (!$stmt_delete_staff) {
            throw new Exception("Failed to parse SQL statement for deleting staff.");
        }
        oci_bind_by_name($stmt_delete_staff, ':staffID', $staffToDeleteID);
        oci_execute($stmt_delete_staff);

        // Step 3: Finally, delete from USERS table (where UserCategory is 'Staff')
        $sql_delete_user = "DELETE FROM USERS WHERE UserID = :staffID AND UserCategory = 'Staff'";
        $stmt_delete_user = oci_parse($conn, $sql_delete_user);
        if (!$stmt_delete_user) {
            throw new Exception("Failed to parse SQL statement for deleting user.");
        }
        oci_bind_by_name($stmt_delete_user, ':staffID', $staffToDeleteID);
        oci_execute($stmt_delete_user);

        oci_commit($conn); // Attempt to commit, but be aware of auto-commit behavior
        $_SESSION['message'] = 'Staff account deleted successfully.';
        $_SESSION['message_type'] = 'success';

    } catch (Exception $e) {
        oci_rollback($conn); // Attempt to rollback, but be aware of auto-commit behavior
        $_SESSION['message'] = 'Error deleting staff: ' . $e->getMessage();
        $_SESSION['message_type'] = 'error';
    } finally {
        // Free all statements if they are valid resources
        if (is_resource($stmt_check_staff_position)) oci_free_statement($stmt_check_staff_position);
        if (is_resource($stmt_update_subordinates)) oci_free_statement($stmt_update_subordinates);
        if (is_resource($stmt_delete_staff)) oci_free_statement($stmt_delete_staff);
        if (is_resource($stmt_delete_user)) oci_free_statement($stmt_delete_user);
        oci_close($conn); // Close connection
    }
} else {
    $_SESSION['message'] = 'Invalid request for staff deletion.';
    $_SESSION['message_type'] = 'error';
}

header('Location: employee_list.php');
exit();
?>
