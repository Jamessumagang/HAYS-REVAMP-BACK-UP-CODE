

<?php
include 'db.php';

$project_id = null;
$project_details = null;
$division_progress_data = []; // Will store progress mapped to standardized division names
$display_divisions_array = []; // Will store standardized division names for iteration
$assigned_team_members = []; // Will store assigned team members
$has_team_assigned = false; // Flag to check if team is assigned

// Get project ID from URL
if (isset($_GET['id'])) {
    $project_id = $_GET['id'];

    // Prepare and bind SQL statement to fetch project details
    $sql = "SELECT * FROM projects WHERE project_id = ?";

    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $project_details = $result->fetch_assoc();
            
            // Check if team members are assigned to this project through project_team system
            $project_id_param = $project_id;
            
            // First, check if any team is assigned to this project
            $team_assignment_sql = "SELECT team_id FROM team_project_assignments WHERE project_id = ?";
            $team_assignment_stmt = $conn->prepare($team_assignment_sql);
            $team_assignment_stmt->bind_param("i", $project_id_param);
            $team_assignment_stmt->execute();
            $team_assignment_result = $team_assignment_stmt->get_result();
            
            if ($team_assignment_result->num_rows > 0) {
                $has_team_assigned = true;
                
                // Get all team members (foreman + team members) for this project
                $team_members_sql = "
                    SELECT DISTINCT e.id as employee_id, 
                           CONCAT(e.firstname, ' ', e.lastname) as employee_name, 
                           e.position,
                           'Foreman' as role
                    FROM team_project_assignments tpa
                    JOIN project_team pt ON tpa.team_id = pt.id
                    JOIN employees e ON pt.foreman_id = e.id
                    WHERE tpa.project_id = ?
                    
                    UNION
                    
                    SELECT DISTINCT e.id as employee_id, 
                           CONCAT(e.firstname, ' ', e.lastname) as employee_name, 
                           e.position,
                           'Member' as role
                    FROM team_project_assignments tpa
                    JOIN project_team_members ptm ON tpa.team_id = ptm.team_id
                    JOIN employees e ON ptm.employee_id = e.id
                    WHERE tpa.project_id = ?
                ";
                
                $team_members_stmt = $conn->prepare($team_members_sql);
                $team_members_stmt->bind_param("ii", $project_id_param, $project_id_param);
                $team_members_stmt->execute();
                $team_members_result = $team_members_stmt->get_result();
                
                while ($member_row = $team_members_result->fetch_assoc()) {
                    $assigned_team_members[] = [
                        'employee_id' => $member_row['employee_id'],
                        'employee_name' => $member_row['employee_name'],
                        'position' => $member_row['position'],
                        'role' => $member_row['role']
                    ];
                }
                $team_members_stmt->close();
            }
            $team_assignment_stmt->close();

            // Fetch existing progress for divisions (raw, as they are in DB)
            $raw_db_progress_data = [];
            $sql_progress = "SELECT division_name, progress_percentage, date_updated FROM project_progress WHERE project_id = ?";
            if ($stmt_progress = $conn->prepare($sql_progress)) {
                $stmt_progress->bind_param("i", $project_id);
                $stmt_progress->execute();
                $result_progress = $stmt_progress->get_result();
                while ($row_progress = $result_progress->fetch_assoc()) {
                    $raw_db_progress_data[trim($row_progress['division_name'])] = [
                        'progress' => $row_progress['progress_percentage'],
                        'date_updated' => $row_progress['date_updated']
                    ];
                }
                $stmt_progress->close();
            } else {
                echo "Error fetching raw progress data: " . $conn->error;
            }

            // Get divisions exactly as they are stored, without processing
            $raw_divisions_from_project_string = $project_details['project_divisions'];
            $display_divisions_array = array_map('trim', explode(',', $raw_divisions_from_project_string));
            
            // Remove any empty divisions
            $display_divisions_array = array_filter($display_divisions_array, function($div) {
                return !empty($div);
            });

            // Map progress data to the divisions as they are stored
            foreach ($display_divisions_array as $div_name) {
                $division_progress_data[$div_name] = isset($raw_db_progress_data[$div_name]) ?
                                                   $raw_db_progress_data[$div_name] :
                                                   ['progress' => 0, 'date_updated' => 'N/A'];
            }

        } else {
            echo "Project not found.";
        }

        $stmt->close();
    } else {
        echo "Error: Could not prepare statement: " . $conn->error;
    }
}

$conn->close();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Project Details</title>
    <!-- Add necessary CSS links here to match your other pages -->
     <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
     <style>
        body {
            font-family: 'Inter', Arial, sans-serif;
            margin: 0;
            position: relative;
            background: url('gif.gif') no-repeat center center fixed;
            background-size: cover;
        }
        body::before {
            content: '';
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            z-index: 0;
        }
        .container {
            margin: 40px auto;
            max-width: 1200px;
            background: #fff;
            border-radius: 12px;
            position: relative;
            z-index: 1;
            box-shadow: 0 2px 12px rgba(0,0,0,0.07);
            padding: 32px 24px 24px 24px;
        }
        .header {
            font-size: 2em;
            font-weight: 700;
            margin-bottom: 24px;
            color: #2563eb;
            border-bottom: 1px solid #eee;
            padding-bottom: 10px;
        }
        .project-overview {
            display: flex;
            gap: 30px;
            margin-bottom: 30px;
        }
        .project-image-container {
            flex: 0 0 250px;
        }
        .project-image-container img {
            max-width: 100%;
            height: auto;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        .project-details-container {
            flex: 1;
        }
         .detail-item {
             margin-bottom: 10px;
             padding-bottom: 5px;
             border-bottom: none;
         }
        .detail-item label {
            font-weight: 600;
            color: #555;
            display: inline-block;
            margin-right: 10px;
            width: 120px;
        }
        .detail-item span {
            color: #222;
            font-size: 1em;
        }
        .project-extra-details {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            display: flex;
            gap: 30px;
        }
         .project-extra-details div {
             flex: 1;
         }
        .graph-container {
            margin-top: 30px;
            border: 1px solid #eee;
            padding: 20px;
            text-align: center;
        }
        .graph-container canvas {
             max-width: 100%;
             height: 400px; /* Adjust height as needed */
        }
        .button-container {
            margin-top: 30px;
            text-align: center;
        }
         .action-btn {
             padding: 10px 20px;
             border: none;
             border-radius: 6px;
             cursor: pointer;
             text-decoration: none;
             color: #fff;
             font-size: 1em;
             transition: background-color 0.2s;
             display: inline-block;
             margin: 0 10px;
         }
        .edit-btn {
            background-color: #007bff;
        }
        .edit-btn:hover {
            background-color: #0056b3;
        }
         .back-btn {
             background-color: #6c757d;
         }
         .back-btn:hover {
             background-color: #5a6268;
         }
         .update-progress-btn {
             background-color: #28a745;
         }
         .update-progress-btn:hover {
             background-color: #218838;
         }
         .team-btn {
             background-color: #17a2b8;
         }
         .team-btn:hover {
             background-color: #138496;
         }

        .progress-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
            table-layout: fixed;
        }
        .progress-table th,
        .progress-table td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .progress-table th:nth-child(1), .progress-table td:nth-child(1) {
            width: 20%;
        }
        .progress-table th:nth-child(2), .progress-table td:nth-child(2) {
            width: 15%;
        }
        .progress-table th:nth-child(3), .progress-table td:nth-child(3) {
            width: 20%;
        }
        .progress-table th {
            background-color: #f2f2f2;
            font-weight: 600;
            color: #333;
        }
        .progress-table tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .progress-table tr:hover {
            background-color: #f1f1f1;
        }
        .progress-table .action-col {
            text-align: center;
            width: 50;
            white-space: nowrap;
            display: flex;
            justify-content: space-evenly;
            align-items: center;
        }
        .progress-table .action-col a {
            color: #2563eb;
            text-decoration: none;
            font-weight: 600;
            padding: 5px;
            border-radius: 4px;
            transition: background-color 0.2s ease;
        }
        .progress-table .action-col a:hover {
            text-decoration: none;
            background-color: #e0e9fa;
        }

         @media (max-width: 700px) {
             .project-overview {
                 flex-direction: column;
                 gap: 20px;
             }
             .project-image-container {
                 flex: none;
                 width: 100%;
                 text-align: center;
             }
             .project-extra-details {
                 flex-direction: column;
                 gap: 20px;
             }
             .detail-item label {
                 width: auto;
                 margin-right: 0;
                 margin-bottom: 5px;
             }
         }
    </style>
</head>
<body>
    <div class="container">
        <?php if ($project_details): ?>
        <div class="header">PROJECT NAME: <?php echo htmlspecialchars($project_details['project_name']); ?></div>

        <div class="project-overview">
            <div class="project-image-container">
                <?php if (isset($project_details['image_path']) && !empty($project_details['image_path'])): ?>
                    <img src="<?php echo htmlspecialchars($project_details['image_path']); ?>" alt="Project Image">
                <?php else: ?>
                    <img src="placeholder.png" alt="No Project Image">
                <?php endif; ?>
            </div>
            <div class="project-details-container">
                <div class="detail-item"><label>start date:</label><span><?php echo htmlspecialchars($project_details['start_date']); ?></span></div>
                <div class="detail-item"><label>deadline:</label><span><?php echo htmlspecialchars($project_details['deadline']); ?></span></div>
                <div class="detail-item"><label>location:</label><span><?php echo htmlspecialchars($project_details['location']); ?></span></div>
                <div class="detail-item"><label>Project cost:</label><span><?php echo htmlspecialchars($project_details['project_cost']); ?></span></div>
                <div class="detail-item"><label>Client Name:</label><span><?php echo htmlspecialchars($project_details['client_name'] ?? ''); ?></span></div>
                <div class="detail-item"><label>Client Number:</label><span><?php echo htmlspecialchars($project_details['client_number'] ?? ''); ?></span></div>
                <div class="detail-item"><label>Foreman:</label><span><?php echo htmlspecialchars($project_details['foreman']); ?></span></div>
            </div>
        </div>

        <div class="project-extra-details">
             <div>
                 <div class="detail-item"><label>Project Type:</label><span><?php echo htmlspecialchars($project_details['project_type']); ?></span></div>
                 <div class="detail-item"><label>Project Status:</label><span><?php echo htmlspecialchars($project_details['project_status']); ?></span></div>
                 <div class="detail-item"><label>Project Division:</label><span><?php echo htmlspecialchars($project_details['project_divisions']); ?></span></div>
             </div>
        </div>

        <div class="graph-container">
            <canvas id="projectProgressChart"></canvas>
        </div>

        <table class="progress-table">
            <thead>
                <tr>
                    <th>Division</th>
                    <th>Progress</th>
                    <th>Date Updated</th>
                    <th class="action-col">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($display_divisions_array as $division_name_display): ?>
                <?php
                    $progress = isset($division_progress_data[$division_name_display]['progress']) ? $division_progress_data[$division_name_display]['progress'] : 0;
                    $date_updated_raw = isset($division_progress_data[$division_name_display]['date_updated']) ? $division_progress_data[$division_name_display]['date_updated'] : '';
                    $date_updated = 'N/A';
                    if (!empty($date_updated_raw)) {
                        try {
                            $dt = new DateTime($date_updated_raw, new DateTimeZone('Asia/Manila'));
                            $date_updated = $dt->format('M d, Y h:i A');
                        } catch (Exception $e) { $date_updated = htmlspecialchars($date_updated_raw); }
                    }
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($division_name_display); ?></td>
                    <td><?php echo htmlspecialchars($progress); ?>%</td>
                    <td><?php echo htmlspecialchars($date_updated); ?></td>
                    <td class="action-col">
                        <a href="update_single_phase_progress.php?id=<?php echo $project_id; ?>&division=<?php echo urlencode($division_name_display); ?>">Update Progress</a> | 
                        <a href="edit_project_phase_steps.php?project_id=<?php echo $project_id; ?>&division_name=<?php echo urlencode($division_name_display); ?>">Edit Steps</a> | 
                        <a href="view_project_steps.php?project_id=<?php echo $project_id; ?>&division_name=<?php echo urlencode($division_name_display); ?>">View Steps</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="button-container">
            <a href="edit_project.php?id=<?php echo $project_details['project_id']; ?>" class="action-btn edit-btn">Edit Project Details</a>
            <?php if ($has_team_assigned): ?>
                <button onclick="showTeamMembers()" class="action-btn team-btn">Team Members (<?php echo count($assigned_team_members); ?>)</button>
            <?php else: ?>
                <a href="assign_employee.php" class="action-btn team-btn">Team Members</a>
            <?php endif; ?>
            <a href="project_list.php" class="action-btn back-btn">Back to Project List</a>
        </div>

        <script>
            // Function to show team members in a modal
            function showTeamMembers() {
                const teamMembers = <?php echo json_encode($assigned_team_members); ?>;
                
                if (teamMembers.length === 0) {
                    Swal.fire({
                        title: 'No Team Members',
                        text: 'No team members have been assigned to this project yet.',
                        icon: 'info',
                        confirmButtonColor: '#2563eb'
                    });
                    return;
                }
                
                let membersHtml = '<div style="text-align: left; max-height: 400px; overflow-y: auto;">';
                membersHtml += '<div style="background: #e3f2fd; padding: 12px; border-radius: 8px; margin-bottom: 16px; border-left: 4px solid #2563eb;">';
                membersHtml += '<strong style="color: #1976d2; font-size: 16px;"><i class="fa fa-users" style="margin-right: 8px;"></i>Project Team Members (' + teamMembers.length + ')</strong>';
                membersHtml += '</div>';
                membersHtml += '<table style="width: 100%; border-collapse: collapse; margin-top: 10px;">';
                membersHtml += '<thead><tr style="background: #f8f9fa;"><th style="padding: 10px; border: 1px solid #ddd;">Name</th><th style="padding: 10px; border: 1px solid #ddd;">Position</th><th style="padding: 10px; border: 1px solid #ddd;">Role</th></tr></thead>';
                membersHtml += '<tbody>';
                
                teamMembers.forEach(function(member) {
                    // Determine role badge color
                    var roleBadgeColor = member.role === 'Foreman' ? '#dc2626' : '#059669';
                    var roleIcon = member.role === 'Foreman' ? 'fa-crown' : 'fa-user';
                    
                    membersHtml += '<tr>';
                    membersHtml += '<td style="padding: 10px; border: 1px solid #ddd; font-weight: 500;">' + member.employee_name + '</td>';
                    membersHtml += '<td style="padding: 10px; border: 1px solid #ddd;">' + (member.position || 'N/A') + '</td>';
                    membersHtml += '<td style="padding: 10px; border: 1px solid #ddd; text-align: center;">';
                    membersHtml += '<span style="background: ' + roleBadgeColor + '; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: 500;">';
                    membersHtml += '<i class="fa ' + roleIcon + '" style="margin-right: 4px;"></i>' + member.role;
                    membersHtml += '</span>';
                    membersHtml += '</td>';
                    membersHtml += '</tr>';
                });
                
                membersHtml += '</tbody></table></div>';
                
                Swal.fire({
                    title: 'Project Team Members',
                    html: membersHtml,
                    width: '600px',
                    showCloseButton: true,
                    showConfirmButton: true,
                    confirmButtonText: 'Close',
                    confirmButtonColor: '#2563eb'
                });
            }
            
            document.addEventListener('DOMContentLoaded', function() {
                const divisionData = <?php echo json_encode($division_progress_data); ?>;
                const projectDivisions = <?php echo json_encode($display_divisions_array); ?>; // Use the processed array

                const labels = [];
                const progressPercentages = [];
                let totalProgress = 0;
                let divisionsCount = projectDivisions.length;

                projectDivisions.forEach(division => {
                    labels.push(division.replace('Phase ', 'P'));
                    const progress = divisionData[division] ? parseInt(divisionData[division].progress) : 0;
                    progressPercentages.push(progress);
                    totalProgress += progress;
                });

                // Add 'Total' to labels and calculate average total progress
                labels.push('Total');
                const averageTotalProgress = divisionsCount > 0 ? (totalProgress / divisionsCount) : 0;
                progressPercentages.push(averageTotalProgress.toFixed(2));

                const ctx = document.getElementById('projectProgressChart').getContext('2d');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Progress Percentage',
                            data: progressPercentages,
                            backgroundColor: [
                                'rgba(255, 99, 132, 0.6)',
                                'rgba(54, 162, 235, 0.6)',
                                'rgba(255, 206, 86, 0.6)',
                                'rgba(75, 192, 192, 0.6)',
                                'rgba(153, 102, 255, 0.6)',
                                'rgba(255, 159, 64, 0.6)' // Color for Total
                            ],
                            borderColor: [
                                'rgba(255, 99, 132, 1)',
                                'rgba(54, 162, 235, 1)',
                                'rgba(255, 206, 86, 1)',
                                'rgba(75, 192, 192, 1)',
                                'rgba(153, 102, 255, 1)',
                                'rgba(255, 159, 64, 1)'
                            ],
                            borderWidth: 1
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: {
                                beginAtZero: true,
                                max: 100,
                                title: {
                                    display: true,
                                    text: 'Progress (%)'
                                }
                            },
                            x: {
                                title: {
                                    display: true,
                                    text: 'Division'
                                }
                            }
                        },
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.dataset.label + ': ' + context.raw + '%';
                                    }
                                }
                            }
                        }
                    }
                });
            });
        </script>
        <?php if (isset($_GET['progress_saved']) && $_GET['progress_saved'] == '1'): ?>
        <script>
        (function(){
            var overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,0.35);display:flex;align-items:center;justify-content:center;';
            var box = document.createElement('div');
            box.style.cssText = 'background:#fff;border-radius:14px;box-shadow:0 12px 36px rgba(0,0,0,0.18);padding:18px;min-width:320px;max-width:92vw;text-align:center;';
            var h = document.createElement('div');
            h.textContent = 'Progress save succesfully!';
            h.style.cssText = 'font-weight:800;margin-bottom:8px;font-size:18px;color:#10b981;';
            var ok = document.createElement('button');
            ok.textContent = 'OK';
            ok.style.cssText = 'padding:8px 14px;border:none;border-radius:999px;background:linear-gradient(90deg,#10b981 0%,#22c55e 100%);color:#fff;font-weight:800;cursor:pointer;box-shadow:0 4px 12px rgba(16,185,129,0.35);';
            ok.onclick = function(){ document.body.removeChild(overlay); };
            box.appendChild(h);box.appendChild(ok);overlay.appendChild(box);document.body.appendChild(overlay);
            setTimeout(function(){ if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay); }, 4000);
        })();
        </script>
        <?php endif; ?>

        <?php else: ?>
            <p>Project not found.</p>
        <?php endif; ?>
    </div>
</body>
</html> 
