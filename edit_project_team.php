
<?php
include 'db.php';

$team_id = null;
$team_details = null;
$employees = [];

// Will populate available foremen after loading the current team
$foremen = [];
$current_foreman_info = null;

// Employees for member dropdown will be fetched after we know the current team_id

// Check if team_id is provided via GET (for displaying the form)
if (isset($_GET['id']) && !empty($_GET['id'])) {
    $team_id = $_GET['id'];

    // Fetch team details
    $sql = "SELECT * FROM project_team WHERE id = ?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("i", $team_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows == 1) {
            $team_details = $result->fetch_assoc();
            // Fetch current members from project_team_members
            $current_members_details = [];
            $sql_members = "SELECT e.id, e.firstname, e.lastname FROM project_team_members ptm JOIN employees e ON ptm.employee_id = e.id WHERE ptm.team_id = ?";
            if ($stmt_members = $conn->prepare($sql_members)) {
                $stmt_members->bind_param("i", $team_id);
                $stmt_members->execute();
                $result_current_members = $stmt_members->get_result();
                while($row = $result_current_members->fetch_assoc()) {
                    $current_members_details[$row['id']] = $row;
                }
                $stmt_members->close();
            }
            $team_details['members_details'] = $current_members_details;

            // Fetch current foreman minimal info (for fallback rendering if needed)
            if (!empty($team_details['foreman_id'])) {
                $sql_cf = "SELECT id, firstname, lastname, position FROM employees WHERE id = ? LIMIT 1";
                if ($stmt_cf = $conn->prepare($sql_cf)) {
                    $stmt_cf->bind_param('i', $team_details['foreman_id']);
                    $stmt_cf->execute();
                    $res_cf = $stmt_cf->get_result();
                    if ($res_cf && $res_cf->num_rows > 0) {
                        $current_foreman_info = $res_cf->fetch_assoc();
                    }
                    $stmt_cf->close();
                }
            }

            // Fetch available foremen: Active employees with position 'Foreman' not leading another Active team (except this team)
            $sql_foremen = "SELECT e.id, e.firstname, e.lastname, e.position
                            FROM employees e
                            WHERE e.status = 'Active'
                              AND e.position = 'Foreman'
                              AND e.id NOT IN (
                                  SELECT foreman_id FROM project_team WHERE status = 'Active' AND id <> ?
                              )
                            ORDER BY e.lastname, e.firstname";
            if ($stmt_fm = $conn->prepare($sql_foremen)) {
                $stmt_fm->bind_param('i', $team_id);
                $stmt_fm->execute();
                $res_fm = $stmt_fm->get_result();
                while ($row_fm = $res_fm->fetch_assoc()) {
                    $foremen[] = $row_fm;
                }
                $stmt_fm->close();
            }

            // Fetch available members: Active, not Foreman, not in any other Active team (as foreman or member) except this team
            $employees = [];
            $sql_employees = "SELECT e.id, e.firstname, e.lastname, e.position
                               FROM employees e
                               WHERE e.status = 'Active'
                                 AND e.position <> 'Foreman'
                                 AND e.id NOT IN (
                                   SELECT emp_id FROM (
                                     SELECT pt.foreman_id AS emp_id
                                     FROM project_team pt
                                     WHERE pt.status = 'Active' AND pt.id <> ?
                                     UNION
                                     SELECT ptm.employee_id AS emp_id
                                     FROM project_team_members ptm
                                     JOIN project_team pt2 ON ptm.team_id = pt2.id
                                     WHERE pt2.status = 'Active' AND pt2.id <> ?
                                   ) AS assigned
                                 )
                               ORDER BY e.lastname, e.firstname";
            if ($stmt_emp = $conn->prepare($sql_employees)) {
                $stmt_emp->bind_param('ii', $team_id, $team_id);
                $stmt_emp->execute();
                $res_emp = $stmt_emp->get_result();
                while ($row_emp = $res_emp->fetch_assoc()) {
                    $employees[] = $row_emp;
                }
                $stmt_emp->close();
            }

        } else {
            echo "Error: Project Team not found.";
        }
        $stmt->close();
    }
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Handle form submission for updating project team
    $team_id = $_POST['team_id'];
    $foreman_id = $_POST['foreman_id'];
    $status = $_POST['status'];
    $member_ids = isset($_POST['members']) ? $_POST['members'] : '';

    // Update the main project_team table (foreman and status only)
    $sql = "UPDATE project_team SET foreman_id=?, status=? WHERE id=?";
    if ($stmt = $conn->prepare($sql)) {
        $stmt->bind_param("isi", $foreman_id, $status, $team_id);
        if ($stmt->execute()) {
            // Update members in project_team_members
            // First, delete existing members
            $conn->query("DELETE FROM project_team_members WHERE team_id = " . intval($team_id));
            // Then, insert new members
            if (!empty($member_ids)) {
                $member_ids_arr = explode(',', $member_ids);
                foreach ($member_ids_arr as $member_id) {
                    $member_id = intval($member_id);
                    if ($member_id > 0) {
                        $conn->query("INSERT INTO project_team_members (team_id, employee_id) VALUES (" . intval($team_id) . ", " . $member_id . ")");
                    }
                }
            }
            echo "<script>alert('Project team updated successfully!'); window.location='project_team.php';</script>";
            exit();
        } else {
            echo "Error updating record: " . $conn->error;
        }
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Edit Project Team</title>
    <!-- Include your CSS links and styles here -->
     <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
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
            display: flex;
            align-items: center;
        }
        
        .form-group label {
            flex: 0 0 150px;
            font-weight: 600;
            color: #495057;
            margin-right: 15px;
            font-size: 15px;
        }
        
        .form-group input[type="text"],
        .form-group select {
            flex: 1;
            padding: 15px 20px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: white;
            font-family: inherit;
        }
        
        .form-group input[type="text"]:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
            transform: translateY(-2px);
        }
        
        .member-input-group {
            display: flex;
            align-items: center;
            gap: 15px;
            flex: 1;
        }
        
        .member-table-container {
            margin-top: 25px;
            border: 2px solid #e9ecef;
            border-radius: 12px;
            overflow: hidden;
            background: white;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.1);
        }
        
        .member-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .member-table th, .member-table td {
            border: 1px solid #e9ecef;
            padding: 15px;
            text-align: left;
        }
        
        .member-table th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .member-table td {
            background: white;
            color: #2c3e50;
            font-weight: 500;
        }
        
        .remove-member-btn {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .remove-member-btn:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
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
            
            .form-group {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .form-group label {
                flex: none;
                margin-right: 0;
                margin-bottom: 10px;
            }
            
            .form-group input[type="text"],
            .form-group select {
                width: 100%;
            }
            
            .member-input-group {
                flex-direction: column;
                gap: 10px;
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
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fa fa-users"></i> Edit Project Team</h1>
        </div>
        
        <div class="content">
            <?php if ($team_details): ?>
            <form action="edit_project_team.php" method="POST">
                <input type="hidden" name="team_id" value="<?php echo $team_details['id']; ?>">
                <input type="hidden" name="members" id="members_hidden_input" value="<?php echo htmlspecialchars(implode(',', array_keys($team_details['members_details']))); ?>">

                <div class="form-section">
                    <h2><i class="fa fa-user-tie"></i> Team Information</h2>
                    
                    <div class="form-group">
                        <label for="foreman_id">Foreman:</label>
                        <select id="foreman_id" name="foreman_id" required>
                            <?php
                            $has_current_in_list = false;
                            foreach ($foremen as $fm):
                                if ((int)$team_details['foreman_id'] === (int)$fm['id']) { $has_current_in_list = true; }
                            ?>
                                <option value="<?php echo $fm['id']; ?>" <?php echo ((int)$team_details['foreman_id'] === (int)$fm['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($fm['firstname'] . ' ' . $fm['lastname'] . ' - ' . ($fm['position'] ?? '')); ?>
                                </option>
                            <?php endforeach; ?>
                            <?php if (!$has_current_in_list):
                                // Ensure current team's foreman remains selectable even if not active
                                // Fetch current foreman minimal info
                                $cf = null;
                                $res_cf = $conn->query('SELECT id, firstname, lastname, position FROM employees WHERE id = ' . intval($team_details['foreman_id']) . ' LIMIT 1');
                                if ($res_cf && $res_cf->num_rows > 0) { $cf = $res_cf->fetch_assoc(); }
                                if ($cf): ?>
                                    <option value="<?php echo $cf['id']; ?>" selected>
                                        <?php echo htmlspecialchars($cf['firstname'] . ' ' . $cf['lastname'] . ' - ' . ($cf['position'] ?? '')); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="status">Status:</label>
                        <select id="status" name="status" required>
                            <option value="Active" <?php echo ($team_details['status'] == 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($team_details['status'] == 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-section">
                    <h2><i class="fa fa-users"></i> Team Members</h2>
                    
                    <div class="form-group">
                        <label for="member_select">Add Member:</label>
                        <div class="member-input-group">
                            <select id="member_select">
                                <option value="">Select Employee</option>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?php echo $employee['id']; ?>">
                                        <?php echo htmlspecialchars($employee['firstname'] . ' ' . $employee['lastname'] . ' - ' . ($employee['position'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" id="add_member_btn" class="btn">+ Add</button>
                        </div>
                    </div>

                    <div class="member-table-container">
                        <table class="member-table">
                            <thead>
                                <tr>
                                    <th>Members</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="members_table_body">
                                <?php foreach ($team_details['members_details'] as $member_id => $member_detail): ?>
                                    <tr data-member-id="<?php echo $member_id; ?>">
                                        <td><?php echo htmlspecialchars($member_detail['firstname'] . ' ' . $member_detail['lastname']); ?></td>
                                        <td><button type="button" class="remove-member-btn">Remove</button></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="action-buttons">
                    <a href="project_team.php" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> Back to Teams</a>
                    <button type="submit" class="btn"><i class="fa fa-save"></i> Save Changes</button>
                </div>
            </form>
            <?php else: ?>
                <div class="form-section">
                    <h2><i class="fa fa-exclamation-triangle"></i> Error</h2>
                    <p>Project Team not found.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const memberSelect = document.getElementById('member_select');
            const addMemberBtn = document.getElementById('add_member_btn');
            const membersTableBody = document.getElementById('members_table_body');
            const membersHiddenInput = document.getElementById('members_hidden_input');

            function updateMembersHiddenInput() {
                const memberIds = [];
                membersTableBody.querySelectorAll('tr').forEach(row => {
                    memberIds.push(row.dataset.memberId);
                });
                membersHiddenInput.value = memberIds.join(',');
            }

            addMemberBtn.addEventListener('click', function() {
                const selectedOption = memberSelect.options[memberSelect.selectedIndex];
                const memberId = selectedOption.value;
                const memberName = selectedOption.textContent;

                if (memberId && !membersTableBody.querySelector(`[data-member-id="${memberId}"]`)) {
                    const newRow = document.createElement('tr');
                    newRow.dataset.memberId = memberId;
                    newRow.innerHTML = `
                        <td>${memberName}</td>
                        <td><button type="button" class="remove-member-btn">X</button></td>
                    `;
                    membersTableBody.appendChild(newRow);
                    updateMembersHiddenInput();
                    selectedOption.disabled = true; // Disable the added option in the select
                    memberSelect.value = ""; // Reset select
                }
            });

            membersTableBody.addEventListener('click', function(event) {
                if (event.target.classList.contains('remove-member-btn')) {
                    const rowToRemove = event.target.closest('tr');
                    const memberIdToRemove = rowToRemove.dataset.memberId;
                    rowToRemove.remove();
                    updateMembersHiddenInput();
                    
                    // Re-enable the option in the select dropdown
                    const optionToEnable = memberSelect.querySelector(`option[value="${memberIdToRemove}"]`);
                    if (optionToEnable) {
                        optionToEnable.disabled = false;
                    }
                }
            });

            // Initial update of hidden input based on pre-populated members
            updateMembersHiddenInput();

            // Disable already added members from the select on load
            const initialMemberIds = membersHiddenInput.value.split(',').filter(id => id !== '');
            initialMemberIds.forEach(id => {
                const optionToDisable = memberSelect.querySelector(`option[value="${id}"]`);
                if (optionToDisable) {
                    optionToDisable.disabled = true;
                }
            });
        });
    </script>
</body>
</html> 