<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCSRF($_POST['csrf_token'] ?? '')) {
    $action = $_POST['action'] ?? '';
    $data = [
        sanitize($_POST['name']),
        sanitize($_POST['email']),
        sanitize($_POST['phone']),
        sanitize($_POST['cnic']),
        sanitize($_POST['designation']),
        sanitize($_POST['department']),
        (float)$_POST['salary'],
        sanitize($_POST['join_date']),
        sanitize($_POST['address'] ?? ''),
        sanitize($_POST['status']),
    ];
    if ($action === 'add') {
        $empId = 'EMP-' . str_pad(
            $pdo->query("SELECT COALESCE(MAX(id),0)+1 FROM employees")->fetchColumn(),
            3, '0', STR_PAD_LEFT
        );
        $pdo->prepare("INSERT INTO employees (emp_id,name,email,phone,cnic,designation,department,salary,join_date,address,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)")
            ->execute(array_merge([$empId], $data));
        flashMessage('success', 'Employee added.');
    } else {
        $id = (int)$_POST['id'];
        $pdo->prepare("UPDATE employees SET name=?,email=?,phone=?,cnic=?,designation=?,department=?,salary=?,join_date=?,address=?,status=? WHERE id=?")
            ->execute(array_merge($data, [$id]));
        flashMessage('success', 'Employee updated.');
    }
    redirect(APP_URL . '/admin/employees.php');
}

if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM employees WHERE id=?")->execute([(int)$_GET['delete']]);
    flashMessage('success', 'Employee deleted.');
    redirect(APP_URL . '/admin/employees.php');
}

$search = sanitize($_GET['search'] ?? '');
$where  = $search ? "WHERE name LIKE ? OR emp_id LIKE ? OR designation LIKE ?" : "";
$params = $search ? ["%$search%", "%$search%", "%$search%"] : [];

$employees = $pdo->prepare("SELECT * FROM employees $where ORDER BY id DESC");
$employees->execute($params);
$employees = $employees->fetchAll();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employees - <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button id="sidebarToggle" class="btn p-0 d-lg-none" style="color:var(--text)"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Employee Management</h5>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#empModal">
            <i class="fas fa-plus"></i> Add Employee
        </button>
    </div>
    <div class="admin-page-content">
        <?php if ($flash): ?>
            <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2">
                <input type="text" name="search" class="form-control-dark form-control"
                       placeholder="Search employees..." value="<?= htmlspecialchars($search) ?>">
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i></button>
                <?php if ($search): ?><a href="employees.php" class="btn-outline-red">Clear</a><?php endif; ?>
            </form>
        </div>
        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead>
                        <tr><th>Employee</th><th>Designation</th><th>Department</th><th>Phone</th><th>Salary</th><th>Join Date</th><th>Status</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $e): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600"><?= htmlspecialchars($e['name']) ?></div>
                                <div style="color:var(--text-muted);font-size:.8rem"><?= $e['emp_id'] ?> · <?= htmlspecialchars($e['email']) ?></div>
                            </td>
                            <td><?= htmlspecialchars($e['designation']) ?></td>
                            <td><?= htmlspecialchars($e['department']) ?></td>
                            <td><?= htmlspecialchars($e['phone']) ?></td>
                            <td style="color:var(--success);font-weight:600">₨<?= number_format($e['salary']) ?></td>
                            <td style="font-size:.85rem"><?= date('d M Y', strtotime($e['join_date'])) ?></td>
                            <td>
                                <?php $cls = $e['status'] === 'active' ? 'badge-active' : ($e['status'] === 'on_leave' ? 'badge-pending' : 'badge-inactive'); ?>
                                <span class="<?= $cls ?>"><?= ucfirst(str_replace('_',' ',$e['status'])) ?></span>
                            </td>
                            <td>
                                <button class="btn-outline-red" style="padding:5px 10px;font-size:.8rem"
                                        onclick="editEmp(<?= htmlspecialchars(json_encode($e)) ?>)">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete=<?= $e['id'] ?>" class="btn-outline-red"
                                   style="padding:5px 10px;font-size:.8rem;margin-left:4px;color:var(--primary)"
                                   onclick="return confirm('Delete this employee?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($employees)): ?>
                        <tr><td colspan="8" class="text-center" style="color:var(--text-muted);padding:2rem">No employees found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade modal-dark" id="empModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="empModalTitle">Add Employee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="empAction" value="add">
                <input type="hidden" name="id" id="empId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Full Name *</label><input type="text" name="name" id="eName" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Email *</label><input type="email" name="email" id="eEmail" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Phone *</label><input type="text" name="phone" id="ePhone" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">CNIC *</label><input type="text" name="cnic" id="eCnic" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Designation *</label><input type="text" name="designation" id="eDesig" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Department *</label><input type="text" name="department" id="eDept" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Salary (PKR)</label><input type="number" name="salary" id="eSalary" class="form-control-dark form-control" min="0"></div>
                        <div class="col-md-6"><label class="form-label">Join Date *</label><input type="date" name="join_date" id="eJoin" class="form-control-dark form-control" required></div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" id="eStatus" class="form-control-dark form-select">
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="on_leave">On Leave</option>
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label">Address</label><textarea name="address" id="eAddress" class="form-control-dark form-control" rows="2"></textarea></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-outline-red" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-primary-red"><i class="fas fa-save"></i> Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
<?php require_once '../includes/theme_switcher.php'; ?>
<script>
function editEmp(e) {
    document.getElementById('empModalTitle').textContent = 'Edit Employee';
    document.getElementById('empAction').value = 'edit';
    document.getElementById('empId').value     = e.id;
    document.getElementById('eName').value     = e.name;
    document.getElementById('eEmail').value    = e.email;
    document.getElementById('ePhone').value    = e.phone;
    document.getElementById('eCnic').value     = e.cnic;
    document.getElementById('eDesig').value    = e.designation;
    document.getElementById('eDept').value     = e.department;
    document.getElementById('eSalary').value   = e.salary;
    document.getElementById('eJoin').value     = e.join_date;
    document.getElementById('eStatus').value   = e.status;
    document.getElementById('eAddress').value  = e.address || '';
    new bootstrap.Modal(document.getElementById('empModal')).show();
}
</script>
</body>
</html>
