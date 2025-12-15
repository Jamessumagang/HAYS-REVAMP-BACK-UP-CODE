
<?php
header('Content-Type: application/json');

try {
    // Decode JSON body
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) throw new Exception('Invalid JSON payload.');

    $from = isset($payload['from']) ? trim($payload['from']) : '';
    $to = isset($payload['to']) ? trim($payload['to']) : '';
    $batch_id_in = isset($payload['batch_id']) && is_numeric($payload['batch_id']) ? (int)$payload['batch_id'] : null;
    $rows = isset($payload['rows']) && is_array($payload['rows']) ? $payload['rows'] : [];
    if (empty($rows)) throw new Exception('No rows to save.');

    require_once __DIR__ . '/db.php';
    if (!isset($conn) || !($conn instanceof mysqli)) throw new Exception('DB connection not available.');

    // Ensure tables exist (idempotent)
    $conn->query("CREATE TABLE IF NOT EXISTS payroll_batches (
        id INT AUTO_INCREMENT PRIMARY KEY,
        date_from DATE NULL,
        date_to DATE NULL,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->query("CREATE TABLE IF NOT EXISTS payroll_lines (
        id INT AUTO_INCREMENT PRIMARY KEY,
        batch_id INT NOT NULL,
        employee_id INT NULL,
        employee_name VARCHAR(255) NOT NULL,
        position VARCHAR(255) DEFAULT '',
        daily_salary DECIMAL(12,2) DEFAULT 0,
        days_present DECIMAL(8,2) DEFAULT 0,
        halfdays DECIMAL(8,2) DEFAULT 0,
        cash_advance DECIMAL(12,2) DEFAULT 0,
        holiday_pay DECIMAL(12,2) DEFAULT 0,
        overtime_pay DECIMAL(12,2) DEFAULT 0,
        total_pay DECIMAL(12,2) DEFAULT 0,
        project_name VARCHAR(255) DEFAULT '',
        CONSTRAINT fk_batch FOREIGN KEY (batch_id) REFERENCES payroll_batches(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->begin_transaction();

    if ($batch_id_in) {
        // Update existing batch
        $stmt = $conn->prepare("UPDATE payroll_batches SET date_from=?, date_to=? WHERE id=?");
        $stmt->bind_param('ssi', $from, $to, $batch_id_in);
        if (!$stmt->execute()) throw new Exception('Failed to update batch.');
        $stmt->close();
        // Replace lines
        $del = $conn->prepare("DELETE FROM payroll_lines WHERE batch_id=?");
        $del->bind_param('i', $batch_id_in);
        if (!$del->execute()) throw new Exception('Failed to clear old lines.');
        $del->close();
        $batch_id = $batch_id_in;
    } else {
        // Create new batch header
        $stmt = $conn->prepare("INSERT INTO payroll_batches (date_from, date_to, created_at) VALUES (?, ?, NOW())");
        $stmt->bind_param('ss', $from, $to);
        if (!$stmt->execute()) throw new Exception('Failed to create batch.');
        $batch_id = $conn->insert_id;
        $stmt->close();
    }

    // Insert lines
    $lineSql = "INSERT INTO payroll_lines
        (batch_id, employee_id, employee_name, position, daily_salary, days_present, halfdays, cash_advance, holiday_pay, overtime_pay, total_pay, project_name)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?)";
    $lineStmt = $conn->prepare($lineSql);
    foreach ($rows as $r) {
        $employee_id = isset($r['employee_id']) && $r['employee_id'] !== null ? (int)$r['employee_id'] : null;
        $employee_name = isset($r['employee_name']) ? (string)$r['employee_name'] : '';
        $position = isset($r['position']) ? (string)$r['position'] : '';
        $daily_salary = isset($r['daily_salary']) ? (float)$r['daily_salary'] : 0;
        $days_present = isset($r['days_present']) ? (float)$r['days_present'] : 0;
        $halfdays = isset($r['halfdays']) ? (float)$r['halfdays'] : 0;
        $cash_advance = isset($r['cash_advance']) ? (float)$r['cash_advance'] : 0;
        $holiday_pay = isset($r['holiday_pay']) ? (float)$r['holiday_pay'] : 0;
        $overtime_pay = isset($r['overtime_pay']) ? (float)$r['overtime_pay'] : 0;
        $total_pay = isset($r['total_pay']) ? (float)$r['total_pay'] : 0;
        $project_name = isset($r['project_name']) ? (string)$r['project_name'] : '';

        $lineStmt->bind_param(
            'iissddddddds',
            $batch_id,
            $employee_id,
            $employee_name,
            $position,
            $daily_salary,
            $days_present,
            $halfdays,
            $cash_advance,
            $holiday_pay,
            $overtime_pay,
            $total_pay,
            $project_name
        );
        if (!$lineStmt->execute()) throw new Exception('Failed to insert line for ' . $employee_name);
    }
    $lineStmt->close();

    $conn->commit();
    echo json_encode([ 'success' => true, 'batch_id' => $batch_id ]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->rollback();
    http_response_code(400);
    echo json_encode([ 'success' => false, 'message' => $e->getMessage() ]);
}
?>


