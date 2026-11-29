<?php
session_start();
include("dbrental.php"); // Include your database connection

// --- Security Check ---
// Ensure user is logged in AND is a Staff member
// You might want to add a check for 'Manager' role if only managers can delete cars
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    $_SESSION['message'] = "Unauthorized access. Please log in as staff.";
    $_SESSION['message_type'] = "error";
    header('Location: first_homepage.php');
    exit();
}

// Check if the request method is POST and car_id is set
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['car_id'])) {
    $carID = htmlspecialchars($_POST['car_id']);

    // Start transaction
    oci_execute(oci_parse($conn, "BEGIN"));

    try {
        // --- IMPORTANT: Check for dependencies before deleting ---
        // If a car has active rentals or is referenced in other tables (e.g., RENTALDETAIL),
        // you might need to handle those dependencies first (e.g., delete related records,
        // or prevent deletion if active rentals exist).
        // For simplicity, this example directly deletes the car.
        // In a real application, you'd add checks like:
        // $sql_check_rentals = "SELECT COUNT(*) FROM RENTALDETAIL WHERE CarID = :carID";
        // ... if count > 0, then set error message and rollback ...

        // Delete from CAR table
        $sql_delete_car = "DELETE FROM CAR WHERE CarID = :carID";
        $stmt_delete_car = oci_parse($conn, $sql_delete_car);
        oci_bind_by_name($stmt_delete_car, ':carID', $carID);

        if (!oci_execute($stmt_delete_car, OCI_NO_AUTO_COMMIT)) {
            $e = oci_error($stmt_delete_car);
            throw new Exception("Error deleting car: " . $e['message']);
        }
        oci_free_statement($stmt_delete_car);

        // Commit transaction
        oci_commit($conn);

        $_SESSION['message'] = "Car '{$carID}' deleted successfully!";
        $_SESSION['message_type'] = "success";

    } catch (Exception $e) {
        oci_rollback($conn); // Rollback on any error
        $_SESSION['message'] = "Failed to delete car '{$carID}': " . $e->getMessage();
        $_SESSION['message_type'] = "error";
        error_log("Car deletion error: " . $e->getMessage());
    }

} else {
    $_SESSION['message'] = "Invalid request for car deletion.";
    $_SESSION['message_type'] = "error";
}

// Close connection
oci_close($conn);

// Redirect back to the car list page
header('Location: car_list.php');
exit();
?>
