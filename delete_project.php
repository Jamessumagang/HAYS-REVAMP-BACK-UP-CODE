<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

include 'db.php';

$isJsonRequest = isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false;
$response = [ 'success' => false, 'message' => 'Invalid request' ];

// Debug logging
error_log("Delete project request - ID: " . (isset($_GET['id']) ? $_GET['id'] : 'not set'));
error_log("Is JSON request: " . ($isJsonRequest ? 'yes' : 'no'));

if (isset($_GET['id'])) {
    $project_id = intval($_GET['id']);
    error_log("Processing project ID: " . $project_id);

    // Check if project exists
    $projectExists = false;
    $projectName = '';
    $imagePath = null;
    
    if ($sel = $conn->prepare("SELECT project_name, image_path FROM projects WHERE project_id = ?")) {
        $sel->bind_param("i", $project_id);
        if ($sel->execute()) {
            $res = $sel->get_result();
            if ($res && $row = $res->fetch_assoc()) {
                $projectExists = true;
                $projectName = $row['project_name'];
                $imagePath = $row['image_path'];
                error_log("Project found: " . $projectName);
            } else {
                error_log("Project not found in database");
            }
        } else {
            error_log("Error executing project select: " . $sel->error);
        }
        $sel->close();
    } else {
        error_log("Error preparing project select: " . $conn->error);
    }

    if (!$projectExists) {
        $response = [ 'success' => false, 'message' => 'Project not found' ];
    } else {
        // Start transaction to ensure all deletes succeed or none do
        $conn->begin_transaction();
        
        try {
            error_log("Attempting to delete project: " . $projectName);
            
            // First, delete all related records in project_phase_steps
            $stmt1 = $conn->prepare("DELETE FROM project_phase_steps WHERE project_id = ?");
            if ($stmt1) {
                $stmt1->bind_param("i", $project_id);
                if (!$stmt1->execute()) {
                    throw new Exception("Failed to delete project phase steps: " . $stmt1->error);
                }
                $stmt1->close();
                error_log("Deleted project phase steps");
            }
            
            // Delete from project_progress if it exists
            $checkProgress = $conn->query("SHOW TABLES LIKE 'project_progress'");
            if ($checkProgress && $checkProgress->num_rows > 0) {
                $stmtProgress = $conn->prepare("DELETE FROM project_progress WHERE project_id = ?");
                if ($stmtProgress) {
                    $stmtProgress->bind_param("i", $project_id);
                    if (!$stmtProgress->execute()) {
                        throw new Exception("Failed to delete project progress: " . $stmtProgress->error);
                    }
                    $stmtProgress->close();
                    error_log("Deleted project progress");
                }
            }
            
            // Check if project_divisions table exists before trying to delete from it
            $checkDivisions = $conn->query("SHOW TABLES LIKE 'project_divisions'");
            if ($checkDivisions && $checkDivisions->num_rows > 0) {
                $stmt2 = $conn->prepare("DELETE FROM project_divisions WHERE project_id = ?");
                if ($stmt2) {
                    $stmt2->bind_param("i", $project_id);
                    if (!$stmt2->execute()) {
                        throw new Exception("Failed to delete project divisions: " . $stmt2->error);
                    }
                    $stmt2->close();
                    error_log("Deleted project divisions");
                }
            }
            
            // Check if project_teams table exists before trying to delete from it
            $checkTeams = $conn->query("SHOW TABLES LIKE 'project_teams'");
            if ($checkTeams && $checkTeams->num_rows > 0) {
                $stmt3 = $conn->prepare("DELETE FROM project_teams WHERE project_id = ?");
                if ($stmt3) {
                    $stmt3->bind_param("i", $project_id);
                    if (!$stmt3->execute()) {
                        throw new Exception("Failed to delete project teams: " . $stmt3->error);
                    }
                    $stmt3->close();
                    error_log("Deleted project teams");
                }
            }
            
            // Finally, delete the project itself
            $stmt = $conn->prepare("DELETE FROM projects WHERE project_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $project_id);
                if ($stmt->execute()) {
                    $affectedRows = $stmt->affected_rows;
                    error_log("Delete executed, affected rows: " . $affectedRows);
                    if ($affectedRows > 0) {
                        // Commit the transaction
                        $conn->commit();
                        $response = [ 'success' => true, 'message' => 'Project deleted successfully' ];
                        error_log("Project deleted successfully");

                        // Remove image file if it exists and is inside uploads directory
                        if (!empty($imagePath)) {
                            $safePath = str_replace(['..', "\0"], '', $imagePath);
                            if (strpos($safePath, 'uploads/') === 0 && file_exists($safePath)) {
                                @unlink($safePath);
                                error_log("Image file removed: " . $safePath);
                            }
                        }
                    } else {
                        $conn->rollback();
                        $response = [ 'success' => false, 'message' => 'Project not found' ];
                        error_log("No rows affected - project not found");
                    }
                } else {
                    $conn->rollback();
                    $errno = $stmt->errno ?: $conn->errno;
                    $errorMsg = $stmt->error ?: $conn->error;
                    $response = [ 'success' => false, 'message' => 'Failed to delete project: ' . $errorMsg, 'code' => $errno ];
                    error_log("Delete execution failed: " . $errorMsg . " (Code: " . $errno . ")");
                }
                $stmt->close();
            } else {
                $conn->rollback();
                $response = [ 'success' => false, 'message' => 'Failed to prepare delete statement: ' . $conn->error ];
                error_log("Failed to prepare delete statement: " . $conn->error);
            }
        } catch (Exception $e) {
            $conn->rollback();
            $response = [ 'success' => false, 'message' => 'Failed to delete project: ' . $e->getMessage() ];
            error_log("Transaction failed: " . $e->getMessage());
        }
    }
}

// If it's an AJAX/JSON request, return JSON; otherwise redirect back to dashboard
if ($isJsonRequest) {
    error_log("Returning JSON response: " . json_encode($response));
    header('Content-Type: application/json');
    echo json_encode($response);
    $conn->close();
    exit();
}

error_log("Redirecting to dashboard");
$conn->close();
header("Location: Admindashboard.php");
exit();
?> 