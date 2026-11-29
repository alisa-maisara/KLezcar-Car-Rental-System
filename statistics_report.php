<?php
session_start();
include("dbrental.php"); // Include your database connection

// --- Security Check ---
// Ensure user is logged in AND is a Staff member
// You might want to restrict this further to only 'Manager' role if needed.
if (!isset($_SESSION['userID']) || $_SESSION['userType'] !== 'Staff') {
    header('Location: first_homepage.php'); // Redirect if not logged in or not staff
    exit();
}

$userID = $_SESSION['userID'];
$userName = 'Guest';

// Fetch user's name for the navigation bar
$sql_user_name = "SELECT UserName FROM USERS WHERE UserID = :userID";
$stmt_user_name = oci_parse($conn, $sql_user_name);
oci_bind_by_name($stmt_user_name, ':userID', $userID);
oci_execute($stmt_user_name);
$row_user_name = oci_fetch_assoc($stmt_user_name);
if ($row_user_name && isset($row_user_name['USERNAME'])) {
    $userName = strtoupper($row_user_name['USERNAME']);
}
oci_free_statement($stmt_user_name);

$sales_data = []; // Array to store sales report data for the main table (will be empty as per request)
$daily_sales_summary = []; // Aggregated sales data for the daily graph (Date => TotalAmount)
$monthly_sales_summary = []; // Aggregated sales data for the monthly graph (Month => TotalAmount)
$rental_hours_data = []; // Data for Total Hours of Rental
$sales_by_branch_data = []; // Data for Sales by Branch
$sales_by_car_data = []; // Data for Total Sales for Each Car
$projected_revenue = 0; // Data for Projected Revenue
$payment_method_data = []; // Data for Total Customers by Payment Method
$frequently_used_car_type_data = []; // Data for Type of Car Frequently Used
$rentals_by_employee_data = []; // Data for Total Rentals Assigned by Each Employee
// $reward_points_data = []; // Data for Reward Points with Tier table - REMOVED

// New data arrays for additional reports
$customers_by_branch_data = [];
$rentals_per_customer_data = [];
$staff_status_data = [];
$cars_per_branch_data = [];
$rental_type_data = [];
$new_customers_data = [];
$staff_by_position_data = [];
$monthly_rentals_by_branch_raw = []; // Raw data for multi-line chart


if (!isset($conn) || !$conn) {
    error_log("Database connection not established in statistics_report.php.");
    echo '<div class="container mx-auto mt-4 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg" role="alert">';
    echo 'Database connection error.';
    echo '</div>';
} else {
    // --- 1. Detailed Sales Transactions (Removed as per request) ---
    // The previous SQL query and loop for $sales_data and daily_sales_summary are removed.
    // However, the daily_sales_summary is still needed for the chart, so we'll fetch it separately.
    $sql_daily_sales = "
        SELECT
            NVL(TO_CHAR(REC.ReceiptDate, 'YYYY-MM-DD'), 'N/A') AS ReceiptDateFormatted,
            SUM(REC.ReceiptTotalAmount) AS DailyTotalSales
        FROM
            RECEIPT REC
        GROUP BY
            TO_CHAR(REC.ReceiptDate, 'YYYY-MM-DD')
        ORDER BY
            ReceiptDateFormatted ASC
    ";
    $stmt_daily_sales = oci_parse($conn, $sql_daily_sales);
    if (oci_execute($stmt_daily_sales)) {
        while ($row_daily_sale = oci_fetch_array($stmt_daily_sales, OCI_ASSOC + OCI_RETURN_NULLS)) {
            $date_key = $row_daily_sale['RECEIPTDATEFORMATTED'] ?? 'Unknown Date';
            $amount = (float)($row_daily_sale['DAILYTOTALSALES'] ?? 0);
            $daily_sales_summary[$date_key] = $amount;
        }
    }
    oci_free_statement($stmt_daily_sales);


    // --- 2. TOTAL MONTHLY SALES ---
    $sql_monthly_sales = "
        SELECT
            NVL(TO_CHAR(ReceiptDate, 'YYYY-MM'), 'N/A') AS SalesMonthFormatted,
            NVL(TO_CHAR(ReceiptDate, 'MON-YYYY'), 'N/A') AS SalesMonthDisplay,
            SUM(ReceiptTotalAmount) AS MonthlyTotalSales
        FROM
            RECEIPT
        GROUP BY
            TO_CHAR(ReceiptDate, 'YYYY-MM'), TO_CHAR(ReceiptDate, 'MON-YYYY')
        ORDER BY
            SalesMonthFormatted ASC
    ";
    $stmt_monthly_sales = oci_parse($conn, $sql_monthly_sales);
    if (oci_execute($stmt_monthly_sales)) {
        while ($row = oci_fetch_assoc($stmt_monthly_sales)) {
            $monthly_sales_summary[$row['SALESMONTHDISPLAY']] = (float)($row['MONTHLYTOTALSALES'] ?? 0);
        }
    }
    oci_free_statement($stmt_monthly_sales);

    // --- 3. Total Hours of Rental ---
    $sql_rental_hours = "
        SELECT
            R.RentID,
            ROUND(((TRUNC(NVL(R.ReturnDate, SYSDATE)) + (NVL(R.ReturnHour, TO_DATE('00:00', 'HH24:MI')) - TRUNC(NVL(R.ReturnHour, TO_DATE('00:00', 'HH24:MI'))))) - (TRUNC(NVL(R.StartDate, SYSDATE)) + (NVL(R.StartHour, TO_DATE('00:00', 'HH24:MI')) - TRUNC(NVL(R.StartHour, TO_DATE('00:00', 'HH24:MI')))))) * 24, 2) AS TotalRentalHours
        FROM
            RENTAL R
        WHERE
            R.ReturnDate IS NOT NULL AND R.ReturnHour IS NOT NULL AND R.StartDate IS NOT NULL AND R.StartHour IS NOT NULL
        ORDER BY
            R.RentID
    ";
    $stmt_rental_hours = oci_parse($conn, $sql_rental_hours);
    if (oci_execute($stmt_rental_hours)) {
        while ($row = oci_fetch_assoc($stmt_rental_hours)) {
            $rental_hours_data[] = [
                'RentID' => $row['RENTID'] ?? 'N/A',
                'TotalRentalHours' => (float)($row['TOTALRENTALHOURS'] ?? 0)
            ];
        }
    }
    oci_free_statement($stmt_rental_hours);

    // --- 4. Sales by Branch ---
    $sql_sales_by_branch = "
        SELECT
            B.BranchName,
            SUM(REC.ReceiptTotalAmount) AS TotalSales
        FROM
            RECEIPT REC
        JOIN
            RENTAL R ON REC.RentID = R.RentID
        JOIN
            BRANCH B ON R.BranchID = B.BranchID
        GROUP BY
            B.BranchName
        ORDER BY
            TotalSales DESC
    ";
    $stmt_sales_by_branch = oci_parse($conn, $sql_sales_by_branch);
    if (oci_execute($stmt_sales_by_branch)) {
        while ($row = oci_fetch_assoc($stmt_sales_by_branch)) {
            $sales_by_branch_data[$row['BRANCHNAME']] = (float)($row['TOTALSALES'] ?? 0);
        }
    }
    oci_free_statement($stmt_sales_by_branch);

    // --- 5. Total Sales for Each Car ---
    $sql_sales_by_car = "
        SELECT
            C.CarID,
            C.CarName,
            C.CarRegistrationNum,
            SUM(REC.ReceiptTotalAmount) AS TotalSales
        FROM
            RECEIPT REC
        JOIN
            RENTAL R ON REC.RentID = R.RentID
        JOIN
            RENTALDETAIL RD ON R.RentID = RD.RentID
        JOIN
            CAR C ON RD.CarID = C.CarID
        GROUP BY
            C.CarID,
            C.CarName,
            C.CarRegistrationNum
        ORDER BY
            TotalSales DESC
    ";
    $stmt_sales_by_car = oci_parse($conn, $sql_sales_by_car);
    if (oci_execute($stmt_sales_by_car)) {
        while ($row = oci_fetch_assoc($stmt_sales_by_car)) {
            $sales_by_car_data[] = [
                'CarName' => $row['CARNAME'] ?? 'N/A',
                'CarRegistrationNum' => $row['CARREGISTRATIONNUM'] ?? 'N/A',
                'TotalSales' => (float)($row['TOTALSALES'] ?? 0)
            ];
        }
    }
    oci_free_statement($stmt_sales_by_car);

    // --- 6. Projected Revenue for Next Month ---
    $sql_projected_revenue = "
        SELECT
            NVL(ROUND(AVG(MonthlySales.TotalSales), 2), 0) AS ProjectedRevenue
        FROM (
            SELECT
                TO_CHAR(ReceiptDate, 'MM-YYYY') AS SalesMonth,
                SUM(ReceiptTotalAmount) AS TotalSales
            FROM
                RECEIPT
            GROUP BY
                TO_CHAR(ReceiptDate, 'MM-YYYY')
        ) MonthlySales
    ";
    $stmt_projected_revenue = oci_parse($conn, $sql_projected_revenue);
    if (oci_execute($stmt_projected_revenue)) {
        $row = oci_fetch_assoc($stmt_projected_revenue);
        $projected_revenue = (float)($row['PROJECTEDREVENUE'] ?? 0);
    }
    oci_free_statement($stmt_projected_revenue);

    // --- 7. Total customer who paid by cash / online transfer / debit card / credit card. ---
    $sql_payment_method = "
        SELECT
            r.PaymentMethod,
            COUNT(DISTINCT rt.CustomerID) AS TotalCustomers
        FROM RECEIPT r
        JOIN RENTAL rt ON r.RentID = rt.RentID
        JOIN CUSTOMER c ON rt.CustomerID = c.UserID
        JOIN USERS u ON c.UserID = u.UserID
        WHERE u.UserCategory = 'Customer'
        GROUP BY r.PaymentMethod
        ORDER BY r.PaymentMethod
    ";
    $stmt_payment_method = oci_parse($conn, $sql_payment_method);
    if (oci_execute($stmt_payment_method)) {
        while ($row = oci_fetch_assoc($stmt_payment_method)) {
            $payment_method_data[$row['PAYMENTMETHOD']] = (int)($row['TOTALCUSTOMERS'] ?? 0);
        }
    }
    oci_free_statement($stmt_payment_method);

    // --- 8. Type of car that frequently used by customers. ---
    $sql_frequently_used_car_type = "
        SELECT
            ca.CarType,
            COUNT(*) AS FrequentlyUsedCount
        FROM RENTALDETAIL rd
        JOIN CAR ca ON rd.CarID = ca.CarID
        GROUP BY ca.CarType
        ORDER BY 2 DESC
    ";
    $stmt_frequently_used_car_type = oci_parse($conn, $sql_frequently_used_car_type);
    if (oci_execute($stmt_frequently_used_car_type)) {
        while ($row = oci_fetch_assoc($stmt_frequently_used_car_type)) {
            $frequently_used_car_type_data[$row['CARTYPE']] = (int)($row['FREQUENTLYUSEDCOUNT'] ?? 0);
        }
    }
    oci_free_statement($stmt_frequently_used_car_type);

    // --- 9. Total rentals assigned by each employee. ---
    $sql_rentals_by_employee = "
        SELECT
            u.UserName AS StaffName,
            u.PhoneNum,
            COUNT(rt.RentID) AS TotalRentalsAssigned
        FROM RENTAL rt
        JOIN STAFF s ON rt.StaffID = s.UserID
        JOIN USERS u ON s.UserID = u.UserID
        GROUP BY u.UserName, u.PhoneNum
        ORDER BY TotalRentalsAssigned DESC
    ";
    $stmt_rentals_by_employee = oci_parse($conn, $sql_rentals_by_employee);
    if (oci_execute($stmt_rentals_by_employee)) {
        while ($row = oci_fetch_assoc($stmt_rentals_by_employee)) {
            $rentals_by_employee_data[] = $row;
        }
    }
    oci_free_statement($stmt_rentals_by_employee);

    // --- 10. Reward points with tier (Detailed Table) - SQL Query REMOVED ---
    /*
    $sql_reward_points = "
        SELECT
            u.UserID,
            u.UserName,
            r.RentID,
            rd.Rate,
            rd.Quantity,
            (rd.Rate * rd.Quantity) AS TotalSpent,
            FLOOR(rd.Rate * rd.Quantity * 0.1) AS RewardPoints,
            CASE
                WHEN FLOOR(rd.Rate * rd.Quantity * 0.1) >= 100 THEN 'Gold'
                WHEN FLOOR(rd.Rate * rd.Quantity * 0.1) >= 50 THEN 'Silver'
                ELSE 'Bronze'
            END AS Tier
        FROM USERS u
        JOIN CUSTOMER c ON u.UserID = c.UserID
        JOIN RENTAL r ON r.CustomerID = c.UserID
        JOIN RENTALDETAIL rd ON r.RentID = rd.RentID
        WHERE u.UserCategory = 'Customer'
        ORDER BY RewardPoints DESC
    ";
    $stmt_reward_points = oci_parse($conn, $sql_reward_points);
    if (oci_execute($stmt_reward_points)) {
        while ($row = oci_fetch_assoc($stmt_reward_points)) {
            $reward_points_data[] = $row;
        }
    }
    oci_free_statement($stmt_reward_points);
    */

    // --- NEW: Number of Customers by Branch ---
    $sql_customers_by_branch = "
        SELECT
            B.BranchName,
            COUNT(DISTINCT R.CustomerID) AS NumberOfCustomers
        FROM
            RENTAL R
        JOIN
            BRANCH B ON R.BranchID = B.BranchID
        GROUP BY
            B.BranchName
        ORDER BY
            NumberOfCustomers DESC
    ";
    $stmt_customers_by_branch = oci_parse($conn, $sql_customers_by_branch);
    if (oci_execute($stmt_customers_by_branch)) {
        while ($row = oci_fetch_assoc($stmt_customers_by_branch)) {
            $customers_by_branch_data[$row['BRANCHNAME']] = (int)($row['NUMBEROFCUSTOMERS'] ?? 0);
        }
    }
    oci_free_statement($stmt_customers_by_branch);

    // --- NEW: Number of Rentals per Customer (Top N Customers) ---
    $sql_rentals_per_customer = "
        SELECT
            U.UserName AS CustomerName,
            COUNT(R.RentID) AS NumberOfRentals
        FROM
            RENTAL R
        JOIN
            USERS U ON R.CustomerID = U.UserID
        WHERE
            U.UserCategory = 'Customer'
        GROUP BY
            U.UserName
        ORDER BY
            NumberOfRentals DESC
        FETCH FIRST 3 ROWS ONLY
    ";
    $stmt_rentals_per_customer = oci_parse($conn, $sql_rentals_per_customer);
    if (oci_execute($stmt_rentals_per_customer)) {
        while ($row = oci_fetch_assoc($stmt_rentals_per_customer)) {
            $rentals_per_customer_data[] = $row;
        }
    }
    oci_free_statement($stmt_rentals_per_customer);

    // --- NEW: Staff Status Distribution ---
    $sql_staff_status = "
        SELECT
            NVL(Status, 'Active') AS StaffStatus,
            COUNT(UserID) AS NumberOfStaff
        FROM
            STAFF
        GROUP BY
            NVL(Status, 'Active')
        ORDER BY
            NumberOfStaff DESC
    ";
    $stmt_staff_status = oci_parse($conn, $sql_staff_status);
    if (oci_execute($stmt_staff_status)) {
        while ($row = oci_fetch_assoc($stmt_staff_status)) {
            $staff_status_data[$row['STAFFSTATUS']] = (int)($row['NUMBEROFSTAFF'] ?? 0);
        }
    }
    oci_free_statement($stmt_staff_status);

    // --- NEW: Number of Cars per Branch ---
    $sql_cars_per_branch = "
        SELECT
            B.BranchName,
            COUNT(C.CarID) AS NumberOfCars
        FROM
            CAR C
        JOIN
            BRANCH B ON C.BranchID = B.BranchID
        GROUP BY
            B.BranchName
        ORDER BY
            NumberOfCars DESC
    ";
    $stmt_cars_per_branch = oci_parse($conn, $sql_cars_per_branch);
    if (oci_execute($stmt_cars_per_branch)) {
        while ($row = oci_fetch_assoc($stmt_cars_per_branch)) {
            $cars_per_branch_data[$row['BRANCHNAME']] = (int)($row['NUMBEROFCARS'] ?? 0);
        }
    }
    oci_free_statement($stmt_cars_per_branch);

    // --- NEW: Rental Type Distribution ---
    $sql_rental_type = "
        SELECT
            RentType,
            COUNT(RentID) AS NumberOfRentals
        FROM
            RENTAL
        GROUP BY
            RentType
        ORDER BY
            NumberOfRentals DESC
    ";
    $stmt_rental_type = oci_parse($conn, $sql_rental_type);
    if (oci_execute($stmt_rental_type)) {
        while ($row = oci_fetch_assoc($stmt_rental_type)) {
            $rental_type_data[$row['RENTTYPE']] = (int)($row['NUMBEROFRENTALS'] ?? 0);
        }
    }
    oci_free_statement($stmt_rental_type);

    // --- NEW: New Customers Acquired by Month ---
    $sql_new_customers = "
        SELECT
            TO_CHAR(first_rental_date, 'YYYY-MM') AS AcquisitionMonth,
            COUNT(*) AS NewCustomersCount
        FROM (
            SELECT
                CustomerID,
                MIN(RentDate) AS first_rental_date
            FROM
                RENTAL
            GROUP BY
                CustomerID
        ) sub
        GROUP BY
            TO_CHAR(first_rental_date, 'YYYY-MM')
        ORDER BY
            AcquisitionMonth
    ";
    $stmt_new_customers = oci_parse($conn, $sql_new_customers);
    if (oci_execute($stmt_new_customers)) {
        while ($row = oci_fetch_assoc($stmt_new_customers)) {
            $new_customers_data[$row['ACQUISITIONMONTH']] = (int)($row['NEWCUSTOMERSCOUNT'] ?? 0);
        }
    }
    oci_free_statement($stmt_new_customers);

    // --- NEW: Staff Count by Position ---
    $sql_staff_by_position = "
        SELECT
            Position,
            COUNT(UserID) AS NumberOfStaff
        FROM
            STAFF
        GROUP BY
            Position
        ORDER BY
            NumberOfStaff DESC
    ";
    $stmt_staff_by_position = oci_parse($conn, $sql_staff_by_position);
    if (oci_execute($stmt_staff_by_position)) {
        while ($row = oci_fetch_assoc($stmt_staff_by_position)) {
            $staff_by_position_data[$row['POSITION']] = (int)($row['NUMBEROFSTAFF'] ?? 0);
        }
    }
    oci_free_statement($stmt_staff_by_position);

    // --- NEW: Monthly Rental Count by Branch ---
    $sql_monthly_rentals_by_branch = "
        SELECT
            TO_CHAR(R.RentDate, 'YYYY-MM') AS RentalMonth,
            B.BranchName,
            COUNT(R.RentID) AS NumberOfRentals
        FROM
            RENTAL R
        JOIN
            BRANCH B ON R.BranchID = B.BranchID
        GROUP BY
            TO_CHAR(R.RentDate, 'YYYY-MM'),
            B.BranchName
        ORDER BY
            RentalMonth,
            B.BranchName
    ";
    $stmt_monthly_rentals_by_branch = oci_parse($conn, $sql_monthly_rentals_by_branch);
    if (oci_execute($stmt_monthly_rentals_by_branch)) {
        while ($row = oci_fetch_assoc($stmt_monthly_rentals_by_branch)) {
            $monthly_rentals_by_branch_raw[] = $row;
        }
    }
    oci_free_statement($stmt_monthly_rentals_by_branch);


    oci_close($conn);
}

// Prepare data for Chart.js
// Daily Sales Chart Data
ksort($daily_sales_summary); // Ensure sorted by date
$daily_sales_labels = array_keys($daily_sales_summary);
$daily_sales_values = array_values($daily_sales_summary);

// Monthly Sales Chart Data
$monthly_sales_labels = array_keys($monthly_sales_summary);
$monthly_sales_values = array_values($monthly_sales_summary);

// Rental Hours Chart
$rental_hours_labels = array_column($rental_hours_data, 'RentID');
$rental_hours_values = array_column($rental_hours_data, 'TotalRentalHours');

// Sales by Branch Chart
$sales_by_branch_labels = array_keys($sales_by_branch_data);
$sales_by_branch_values = array_values($sales_by_branch_data);

// Sales by Car Chart
$sales_by_car_labels = [];
foreach ($sales_by_car_data as $car_sale) {
    // Extract the last word of CarName (e.g., "Alza" from "Perodua Alza")
    $car_name_parts = explode(' ', $car_sale['CarName'] ?? '');
    $short_car_name = end($car_name_parts);
    $sales_by_car_labels[] = $short_car_name . ' (' . ($car_sale['CarRegistrationNum'] ?? 'N/A') . ')';
}
$sales_by_car_values = array_column($sales_by_car_data, 'TotalSales');

// Payment Method Chart
$payment_method_labels = array_keys($payment_method_data);
$payment_method_values = array_values($payment_method_data);

// Frequently Used Car Type Chart
$frequently_used_car_type_labels = array_keys($frequently_used_car_type_data);
$frequently_used_car_type_values = array_values($frequently_used_car_type_data);

// Total Rentals Assigned by Employee Chart
$rentals_by_employee_labels = array_column($rentals_by_employee_data, 'STAFFNAME');
$rentals_by_employee_values = array_column($rentals_by_employee_data, 'TOTALRENTALSASSIGNED');

// Reward Points Distribution by Tier for Chart - REMOVED
/*
$reward_points_tier_summary = [];
foreach ($reward_points_data as $rp) {
    $tier = $rp['TIER'] ?? 'Unknown Tier';
    if (!isset($reward_points_tier_summary[$tier])) {
        $reward_points_tier_summary[$tier] = 0;
    }
    $reward_points_tier_summary[$tier]++;
}
$json_reward_points_tier_labels = json_encode(array_keys($reward_points_tier_summary));
$json_reward_points_tier_values = json_encode(array_values($reward_points_tier_summary));
*/

// NEW: Customers by Branch Chart Data
$customers_by_branch_labels = array_keys($customers_by_branch_data);
$customers_by_branch_values = array_values($customers_by_branch_data);

// NEW: Rentals per Customer Chart Data
$rentals_per_customer_labels = array_column($rentals_per_customer_data, 'CUSTOMERNAME');
$rentals_per_customer_values = array_column($rentals_per_customer_data, 'NUMBEROFRENTALS');

// NEW: Staff Status Distribution Chart Data
$staff_status_labels = array_keys($staff_status_data);
$staff_status_values = array_values($staff_status_data);

// NEW: Cars per Branch Chart Data
$cars_per_branch_labels = array_keys($cars_per_branch_data);
$cars_per_branch_values = array_values($cars_per_branch_data);

// NEW: Rental Type Distribution Chart Data
$rental_type_labels = array_keys($rental_type_data);
$rental_type_values = array_values($rental_type_data);

// NEW: New Customers Acquired by Month Chart Data
ksort($new_customers_data); // Sort by month
$new_customers_labels = array_keys($new_customers_data);
$new_customers_values = array_values($new_customers_data);

// NEW: Staff Count by Position Chart Data
$staff_by_position_labels = array_keys($staff_by_position_data);
$staff_by_position_values = array_values($staff_by_position_data);

// NEW: Monthly Rental Count by Branch (prepare for multi-line chart)
$monthly_rentals_branches = [];
$monthly_rentals_months = [];
foreach ($monthly_rentals_by_branch_raw as $row) {
    $month = $row['RENTALMONTH'];
    $branch = $row['BRANCHNAME'];
    $count = (int)($row['NUMBEROFRENTALS'] ?? 0);

    if (!in_array($month, $monthly_rentals_months)) {
        $monthly_rentals_months[] = $month;
    }
    if (!isset($monthly_rentals_branches[$branch])) {
        $monthly_rentals_branches[$branch] = [];
    }
    $monthly_rentals_branches[$branch][$month] = $count;
}
sort($monthly_rentals_months); // Ensure months are sorted
$monthly_rentals_datasets = [];
foreach ($monthly_rentals_branches as $branch => $data) {
    $dataset_data = [];
    foreach ($monthly_rentals_months as $month) {
        $dataset_data[] = $data[$month] ?? 0; // Fill with 0 if no data for a month
    }
    $monthly_rentals_datasets[] = [
        'label' => $branch,
        'data' => $dataset_data,
        'fill' => false,
        'tension' => 0.3
    ];
}

// Convert PHP arrays to JSON for JavaScript
$json_daily_sales_labels = json_encode($daily_sales_labels);
$json_daily_sales_values = json_encode($daily_sales_values);

$json_monthly_sales_labels = json_encode($monthly_sales_labels);
$json_monthly_sales_values = json_encode($monthly_sales_values);

$json_rental_hours_labels = json_encode($rental_hours_labels);
$json_rental_hours_values = json_encode($rental_hours_values);

$json_sales_by_branch_labels = json_encode($sales_by_branch_labels);
$json_sales_by_branch_values = json_encode($sales_by_branch_values);

$json_sales_by_car_labels = json_encode($sales_by_car_labels);
$json_sales_by_car_values = json_encode($sales_by_car_values);

$json_payment_method_labels = json_encode($payment_method_labels);
$json_payment_method_values = json_encode($payment_method_values);

$json_frequently_used_car_type_labels = json_encode($frequently_used_car_type_labels);
$json_frequently_used_car_type_values = json_encode($frequently_used_car_type_values);

$json_rentals_by_employee_chart_data = json_encode($rentals_by_employee_data);

// $json_reward_points_data = json_encode($reward_points_data); // For Reward Points table - REMOVED

// NEW: JSON encoding for new charts
$json_customers_by_branch_labels = json_encode($customers_by_branch_labels);
$json_customers_by_branch_values = json_encode($customers_by_branch_values);

$json_rentals_per_customer_labels = json_encode($rentals_per_customer_labels);
$json_rentals_per_customer_values = json_encode($rentals_per_customer_values);

$json_staff_status_labels = json_encode($staff_status_labels);
$json_staff_status_values = json_encode($staff_status_values);

$json_cars_per_branch_labels = json_encode($cars_per_branch_labels);
$json_cars_per_branch_values = json_encode($cars_per_branch_values);

$json_rental_type_labels = json_encode($rental_type_labels);
$json_rental_type_values = json_encode($rental_type_values);

$json_new_customers_labels = json_encode($new_customers_labels);
$json_new_customers_values = json_encode($new_customers_values);

$json_staff_by_position_labels = json_encode($staff_by_position_labels);
$json_staff_by_position_values = json_encode($staff_by_position_values);

$json_monthly_rentals_months = json_encode($monthly_rentals_months);
$json_monthly_rentals_datasets = json_encode($monthly_rentals_datasets);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Report - Klezcar</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; background-color: rgb(222, 237, 255); }
        .card-shadow { box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1); }
        th, td { white-space: nowrap; }
        .receipt-link {
            color: #2563eb; /* Tailwind blue-600 */
            text-decoration: underline;
            font-weight: 500;
        }
        .receipt-link:hover {
            color: #1d4ed8; /* Tailwind blue-700 */
        }
        .chart-container {
            position: relative;
            height: 40vh;
            width: 80vw;
            margin: auto;
            margin-bottom: 2rem;
        }
        .report-section {
            background-color: white;
            padding: 2rem;
            border-radius: 0.75rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            margin-bottom: 2rem;
        }
        .report-title {
            font-family: Arial Black;
            font-size: 2.25rem; /* text-4xl */
            color: #0b1d3d;
            text-shadow: 1px 1px #000;
            text-align: center;
            margin-bottom: 1.5rem;
        }
        .report-subtitle {
            font-size: 1.5rem; /* text-2xl */
            font-weight: bold;
            color: #0b1d3d;
            margin-bottom: 1rem;
            text-align: center;
        }
        .projected-revenue-box {
            background-color: #e0f2fe; /* Light blue */
            border: 1px solid #90cdf4;
            padding: 1.5rem;
            border-radius: 0.5rem;
            text-align: center;
            margin-top: 1rem;
            margin-bottom: 2rem;
        }
        .projected-revenue-amount {
            font-size: 3rem; /* text-5xl */
            font-weight: bold;
            color: #0b1d3d;
        }
        .projected-revenue-label {
            font-size: 1.25rem; /* text-xl */
            color: #374151;
        }
        .chart-controls {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .chart-controls select {
            padding: 0.5rem 1rem;
            border-radius: 0.375rem;
            border: 1px solid #d1d5db;
            background-color: #f9fafb;
            font-size: 1rem;
            cursor: pointer;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col">

    <nav class="bg-[#0b1d3d] p-4 shadow-lg rounded-b-lg">
        <div class="container mx-auto flex justify-between items-center">
            <div class="flex items-center">
                <a href="customer_homepage.php">
                    <img src="images/logoss.png" alt="Logo" class="w-15 h-15">
                </a>
            </div>
            <div class="flex items-center space-x-6">
                <a href="staff_homepage.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Dashboard
                </a>
                <a href="staff_profile.php" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Profile
                </a>
                <a href="#" onclick="openContactModal()" class="text-white hover:text-blue-200 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Contact
                </a>
                <button onclick="handleLogout()" class="text-white hover:text-red-300 font-bold text-2xl transition duration-300 ease-in-out transform hover:scale-110 rounded-md px-4 py-3 hover:text-shadow-lg">
                    Log Out
                </button>
            </div>
        </div>
    </nav>

    <main class="flex-grow p-10 transition-all duration-300">
        <div class="text-center mb-8">
            <h3 class="report-title"
                onmouseover="this.style.textShadow='0 0 5px #0b1d3d'; this.style.color='#ffffff'"
                onmouseout="this.style.textShadow='1px 1px #000'; this.style.color='#0b1d3d'">
                Car Rental Sales Report
            </h3>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Projected Revenue for Next Month</h2>
            <div class="projected-revenue-box">
                <p class="projected-revenue-amount">RM <?= number_format($projected_revenue, 2) ?></p>
                <p class="projected-revenue-label">Based on average monthly sales</p>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <div class="chart-controls">
                <label for="salesViewSelect" class="font-semibold text-gray-700">View Sales By:</label>
                <select id="salesViewSelect">
                    <option value="monthly">Monthly Sales</option>
                    <option value="daily">Daily Sales</option>
                </select>
            </div>
            <h2 class="report-subtitle" id="combinedSalesChartTitle">Total Sales by Month</h2>
            <div class="chart-container">
                <canvas id="combinedSalesChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Total Hours of Rental per Car</h2>
            <div class="chart-container">
                <canvas id="rentalHoursChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Total Sales by Branch</h2>
            <div class="chart-container">
                <canvas id="salesByBranchChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Total Sales for Each Car</h2>
            <div class="chart-container">
                <canvas id="salesByCarChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Customers That Paid by Each Payment Method</h2>
            <div class="chart-container" style="height: 50vh; width: 50vw;"> <canvas id="paymentMethodChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Type of Car Frequently Used</h2>
            <div class="chart-container">
                <canvas id="frequentlyUsedCarTypeChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Rentals Assigned for Each Employee</h2>
            <div class="chart-container">
                <canvas id="rentalsByEmployeeChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Customers by Branch</h2>
            <div class="chart-container">
                <canvas id="customersByBranchChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Top 3 Customers by Number of Rentals</h2>
            <div class="chart-container">
                <canvas id="rentalsPerCustomerChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Staff by Status</h2>
            <div class="chart-container" style="height: 50vh; width: 50vw;">
                <canvas id="staffStatusChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Cars per Branch</h2>
            <div class="chart-container">
                <canvas id="carsPerBranchChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of Rentals Based on Rental Type</h2>
            <div class="chart-container" style="height: 50vh; width: 50vw;">
                <canvas id="rentalTypeChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Number of New Customers Acquired by Month</h2>
            <div class="chart-container">
                <canvas id="newCustomersChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Staff Count by Position</h2>
            <div class="chart-container" style="height: 50vh; width: 50vw;">
                <canvas id="staffByPositionChart"></canvas>
            </div>
        </div>

        <div class="container mx-auto report-section">
            <h2 class="report-subtitle">Monthly Rental Count by Branch</h2>
            <div class="chart-container">
                <canvas id="monthlyRentalsByBranchChart"></canvas>
            </div>
        </div>

        </main>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const monthlySalesLabels = <?php echo $json_monthly_sales_labels; ?>;
            const monthlySalesValues = <?php echo $json_monthly_sales_values; ?>;
            const dailySalesLabels = <?php echo $json_daily_sales_labels; ?>;
            const dailySalesValues = <?php echo $json_daily_sales_values; ?>;

            const salesViewSelect = document.getElementById('salesViewSelect');
            const combinedSalesChartTitle = document.getElementById('combinedSalesChartTitle');
            const combinedSalesCtx = document.getElementById('combinedSalesChart').getContext('2d');

            let salesChart; // Declare chart variable globally to update it

            function updateSalesChart(viewType) {
                let labels, data, title;
                if (viewType === 'monthly') {
                    labels = monthlySalesLabels;
                    data = monthlySalesValues;
                    title = 'Total Sales by Month';
                } else { // daily
                    labels = dailySalesLabels;
                    data = dailySalesValues;
                    title = 'Total Sales by Day';
                }

                combinedSalesChartTitle.innerText = title;

                if (salesChart) {
                    salesChart.data.labels = labels;
                    salesChart.data.datasets[0].data = data;
                    salesChart.options.scales.x.title.text = (viewType === 'monthly' ? 'Month' : 'Date');
                    // IMPORTANT FIX: Update the Chart.js internal title option
                    salesChart.options.plugins.title.text = title;
                    salesChart.update();
                } else {
                    salesChart = new Chart(combinedSalesCtx, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Total Sales Amount (RM)',
                                data: data,
                                backgroundColor: 'rgba(11, 29, 61, 0.6)',
                                borderColor: 'rgba(11, 29, 61, 1)',
                                borderWidth: 2,
                                tension: 0.3,
                                fill: false
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { display: true },
                                tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': RM' + context.parsed.y.toFixed(2); } } },
                                title: {
                                    display: true,
                                    text: title, // Set initial title here
                                    font: { size: 18, weight: 'bold' }
                                }
                            },
                            scales: {
                                y: { beginAtZero: true, title: { display: true, text: 'Total Sales Amount (RM)' } },
                                x: { title: { display: true, text: (viewType === 'monthly' ? 'Month' : 'Date') } }
                            }
                        }
                    });
                }
            }

            // Initial chart load (default to monthly)
            updateSalesChart('monthly');

            // Event listener for dropdown change
            salesViewSelect.addEventListener('change', function() {
                updateSalesChart(this.value);
            });


            // Rental Hours Chart
            const rentalHoursCtx = document.getElementById('rentalHoursChart').getContext('2d');
            new Chart(rentalHoursCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_rental_hours_labels; ?>,
                    datasets: [{
                        label: 'Total Rental Hours',
                        data: <?php echo $json_rental_hours_values; ?>,
                        backgroundColor: 'rgba(75, 192, 192, 0.6)',
                        borderColor: 'rgba(75, 192, 192, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Hours' } },
                        x: { title: { display: true, text: 'Cars' } }
                    },
                    plugins: { legend: { display: true }, tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': ' + context.parsed.y.toFixed(2) + ' hours'; } } } }
                }
            });

            // Sales by Branch Chart
            const salesByBranchCtx = document.getElementById('salesByBranchChart').getContext('2d');
            new Chart(salesByBranchCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_sales_by_branch_labels; ?>,
                    datasets: [{
                        label: 'Total Sales (RM)',
                        data: <?php echo $json_sales_by_branch_values; ?>,
                        backgroundColor: 'rgba(153, 102, 255, 0.6)',
                        borderColor: 'rgba(153, 102, 255, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Total Sales Amount (RM)' } },
                        x: { title: { display: true, text: 'Branch Name' } }
                    },
                    plugins: { legend: { display: true }, tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': RM' + context.parsed.y.toFixed(2); } } } }
                }
            });

            // Sales by Car Chart
            const salesByCarCtx = document.getElementById('salesByCarChart').getContext('2d');
            new Chart(salesByCarCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_sales_by_car_labels; ?>,
                    datasets: [{
                        label: 'Total Sales (RM)',
                        data: <?php echo $json_sales_by_car_values; ?>,
                        // Reverted to a single color for all bars
                        backgroundColor: 'rgba(255, 159, 64, 0.6)',
                        borderColor: 'rgba(255, 159, 64, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Total Sales Amount (RM)' } },
                        x: {
                            title: { display: true, text: 'Car Model (Registration No.)' }, // Updated title
                            ticks: {
                                autoSkip: false,
                                maxRotation: 90,
                                minRotation: 90
                            }
                        }
                    },
                    plugins: { legend: { display: true }, tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': RM' + context.parsed.y.toFixed(2); } } } }
                }
            });

            // Payment Method Chart
            const paymentMethodCtx = document.getElementById('paymentMethodChart').getContext('2d');
            new Chart(paymentMethodCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo $json_payment_method_labels; ?>,
                    datasets: [{
                        label: 'Total Customers',
                        data: <?php echo $json_payment_method_values; ?>,
                        backgroundColor: [
                            'rgba(255, 99, 132, 0.6)', // Red
                            'rgba(54, 162, 235, 0.6)', // Blue
                            'rgba(255, 206, 86, 0.6)', // Yellow
                            'rgba(75, 192, 192, 0.6)',  // Green
                            'rgba(151, 161, 159, 0.6)'  // Gray
                        ],
                        borderColor: [
                            'rgba(255, 99, 132, 1)',
                            'rgba(54, 162, 235, 1)',
                            'rgba(255, 206, 86, 1)',
                            'rgba(75, 192, 192, 1)',
                            'rgba(96, 99, 99, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        tooltip: { callbacks: { label: function(context) {
                            let label = context.label || '';
                            if (label) label += ': ';
                            if (context.parsed !== null) label += context.parsed;
                            return label;
                        } } }
                    }
                }
            });

            // Frequently Used Car Type Chart
            const frequentlyUsedCarTypeCtx = document.getElementById('frequentlyUsedCarTypeChart').getContext('2d');
            new Chart(frequentlyUsedCarTypeCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_frequently_used_car_type_labels; ?>,
                    datasets: [{
                        label: 'Number of Rentals',
                        data: <?php echo $json_frequently_used_car_type_values; ?>,
                        backgroundColor: 'rgba(54, 162, 235, 0.6)', // Blue
                        borderColor: 'rgba(54, 162, 235, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Rentals' } },
                        x: { title: { display: true, text: 'Car Type' } }
                    },
                    plugins: { legend: { display: true }, tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': ' + context.parsed.y; } } } }
                }
            });

            // Total Rentals Assigned by Employee Chart
            const rentalsByEmployeeCtx = document.getElementById('rentalsByEmployeeChart').getContext('2d');
            const rentalsByEmployeeData = <?php echo $json_rentals_by_employee_chart_data; ?>;

            // Prepare labels and values from the fetched data
            const employeeLabels = rentalsByEmployeeData.map(item => item.STAFFNAME); // Removed BranchName
            const employeeValues = rentalsByEmployeeData.map(item => item.TOTALRENTALSASSIGNED);

            new Chart(rentalsByEmployeeCtx, {
                type: 'bar',
                data: {
                    labels: employeeLabels,
                    datasets: [{
                        label: 'Total Rentals Assigned',
                        data: employeeValues,
                        backgroundColor: 'rgba(255, 99, 132, 0.6)', // Red
                        borderColor: 'rgba(255, 99, 132, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Rentals' } },
                        x: {
                            title: { display: true, text: 'Employee Name' }, // Updated title
                            ticks: {
                                autoSkip: false,
                                maxRotation: 90,
                                minRotation: 90
                            }
                        }
                    },
                    plugins: { legend: { display: true }, tooltip: { callbacks: { label: function(context) { return context.dataset.label + ': ' + context.parsed.y; } } } }
                }
            });

            // Reward Points Distribution by Tier Chart - REMOVED
            /*
            const rewardPointsTierCtx = document.getElementById('rewardPointsTierChart').getContext('2d');
            new Chart(rewardPointsTierCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo $json_reward_points_tier_labels; ?>,
                    datasets: [{
                        label: 'Number of Customers',
                        data: <?php echo $json_reward_points_tier_values; ?>,
                        backgroundColor: [
                            'rgba(255, 206, 86, 0.6)', // Gold (Yellow)
                            'rgba(192, 192, 192, 0.6)', // Silver (Grey)
                            'rgba(165, 42, 42, 0.6)' // Bronze (Brown)
                        ],
                        borderColor: [
                            'rgba(255, 206, 86, 1)',
                            'rgba(192, 192, 192, 1)',
                            'rgba(165, 42, 42, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        tooltip: { callbacks: { label: function(context) {
                            let label = context.label || '';
                            if (label) label += ': ';
                            if (context.parsed !== null) label += context.parsed;
                            return label;
                        } } }
                    }
                }
            });
            */

            // NEW: Customers by Branch Chart
            const customersByBranchCtx = document.getElementById('customersByBranchChart').getContext('2d');
            new Chart(customersByBranchCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_customers_by_branch_labels; ?>,
                    datasets: [{
                        label: 'Number of Unique Customers',
                        data: <?php echo $json_customers_by_branch_values; ?>,
                        backgroundColor: 'rgba(75, 192, 192, 0.6)', // Teal
                        borderColor: 'rgba(75, 192, 192, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Customers' } },
                        x: { title: { display: true, text: 'Branch Name' } }
                    },
                    plugins: { legend: { display: true } }
                }
            });

            // NEW: Rentals per Customer Chart
            const rentalsPerCustomerCtx = document.getElementById('rentalsPerCustomerChart').getContext('2d');
            new Chart(rentalsPerCustomerCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_rentals_per_customer_labels; ?>,
                    datasets: [{
                        label: 'Number of Rentals',
                        data: <?php echo $json_rentals_per_customer_values; ?>,
                        backgroundColor: 'rgba(153, 102, 255, 0.6)', // Purple
                        borderColor: 'rgba(153, 102, 255, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Rentals' } },
                        x: { title: { display: true, text: 'Customer Name' }, ticks: { autoSkip: false, maxRotation: 45, minRotation: 45 } }
                    },
                    plugins: { legend: { display: true } }
                }
            });

            // NEW: Staff Status Distribution Chart
            const staffStatusCtx = document.getElementById('staffStatusChart').getContext('2d');
            new Chart(staffStatusCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo $json_staff_status_labels; ?>,
                    datasets: [{
                        label: 'Number of Staff',
                        data: <?php echo $json_staff_status_values; ?>,
                        backgroundColor: [
                            'rgba(255, 99, 132, 0.6)', // Red
                            'rgba(54, 162, 235, 0.6)', // Blue
                            'rgba(255, 206, 86, 0.6)'  // Yellow
                        ],
                        borderColor: [
                            'rgba(255, 99, 132, 1)',
                            'rgba(54, 162, 235, 1)',
                            'rgba(255, 206, 86, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        tooltip: { callbacks: { label: function(context) {
                            let label = context.label || '';
                            if (label) label += ': ';
                            if (context.parsed !== null) label += context.parsed;
                            return label;
                        } } }
                    }
                }
            });

            // NEW: Number of Cars per Branch Chart
            const carsPerBranchCtx = document.getElementById('carsPerBranchChart').getContext('2d');
            new Chart(carsPerBranchCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo $json_cars_per_branch_labels; ?>,
                    datasets: [{
                        label: 'Number of Cars',
                        data: <?php echo $json_cars_per_branch_values; ?>,
                        backgroundColor: 'rgba(255, 159, 64, 0.6)', // Orange
                        borderColor: 'rgba(255, 159, 64, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Cars' } },
                        x: { title: { display: true, text: 'Branch Name' } }
                    },
                    plugins: { legend: { display: true } }
                }
            });

            // NEW: Rental Type Distribution Chart
            const rentalTypeCtx = document.getElementById('rentalTypeChart').getContext('2d');
            new Chart(rentalTypeCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo $json_rental_type_labels; ?>,
                    datasets: [{
                        label: 'Number of Rentals',
                        data: <?php echo $json_rental_type_values; ?>,
                        backgroundColor: [
                            'rgba(75, 192, 192, 0.6)', // Green
                            'rgba(54, 162, 235, 0.6)'  // Blue
                        ],
                        borderColor: [
                            'rgba(75, 192, 192, 1)',
                            'rgba(54, 162, 235, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        tooltip: { callbacks: { label: function(context) {
                            let label = context.label || '';
                            if (label) label += ': ';
                            if (context.parsed !== null) label += context.parsed;
                            return label;
                        } } }
                    }
                }
            });

            // NEW: New Customers Acquired by Month Chart
            const newCustomersCtx = document.getElementById('newCustomersChart').getContext('2d');
            new Chart(newCustomersCtx, {
                type: 'line',
                data: {
                    labels: <?php echo $json_new_customers_labels; ?>,
                    datasets: [{
                        label: 'New Customers Acquired',
                        data: <?php echo $json_new_customers_values; ?>,
                        backgroundColor: 'rgba(255, 99, 132, 0.6)', // Red
                        borderColor: 'rgba(255, 99, 132, 1)',
                        borderWidth: 2,
                        tension: 0.3,
                        fill: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of New Customers' } },
                        x: { title: { display: true, text: 'Month' } }
                    },
                    plugins: { legend: { display: true } }
                }
            });

            // NEW: Staff Count by Position Chart
            const staffByPositionCtx = document.getElementById('staffByPositionChart').getContext('2d');
            new Chart(staffByPositionCtx, {
                type: 'pie',
                data: {
                    labels: <?php echo $json_staff_by_position_labels; ?>,
                    datasets: [{
                        label: 'Number of Staff',
                        data: <?php echo $json_staff_by_position_values; ?>,
                        backgroundColor: [
                            'rgba(255, 206, 86, 0.6)',  // Yellow
                            'rgba(75, 192, 192, 0.6)',  // Green
                            'rgba(153, 102, 255, 0.6)'  // Purple
                        ],
                        borderColor: [
                            'rgba(255, 206, 86, 1)',
                            'rgba(75, 192, 192, 1)',
                            'rgba(153, 102, 255, 1)'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        tooltip: { callbacks: { label: function(context) {
                            let label = context.label || '';
                            if (label) label += ': ';
                            if (context.parsed !== null) label += context.parsed;
                            return label;
                        } } }
                    }
                }
            });

            // NEW: Monthly Rental Count by Branch Chart
            const monthlyRentalsByBranchCtx = document.getElementById('monthlyRentalsByBranchChart').getContext('2d');
            new Chart(monthlyRentalsByBranchCtx, {
                type: 'line',
                data: {
                    labels: <?php echo $json_monthly_rentals_months; ?>,
                    datasets: <?php echo $json_monthly_rentals_datasets; ?>.map(dataset => ({
                        ...dataset,
                        // Assign random colors for each branch line
                        borderColor: `hsl(${Math.random() * 360}, 70%, 50%)`,
                        backgroundColor: `hsla(${Math.random() * 360}, 70%, 50%, 0.2)`,
                        borderWidth: 2,
                        tension: 0.3,
                        fill: false
                    }))
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Number of Rentals' } },
                        x: { title: { display: true, text: 'Month' } }
                    },
                    plugins: { legend: { display: true } }
                }
            });

        });


        // Handle Log Out button click
        function handleLogout() {
            if (confirm("Are you sure you want to log out?")) {
                window.location.href = 'logout_user.php';
            }
        }
    </script>
</body>
</html>