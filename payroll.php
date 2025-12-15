
<?php
/*
Payroll page
- If id is provided: show read-only details for that saved payroll
- Otherwise: list all saved payroll batches
*/

$batch = null; $lines = []; $batches = [];
try {
	require_once __DIR__ . '/db.php';
	if (isset($_GET['id']) && ctype_digit($_GET['id'])) {
		$batch_id = (int)$_GET['id'];
		$bs = $conn->prepare("SELECT id, date_from, date_to, created_at FROM payroll_batches WHERE id=?");
		$bs->bind_param('i', $batch_id);
		$bs->execute();
		$batch = $bs->get_result()->fetch_assoc();
		$bs->close();
		$ls = $conn->prepare("SELECT * FROM payroll_lines WHERE batch_id=? ORDER BY id");
		$ls->bind_param('i', $batch_id);
		$ls->execute();
		$res = $ls->get_result();
		while ($r = $res->fetch_assoc()) { $lines[] = $r; }
		$ls->close();
	} else {
		// Optional date filters via GET. Accepts flexible text like "September 1, 2025" or YYYY-MM-DD
		$filter_from = null; $filter_to = null;
		if (!empty($_GET['from'])) {
			$ts = strtotime((string)$_GET['from']);
			if ($ts !== false) { $filter_from = date('Y-m-d', $ts); }
		}
		if (!empty($_GET['to'])) {
			$ts = strtotime((string)$_GET['to']);
			if ($ts !== false) { $filter_to = date('Y-m-d', $ts); }
		}

		$sql = "SELECT b.id, b.date_from, b.date_to, b.created_at, COUNT(l.id) AS employees, COALESCE(SUM(l.total_pay),0) AS total_amount FROM payroll_batches b LEFT JOIN payroll_lines l ON l.batch_id = b.id";
		$conds = [];
		$types = '';
		$params = [];
		if ($filter_from) { $conds[] = 'b.date_from >= ?'; $types .= 's'; $params[] = $filter_from; }
		if ($filter_to) { $conds[] = 'b.date_to <= ?'; $types .= 's'; $params[] = $filter_to; }
		if ($conds) { $sql .= ' WHERE ' . implode(' AND ', $conds); }
		$sql .= ' GROUP BY b.id ORDER BY b.id DESC';

		if ($types !== '') {
			$stmt = $conn->prepare($sql);
			$stmt->bind_param($types, ...$params);
			$stmt->execute();
			$res = $stmt->get_result();
			if ($res) { while ($r = $res->fetch_assoc()) { $batches[] = $r; } }
			$stmt->close();
		} else {
			$res = $conn->query($sql);
			if ($res) { while ($r = $res->fetch_assoc()) { $batches[] = $r; } }
		}
	}
} catch (Throwable $e) {
	// Fail silently
}
// Helper to format dates like "September 1, 2025"
function fmt_long_date($d) {
    $ts = strtotime((string)$d);
    if ($ts === false) return htmlspecialchars((string)$d);
    return date('F j, Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Payroll</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
	<style>
		:root {
			--brand:#4472c4;
			--brand-dark:#335aa0;
			--accent:#22c55e;
			--danger:#dc2626;
			--table-border:#c9d7f2;
			--bg:#f7f9fc;
			--surface:#ffffff;
			--text:#111827;
			--muted:#6b7280;
		}

		:root[data-theme="dark"] {
			/* reserved for future dark theme */
		}

		* { box-sizing: border-box; }
		body {
			margin: 0;
			font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, "Apple Color Emoji", "Segoe UI Emoji";
			background: radial-gradient(1200px 700px at 10% -10%, #eaf1ff 0%, transparent 60%), radial-gradient(900px 600px at 110% 0%, #f1fff6 0%, transparent 55%), var(--bg);
			color: var(--text);
			line-height: 1.5;
		}
		@media (prefers-color-scheme: dark) {
			:root { --bg:#0b1220; --surface:#0f172a; --text:#e5e7eb; --table-border:#1f2a44; }
			body { background: radial-gradient(1100px 650px at -10% -20%, #0f1a33 0%, transparent 60%), radial-gradient(900px 600px at 120% -10%, #0b2a18 0%, transparent 55%), var(--bg); }
			th { color:#e5e7eb; }
			.secondary { background:#0f172a; color:#e5e7eb; border-color:#1f2a44; }
			.table-wrap { box-shadow: 0 10px 24px rgba(0,0,0,0.25); }
			tbody tr:nth-child(even) { background:#0e1530; }
			tbody tr:hover { background:#112046; }
			input[type="date"] { background:#0f172a; color:#e5e7eb; }
		}

		/* Header */
		.header { display:flex; justify-content:space-between; align-items:center; background: var(--surface); color:var(--text); padding: 1rem 2rem; box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.08); position: sticky; top:0; z-index:1000; backdrop-filter: blur(8px); }
		.logo { font-weight:700; font-size:1.5rem; color: var(--brand); letter-spacing: -0.3px; display:flex; align-items:center; gap:.75rem; }
		.logo-img { height: 38px; width: auto; border-radius: 6px; background: #fff; box-shadow:0 2px 8px rgba(0,0,0,0.06); display:inline-block; }
		.header-right { display:flex; align-items:center; gap:1.5rem; }
.logout-btn { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); padding: 9px 16px; color:#fff; font-weight:800; border:none; border-radius:12px; text-decoration:none; display:inline-flex; align-items:center; gap:.5rem; box-shadow:0 6px 18px rgba(239,68,68,.25); transition: transform .08s ease, filter .15s ease; }
		.logout-btn:hover { filter: brightness(0.95); }
		.logout-btn:active { transform: translateY(1px); }
.logout-btn i { font-size: 1em; }

		/* Page */
		.container { max-width: 1200px; margin: 28px auto 60px; padding: 0 16px; }
		h1 { text-align: center; margin: 16px 0 14px; font-size: 1.6rem; font-weight:800; letter-spacing:.2px; background: linear-gradient(90deg, #1f2937, #335aa0); -webkit-background-clip: text; background-clip: text; color: transparent; }

		/* Actions and inputs */
		.secondary, .primary { display:inline-block; text-decoration:none; user-select:none; }
		.primary { background: var(--brand); color: white; border: none; padding: 9px 16px; border-radius: 12px; cursor: pointer; font-weight: 800; letter-spacing:.2px; box-shadow: 0 8px 18px rgba(68,114,196,.22); transition: transform .08s ease, box-shadow .2s ease, background .2s ease; }
		.primary:hover { background: var(--brand-dark); box-shadow: 0 10px 22px rgba(68,114,196,.28); }
		.primary:active { transform: translateY(1px); }
		.secondary { background: white; color: #1f2937; border: 1px solid var(--table-border); padding: 9px 14px; border-radius: 12px; cursor: pointer; font-weight: 700; }
		.secondary:hover { background:#f3f6ff; }
		.primary:focus-visible, .secondary:focus-visible, .logout-btn:focus-visible, input[type="date"]:focus-visible { outline: 3px solid #93c5fd; outline-offset: 2px; }
		label { font-size:13px; color:#374151; }
		input[type="date"] { margin-left:6px; padding:6px 10px; border:1px solid var(--table-border); border-radius:8px; background:#fff; color:var(--text); }
		input[type="date"]:focus { outline: 2px solid #bfdbfe; border-color:#93c5fd; }

		/* Table */
		.table-wrap { overflow: auto; background: white; border-radius: 14px; border: 1px solid var(--table-border); box-shadow: 0 16px 36px rgba(17,24,39,0.08); }
		.table-wrap::-webkit-scrollbar { height: 10px; width: 10px; }
		.table-wrap::-webkit-scrollbar-thumb { background: #c7d2fe; border-radius: 9999px; }
		.table-wrap::-webkit-scrollbar-track { background: #eef2ff; border-radius: 9999px; }
		table { width: 100%; border-collapse: collapse; min-width: 980px; }
		thead th { position: sticky; top: 0; background: #e8efff; z-index: 1; box-shadow: inset 0 -1px 0 var(--table-border), 0 2px 0 rgba(0,0,0,0.04); }
		th, td { border: 1px solid var(--table-border); padding: 10px 8px; text-align: left; vertical-align: middle; }
		th { font-size: 12.5px; color: #1f2937; text-transform: uppercase; letter-spacing: .3px; background: #eef3ff; }
		tbody tr:nth-child(even) { background: #f8fbff; }
		tbody tr:hover { background: #f1f7ff; }
		.numeric { text-align: right; font-variant-numeric: tabular-nums; }
		tfoot th { background:#f0f4ff; }
		/* Action cells: space buttons nicely */
		td a.primary + a.secondary, td a.secondary + a.secondary, td a.secondary + a.primary { margin-left: 8px; }

		/* Responsive */
		@media (max-width: 640px) {
			.container { padding: 0 10px; }
			.primary, .secondary { padding: 8px 12px; border-radius: 8px; }
			.table-wrap { border-radius: 8px; }
		}

		/* Print styles */
		@media print {
			.header, .primary, .secondary, .logout-btn, form[action="payroll.php"] { display:none !important; }
			.container { max-width: none; margin: 0; }
			.table-wrap { box-shadow: none; border: none; }
			th, td { border-color: #999 !important; }
		}
	</style>
</head>
<body>
	<div class="header">
		<div class="logo">
			<img src="./images/rsrs.jfif" alt="RS Builders Logo" class="logo-img">
		</div>
		<div class="header-right">
			<a href="logout.php" class="logout-btn"><i class="fa fa-right-from-bracket"></i> Logout</a>
		</div>
	</div>
	<div class="container">
		<div style="margin:12px 0; display:flex; gap:8px; justify-content:space-between; align-items:center; flex-wrap:wrap;">
			<?php if ($batch): ?>
				<a class="secondary" href="payroll.php">⟵ Back</a>
			<?php else: ?>
				<a class="secondary" href="Admindashboard.php">⟵ Back</a>
				<a class="primary" href="create_payroll.php">+ Create Payroll</a>
			<?php endif; ?>
			<?php if (!$batch): ?>
			<form method="get" action="payroll.php" style="display:flex; gap:8px; align-items:center; margin-left:auto;">
				<?php $vfrom = isset($_GET['from']) ? htmlspecialchars($_GET['from']) : ''; $vto = isset($_GET['to']) ? htmlspecialchars($_GET['to']) : ''; ?>
				<label style="font-size:13px; color:#374151;">From
					<input type="date" name="from" value="<?= $vfrom ?>" style="margin-left:6px; padding:6px 8px; border:1px solid var(--table-border); border-radius:6px;" />
				</label>
				<label style="font-size:13px; color:#374151;">To
					<input type="date" name="to" value="<?= $vto ?>" style="margin-left:6px; padding:6px 8px; border:1px solid var(--table-border); border-radius:6px;" />
				</label>
				<button type="submit" class="primary">Search</button>
				<?php if ($vfrom || $vto): ?>
					<a href="payroll.php" class="secondary">Clear</a>
				<?php endif; ?>
			</form>
			<?php endif; ?>
		</div>
		<?php if ($batch): ?>
			<h1>Payroll <?= fmt_long_date($batch['date_from']) ?> – <?= fmt_long_date($batch['date_to']) ?></h1>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Employee</th>
							<th>Position</th>
							<th class="numeric">Daily Salary</th>
							<th class="numeric">Days Present</th>
							<th class="numeric">Halfdays</th>
							<th class="numeric">Cash Advance</th>
							<th class="numeric">Holiday Pay</th>
							<th class="numeric">Overtime Pay</th>
							<th class="numeric">Total Pay</th>
							<th>Project</th>
						</tr>
					</thead>
					<tbody>
						<?php $grandTotal = 0; foreach ($lines as $ln): $grandTotal += (float)$ln['total_pay']; ?>
						<tr>
							<td><?= htmlspecialchars($ln['employee_name']) ?></td>
							<td><?= htmlspecialchars($ln['position']) ?></td>
							<td class="numeric"><?= number_format((float)$ln['daily_salary'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['days_present'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['halfdays'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['cash_advance'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['holiday_pay'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['overtime_pay'], 2) ?></td>
							<td class="numeric"><?= number_format((float)$ln['total_pay'], 2) ?></td>
							<td><?= htmlspecialchars($ln['project_name']) ?></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
					<tfoot>
						<tr>
							<th colspan="8" style="text-align:right;">Grand Total</th>
							<th class="numeric"><?= number_format($grandTotal, 2) ?></th>
							<th></th>
						</tr>
					</tfoot>
				</table>
			</div>
			<div style="margin-top:12px; text-align:center;">
				<a class="secondary" href="payroll.php">Back to list</a>
			</div>
		<?php else: ?>
			<h1>Payroll Batches</h1>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>#</th>
							<th>From</th>
							<th>To</th>
							<th>Created</th>
							<th class="numeric">Employees</th>
							<th class="numeric">Total Amount</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
						<?php if (count($batches) === 0): ?>
						<tr><td colspan="7" style="text-align:center; padding:16px;">No payrolls yet. Create one in <a href="create_payroll.php">Create Payroll</a>.</td></tr>
						<?php else: $rowNum = 0; foreach ($batches as $b): $rowNum++; ?>
						<tr>
							<td><?= $rowNum ?></td>
							<td><?= fmt_long_date($b['date_from']) ?></td>
							<td><?= fmt_long_date($b['date_to']) ?></td>
							<td><?= fmt_long_date($b['created_at']) ?></td>
							<td class="numeric"><?= (int)$b['employees'] ?></td>
							<td class="numeric"><?= number_format((float)$b['total_amount'], 2) ?></td>
							<td>
								<a class="primary" href="payroll.php?id=<?= urlencode($b['id']) ?>">View</a>
								<a class="secondary" href="create_payroll.php?id=<?= urlencode($b['id']) ?>">Edit</a>
								<a class="secondary" href="#" data-delete-payroll="<?= htmlspecialchars($b['id']) ?>">Delete</a>
							</td>
						</tr>
						<?php endforeach; endif; ?>
					</tbody>
				</table>
			</div>
			<script>
			// Delete payroll with confirmation
			document.addEventListener('click', function(e){
				const target = e.target;
				if (target && target.matches('a[data-delete-payroll]')) {
					e.preventDefault();
					const id = target.getAttribute('data-delete-payroll');
					if (!id) return;
					if (!confirm('Delete this payroll? This cannot be undone.')) return;
					const original = target.textContent;
					target.textContent = 'Deleting...';
					target.style.pointerEvents = 'none';
					fetch('delete_payroll.php?id=' + encodeURIComponent(id), { headers: { 'Accept': 'application/json' }})
						.then(r => r.json())
						.then(d => { if (!d.success) throw new Error(d.message || 'Failed'); location.reload(); })
						.catch(err => { alert(err.message || 'Failed'); target.textContent = original; target.style.pointerEvents = 'auto'; });
				}
			});
			</script>
		<?php endif; ?>
		</div>
	</div>
	<script>
	</script>
</body>
</html>
