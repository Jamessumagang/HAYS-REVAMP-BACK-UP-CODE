<?php
include 'db.php';
$foremen = [];
// Populate foremen directly from employees who have the 'Foreman' position and are Active
// Also determine if they are already assigned as a foreman to an ongoing project
$sql = "SELECT 
            e.id,
            e.lastname,
            e.firstname,
            e.middlename,
            EXISTS (
                SELECT 1 
                FROM projects p 
                WHERE p.project_status = 'Ongoing'
                  AND p.foreman = TRIM(CONCAT(e.lastname, ', ', e.firstname, ' ', IFNULL(e.middlename, '')))
            ) AS is_assigned
        FROM employees e
        WHERE e.status = 'Active' AND e.position = 'Foreman'
        ORDER BY e.lastname, e.firstname";
$foremen_query = $conn->query($sql);
if ($foremen_query && $foremen_query->num_rows > 0) {
    while ($row = $foremen_query->fetch_assoc()) {
        $full_name = trim($row['lastname'] . ', ' . $row['firstname'] . ' ' . ($row['middlename'] ?? ''));
        $foremen[] = [
            'name' => $full_name,
            'is_assigned' => !empty($row['is_assigned'])
        ];
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Add New Project</title>
    <!-- Add necessary CSS links here -->
     <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            padding: 0;
            font-family: 'Poppins', 'Montserrat', 'Inter', Arial, sans-serif;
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
        
        .form-outer {
            min-height: 100vh;
            width: 100vw;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            position: relative;
            z-index: 1;
        }
        .form-container {
            max-width: 800px;
            width: 100%;
            margin: 120px auto 0 auto;
            border: none;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 8px 32px rgba(37,99,235,0.10), 0 1.5px 8px rgba(0,0,0,0.04);
            padding: 40px 48px 80px 48px;
            box-sizing: border-box;
            position: relative;
        }
        .form-container h1 {
            margin-top: 0;
            font-size: 2em;
            margin-bottom: 30px;
            color: #2563eb;
            text-align: center;
            letter-spacing: 1px;
        }
        .form-group {
            display: flex;
            align-items: center;
            margin-bottom: 28px;
        }
        .form-group label {
            flex: 0 0 180px;
            font-size: 1.15em;
            margin-right: 10px;
            color: #2563eb;
            font-weight: 600;
        }
        .form-group input[type="text"],
        .form-group input[type="date"],
        .form-group select {
            flex: 1;
            padding: 14px 18px;
            font-size: 1.1em;
            border: 2px solid #e0e7ef;
            border-radius: 12px;
            outline: none;
            transition: border 0.2s;
            background: #f7fafd;
        }
        .form-group input[type="text"]:focus,
        .form-group input[type="date"]:focus,
        .form-group select:focus {
            border: 2px solid #2563eb;
            background: #fff;
        }
        .form-group input[type="file"] {
            flex: 1;
            font-size: 1.1em;
        }
        .phase-btn {
            padding: 10px 20px;
            border: 2px solid #e0e7ef;
            border-radius: 8px;
            background: #f7fafd;
            color: #2563eb;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            flex-shrink: 0;
            white-space: nowrap;
            min-width: 80px;
        }
        .phase-btn:hover {
            border-color: #2563eb;
            background: #e0e7ff;
        }
        .phase-btn.selected {
            background: #2563eb;
            color: white;
            border-color: #2563eb;
        }
        fieldset {
            border: 2px solid #e0e7ef;
            border-radius: 8px;
            padding: 15px;
            margin: 0;
        }
        legend {
            font-size: 1.15em;
            color: #2563eb;
            font-weight: 600;
            padding: 0 10px;
        }
        .form-group img {
            margin-top: 10px;
            max-width: 200px;
            height: auto;
        }
        .form-actions {
            position: absolute;
            bottom: 30px;
            right: 40px;
            display: flex;
            gap: 20px;
        }
        .form-actions button {
            background: linear-gradient(90deg, #2563eb 0%, #4db3ff 100%);
            color: white;
            padding: 12px 50px;
            border: none;
            border-radius: 6px;
            font-size: 1.2em;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s, box-shadow 0.2s;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(37,99,235,0.08);
        }
        .form-actions a {
            background: linear-gradient(90deg, #ef4444 0%, #f43f5e 100%);
            color: white;
            padding: 12px 50px;
            border: none;
            border-radius: 6px;
            font-size: 1.2em;
            cursor: pointer;
            text-decoration: none;
            transition: background 0.2s, box-shadow 0.2s;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(239,68,68,0.08);
        }
        .form-actions button:hover {
            background: linear-gradient(90deg, #1746a0 0%, #2563eb 100%);
            box-shadow: 0 4px 16px rgba(37,99,235,0.12);
        }
        .form-actions a:hover {
            background: linear-gradient(90deg, #b91c1c 0%, #dc2626 100%);
            box-shadow: 0 4px 16px rgba(239,68,68,0.12);
        }
        @media (max-width: 700px) {
            .form-container {
                padding: 10px 5px 70px 5px;
            }
            .form-group {
                flex-direction: column;
                align-items: flex-start;
            }
            .form-group label {
                font-size: 1em;
                flex: none;
                margin-right: 0;
                margin-bottom: 5px;
            }
            .form-group input[type="text"],
            .form-group input[type="date"],
            .form-group input[type="file"] {
                width: 100%;
                padding: 8px 10px;
            }
            .form-actions {
                right: 10px;
                bottom: 10px;
                gap: 10px;
            }
            .form-actions button,
            .form-actions a {
                padding: 10px 20px;
                font-size: 1em;
            }
        }
    </style>
</head>
<body>
    <div class="background-overlay"></div>
    <div class="form-outer">
        <form class="form-container" action="process_add_project.php" method="POST" enctype="multipart/form-data">
            <h1>Add New Project</h1>
            <div class="form-group">
                <label for="project_name">Project Name:</label>
                <input type="text" id="project_name" name="project_name" required>
            </div>
            <div class="form-group">
                <label for="start_date">Start Date:</label>
                <input type="date" id="start_date" name="start_date" required>
            </div>
            <div class="form-group">
                <label for="deadline">Deadline:</label>
                <input type="date" id="deadline" name="deadline" required>
            </div>
             <div class="form-group">
                <label for="location">Location:</label>
                <input type="text" id="location" name="location" required>
            </div>
            <div class="form-group">
                <label for="project_cost">Project Cost:</label>
                <input type="text" id="project_cost" name="project_cost" required>
            </div>
            <div class="form-group">
                <label for="client_name">Client Name:</label>
                <input type="text" id="client_name" name="client_name" required>
            </div>
            <div class="form-group">
                <label for="client_number">Client Number:</label>
                <input type="text" id="client_number" name="client_number" required>
            </div>
            <div class="form-group">
                <label for="foreman">Foreman:</label>
                <select id="foreman" name="foreman" required>
                    <?php foreach ($foremen as $f): ?>
                        <?php 
                            $name = is_array($f) ? ($f['name'] ?? '') : $f; 
                            $assigned = is_array($f) ? !empty($f['is_assigned']) : false; 
                        ?>
                        <option value="<?= htmlspecialchars($name) ?>" <?= $assigned ? 'disabled' : '' ?> title="<?= $assigned ? 'Already assigned to an ongoing project' : 'Available' ?>">
                            <?= htmlspecialchars($name) ?><?= $assigned ? ' (Assigned)' : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="project_type">Project Type:</label>
                <input type="text" id="project_type" name="project_type" required>
            </div>
            <div class="form-group">
                <label for="project_status">Project Status:</label>
                <select id="project_status" name="project_status" required>
                    <option value="Ongoing">Ongoing</option>
                    <option value="Finished">Finished</option>
                    <option value="Cancelled">Cancelled</option>
                </select>
            </div>
            <div class="form-group">
                <fieldset>
                    <legend>Project Phases:</legend>
                    <div style="display: flex; flex-wrap: nowrap; gap: 10px; margin-top: 10px; overflow-x: auto;">
                        <button type="button" class="phase-btn" data-phase="Phase 1" onclick="togglePhase(this)" aria-pressed="false">Phase 1</button>
                        <button type="button" class="phase-btn" data-phase="Phase 2" onclick="togglePhase(this)" aria-pressed="false">Phase 2</button>
                        <button type="button" class="phase-btn" data-phase="Phase 3" onclick="togglePhase(this)" aria-pressed="false">Phase 3</button>
                        <button type="button" class="phase-btn" data-phase="Phase 4" onclick="togglePhase(this)" aria-pressed="false">Phase 4</button>
                        <button type="button" class="phase-btn" data-phase="Phase 5" onclick="togglePhase(this)" aria-pressed="false">Phase 5</button>
                    </div>
                    <input type="hidden" id="project_divisions" name="project_divisions" value="">
                    <div id="selected-phases" style="margin-top: 30px; font-size: 0.9em; color: #666; margin:30px;" aria-live="polite"></div>
                </fieldset>
            </div>
             <div class="form-group">
                <label for="project_image">Project Image:</label>
                <input type="file" id="project_image" name="project_image" accept="image/*">
            </div>
            <div class="form-actions">
                <button type="submit">Add Project</button>
                <a href="project_list.php">Close</a>
            </div>
        </form>
    </div>
    
    <script>
        let selectedPhases = [];
        
        function togglePhase(button) {
            const phase = button.getAttribute('data-phase');
            
            if (button.classList.contains('selected')) {
                // Remove phase
                button.classList.remove('selected');
                button.setAttribute('aria-pressed', 'false');
                selectedPhases = selectedPhases.filter(p => p !== phase);
            } else {
                // Add phase
                button.classList.add('selected');
                button.setAttribute('aria-pressed', 'true');
                selectedPhases.push(phase);
            }
            
            // Update hidden input and display
            updatePhases();
        }
        
        function updatePhases() {
            const hiddenInput = document.getElementById('project_divisions');
            const displayDiv = document.getElementById('selected-phases');
            
            if (!hiddenInput || !displayDiv) {
                console.error('Required elements not found');
                return;
            }
            
            hiddenInput.value = selectedPhases.join(', ');
            
            if (selectedPhases.length > 0) {
                displayDiv.innerHTML = '<strong>Selected phases:</strong> ' + selectedPhases.join(', ');
                displayDiv.style.color = '#2563eb';
                displayDiv.style.fontWeight = '500';
            } else {
                displayDiv.innerHTML = '<em>No phases selected</em>';
                displayDiv.style.color = '#666';
                displayDiv.style.fontWeight = 'normal';
            }
        }
        
        // Initialize display on page load
        document.addEventListener('DOMContentLoaded', function() {
            updatePhases();
        });
        
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            if (selectedPhases.length === 0) {
                e.preventDefault();
                alert('Please select at least one phase.');
                return false;
            }
            
            // Validate client number
            const clientNumber = document.getElementById('client_number').value;
            if (clientNumber.length !== 11 || !/^\d{11}$/.test(clientNumber)) {
                e.preventDefault();
                alert('Client number must be exactly 11 digits.');
                return false;
            }
            
            // Validate project cost
            const projectCost = document.getElementById('project_cost').value;
            if (!/^\d+(\.\d{1,2})?$/.test(projectCost) || projectCost <= 0) {
                e.preventDefault();
                alert('Project cost must be a valid positive number.');
                return false;
            }
        });
        
        // Restrict client number input to numbers only
        document.getElementById('client_number').addEventListener('input', function(e) {
            // Remove any non-digit characters
            this.value = this.value.replace(/\D/g, '');
            
            // Limit to 11 digits
            if (this.value.length > 11) {
                this.value = this.value.slice(0, 11);
            }
        });
        
        // Restrict project cost to numbers only
        document.getElementById('project_cost').addEventListener('input', function(e) {
            // Allow only numbers and decimal point
            this.value = this.value.replace(/[^0-9.]/g, '');
            
            // Ensure only one decimal point
            const parts = this.value.split('.');
            if (parts.length > 2) {
                this.value = parts[0] + '.' + parts.slice(1).join('');
            }
            
            // Limit decimal places to 2
            if (parts.length === 2 && parts[1].length > 2) {
                this.value = parts[0] + '.' + parts[1].slice(0, 2);
            }
        });
    </script>
</body>
</html> 