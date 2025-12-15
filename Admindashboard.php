
<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Search and filter logic
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$status_filter = isset($_GET['proj_status']) ? strtolower(trim($_GET['proj_status'])) : '';

include 'db.php';

// Build WHERE clause for search + status filter
$whereParts = [];
$params = [];
$types = '';
if ($search !== '') {
    $whereParts[] = "(project_name LIKE ? OR deadline LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ss';
}
if ($status_filter !== '' && $status_filter !== 'all') {
    if ($status_filter === 'completed' || $status_filter === 'finished') {
        // Treat finished/completed the same
        $whereParts[] = "LOWER(project_status) IN ('completed','finished')";
    } elseif ($status_filter === 'ongoing') {
        $whereParts[] = "LOWER(project_status) = 'ongoing'";
    } elseif ($status_filter === 'cancelled' || $status_filter === 'canceled') {
        $whereParts[] = "LOWER(project_status) = 'cancelled'";
    }
}
$where = count($whereParts) ? ('WHERE ' . implode(' AND ', $whereParts)) : '';

// Fetch recent projects (e.g., last 5), including image_path, project_id, and project_status, with search
$sql = "SELECT project_id, project_name, deadline, image_path, project_status FROM projects $where ORDER BY project_id DESC LIMIT 5";
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Modern CSS Reset */
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --secondary: #64748b;
            --success: #22c55e;
            --danger: #ef4444;
            --warning: #f59e0b;
            --background: #f8fafc;
            --surface: #ffffff;
            --text: #1e293b;
            --text-light: #64748b;
            --border: #e2e8f0;
            --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
            --shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
            --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1);
        }

        /* Dark Theme Variable Overrides */
        :root[data-theme="dark"] {
            --primary: #3b82f6;
            --primary-dark: #2563eb;
            --secondary: #94a3b8;
            --success: #22c55e;
            --danger: #ef4444;
            --warning: #f59e0b;
            --background: #0f172a;
            --surface: #0b1220;
            --text: #e5e7eb;
            --text-light: #94a3b8;
            --border: #334155;
        }

        /* Base Styles */
        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: var(--background);
            color: var(--text);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: var(--surface);
            padding: 1rem 2rem;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 1000;
            backdrop-filter: blur(8px);
            background-color: rgba(255, 255, 255, 0.9);
        }

        :root[data-theme="dark"] .header {
            background-color: rgba(2, 6, 23, 0.8);
        }

        .logo {
            font-weight: 700;
            font-size: 1.5rem;
            color: var(--primary);
            letter-spacing: -0.5px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .icon {
            font-size: 1.25rem;
            color: var(--primary);
            transition: all 0.2s ease;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 0.5rem;
        }

        .icon:hover {
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary-dark);
        }

        .logout-btn {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            padding: 9px 16px;
            color: white;
            font-weight: 800;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1rem;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
            position: relative;
            overflow: hidden;
        }

        .logout-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transition: left 0.5s;
        }

        .logout-btn:hover::before {
            left: 100%;
        }

        .logout-btn:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
        }

        .logout-btn:active {
            transform: translateY(0);
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
        }

        .logout-btn i {
            font-size: 1em;
            transition: transform 0.3s ease;
        }

        .logout-btn:hover i {
            transform: translateX(-2px);
        }

        /* Theme Toggle */
        .theme-toggle {
            background: transparent;
            color: var(--text);
            border: 1px solid var(--border);
            padding: 0.5rem 0.75rem;
            border-radius: 0.5rem;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s ease;
        }
        .theme-toggle:hover {
            background: rgba(37, 99, 235, 0.08);
        }

        /* Container */
        .container {
            display: flex;
            min-height: calc(100vh - 4rem);
        }

        /* Sidebar */
        .sidebar {
            width: 280px;
            background: var(--surface);
            box-shadow: var(--shadow);
            padding: 1.5rem 0;
            position: relative;
            transition: all 0.3s ease;
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
        }

        .sidebar li {
            align-items: center;
            padding: 0.875rem 1.5rem;
            color: var(--text);
            cursor: pointer;
            transition: all 0.2s ease;
            margin: 0.25rem 0;
            border-radius: 0.5rem;
            margin: 0 0.75rem;
        }

        .sidebar li:hover {
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary);
        }

        .sidebar li i {
            margin-right: 0.75rem;
            font-size: 1.125rem;
            width: 1.5rem;
            text-align: center;
        }

        .sidebar a {
            color: inherit;
            text-decoration: none;
            width: 100%;
            display: flex;
            align-items: center;
            font-weight: 500;
        }

        /* Dropdown */
        .sidebar .dropdown .arrow {
            margin-left: auto;
            transition: transform 0.2s ease;
        }

        .sidebar .dropdown.active .arrow {
            transform: rotate(180deg);
        }

        .sidebar .dropdown-menu {
            display: none;
            background-color: rgba(37, 99, 235, 0.05);
            margin: 0.25rem 0.75rem;
            border-radius: 0.5rem;
            overflow: hidden;
            padding: 0.5rem;
        }

        .sidebar .dropdown.active .dropdown-menu {
            display: block;
        }

        .sidebar .dropdown-menu li {
            padding: 0.75rem 1.5rem;
            font-size: 0.875rem;
            color: var(--text);
            margin: 0.25rem 0;
            border-radius: 0.5rem;
            transition: all 0.2s ease;
        }

        .sidebar .dropdown-menu li:hover {
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary);
        }

        .sidebar .dropdown-menu li a {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: inherit;
            text-decoration: none;
            width: 100%;
        }

        .sidebar .dropdown-menu li a i {
            font-size: 1rem;
            width: 1.25rem;
            text-align: center;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 2rem;
            background: var(--background);
        }

        .main-content h2 {
            color: var(--text);
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
        }

        /* Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .dashboard-card {
            background: var(--surface);
            border-radius: 1rem;
            padding: 1.5rem;
            display: flex;
            gap: 1.25rem;
            align-items: center;
            transition: all 0.3s ease;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
        }

        .dashboard-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .card-icon {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            border-radius: 0.75rem;
            width: 3.5rem;
            height: 3.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }

        .card-title {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-light);
            margin-bottom: 0.25rem;
        }

        .card-value {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text);
        }

        /* Table Styles */
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            border-radius: 1rem;
            overflow: hidden;
            background: var(--surface);
            box-shadow: var(--shadow);
            margin-top: 1rem;
        }

        th, td {
            padding: 1rem 1.5rem;
            border-bottom: 1px solid var(--border);
        }

        th {
            background-color: rgba(37, 99, 235, 0.05);
            font-weight: 600;
            color: var(--text);
            text-align: left;
            font-size: 0.875rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        tr:last-child td {
            border-bottom: none;
        }

        tr:hover {
            background-color: rgba(37, 99, 235, 0.02);
        }

        .employee-img {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 0.5rem;
            object-fit: cover;
            border: 2px solid var(--border);
        }

        /* Buttons */
        .action-btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 0.5rem;
            color: white;
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 500;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            margin-right: 0.5rem;
        }

        .edit-btn {
            background-color: var(--warning);
        }

        .edit-btn:hover {
            background-color: #d97706;
            transform: translateY(-1px);
        }

        .delete-btn {
            background-color: var(--danger);
        }

        .delete-btn:hover {
            background-color: #dc2626;
            transform: translateY(-1px);
        }

        /* Responsive Design */
        @media (max-width: 1024px) {
            .sidebar {
                width: 240px;
            }
        }

        @media (max-width: 768px) {
            .container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                padding: 1rem 0;
            }

            .main-content {
                padding: 1.5rem;
            }

            .dashboard-cards {
                grid-template-columns: 1fr;
            }

            .header {
                padding: 1rem;
            }
        }
        .search-bar-container {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 1rem;
        }
        .search-input {
            padding: 8px 14px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
            font-size: 1em;
            background: #fff;
            color: #222;
            min-width: 220px;
        }
        .search-btn {
            background: var(--primary);
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 8px 18px;
            font-size: 1em;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }
        .search-btn:hover {
            background: var(--primary-dark);
        }
        /* Messenger Chat Bubble Styles */
        .message-bubble {
            display: inline-block;
            padding: 16px 22px;
            border-radius: 22px;
            margin-bottom: 10px;
            max-width: 80%;
            word-break: break-word;
            font-size: 1.08em;
            box-shadow: 0 2px 12px rgba(37,99,235,0.07);
            transition: box-shadow 0.2s, background 0.2s;
        }
        .message-sent {
            background: linear-gradient(135deg, #2563eb 80%, #60a5fa 100%);
            color: #fff;
            align-self: flex-end;
            border-bottom-right-radius: 10px;
            margin-left: 20%;
            text-align: left;
        }
        .message-received {
            background: #f1f5fa;
            color: #222;
            align-self: flex-start;
            border-bottom-left-radius: 10px;
            margin-right: 20%;
            text-align: left;
        }
        .message-bubble:hover {
            box-shadow: 0 4px 18px rgba(37,99,235,0.13);
            background: #e0e7ff;
            color: #222;
        }
        .message-meta {
            font-size: 0.85em;
            color: #888;
            margin-top: 4px;
            margin-bottom: 14px;
            text-align: right;
        }
        .date-separator {
            text-align: center;
            color: #aaa;
            font-size: 0.9em;
            margin: 18px 0 10px 0;
            font-weight: 500;
        }
        .unread-badge {
            display: inline-block;
            background: #ef4444;
            color: #fff;
            font-size: 0.95em;
            font-weight: 700;
            border-radius: 12px;
            padding: 2px 12px;
            min-width: 24px;
            text-align: center;
            line-height: 1.2;
            margin-left: 8px;
        }
        
.logo-img {
    height: 38px;
    width: auto;
    border-radius: 4px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.07);
    display: inline-block;
}

/* Project Status Badge Styles */
.project-status-badge {
    display: inline-block;
    padding: 4px 12px;
    border-radius: 20px;
    font-size: 0.85em;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.project-status-badge.completed {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #bbf7d0;
}
.project-status-badge.ongoing {
    background: #dbeafe;
    color: #1e40af;
    border: 1px solid #93c5fd;
}
.project-status-badge.cancelled {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}
    </style>
</head>
<body>
    <div class="header">
    <div class="logo">
            <img src="./images/rsrs.jfif" alt="RS Builders Logo" class="logo-img"> 
        </div>
        <div class="header-right">
            <button type="button" id="themeToggle" class="theme-toggle" aria-label="Toggle theme">🌙 Dark</button>
            <a href="logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>
    </div>
    <div class="container">
        <nav class="sidebar">
            <ul>
                <li><a href="Admindashboard.php"><i class="fa fa-home"></i> DASHBOARD</a></li>
                <li><a href="employee_list.php"><i class="fa fa-users"></i> Employee List</a></li>
                <li><a href="project_list.php"><i class="fa fa-list"></i> Project List</a></li>
                <li><a href="user_list.php"><i class="fa fa-user"></i> Users</a></li>
                <li class="dropdown <?php echo (basename($_SERVER['PHP_SELF']) == 'position.php' || basename($_SERVER['PHP_SELF']) == 'project_team.php') ? 'active' : ''; ?>">
                    <a href="#"><i class="fa fa-wrench"></i> Maintenance <span class="arrow">&#9662;</span></a>
                    <ul class="dropdown-menu">
                        <li class="<?php echo (basename($_SERVER['PHP_SELF']) == 'position.php') ? 'active' : ''; ?>"><a href="position.php"><i class="fa fa-user-tie"></i> Position</a></li>
                        <li class="<?php echo (basename($_SERVER['PHP_SELF']) == 'project_team.php') ? 'active' : ''; ?>"><a href="project_team.php"><i class="fa fa-users-cog"></i> Project Team</a></li>
                    </ul>
                </li>
                <li><a href="payroll.php"><i class="fa fa-money-bill"></i> Payroll</a></li>
            </ul>
        </nav>
        <main class="main-content">
            <!-- All contact message code removed; dashboard now only shows recent projects -->
            <h2>Recent Projects</h2>
            <div class="search-bar-container">
                <form method="get" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                    <input type="text" name="search" class="search-input" placeholder="Search project or deadline..." value="<?= htmlspecialchars($search) ?>">
                    <select name="proj_status" class="search-input" style="min-width: 200px;">
                        <?php $current = $status_filter ?: 'all'; ?>
                        <option value="all" <?= $current === 'all' ? 'selected' : '' ?>>All statuses</option>
                        <option value="completed" <?= $current === 'completed' ? 'selected' : '' ?>>Completed</option>
                        <option value="ongoing" <?= $current === 'ongoing' ? 'selected' : '' ?>>Ongoing</option>
                        <option value="cancelled" <?= $current === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                    </select>
                    <button type="submit" class="search-btn"><i class="fa fa-search"></i> Search</button>
                </form>
            </div>
            <?php
            if ($result->num_rows > 0) {
                echo "<table>";
                echo "<thead>";
                echo "<tr>";
                echo "<th>Image</th>";
                echo "<th>Project Name</th>";
                echo "<th>Deadline</th>";
                echo "<th>Status</th>";
                echo "<th>Actions</th>";
                echo "</tr>";
                echo "</thead>";
                echo "<tbody>";

                // Output data of each row
                while($row = $result->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>";
                    if (!empty($row['image_path'])) {
                        // Display image if image_path is not empty
                        echo "<img src=\"" . htmlspecialchars($row['image_path']) . "\" alt=\"Project Image\" class=\"employee-img\"> ";
                    } else {
                        echo "No Image"; // Placeholder if no image
                    }
                    echo "</td>";
                    echo "<td>" . htmlspecialchars($row["project_name"]) . "</td>";
                    echo "<td>" . htmlspecialchars($row["deadline"]) . "</td>";
                    
                    // Project status badge
                    $status = strtolower($row["project_status"]);
                    $statusClass = '';
                    $statusText = '';
                    
                    switch($status) {
                        case 'finished':
                        case 'completed':
                            $statusClass = 'completed';
                            $statusText = 'Completed';
                            break;
                        case 'ongoing':
                            $statusClass = 'ongoing';
                            $statusText = 'Ongoing';
                            break;
                        case 'cancelled':
                            $statusClass = 'cancelled';
                            $statusText = 'Cancelled';
                            break;
                        default:
                            $statusClass = 'ongoing';
                            $statusText = 'Ongoing';
                    }
                    
                    echo "<td><span class=\"project-status-badge $statusClass\">$statusText</span></td>";
                    echo "<td>";
                    // Delete button only
                    echo "<a href=\"delete_project.php?id=" . $row["project_id"] . "\" class=\"action-btn delete-btn\" data-project=\"" . htmlspecialchars($row["project_name"]) . "\">Delete</a>";
                    echo "</td>";
                    echo "</tr>";
                }

                echo "</tbody>";
                echo "</table>";
            } else {
                echo "<p>No recent projects found.</p>";
            }

            $stmt->close();
            $conn->close();
            ?>
        </main>
    </div>
    <script>
document.addEventListener('DOMContentLoaded', function() {
    const rootEl = document.documentElement;
    const toggleBtn = document.getElementById('themeToggle');
    function applyTheme(theme) {
        if (theme === 'dark') {
            rootEl.setAttribute('data-theme', 'dark');
            if (toggleBtn) toggleBtn.textContent = '☀️ Light';
        } else {
            rootEl.removeAttribute('data-theme');
            if (toggleBtn) toggleBtn.textContent = '🌙 Dark';
        }
    }
    const savedTheme = localStorage.getItem('theme');
    if (savedTheme) {
        applyTheme(savedTheme);
    } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        applyTheme('dark');
    } else {
        applyTheme('light');
    }
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
            const newTheme = isDark ? 'light' : 'dark';
            applyTheme(newTheme);
            localStorage.setItem('theme', newTheme);
        });
    }
});
document.querySelectorAll('.sidebar .dropdown > a').forEach(function(dropdownToggle) {
    dropdownToggle.addEventListener('click', function(e) {
        e.preventDefault();
        var parent = this.parentElement;
        parent.classList.toggle('active');
    });
});

// Delete project with confirmation
document.querySelectorAll('a.delete-btn').forEach(function(link){
    link.addEventListener('click', function(e){
        e.preventDefault();
        var href = this.getAttribute('href');
        var projectName = this.getAttribute('data-project') || 'this project';
        
        if (confirm('Are you sure you want to delete "' + projectName + '"? This action cannot be undone.')) {
            // Show loading state
            var originalText = this.innerHTML;
            this.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Deleting...';
            this.style.pointerEvents = 'none';
            
            // Make AJAX request to delete the project
            fetch(href, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(function(response) {
                return response.json();
            })
            .then(function(data) {
                if (data.success) {
                    // Show success message
                    alert('Project "' + projectName + '" has been deleted successfully!');
                    // Reload the page to show updated list
                    window.location.reload();
                } else {
                    // Show error message
                    alert('Failed to delete project: ' + (data.message || 'Unknown error'));
                    // Restore button state
                    link.innerHTML = originalText;
                    link.style.pointerEvents = 'auto';
                }
            })
            .catch(function(error) {
                // Show error message
                alert('Error deleting project: ' + error.message);
                // Restore button state
                link.innerHTML = originalText;
                link.style.pointerEvents = 'auto';
            });
        }
    });
});

    </script>
</body>
</html>