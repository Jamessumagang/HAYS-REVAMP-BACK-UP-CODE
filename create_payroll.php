<?php
/*
Creates an interactive Payroll builder with a date range, dynamic rows,
and automatic per-row total calculation. No server persistence yet; the
Create button exports the table as CSV the user can download.
Now also pulls active employees from DB so selecting an employee auto-fills
their position.
*/

// Load employees for dropdown
$employees = [];
$projects = [];
$existing_batch = null;
$existing_lines = [];
try {
    require_once __DIR__ . '/db.php';
    if (isset($conn) && $conn instanceof mysqli) {
        $sql = "SELECT e.id, e.firstname, e.middlename, e.lastname, e.position, p.daily_rate AS daily_salary
                FROM employees e
                LEFT JOIN positions p ON p.position_name = e.position
                WHERE e.status='Active'
                ORDER BY e.lastname, e.firstname";
        if ($res = $conn->query($sql)) {
            while ($r = $res->fetch_assoc()) {
                $full = trim(($r['lastname'] ?? '') . ', ' . ($r['firstname'] ?? '') . ' ' . ($r['middlename'] ?? ''));
                $employees[] = [
                    'id' => (int)$r['id'],
                    'name' => $full,
                    'position' => (string)$r['position'],
                    'daily_salary' => isset($r['daily_salary']) ? (float)$r['daily_salary'] : null
                ];
            }
            $res->free();
        }
        
        // Load projects for dropdown
        $projects_sql = "SELECT project_id, project_name FROM projects ORDER BY project_name";
        if ($projects_res = $conn->query($projects_sql)) {
            while ($project_row = $projects_res->fetch_assoc()) {
                $projects[] = [
                    'id' => (int)$project_row['project_id'],
                    'name' => $project_row['project_name']
                ];
            }
            $projects_res->free();
        }
    }
    // If editing an existing batch, load header and lines
    if (isset($_GET['id']) && ctype_digit($_GET['id'])) {
        $edit_id = (int)$_GET['id'];
        if ($stmt = $conn->prepare("SELECT id, date_from, date_to, created_at FROM payroll_batches WHERE id=?")) {
            $stmt->bind_param('i', $edit_id);
            if ($stmt->execute()) {
                $res = $stmt->get_result();
                if ($res) { $existing_batch = $res->fetch_assoc(); }
            }
            $stmt->close();
        }
        if ($stmt2 = $conn->prepare("SELECT employee_id, employee_name, position, daily_salary, days_present, halfdays, cash_advance, holiday_pay, overtime_pay, total_pay, project_name FROM payroll_lines WHERE batch_id=? ORDER BY id")) {
            $stmt2->bind_param('i', $edit_id);
            if ($stmt2->execute()) {
                $res2 = $stmt2->get_result();
                while ($row = $res2->fetch_assoc()) { $existing_lines[] = $row; }
            }
            $stmt2->close();
        }
    }
} catch (Throwable $e) {
    // Fail quietly; page will still work without employee linking
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title>Create payroll</title>
	<!-- Font Awesome for icons to match dashboard header -->
	<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		:root {
			--brand:#4472c4;
			--brand-dark:#335aa0;
			--table-border:#9fb6e3;
			--bg:#f7f9fc;
			--surface:#ffffff; /* match Admindashboard */
			--text:#1e293b;
			--border:#e2e8f0;
		}

		/* Header styles aligned with Admindashboard.php */
		.header { display:flex; justify-content:space-between; align-items:center; padding: 1rem 2rem; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1); position: sticky; top:0; z-index:1000; backdrop-filter: blur(8px); }
		.logo { font-weight:700; font-size:1.5rem; color: var(--brand); letter-spacing: -0.5px; display:flex; align-items:center; gap:.75rem; }
		.subnav { max-width:1100px; margin: 8px auto 0; padding: 0 16px; }
		.logo-img { height: 38px; width: auto; border-radius: 4px; background: #fff; box-shadow: 0 2px 8px rgba(0,0,0,0.07); display:inline-block; }
		.header-right { display:flex; align-items:center; gap:1.5rem; }
		.theme-toggle { background: transparent; color: #1e293b; border: 1px solid #e2e8f0; padding: 0.5rem .75rem; border-radius:.5rem; cursor:pointer; font-weight:600; }
		.theme-toggle:hover { background: rgba(37, 99, 235, 0.08); }
.logout-btn { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); padding: 9px 16px; color:#fff; font-weight:800; border:none; border-radius:12px; text-decoration:none; display:inline-flex; align-items:center; gap:.5rem; box-shadow:0 4px 12px rgba(239,68,68,.3); }
.logout-btn:hover { background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%); }
.logout-btn i { font-size:1em; }
		:root[data-theme="dark"] .header { background-color: rgba(2,6,23,0.8); }

		* { box-sizing: border-box; }
		body {
			margin: 0;
			font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, "Apple Color Emoji", "Segoe UI Emoji";
			background: var(--bg);
			color: #111827;
		}



		.container {
			max-width: 1500px;
			margin: 28px auto 60px;
			padding: 0 16px;
		}

		h1 {
			text-align: center;
			margin: 16px 0 8px;
		}

		.date-range {
			display: grid;
			grid-template-columns: 1fr 1fr;
			gap: 24px;
			justify-items: center;
			margin: 10px auto 18px;
			max-width: 560px;
		}

		.label {
			font-size: 12px;
			font-weight: 600;
			text-transform: uppercase;
			color: #374151;
			text-align: center;
			margin-bottom: 6px;
		}

		.input {
			width: 100%;
			padding: 10px 12px;
			border: 1px solid var(--table-border);
			border-radius: 6px;
			background: white;
		}

		.table-wrap { overflow: visible; background: white; border-radius: 8px; border: 1px solid var(--table-border); }
		table { width: 100%; border-collapse: collapse; table-layout: auto; }
		thead th { position: sticky; top: 0; background: #e8efff; }
		th, td { border: 1px solid var(--table-border); padding: 6px 6px; text-align: left; min-width: 0 !important; word-wrap: break-word; white-space: normal; overflow: hidden; text-overflow: ellipsis; }
		th { font-size: 13px; color: #1f2937; }
		td input, td select { width: 100%; border: none; outline: none; padding: 6px 4px; background: transparent; font-size: 14px; }





		td input:focus { background: #f3f6ff; }
		td.numeric, th.numeric { text-align: right; }

		.row-actions { display: flex; gap: 8px; align-items: center; justify-content: center; }
		.icon-btn { background: transparent; border: 1px solid var(--table-border); border-radius: 6px; padding: 6px 8px; cursor: pointer; }
		.icon-btn:hover { background: #f2f6ff; }

		.actions {
			display: flex;
			gap: 14px;
			justify-content: center;
			margin-top: 18px;
		}

		.primary, .secondary { display: inline-block; text-decoration: none; font-family: inherit; font-size: 16px; line-height: 1; }
		.primary { background: var(--brand); color: white; border: none; padding: 12px 22px; border-radius: 8px; cursor: pointer; font-weight: 700; }
		.primary:hover { background: var(--brand-dark); }
		.secondary { background: white; color: #1f2937; border: 1px solid var(--table-border); padding: 10px 18px; border-radius: 8px; cursor: pointer; font-weight: 600; }

		@media (max-width: 1200px) {
			.container { max-width: 100%; padding: 0 12px; }
		}

		@media (max-width: 992px) {
			.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
			table { min-width: 900px; }
		}

		@media (max-width: 640px) {
			.date-range { grid-template-columns: 1fr; }
			.table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
			table { min-width: 800px; }
			/* Slightly smaller font for selects on narrow screens */
			select[data-field="employee"] { font-size: 14px; }
		}

		/* Hide spinner arrows on all number inputs */
		input[type="number"]::-webkit-outer-spin-button,
		input[type="number"]::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
		input[type="number"] { -moz-appearance: textfield; }

		/* Styled toast alerts */
		.toast-container { position: fixed; top: 16px; left: 50%; transform: translateX(-50%); z-index: 2000; display: flex; flex-direction: column; gap: 10px; }
		.toast { min-width: 280px; max-width: 92vw; background: #fff; color: #111827; border: 1px solid #e5e7eb; box-shadow: 0 10px 20px rgba(0,0,0,.08); border-radius: 12px; padding: 12px 14px; display: flex; align-items: flex-start; gap: 10px; animation: slideDown .2s ease-out; }
		.toast .icon { flex: 0 0 auto; width: 22px; height: 22px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; color: #fff; }
		.toast .content { flex: 1; font-weight: 600; font-size: 14px; }
		.toast .close { background: transparent; border: none; color: #6b7280; cursor: pointer; font-size: 16px; line-height: 1; }
		.toast-error { border-color: #fecaca; }
		.toast-error .icon { background: #ef4444; }
		.toast-success { border-color: #bbf7d0; }
		.toast-success .icon { background: #22c55e; }
		@keyframes slideDown { from { transform: translate(-50%, -8px); opacity: 0; } to { transform: translate(-50%, 0); opacity: 1; } }
	</style>
</head>
<body>
	<div class="header">
		<div class="logo">
			<img src="./images/rsrs.jpeg" alt="RS Builders Logo" class="logo-img">
			
		</div>
		<div class="header-right">
			<a href="logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
		</div>
	</div>

	<div class="container">
		<h1>Create payroll</h1>
		<div class="date-range">
			<div style="width: 100%;">
				<div class="label">From</div>
				<input id="dateFrom" class="input" type="date" />
			</div>
			<div style="width: 100%;">
				<div class="label">To</div>
				<input id="dateTo" class="input" type="date" />
			</div>
		</div>

		<div class="table-wrap">
			<table id="payrollTable">
				<thead>
					<tr>
						<th style="min-width:700px;">Employee</th>
						<th style="min-width:130px;">Position</th>
						<th class="numeric" style="min-width:120px;">Daily Salary</th>
						<th class="numeric" style="min-width:110px;">Days Present</th>
						<th class="numeric" style="min-width:100px;">Halfdays</th>
						<th class="numeric" style="min-width:120px;">Cash Advance</th>
						<th class="numeric" style="min-width:110px;">Holiday Pay</th>
						<th class="numeric" style="min-width:110px;">Overtime Pay</th>
						<th class="numeric" style="min-width:120px;">Total Pay</th>
						<th style="min-width:160px;">Project Name</th>
						<th style="min-width:80px;">Actions</th>
					</tr>
				</thead>
				<tbody id="payrollBody"></tbody>
			</table>
		</div>

		<div class="actions">
			<a href="payroll.php" class="primary">CANCEL</a>
			<button id="connectBtn" class="primary" type="button">CREATE</button>
		</div>
	</div>

	<template id="rowTemplate">
		<tr>
			<td>
				<select data-field="employee" style="width:100%;border:none;outline:none;background:transparent;padding:6px 4px; max-width: 100%;">
					<option value="">Select employee…</option>
				</select>
			</td>
			<td><input type="text" placeholder="Position" data-field="position" readonly /></td>
			<td class="numeric"><input type="number" step="0.01" min="0" placeholder="0.00" data-field="dailySalary" style="text-align:right;" /></td>
			<td class="numeric"><input type="number" step="0.5" min="0" placeholder="0" data-field="daysPresent" style="text-align:right;" /></td>
			<td class="numeric"><input type="number" step="0.5" min="0" placeholder="0" data-field="halfdays" style="text-align:right;" /></td>
			<td class="numeric"><input type="number" step="0.01" min="0" placeholder="0.00" data-field="cashAdvance" style="text-align:right;" /></td>
			<td class="numeric"><input type="number" step="1" min="0" max="9" placeholder="0" data-field="holidayPay" style="text-align:right;" /></td>
			<td class="numeric"><input type="number" step="1" min="0" placeholder="0" data-field="overtimePay" style="text-align:right;" /></td>
			<td class="numeric"><input type="text" placeholder="0.00" data-field="total" readonly style="text-align:right;" /></td>
			<td>
				<select data-field="project" style="width:100%;border:none;outline:none;background:transparent;padding:6px 4px;">
					<option value="">Select project…</option>
				</select>
			</td>
			<td class="row-actions">
				<button type="button" class="icon-btn" data-action="remove">✕</button>
			</td>
		</tr>
	</template>

	<script>
		// Toast alert helper
		(function initToast(){
			if (!document.querySelector('.toast-container')) {
				const c = document.createElement('div');
				c.className = 'toast-container';
				document.body.appendChild(c);
			}
		})();

		function showAlert(message, type = 'error', timeoutMs = 3000) {
			const container = document.querySelector('.toast-container');
			if (!container) return window.alert(message);
			const toast = document.createElement('div');
			toast.className = `toast toast-${type}`;
			const icon = document.createElement('div');
			icon.className = 'icon';
			icon.innerHTML = type === 'error' ? '!' : '✓';
			const content = document.createElement('div');
			content.className = 'content';
			content.textContent = message;
			const close = document.createElement('button');
			close.className = 'close';
			close.setAttribute('aria-label','Close');
			close.textContent = '×';
			close.addEventListener('click', () => toast.remove());
			toast.appendChild(icon);
			toast.appendChild(content);
			toast.appendChild(close);
			container.appendChild(toast);
			if (timeoutMs > 0) setTimeout(() => toast.remove(), timeoutMs);
		}

		// Embed employees and projects from PHP
		const employees = <?php echo json_encode($employees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
		const projects = <?php echo json_encode($projects, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
		const existingBatch = <?php echo json_encode($existing_batch, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
		const existingLines = <?php echo json_encode($existing_lines, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

		/** Parses a numeric input value; returns 0 when empty/invalid. */
		function getNumber(input) {
			const n = parseFloat(String(input.value).replace(/,/g, ""));
			return Number.isFinite(n) ? n : 0;
		}

		/** Formats a number with two decimals. */
		function formatMoney(value) {
			return value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		}

		/** Computes total for a given row using payroll formula. */
		function computeRowTotal(row) {
			const dailySalary = getNumber(row.querySelector('[data-field="dailySalary"]'));
			const daysPresent = getNumber(row.querySelector('[data-field="daysPresent"]'));
			const halfdays = getNumber(row.querySelector('[data-field="halfdays"]'));
			const cashAdvance = getNumber(row.querySelector('[data-field="cashAdvance"]'));
			// Holiday units: number of holidays; each unit is double the daily salary
			let holidayUnits = parseFloat((row.querySelector('[data-field="holidayPay"]').value || '0')) || 0;
			// Clamp to non-negative integers
			holidayUnits = Math.max(0, Math.floor(holidayUnits));
			const holidayPay = Math.max(0, (dailySalary * 2) * holidayUnits);
			// Overtime units: treat input as number of overtime units; each unit adds 60
			const overtimeEl = row.querySelector('[data-field="overtimePay"]');
			let overtimeUnits = parseFloat((overtimeEl && overtimeEl.value) ? overtimeEl.value : '0') || 0;
			overtimeUnits = Math.max(0, Math.floor(overtimeUnits));
			const overtimePay = 60 * overtimeUnits;

			const fullDaysPay = dailySalary * daysPresent;
			const halfDaysPay = (dailySalary * 0.5) * halfdays;
			const gross = fullDaysPay + halfDaysPay + holidayPay + overtimePay;
			const total = Math.max(0, gross - cashAdvance);

			row.querySelector('[data-field="total"]').value = formatMoney(total);
		}

		function populateEmployeeOptions(selectEl) {
			if (!selectEl) return;
			// Clear except first placeholder
			while (selectEl.options.length > 1) selectEl.remove(1);
			employees.forEach(emp => {
				const opt = document.createElement('option');
				opt.value = String(emp.id);
				// Show only the full name in the dropdown
				opt.textContent = emp.name;
				// Also set title so hover shows complete name
				opt.title = emp.name;
				// Keep position in a data attribute to auto-fill the Position field
				opt.setAttribute('data-position', emp.position || '');
				// Keep daily salary to auto-fill the Daily Salary field
				if (typeof emp.daily_salary === 'number') {
					opt.setAttribute('data-daily-salary', String(emp.daily_salary));
				}
				selectEl.appendChild(opt);
			});
		}

		function populateProjectOptions(selectEl) {
			if (!selectEl) return;
			// Clear except first placeholder
			while (selectEl.options.length > 1) selectEl.remove(1);
			projects.forEach(project => {
				const opt = document.createElement('option');
				opt.value = project.name;
				opt.textContent = project.name;
				selectEl.appendChild(opt);
			});
		}

		/** Attaches input listeners on a row so totals stay current. */
		function wireRowEvents(row) {
			row.addEventListener('input', (e) => {
				const target = e.target;
				if (!(target instanceof HTMLInputElement)) return;
				if (target.dataset.field === 'total') return;
				computeRowTotal(row);
			});

			// Employee select change -> set position and daily salary fields
			const empSelect = row.querySelector('select[data-field="employee"]');
			if (empSelect) {
				empSelect.addEventListener('change', () => {
					const selected = empSelect.options[empSelect.selectedIndex];
					const pos = selected ? selected.getAttribute('data-position') || '' : '';
					const posInput = row.querySelector('[data-field="position"]');
					if (posInput) posInput.value = pos;
					// Show full name on hover via title
					empSelect.title = selected && selected.textContent ? selected.textContent : '';
					const dsAttr = selected ? selected.getAttribute('data-daily-salary') : null;
					const dsInput = row.querySelector('[data-field="dailySalary"]');
					if (dsInput && dsAttr) {
						const parsed = parseFloat(dsAttr);
						dsInput.value = Number.isFinite(parsed) ? parsed : '';
						computeRowTotal(row);
					}
				});
			}

			// Holiday Pay: units are entered directly; totals recompute on input
			const holidayEl = row.querySelector('[data-field="holidayPay"]');
			if (holidayEl) {
				holidayEl.addEventListener('input', () => computeRowTotal(row));
			}

			// Overtime Pay: units are entered directly; totals recompute on input
			const overtimeEl = row.querySelector('[data-field="overtimePay"]');
			if (overtimeEl) {
				overtimeEl.addEventListener('input', () => computeRowTotal(row));
			}

			row.querySelector('[data-action="remove"]').addEventListener('click', () => {
				const body = document.getElementById('payrollBody');
				if (body.children.length <= 1) return; // keep at least one row
				row.remove();
			});

			// duplicate action removed
		}

		/** Adds a new, empty row to the table. */
		function addRow() {
			const tpl = document.getElementById('rowTemplate');
			const row = tpl.content.firstElementChild.cloneNode(true);
			wireRowEvents(row);
			document.getElementById('payrollBody').appendChild(row);
			// Populate employees and projects after adding row
			populateEmployeeOptions(row.querySelector('select[data-field="employee"]'));
			populateProjectOptions(row.querySelector('select[data-field="project"]'));
		}

		/** Seeds the table with one row per active employee. */
		function seedRowsFromEmployees() {
			const body = document.getElementById('payrollBody');
			body.innerHTML = '';
			if (!employees || employees.length === 0) {
				addRow();
				return;
			}
			employees.forEach(emp => {
				addRow();
				const row = body.lastElementChild;
				const sel = row.querySelector('select[data-field="employee"]');
				if (sel) {
					// Select employee
					for (let i = 0; i < sel.options.length; i++) {
						if (sel.options[i].value === String(emp.id)) {
							sel.selectedIndex = i;
							break;
						}
					}
				}
				const posInput = row.querySelector('[data-field="position"]');
				if (posInput) posInput.value = emp.position || '';
				const dsInput = row.querySelector('[data-field="dailySalary"]');
				if (dsInput && typeof emp.daily_salary === 'number') {
					dsInput.value = emp.daily_salary;
				}
			});
		}

		/** Seeds rows from existing saved batch when editing */
		function seedRowsFromExisting() {
			const body = document.getElementById('payrollBody');
			body.innerHTML = '';
			if (!existingLines || existingLines.length === 0) {
				addRow();
				return;
			}
			existingLines.forEach(item => {
				addRow();
				const row = body.lastElementChild;
				const empSelect = row.querySelector('select[data-field="employee"]');
				if (empSelect) {
					let matched = false;
					for (let i = 0; i < empSelect.options.length; i++) {
						if (empSelect.options[i].value === String(item.employee_id)) { empSelect.selectedIndex = i; matched = true; break; }
					}
					if (!matched && item.employee_id) {
						const opt = document.createElement('option');
						opt.value = String(item.employee_id);
						opt.textContent = item.employee_name || ('Employee #' + item.employee_id);
						empSelect.appendChild(opt);
						empSelect.value = String(item.employee_id);
					}
				}
				
				// Handle project selection
				const projectSelect = row.querySelector('select[data-field="project"]');
				if (projectSelect && item.project_name) {
					let projectMatched = false;
					for (let i = 0; i < projectSelect.options.length; i++) {
						if (projectSelect.options[i].value === item.project_name) { 
							projectSelect.selectedIndex = i; 
							projectMatched = true; 
							break; 
						}
					}
					if (!projectMatched) {
						const opt = document.createElement('option');
						opt.value = item.project_name;
						opt.textContent = item.project_name;
						projectSelect.appendChild(opt);
						projectSelect.value = item.project_name;
					}
				}
				
				const set = (sel, val) => { const el = row.querySelector(sel); if (el) el.value = (val ?? '') === 0 ? 0 : (val ?? ''); };
				set('[data-field="position"]', item.position);
				set('[data-field="dailySalary"]', item.daily_salary);
				set('[data-field="daysPresent"]', item.days_present);
				set('[data-field="halfdays"]', item.halfdays);
				set('[data-field="cashAdvance"]', item.cash_advance);
				// Convert stored currency amounts back into units for inputs
				if (item.holiday_pay && item.daily_salary) {
					const units = Number(item.holiday_pay) / (2 * Number(item.daily_salary));
					set('[data-field="holidayPay"]', Math.max(0, Math.round(units)));
				} else {
					set('[data-field="holidayPay"]', '');
				}
				set('[data-field="overtimePay"]', item.overtime_pay ? Math.floor(Number(item.overtime_pay) / 60) : '');
				computeRowTotal(row);
			});
			if (existingBatch) {
				const df = document.getElementById('dateFrom'); if (df && existingBatch.date_from) df.value = existingBatch.date_from;
				const dt = document.getElementById('dateTo'); if (dt && existingBatch.date_to) dt.value = existingBatch.date_to;
			}
		}


		/** Builds and downloads CSV of the table rows. */


		/** Collects table rows into JSON serializable objects. */
		function collectRows() {
			const rows = Array.from(document.querySelectorAll('#payrollBody tr'));
			return rows.map(r => {
				const get = (sel) => (r.querySelector(sel)?.value ?? '').toString();
				const empSel = r.querySelector('select[data-field="employee"]');
				const employee_id = empSel && empSel.value ? parseInt(empSel.value, 10) : null;
				const employee_name = empSel && empSel.selectedIndex > 0 ? empSel.options[empSel.selectedIndex].textContent : '';
				const daily_salary_val = parseFloat(get('[data-field="dailySalary"]').replace(/,/g,'') || '0') || 0;
				const holiday_units = Math.max(0, Math.floor(parseFloat(get('[data-field="holidayPay"]') || '0') || 0));
				const overtime_units = Math.max(0, Math.floor(parseFloat(get('[data-field="overtimePay"]') || '0') || 0));
				return {
					employee_id,
					employee_name,
					position: get('[data-field="position"]'),
					daily_salary: daily_salary_val,
					days_present: parseFloat(get('[data-field="daysPresent"]') || '0') || 0,
					halfdays: parseFloat(get('[data-field="halfdays"]') || '0') || 0,
					cash_advance: parseFloat(get('[data-field="cashAdvance"]') || '0') || 0,
					holiday_pay: Math.max(0, (daily_salary_val * 2) * holiday_units),
					overtime_pay: Math.max(0, 60 * overtime_units),
					total_pay: parseFloat((get('[data-field="total"]').replace(/,/g,'') || '0')) || 0,
					project_name: get('[data-field="project"]')
				};
			}).filter(item => item.employee_id !== null);
		}

		async function connectAndSave() {
			const from = document.getElementById('dateFrom').value || '';
			const to = document.getElementById('dateTo').value || '';
			// Validate dates before proceeding
			if (!from || !to) {
				showAlert('Please select both From and To dates.', 'error');
				return;
			}
			// Ensure To is not earlier than From
			if (new Date(to) < new Date(from)) {
				showAlert('The To date cannot be earlier than the From date.', 'error');
				return;
			}
			const rows = collectRows();
			if (rows.length === 0) {
				showAlert('Please select at least one employee.', 'error');
				return;
			}
			try {
				// If editing existing batch, read id from URL (?id=...)
				const params = new URLSearchParams(location.search);
				const batch_id = params.get('id');
				const res = await fetch('save_payroll.php', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
					body: JSON.stringify({ from, to, rows, batch_id })
				});
				if (!res.ok) throw new Error('HTTP ' + res.status + ' ' + res.statusText);
				const data = await res.json();
				if (!data.success) throw new Error(data.message || 'Save failed');
				window.location.href = 'payroll.php?id=' + encodeURIComponent(data.batch_id);
			} catch (e) {
				showAlert(e && e.message ? e.message : 'Failed to save payroll.', 'error', 4000);
			}
		}

		document.getElementById('connectBtn').addEventListener('click', connectAndSave);

		// If editing, seed from existing; else seed from employees
		if (existingLines && existingLines.length > 0) {
			seedRowsFromExisting();
		} else {
			seedRowsFromEmployees();
		}


	</script>
</body>
</html>
