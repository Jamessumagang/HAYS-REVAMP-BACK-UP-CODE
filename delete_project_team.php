
<?php
include 'db.php';

// Check if team_id is provided
if (isset($_GET['id']) && !empty($_GET['id'])) {
    // Get team ID from URL
    $team_id = $_GET['id'];

    // First delete team-project assignments
    $assignment_sql = "DELETE FROM team_project_assignments WHERE team_id = ?";
    if ($assignment_stmt = $conn->prepare($assignment_sql)) {
        $assignment_stmt->bind_param("i", $team_id);
        $assignment_stmt->execute();
        $assignment_stmt->close();
    }
    
    // Then delete team members
    $members_sql = "DELETE FROM project_team_members WHERE team_id = ?";
    if ($members_stmt = $conn->prepare($members_sql)) {
        $members_stmt->bind_param("i", $team_id);
        $members_stmt->execute();
        $members_stmt->close();
    }

    // Finally delete the team
    $sql = "DELETE FROM project_team WHERE id = ?";

    if ($stmt = $conn->prepare($sql)) {
        // Bind parameters
        $stmt->bind_param("i", $team_id);

        // Attempt to execute the prepared statement
        if ($stmt->execute()) {
            // Redirect back to the project team list after successful deletion
            header("location: project_team.php");
            exit();
        } else {
            echo "Error deleting record: " . $conn->error;
        }
    } else {
        echo "Error preparing statement: " . $conn->error;
    }

    // Close statement
    $stmt->close();

    // Close connection
    $conn->close();
} else {
    // If team_id was not provided, redirect with an error or show a message
    echo "Error: Project Team ID not specified.";
}
?> 