
<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

include 'db.php';

$isJsonRequest = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;
$response = ['success' => false, 'message' => 'Invalid request'];

if (isset($_GET['id'])) {
    $project_id = intval($_GET['id']);
    
    // Simple delete without complex checks for now
    $stmt = $conn->prepare("DELETE FROM projects WHERE project_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $project_id);
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $response = ['success' => true, 'message' => 'Project deleted successfully'];
            } else {
                $response = ['success' => false, 'message' => 'Project not found'];
            }
        } else {
            $response = ['success' => false, 'message' => 'Failed to delete project: ' . $stmt->error];
        }
        $stmt->close();
    } else {
        $response = ['success' => false, 'message' => 'Failed to prepare delete statement: ' . $conn->error];
    }
}

if ($isJsonRequest) {
    header('Content-Type: application/json');
    echo json_encode($response);
} else {
    header("Location: Admindashboard.php");
}

$conn->close();
exit();
?>