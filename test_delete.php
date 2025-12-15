
<?php
// Test script to debug delete functionality
include 'db.php';

echo "<h2>Database Connection Test</h2>";
if ($conn->connect_error) {
    echo "Connection failed: " . $conn->connect_error;
} else {
    echo "Database connection successful!<br><br>";
}

echo "<h2>Projects Table Structure</h2>";
$result = $conn->query("DESCRIBE projects");
if ($result) {
    echo "<table border='1'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . $row['Default'] . "</td>";
        echo "<td>" . $row['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error describing projects table: " . $conn->error;
}

echo "<h2>Projects Data</h2>";
$result = $conn->query("SELECT project_id, project_name FROM projects LIMIT 5");
if ($result) {
    echo "<table border='1'>";
    echo "<tr><th>Project ID</th><th>Project Name</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['project_id'] . "</td>";
        echo "<td>" . $row['project_name'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error querying projects: " . $conn->error;
}

echo "<h2>Project Team Table Structure</h2>";
$result = $conn->query("DESCRIBE project_team");
if ($result) {
    echo "<table border='1'>";
    echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['Field'] . "</td>";
        echo "<td>" . $row['Type'] . "</td>";
        echo "<td>" . $row['Null'] . "</td>";
        echo "<td>" . $row['Key'] . "</td>";
        echo "<td>" . $row['Default'] . "</td>";
        echo "<td>" . $row['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error describing project_team table: " . $conn->error;
}

echo "<h2>Project Team Data</h2>";
$result = $conn->query("SELECT * FROM project_team LIMIT 5");
if ($result) {
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>Project ID</th><th>Foreman ID</th><th>Status</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>" . $row['id'] . "</td>";
        echo "<td>" . $row['project_id'] . "</td>";
        echo "<td>" . $row['foreman_id'] . "</td>";
        echo "<td>" . $row['status'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "Error querying project_team: " . $conn->error;
}

$conn->close();
?>
