<?php
// Simple database update script for project_phase_steps table
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "capstone2";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Add new columns to project_phase_steps table
$sql = "ALTER TABLE project_phase_steps 
        ADD COLUMN date_from DATE NULL AFTER step_order,
        ADD COLUMN date_to DATE NULL AFTER date_from,
        ADD COLUMN comment TEXT NULL AFTER date_to";

if ($conn->query($sql) === TRUE) {
    echo "Database updated successfully! New columns added: date_from, date_to, comment";
} else {
    echo "Error updating database: " . $conn->error;
}

$conn->close();
?>
