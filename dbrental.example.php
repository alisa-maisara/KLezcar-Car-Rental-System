<?php
// Copy this file to dbrental.php and enter YOUR OWN Oracle details.
// dbrental.php is listed in .gitignore and must never be committed.
$username = 'YOUR_ORACLE_USERNAME';
$password = 'YOUR_ORACLE_PASSWORD';
$connection_string = 'localhost:1521/YOUR_SERVICE_NAME';

$conn = oci_connect($username, $password, $connection_string);

if (!$conn) {
    $e = oci_error();
    echo "Unable to connect to the database: " . htmlentities($e['message'], ENT_QUOTES);
}
?>
