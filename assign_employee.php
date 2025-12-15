<?php
include 'db.php';

// Get team ID from URL if provided
$team_id = isset($_GET['team_id']) ? (int)$_GET['team_id'] : null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['assign_team'])) {
    $project_id = (int)$_POST['project_id'];
    $team_id = isset($_POST['team_id']) ? (int)$_POST['team_id'] : null;
    
    if ($project_id && $team_id) {
        // Create team-project assignment table if it doesn't exist
        $conn->query("CREATE TABLE IF NOT EXISTS team_project_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            team_id INT NOT NULL,
            project_id INT NOT NULL,
            project_name VARCHAR(255) NOT NULL,
            assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_team_project (team_id, project_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        
        // Get project name for display
        $project_sql = "SELECT project_name FROM projects WHERE project_id = ?";
        $project_stmt = $conn->prepare($project_sql);
        $project_stmt->bind_param("i", $project_id);
        $project_stmt->execute();
        $project_result = $project_stmt->get_result();
        $project_name = $project_result->fetch_assoc()['project_name'];
        $project_stmt->close();
        
        // Check if team is already assigned to a project
        $check_sql = "SELECT project_name FROM team_project_assignments WHERE team_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("i", $team_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // Update existing assignment
            $update_sql = "UPDATE team_project_assignments SET project_id = ?, project_name = ?, assigned_at = NOW() WHERE team_id = ?";
            $update_stmt = $conn->prepare($update_sql);
            $update_stmt->bind_param("isi", $project_id, $project_name, $team_id);
            $update_stmt->execute();
            $update_stmt->close();
            $message = "Successfully updated team assignment to project: " . htmlspecialchars($project_name);
        } else {
            // Create new assignment
            $insert_sql = "INSERT INTO team_project_assignments (team_id, project_id, project_name) VALUES (?, ?, ?)";
            $insert_stmt = $conn->prepare($insert_sql);
            $insert_stmt->bind_param("iis", $team_id, $project_id, $project_name);
            $insert_stmt->execute();
            $insert_stmt->close();
            $message = "Successfully assigned team to project: " . htmlspecialchars($project_name);
        }
        $check_stmt->close();
    } else {
        $message = "Please select both a project and team.";
    }
}

// Fetch all projects
$projects_sql = "SELECT project_id, project_name, project_status, location FROM projects ORDER BY project_name";
$projects_result = $conn->query($projects_sql);
$projects = [];
if ($projects_result) {
    while ($row = $projects_result->fetch_assoc()) {
        $projects[] = $row;
    }
}

// Fetch all teams
$teams_sql = "SELECT pt.id, pt.status, e.firstname, e.lastname FROM project_team pt LEFT JOIN employees e ON pt.foreman_id = e.id ORDER BY pt.id";
$teams_result = $conn->query($teams_sql);
$teams = [];
if ($teams_result) {
    while ($row = $teams_result->fetch_assoc()) {
        $teams[] = $row;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Assign Employees to Projects</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', Arial, sans-serif;
            background: url('gif.gif');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            background-repeat: no-repeat;
            min-height: 100vh;
            padding: 20px;
            line-height: 1.6;
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.15);
            overflow: hidden;
            backdrop-filter: blur(10px);
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px 30px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: float 6s ease-in-out infinite;
        }
        
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(180deg); }
        }
        
        .header h1 {
            margin: 0;
            font-size: 2.5rem;
            font-weight: 700;
            position: relative;
            z-index: 1;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .content {
            padding: 40px;
        }
        
        .form-section {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 30px;
            border-radius: 16px;
            margin-bottom: 30px;
            border: 1px solid rgba(102, 126, 234, 0.1);
            position: relative;
            overflow: hidden;
        }
        
        .form-section::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea, #764ba2);
        }
        
        .form-section h2 {
            margin-top: 0;
            color: #2c3e50;
            font-size: 1.6rem;
            margin-bottom: 25px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .form-group {
            margin-bottom: 25px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #495057;
            font-size: 15px;
        }
        
        .form-group select,
        .form-group input {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: white;
            font-family: inherit;
        }
        
        .form-group select:focus,
        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }
        
        .employee-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .employee-item {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .employee-item::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #667eea, #764ba2);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }
        
        .employee-item:hover {
            border-color: #667eea;
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.15);
            transform: translateY(-5px);
        }
        
        .employee-item:hover::before {
            transform: scaleX(1);
        }
        
        .employee-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin-right: 15px;
            accent-color: #667eea;
        }
        
        .employee-info {
            display: inline-block;
            vertical-align: top;
        }
        
        .employee-name {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 6px;
            font-size: 16px;
        }
        
        .employee-position {
            color: #6c757d;
            font-size: 14px;
        }
        
        .employee-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-top: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .status-active {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
        }
        
        .status-inactive {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
        }
        
        .btn, .submit-btn, .cancel-btn {
            background: linear-gradient(90deg, #2563eb 0%, #4db3ff 100%);
            color: #fff;
            border: none;
            padding: 12px 28px;
            font-size: 1em;
            border-radius: 999px;
            cursor: pointer;
            font-weight: 600;
            transition: background 0.2s, box-shadow 0.2s;
            text-decoration: none;
            display: inline-block;
            margin-right: 10px;
            box-shadow: 0 2px 8px rgba(37,99,235,0.08);
        }
        
        .btn:hover, .submit-btn:hover, .cancel-btn:hover {
            background: linear-gradient(90deg, #1746a0 0%, #2563eb 100%);
            box-shadow: 0 4px 16px rgba(37,99,235,0.12);
        }
        
        .btn-secondary {
            background: linear-gradient(90deg, #6c757d 0%, #9ca3af 100%);
            margin-right: 10px;
        }
        
        .btn-secondary:hover {
            background: linear-gradient(90deg, #4b5563 0%, #6b7280 100%);
            box-shadow: 0 4px 16px rgba(107, 114, 128, 0.12);
        }
        
        .btn:disabled {
            background: #adb5bd;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .btn:disabled:hover {
            transform: none;
            box-shadow: none;
        }
        
        .message {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            font-weight: 600;
            border-left: 5px solid;
            position: relative;
            overflow: hidden;
        }
        
        .message::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            opacity: 0.1;
            background: currentColor;
        }
        
        .message.success {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border-left-color: #28a745;
        }
        
        .message.error {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border-left-color: #dc3545;
        }
        
        .projects-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 25px;
            margin-top: 25px;
        }
        
        .project-card {
            background: white;
            border: 2px solid #e9ecef;
            border-radius: 16px;
            padding: 25px;
            transition: all 0.3s ease;
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }
        
        .project-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #667eea, #764ba2);
            transform: scaleX(0);
            transition: transform 0.3s ease;
        }
        
        .project-card:hover {
            border-color: #667eea;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.15);
            transform: translateY(-5px);
        }
        
        .project-card:hover::before {
            transform: scaleX(1);
        }
        
        .project-card.selected {
            border-color: #667eea;
            background: linear-gradient(135deg, #f8f9ff, #e8f0ff);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.2);
        }
        
        .project-card.selected::before {
            transform: scaleX(1);
        }
        
        .project-name {
            font-size: 1.3rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 12px;
        }
        
        .project-status {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .project-location {
            color: #6c757d;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .action-buttons, .button-group {
            margin-top: 30px;
            text-align: right;
        }
        
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .container {
                border-radius: 16px;
            }
            
            .header {
                padding: 30px 20px;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .content {
                padding: 25px;
            }
            
            .form-section {
                padding: 20px;
            }
            
            .employee-grid {
                grid-template-columns: 1fr;
            }
            
            .projects-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons, .button-group {
                text-align: center;
            }
        }
        
        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.8rem;
            }
            
            .form-section h2 {
                font-size: 1.4rem;
            }
            
            .project-name {
                font-size: 1.1rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fa fa-project-diagram"></i> Assign Teams to Projects</h1>
        </div>
        
        <div class="content">
            <?php if (isset($message)): ?>
                <div class="message <?= strpos($message, 'Successfully') !== false ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>
            
            <div class="form-section">
                <h2><i class="fa fa-list"></i> Select Project</h2>
                <div class="projects-grid" id="projectsGrid">
                    <?php foreach ($projects as $project): ?>
                        <div class="project-card" data-project-id="<?= $project['project_id'] ?>">
                            <div class="project-name"><?= htmlspecialchars($project['project_name']) ?></div>
                            <div class="project-status"><?= htmlspecialchars($project['project_status']) ?></div>
                            <div class="project-location"><i class="fa fa-map-marker-alt"></i> <?= htmlspecialchars($project['location']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <form method="POST" id="assignForm">
                <input type="hidden" name="project_id" id="selectedProjectId">
                
                <div class="form-section">
                    <h2><i class="fa fa-users"></i> Select Team to Assign</h2>
                    <div class="form-group">
                        <label for="teamSelect">Choose Team:</label>
                        <select name="team_id" id="teamSelect" required>
                            <option value="">Select a team...</option>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?= $team['id'] ?>" <?= $team_id == $team['id'] ? 'selected' : '' ?>>
                                    Team #<?= $team['id'] ?> - <?= htmlspecialchars($team['firstname'] . ' ' . $team['lastname']) ?> (<?= htmlspecialchars($team['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="action-buttons">
                    <a href="project_team.php" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Back to Teams</a>
                    <button type="submit" name="assign_team" class="btn" id="assignBtn" disabled>
                        <i class="fa fa-project-diagram"></i> Assign Team to Project
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        let selectedProjectId = null;
        
        // Project selection
        document.querySelectorAll('.project-card').forEach(card => {
            card.addEventListener('click', function() {
                // Remove previous selection
                document.querySelectorAll('.project-card').forEach(c => c.classList.remove('selected'));
                
                // Add selection to clicked card
                this.classList.add('selected');
                
                // Set selected project ID
                selectedProjectId = this.dataset.projectId;
                document.getElementById('selectedProjectId').value = selectedProjectId;
                
                // Enable assign button
                document.getElementById('assignBtn').disabled = false;
            });
        });
        
        // Form submission validation
        document.getElementById('assignForm').addEventListener('submit', function(e) {
            if (!selectedProjectId) {
                e.preventDefault();
                alert('Please select a project first.');
                return;
            }
            
            const selectedTeam = document.getElementById('teamSelect').value;
            if (!selectedTeam) {
                e.preventDefault();
                alert('Please select a team to assign.');
                return;
            }
            
            if (!confirm('Are you sure you want to assign the selected team to this project?')) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>