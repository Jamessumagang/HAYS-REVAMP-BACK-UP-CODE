
<?php
$conn = new mysqli("localhost", "root", "", "capstone_db");
if ($conn->connect_error) die("Connection failed: " . $conn->connect_error);

$isJsonRequest = (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) || 
                 (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

// Debug logging
error_log("Delete employee request - Method: " . $_SERVER['REQUEST_METHOD']);
error_log("HTTP_ACCEPT: " . (isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : 'not set'));
error_log("HTTP_X_REQUESTED_WITH: " . (isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : 'not set'));
error_log("Is JSON request: " . ($isJsonRequest ? 'yes' : 'no'));

$response = [ 'success' => false, 'message' => 'Invalid request' ];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = intval($_POST['id']);

    // Check if employee exists
    $employeeExists = false;
    $employeeName = '';
    $photoPath = null;
    
    if ($sel = $conn->prepare("SELECT firstname, lastname, photo FROM employees WHERE id = ?")) {
        $sel->bind_param("i", $id);
        if ($sel->execute()) {
            $res = $sel->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $employeeExists = true;
                $employeeName = $row['firstname'] . ' ' . $row['lastname'];
                $photoPath = $row['photo'];
            }
        }
        $sel->close();
    }

    if (!$employeeExists) {
        $response = [ 'success' => false, 'message' => 'Employee not found' ];
    } else {
        // Start transaction to ensure all deletes succeed or none do
        $conn->begin_transaction();
        
        try {
            // First, remove employee from project_team_members table
            $removeMembers = $conn->prepare("DELETE FROM project_team_members WHERE employee_id = ?");
            if ($removeMembers) {
                $removeMembers->bind_param("i", $id);
                if (!$removeMembers->execute()) {
                    throw new Exception("Failed to remove employee from project team members: " . $removeMembers->error);
                }
                $removeMembers->close();
                error_log("Removed employee from project team members");
            }
            
            // Check if employee is assigned as foreman in any project team and handle it
            $foremanTeams = [];
            if ($foremanCheck = $conn->prepare("SELECT pt.id FROM project_team pt WHERE pt.foreman_id = ?")) {
                $foremanCheck->bind_param("i", $id);
                if ($foremanCheck->execute()) {
                    $foremanResult = $foremanCheck->get_result();
                    if ($foremanResult && $foremanResult->num_rows > 0) {
                        while ($row = $foremanResult->fetch_assoc()) {
                            $foremanTeams[] = $row['id'];
                        }
                    }
                }
                $foremanCheck->close();
            }
            
            // If employee is a foreman, delete the entire project teams
            if (!empty($foremanTeams)) {
                foreach ($foremanTeams as $teamId) {
                    // First delete from project_team_members
                    $deleteMembers = $conn->prepare("DELETE FROM project_team_members WHERE team_id = ?");
                    if ($deleteMembers) {
                        $deleteMembers->bind_param("i", $teamId);
                        if (!$deleteMembers->execute()) {
                            throw new Exception("Failed to delete project team members: " . $deleteMembers->error);
                        }
                        $deleteMembers->close();
                    }
                    
                    // Then delete the project team itself
                    $deleteTeam = $conn->prepare("DELETE FROM project_team WHERE id = ?");
                    if ($deleteTeam) {
                        $deleteTeam->bind_param("i", $teamId);
                        if (!$deleteTeam->execute()) {
                            throw new Exception("Failed to delete project team: " . $deleteTeam->error);
                        }
                        $deleteTeam->close();
                    }
                }
                error_log("Deleted project teams where employee was foreman");
            }
            
            // Finally, delete the employee
            $stmt = $conn->prepare("DELETE FROM employees WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $id);
                if ($stmt->execute()) {
                    if ($stmt->affected_rows > 0) {
                        // Commit the transaction
                        $conn->commit();
                        $response = [ 'success' => true, 'message' => 'Employee deleted successfully' ];

                        // Remove photo file if it exists and is inside uploads directory
                        if (!empty($photoPath)) {
                            $safePath = str_replace(['..', "\0"], '', $photoPath);
                            if (strpos($safePath, 'uploads/') === 0 && file_exists($safePath)) {
                                @unlink($safePath);
                            }
                        }
                    } else {
                        $conn->rollback();
                        $response = [ 'success' => false, 'message' => 'Employee not found' ];
                    }
                } else {
                    $conn->rollback();
                    $errno = $stmt->errno ?: $conn->errno;
                    $errorMsg = $stmt->error ?: $conn->error;
                    $response = [ 'success' => false, 'message' => 'Failed to delete employee: ' . $errorMsg, 'code' => $errno ];
                }
                $stmt->close();
            } else {
                $conn->rollback();
                $response = [ 'success' => false, 'message' => 'Failed to prepare delete statement: ' . $conn->error ];
            }
        } catch (Exception $e) {
            $conn->rollback();
            $response = [ 'success' => false, 'message' => 'Failed to delete employee: ' . $e->getMessage() ];
            error_log("Transaction failed: " . $e->getMessage());
        }
    }
}

// Always return JSON for consistency
header('Content-Type: application/json');
echo json_encode($response);
$conn->close();
exit();
?>