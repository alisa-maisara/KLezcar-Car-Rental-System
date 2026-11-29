<?php
session_start();
session_unset();
session_destroy();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta http-equiv="refresh" content="2.5;url=first_homepage.php" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <title>Log Out</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-blue-100 flex items-center justify-center min-h-screen">
    <div class="bg-white border border-gray-200 rounded-xl shadow-lg p-10 text-center max-w-md">
        <h1 class="text-3xl font-bold text-blue-800 mb-4">Goodbye!</h1>
        <p class="text-gray-700 mb-4">Thank you for using our service.</p>
        <p class="text-sm text-gray-1000">You will be redirected shortly...</p>
    </div>
</body>
</html>
