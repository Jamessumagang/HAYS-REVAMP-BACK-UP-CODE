
<?php
header('Content-Type: application/json');
try {
    if (!isset($_GET['id']) || !ctype_digit($_GET['id'])) throw new Exception('Invalid id');
    $id = (int)$_GET['id'];
    require_once __DIR__ . '/db.php';
    if (!isset($conn) || !($conn instanceof mysqli)) throw new Exception('DB connection not available');
    // Ensure tables
    $conn->query("CREATE TABLE IF NOT EXISTS payroll_batches (id INT AUTO_INCREMENT PRIMARY KEY, date_from DATE NULL, date_to DATE NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS payroll_lines (id INT AUTO_INCREMENT PRIMARY KEY, batch_id INT NOT NULL, employee_id INT NULL, employee_name VARCHAR(255) NOT NULL, position VARCHAR(255) DEFAULT '', daily_salary DECIMAL(12,2) DEFAULT 0, days_present DECIMAL(8,2) DEFAULT 0, halfdays DECIMAL(8,2) DEFAULT 0, cash_advance DECIMAL(12,2) DEFAULT 0, holiday_pay DECIMAL(12,2) DEFAULT 0, overtime_pay DECIMAL(12,2) DEFAULT 0, total_pay DECIMAL(12,2) DEFAULT 0, project_name VARCHAR(255) DEFAULT '', CONSTRAINT fk_batch FOREIGN KEY (batch_id) REFERENCES payroll_batches(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $conn->begin_transaction();
    $delLines = $conn->prepare("DELETE FROM payroll_lines WHERE batch_id=?");
    $delLines->bind_param('i', $id);
    $delLines->execute();
    $delLines->close();
    $delBatch = $conn->prepare("DELETE FROM payroll_batches WHERE id=?");
    $delBatch->bind_param('i', $id);
    $delBatch->execute();
    $affected = $delBatch->affected_rows;
    $delBatch->close();
    $conn->commit();
    echo json_encode(['success' => $affected > 0]);
} catch (Throwable $e) {
    if (isset($conn) && $conn instanceof mysqli) $conn->rollback();
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>


