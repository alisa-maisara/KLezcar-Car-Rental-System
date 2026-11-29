<?php
session_start();
include("dbrental.php"); // Ensure this file connects to your Oracle database ($conn)

// --- CRITICAL SECURITY NOTE ON PASSWORDS ---
// The current code uses `AND PASSWORD = :password` for direct plaintext comparison.
// This is HIGHLY INSECURE. The secure standard is to store HASHED passwords (e.g., using password_hash() at signup)
// and verify them with password_verify().
// It is CRITICAL to fix password storage for security in a production environment.
// ------------------------------------------

if (!$conn) {
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed: ' . (oci_error() ? oci_error()['message'] : 'Unknown error')
    ]);
    exit(); // Always exit after sending a response
}

header('Content-Type: application/json'); // Tell browser to expect JSON

if ($_SERVER["REQUEST_METHOD"] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$response = ['success' => false, 'message' => ''];

try {
    if (empty($_POST['userId'])) throw new Exception("User ID/Email is required");
    if (empty($_POST['password'])) throw new Exception("Password is required");
    if (empty($_POST['userType'])) throw new Exception("User type is required");

    // Get form data
    $input_id = $_POST['userId'];
    $password = $_POST['password']; // Plain-text password received from form
    $userType = $_POST['userType'];

    // Define columns and expected category based on user type
    $id_column = ($userType === 'customer') ? 'USEREMAIL' : 'USERID';
    $expected_category = ($userType === 'customer') ? 'Customer' : 'Staff';

    $user_data = null; // Initialize to null

    if ($userType === 'customer') {
        $query = "SELECT USERID, USEREMAIL, PASSWORD, USERCATEGORY FROM USERS
                  WHERE $id_column = :input_id AND PASSWORD = :password AND USERCATEGORY = :expected_category"; // Retaining original password check
        
        $stid = oci_parse($conn, $query);
        oci_bind_by_name($stid, ":input_id", $input_id);
        oci_bind_by_name($stid, ":password", $password); // Bind password directly
        oci_bind_by_name($stid, ":expected_category", $expected_category);

        if (!oci_execute($stid)) {
            throw new Exception("Customer login query failed: " . oci_error($stid)['message']);
        }

        if ($row = oci_fetch_assoc($stid)) {
            // Original password comparison (plaintext)
            // if ($password === $row['USERPASSWORD']) { // This line is effectively what the original query was doing
                $user_data = [
                    'USERID' => $row['USERID'],
                    'USEREMAIL' => $row['USEREMAIL'],
                    'USERCATEGORY' => $row['USERCATEGORY']
                ];
            // } else { // This else block is not reachable with the single query approach
            //     throw new Exception("Invalid customer email or password.");
            // }
        } else {
            throw new Exception("Invalid customer email or password.");
        }
        oci_free_statement($stid);

    } elseif ($userType === 'staff') {
        // --- MODIFICATION START: Join with STAFF table and select POSITION ---
        $query = "SELECT
                    U.USERID,
                    U.USEREMAIL,
                    U.PASSWORD, -- Assuming password is in USERS table
                    U.USERCATEGORY,
                    S.POSITION      -- Get the staff's position from the STAFF table
                  FROM
                    USERS U
                  JOIN
                    STAFF S ON U.USERID = S.USERID -- Join USERS and STAFF tables on UserID
                  WHERE
                    U.USERID = :input_id AND U.PASSWORD = :password AND U.USERCATEGORY = :expected_category"; // Retaining original password check
        // --- MODIFICATION END ---

        $stid = oci_parse($conn, $query);
        oci_bind_by_name($stid, ":input_id", $input_id);
        oci_bind_by_name($stid, ":password", $password); // Bind password directly
        oci_bind_by_name($stid, ":expected_category", $expected_category);

        if (!oci_execute($stid)) {
            throw new Exception("Staff login query failed: " . oci_error($stid)['message']);
        }

        if ($row = oci_fetch_assoc($stid)) {
            // Original password comparison (plaintext) is handled by the WHERE clause in the query
            // If $row is found, it means the password matched.
            $user_data = [
                'USERID' => $row['USERID'],
                'USEREMAIL' => $row['USEREMAIL'],
                'USERCATEGORY' => $row['USERCATEGORY'],
                'POSITION' => $row['POSITION'] // Include the staff's position
            ];
        } else {
            throw new Exception("Invalid staff ID or password. (User not found as staff or join failed)");
        }
        oci_free_statement($stid);

    } else {
        throw new Exception("Invalid user type provided in form.");
    }

    // --- Common logic for successful login ---
    if ($user_data) {
        $_SESSION['userID'] = $user_data['USERID'];
        $_SESSION['userEmail'] = $user_data['USEREMAIL'];
        $_SESSION['userType'] = $user_data['USERCATEGORY'];
        
        $response['success'] = true;
        $response['message'] = 'Login successful!';
        $response['userType'] = $user_data['USERCATEGORY']; // This is 'Customer' or 'Staff'

        // --- MODIFICATION START: Set $_SESSION['role'] and $response['role'] ---
        // If it's a staff member, add their specific role/position to the response and session
        if ($user_data['USERCATEGORY'] === 'Staff' && isset($user_data['POSITION'])) {
            $_SESSION['role'] = $user_data['POSITION']; // Store the specific staff role in session
            $response['role'] = $user_data['POSITION']; // Send the specific staff role to the frontend
        }
        // --- MODIFICATION END ---

    } else {
        // This 'else' should ideally not be reached if exceptions are thrown correctly, but as a fallback
        $response['message'] = "Login unsuccessful due to unknown credentials.";
    }

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    // For detailed debugging, uncomment the line below to log the full error:
    // error_log("Login Error: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());
}

// Close connection
if (isset($conn) && is_resource($conn)) {
    oci_close($conn);
}

echo json_encode($response);
exit();
?>
