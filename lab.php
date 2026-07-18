<?php
// --- Database Configuration ---
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'electricity';

// Connect to MySQL server (without selecting a DB initially)
$conn = @new mysqli($db_host, $db_user, $db_pass);

$db_connected = false;
$db_error = '';

if ($conn->connect_error) {
    $db_error = "MySQL Connection failed: " . $conn->connect_error;
} else {
    // Automatically create database if it doesn't exist
    $create_db_query = "CREATE DATABASE IF NOT EXISTS `$db_name`";
    if ($conn->query($create_db_query)) {
        // Select the database
        if ($conn->select_db($db_name)) {
            $db_connected = true;
            
            // Automatically create table if it doesn't exist (with bill_month)
            $table_query = "CREATE TABLE IF NOT EXISTS bills (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                address VARCHAR(255) NOT NULL,
                bill_month VARCHAR(20) NOT NULL,
                units FLOAT NOT NULL,
                bill_amount FLOAT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )";
            if ($conn->query($table_query)) {
                // Ensure bill_month column exists if table was previously created without it
                $check_col = $conn->query("SHOW COLUMNS FROM `bills` LIKE 'bill_month'");
                if ($check_col && $check_col->num_rows == 0) {
                    $conn->query("ALTER TABLE `bills` ADD `bill_month` VARCHAR(20) NOT NULL AFTER `address`");
                }
            } else {
                $db_error = "Table creation failed: " . $conn->error;
            }
        } else {
            $db_error = "Failed to select database '$db_name'.";
        }
    } else {
        $db_error = "Failed to create database: " . $conn->error;
    }
}

$result = null;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name = $_POST['name'];
    $address = $_POST['address'];
    $month = $_POST['month'];
    $units = floatval($_POST['units']);

    // Calculate Bill
    $bill = 0;
    if ($units <= 50) {
        $bill = $units * 3.5;
    } elseif ($units <= 150) {
        $bill = (50 * 3.5) + ($units - 50) * 4;
    } elseif ($units <= 250) {
        $bill = (50 * 3.5) + (100 * 4) + ($units - 150) * 5.2;
    } else {
        $bill = (50 * 3.5) + (100 * 4) + (100 * 5.2) + ($units - 250) * 6.5;
    }

    $result = [
        'name' => htmlspecialchars($name),
        'address' => htmlspecialchars($address),
        'month' => htmlspecialchars($month),
        'units' => $units,
        'bill' => $bill
    ];

    // Save to Database
    if ($db_connected) {
        $stmt = $conn->prepare("INSERT INTO bills (name, address, bill_month, units, bill_amount) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("sssdd", $name, $address, $month, $units, $bill);
            if (!$stmt->execute()) {
                $db_error = "Database insert failed: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $db_error = "Failed to prepare query: " . $conn->error;
        }
    }
}

// Fetch recent bills to display
$recent_bills = [];
if ($db_connected) {
    $fetch_query = "SELECT * FROM bills ORDER BY id DESC LIMIT 5";
    $fetch_result = $conn->query($fetch_query);
    if ($fetch_result) {
        while ($row = $fetch_result->fetch_assoc()) {
            $recent_bills[] = $row;
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Electricity Bill Calculator</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background-color: #f3f4f6;
            color: #1f2937;
            margin: 0;
            padding: 40px 20px;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 20px;
        }
        .container {
            background: #ffffff;
            padding: 25px;
            border-radius: 6px;
            border: 1px solid #e5e7eb;
            width: 100%;
            max-width: 400px;
        }
        h2 {
            margin: 0 0 20px 0;
            font-size: 18px;
            font-weight: 600;
            color: #111827;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 6px;
            font-weight: 500;
            font-size: 13px;
        }
        input[type="text"],
        input[type="number"],
        select {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #d1d5db;
            border-radius: 4px;
            font-size: 14px;
            box-sizing: border-box;
            background-color: #ffffff;
        }
        input[type="text"]:focus,
        input[type="number"]:focus,
        select:focus {
            border-color: #2563eb;
            outline: none;
        }
        input[type="submit"] {
            background-color: #2563eb;
            color: white;
            padding: 9px 15px;
            border: none;
            border-radius: 4px;
            font-weight: 500;
            font-size: 14px;
            cursor: pointer;
            width: 100%;
            margin-top: 5px;
        }
        input[type="submit"]:hover {
            background-color: #1d4ed8;
        }
        .db-status {
            font-size: 12px;
            padding: 8px;
            margin-bottom: 15px;
            border-radius: 4px;
        }
        .db-ok {
            background-color: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .db-err {
            background-color: #fef2f2;
            color: #991b1b;
            border: 1px solid #fca5a5;
        }
        .result {
            background-color: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 4px;
            padding: 15px;
            margin-top: 20px;
            font-size: 14px;
        }
        .result h3 {
            margin: 0 0 12px 0;
            font-size: 15px;
            color: #111827;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 6px;
        }
        .result-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
        }
        .result-row:last-child {
            margin-bottom: 0;
        }
        .result-label {
            color: #4b5563;
        }
        .result-value {
            font-weight: 500;
        }
        .total-row {
            margin-top: 10px;
            border-top: 1px dashed #d1d5db;
            padding-top: 8px;
            font-weight: 600;
            color: #059669;
        }
        .records-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12px;
            margin-top: 10px;
        }
        .records-table th, .records-table td {
            border: 1px solid #e5e7eb;
            padding: 6px 8px;
            text-align: left;
        }
        .records-table th {
            background-color: #f3f4f6;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>Electricity Bill Calculator</h2>
        
        <!-- Database Connection Status Banner -->
        <?php if ($db_connected && empty($db_error)): ?>
            <div class="db-status db-ok">Database connected. Records will be saved automatically.</div>
        <?php elseif (!empty($db_error)): ?>
            <div class="db-status db-err"><?php echo htmlspecialchars($db_error); ?></div>
        <?php endif; ?>

        <form method="post" action="">
            <div class="form-group">
                <label>Name</label>
                <input type="text" name="name" required value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
            </div>
            <div class="form-group">
                <label>Address</label>
                <input type="text" name="address" required value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>">
            </div>
            <div class="form-group">
                <label>Bill Month</label>
                <select name="month" required>
                    <?php
                    $months = ["January", "February", "March", "April", "May", "June", "July", "August", "September", "October", "November", "December"];
                    $current_month = isset($_POST['month']) ? $_POST['month'] : date('F');
                    foreach ($months as $m) {
                        $selected = ($m == $current_month) ? 'selected' : '';
                        echo "<option value='$m' $selected>$m</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="form-group">
                <label>Units Consumed</label>
                <input type="number" name="units" step="any" required value="<?php echo isset($_POST['units']) ? htmlspecialchars($_POST['units']) : ''; ?>">
            </div>
            <input type="submit" value="Calculate">
        </form>

        <?php if ($result): ?>
            <div class="result">
                <h3>Bill Details</h3>
                <div class="result-row">
                    <span class="result-label">Name:</span>
                    <span class="result-value"><?php echo $result['name']; ?></span>
                </div>
                <div class="result-row">
                    <span class="result-label">Address:</span>
                    <span class="result-value"><?php echo $result['address']; ?></span>
                </div>
                <div class="result-row">
                    <span class="result-label">Month:</span>
                    <span class="result-value"><?php echo $result['month']; ?></span>
                </div>
                <div class="result-row">
                    <span class="result-label">Units:</span>
                    <span class="result-value"><?php echo number_format($result['units'], 2); ?></span>
                </div>
                <div class="result-row total-row">
                    <span>Total Bill:</span>
                    <span>Rs. <?php echo number_format($result['bill'], 2); ?></span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Saved Records Table (Displays if database is connected) -->
    <?php if ($db_connected && !empty($recent_bills)): ?>
        <div class="container" style="max-width: 650px;">
            <h2>Recent Database Records</h2>
            <table class="records-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Address</th>
                        <th>Month</th>
                        <th>Units</th>
                        <th>Bill (Rs.)</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_bills as $row): ?>
                        <tr>
                            <td><?php echo $row['id']; ?></td>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['address']); ?></td>
                            <td><?php echo htmlspecialchars($row['bill_month']); ?></td>
                            <td><?php echo number_format($row['units'], 2); ?></td>
                            <td><?php echo number_format($row['bill_amount'], 2); ?></td>
                            <td><?php echo $row['created_at']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</body>
</html>
