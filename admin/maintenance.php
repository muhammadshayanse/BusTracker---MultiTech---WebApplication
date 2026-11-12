<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Handle POST
if ($_SERVER['REQUEST_METHOD']==='POST' && verifyCSRF($_POST['csrf_token']??'')) {
    $action = $_POST['action']??'';
    if ($action==='add_maintenance' || $action==='edit_maintenance') {
        $data = [
            (int)$_POST['bus_id'],
            sanitize($_POST['type']),
            sanitize($_POST['description']),
            (float)$_POST['cost'],
            sanitize($_POST['mechanic_name']??''),
            $_POST['scheduled_date'],
            $_POST['completed_date']?:null,
            sanitize($_POST['status']),
            sanitize($_POST['notes']??''),
        ];
        if ($action==='add_maintenance') {
            $pdo->prepare("INSERT INTO maintenance (bus_id,type,description,cost,mechanic_name,scheduled_date,completed_date,status,notes) VALUES (?,?,?,?,?,?,?,?,?)")->execute($data);
            flashMessage('success','Maintenance record added.');
        } else {
            $id=(int)$_POST['id'];
            $pdo->prepare("UPDATE maintenance SET bus_id=?,type=?,description=?,cost=?,mechanic_name=?,scheduled_date=?,completed_date=?,status=?,notes=? WHERE id=?")->execute(array_merge($data,[$id]));
            flashMessage('success','Record updated.');
        }
    } elseif ($action==='add_fuel') {
        $pdo->prepare("INSERT INTO fuel_records (bus_id,driver_id,liters,cost_per_liter,total_cost,odometer_reading,fuel_station,notes) VALUES (?,?,?,?,?,?,?,?)")->execute([
            (int)$_POST['bus_id'],
            $_POST['driver_id']?:(null),
            (float)$_POST['liters'],
            (float)$_POST['cost_per_liter'],
            (float)$_POST['liters']*(float)$_POST['cost_per_liter'],
            $_POST['odometer']?:(null),
            sanitize($_POST['fuel_station']??''),
            sanitize($_POST['notes']??''),
        ]);
        flashMessage('success','Fuel record added.');
    }
    redirect(APP_URL.'/admin/maintenance.php');
}
if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM maintenance WHERE id=?")->execute([(int)$_GET['delete']]);
    flashMessage('success','Record deleted.');
    redirect(APP_URL.'/admin/maintenance.php');
}

// Stats
function dbQ($p,$s){try{return(int)$p->query($s)->fetchColumn();}catch(Exception $e){return 0;}}
$scheduled  = dbQ($pdo,"SELECT COUNT(*) FROM maintenance WHERE status='scheduled'");
$inProgress = dbQ($pdo,"SELECT COUNT(*) FROM maintenance WHERE status='in_progress'");
$completed  = dbQ($pdo,"SELECT COUNT(*) FROM maintenance WHERE status='completed'");
$totalCost  = (float)($pdo->query("SELECT COALESCE(SUM(cost),0) FROM maintenance WHERE status='completed'")->fetchColumn());
$totalFuel  = (float)($pdo->query("SELECT COALESCE(SUM(total_cost),0) FROM fuel_records")->fetchColumn());

$tab = $_GET['tab']??'maintenance';

try {
    $records = $pdo->query("
        SELECT m.*, b.bus_number FROM maintenance m
        JOIN buses b ON m.bus_id=b.id
        ORDER BY m.scheduled_date DESC LIMIT 50
    ")->fetchAll();
    $fuelRecords = $pdo->query("
        SELECT f.*, b.bus_number, d.name AS driver_name
        FROM fuel_records f
        JOIN buses b ON f.bus_id=b.id
        LEFT JOIN drivers d ON f.driver_id=d.id
        ORDER BY f.filled_at DESC LIMIT 50
    ")->fetchAll();
} catch(Exception $e){ $records=[]; $fuelRecords=[]; }

$buses   = $pdo->query("SELECT id,bus_number FROM buses ORDER BY bus_number")->fetchAll();
$drivers = $pdo->query("SELECT id,name FROM drivers WHERE status IN ('active','on_duty')")->fetchAll();
$flash   = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Maintenance — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">Maintenance</h5>
        </div>
        <div class="d-flex gap-2">
            <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#maintModal"><i class="fas fa-plus"></i> Add Record</button>
            <button class="btn-outline-red" data-bs-toggle="modal" data-bs-target="#fuelModal"><i class="fas fa-gas-pump"></i> Add Fuel</button>
        </div>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <?php foreach([
                ['Scheduled',$scheduled,'fa-calendar-alt','blue'],
                ['In Progress',$inProgress,'fa-wrench','yellow'],
                ['Completed',$completed,'fa-check-circle','green'],
                ['Maint. Cost','₨'.number_format($totalCost),'fa-money-bill','red'],
                ['Fuel Cost','₨'.number_format($totalFuel),'fa-gas-pump','teal'],
            ] as [$lbl,$val,$ic,$col]):
            $colors=['blue'=>['rgba(37,99,235,.1)','#2563eb'],'yellow'=>['rgba(217,119,6,.1)','#d97706'],'green'=>['rgba(22,163,74,.1)','#16a34a'],'red'=>['rgba(239,68,68,.1)','#EF4444'],'teal'=>['rgba(13,148,136,.1)','#0d9488']];
            [$bg,$fg]=$colors[$col];
            ?>
            <div class="col-6 col-md-4 col-xl">
                <div class="glass-card d-flex align-items-center gap-3 p-3">
                    <div style="width:44px;height:44px;border-radius:10px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;font-size:1.1rem;flex-shrink:0"><i class="fas <?=$ic?>"></i></div>
                    <div><div style="font-size:1.3rem;font-weight:900;color:var(--text)"><?=$val?></div><div style="font-size:.75rem;color:var(--text-muted)"><?=$lbl?></div></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Tabs -->
        <ul class="nav nav-pills mb-3 gap-2">
            <li class="nav-item"><a href="?tab=maintenance" class="nav-link <?= $tab==='maintenance'?'active':'' ?>" style="<?= $tab==='maintenance'?'background:#EF4444;color:#fff':'color:var(--text-muted)' ?>"><i class="fas fa-tools me-1"></i>Maintenance Records</a></li>
            <li class="nav-item"><a href="?tab=fuel" class="nav-link <?= $tab==='fuel'?'active':'' ?>" style="<?= $tab==='fuel'?'background:#EF4444;color:#fff':'color:var(--text-muted)' ?>"><i class="fas fa-gas-pump me-1"></i>Fuel Records</a></li>
        </ul>

        <?php if($tab==='maintenance'): ?>
        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead><tr><th>Bus</th><th>Type</th><th>Description</th><th>Cost</th><th>Mechanic</th><th>Scheduled</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach($records as $r):
                        $sc=match($r['status']){'scheduled'=>'badge-pending','in_progress'=>'badge-inactive','completed'=>'badge-active',default=>'badge-inactive'};
                    ?>
                    <tr>
                        <td><strong style="color:var(--primary)"><?= htmlspecialchars($r['bus_number']) ?></strong></td>
                        <td><span class="route-badge"><?= ucfirst($r['type']) ?></span></td>
                        <td style="font-size:.85rem;max-width:200px"><?= htmlspecialchars($r['description']) ?></td>
                        <td style="color:var(--primary);font-weight:600">₨<?= number_format($r['cost']) ?></td>
                        <td style="font-size:.83rem"><?= htmlspecialchars($r['mechanic_name']??'—') ?></td>
                        <td style="font-size:.83rem"><?= date('d M Y',strtotime($r['scheduled_date'])) ?></td>
                        <td><span class="<?=$sc?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
                        <td>
                            <button class="btn-outline-red" style="padding:5px 9px;font-size:.78rem" onclick="editMaint(<?= htmlspecialchars(json_encode($r)) ?>)"><i class="fas fa-edit"></i></button>
                            <a href="?delete=<?=$r['id']?>" class="btn-outline-red" style="padding:5px 9px;font-size:.78rem;margin-left:4px" onclick="return confirm('Delete?')"><i class="fas fa-trash"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($records)): ?><tr><td colspan="8" style="text-align:center;padding:2rem;color:var(--text-muted)">No maintenance records.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php else: ?>
        <div class="glass-card">
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead><tr><th>Bus</th><th>Driver</th><th>Liters</th><th>Rate/L</th><th>Total Cost</th><th>Station</th><th>Date</th></tr></thead>
                    <tbody>
                    <?php foreach($fuelRecords as $f): ?>
                    <tr>
                        <td><strong style="color:var(--primary)"><?= htmlspecialchars($f['bus_number']) ?></strong></td>
                        <td style="font-size:.85rem"><?= htmlspecialchars($f['driver_name']??'—') ?></td>
                        <td><?= number_format($f['liters'],1) ?> L</td>
                        <td>₨<?= number_format($f['cost_per_liter'],2) ?></td>
                        <td style="color:var(--primary);font-weight:600">₨<?= number_format($f['total_cost']) ?></td>
                        <td style="font-size:.83rem"><?= htmlspecialchars($f['fuel_station']??'—') ?></td>
                        <td style="font-size:.83rem;color:var(--text-muted)"><?= date('d M Y H:i',strtotime($f['filled_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($fuelRecords)): ?><tr><td colspan="7" style="text-align:center;padding:2rem;color:var(--text-muted)">No fuel records.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Maintenance Modal -->
<div class="modal fade modal-dark" id="maintModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="maintModalTitle">Add Maintenance Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="maintAction" value="add_maintenance">
                <input type="hidden" name="id" id="maintId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Bus *</label>
                            <select name="bus_id" id="mBus" class="form-control-dark form-select" required>
                                <option value="">— Select Bus —</option>
                                <?php foreach($buses as $b): ?><option value="<?=$b['id']?>"><?= htmlspecialchars($b['bus_number']) ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="col-md-6"><label class="form-label">Type *</label>
                            <select name="type" id="mType" class="form-control-dark form-select">
                                <option value="routine">Routine</option><option value="repair">Repair</option>
                                <option value="inspection">Inspection</option><option value="fuel">Fuel</option>
                            </select></div>
                        <div class="col-12"><label class="form-label">Description *</label>
                            <textarea name="description" id="mDesc" class="form-control-dark form-control" rows="2" required></textarea></div>
                        <div class="col-md-4"><label class="form-label">Cost (PKR)</label>
                            <input type="number" name="cost" id="mCost" class="form-control-dark form-control" step="0.01" min="0" value="0"></div>
                        <div class="col-md-4"><label class="form-label">Mechanic</label>
                            <input type="text" name="mechanic_name" id="mMech" class="form-control-dark form-control"></div>
                        <div class="col-md-4"><label class="form-label">Status</label>
                            <select name="status" id="mStatus" class="form-control-dark form-select">
                                <option value="scheduled">Scheduled</option><option value="in_progress">In Progress</option>
                                <option value="completed">Completed</option><option value="cancelled">Cancelled</option>
                            </select></div>
                        <div class="col-md-6"><label class="form-label">Scheduled Date *</label>
                            <input type="date" name="scheduled_date" id="mSched" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Completed Date</label>
                            <input type="date" name="completed_date" id="mComp" class="form-control-dark form-control"></div>
                        <div class="col-12"><label class="form-label">Notes</label>
                            <textarea name="notes" id="mNotes" class="form-control-dark form-control" rows="2"></textarea></div>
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

<!-- Fuel Modal -->
<div class="modal fade modal-dark" id="fuelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Add Fuel Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_fuel">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Bus *</label>
                            <select name="bus_id" class="form-control-dark form-select" required>
                                <option value="">— Select Bus —</option>
                                <?php foreach($buses as $b): ?><option value="<?=$b['id']?>"><?= htmlspecialchars($b['bus_number']) ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="col-md-6"><label class="form-label">Driver</label>
                            <select name="driver_id" class="form-control-dark form-select">
                                <option value="">— None —</option>
                                <?php foreach($drivers as $d): ?><option value="<?=$d['id']?>"><?= htmlspecialchars($d['name']) ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="col-md-4"><label class="form-label">Liters *</label>
                            <input type="number" name="liters" class="form-control-dark form-control" step="0.1" min="0" required></div>
                        <div class="col-md-4"><label class="form-label">Cost/Liter *</label>
                            <input type="number" name="cost_per_liter" class="form-control-dark form-control" step="0.01" min="0" required></div>
                        <div class="col-md-4"><label class="form-label">Odometer (km)</label>
                            <input type="number" name="odometer" class="form-control-dark form-control" min="0"></div>
                        <div class="col-12"><label class="form-label">Fuel Station</label>
                            <input type="text" name="fuel_station" class="form-control-dark form-control"></div>
                        <div class="col-12"><label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control-dark form-control" rows="2"></textarea></div>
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
<script>
function editMaint(r) {
    document.getElementById('maintModalTitle').textContent = 'Edit Maintenance Record';
    document.getElementById('maintAction').value = 'edit_maintenance';
    document.getElementById('maintId').value     = r.id;
    document.getElementById('mBus').value        = r.bus_id;
    document.getElementById('mType').value       = r.type;
    document.getElementById('mDesc').value       = r.description;
    document.getElementById('mCost').value       = r.cost;
    document.getElementById('mMech').value       = r.mechanic_name || '';
    document.getElementById('mStatus').value     = r.status;
    document.getElementById('mSched').value      = r.scheduled_date;
    document.getElementById('mComp').value       = r.completed_date || '';
    document.getElementById('mNotes').value      = r.notes || '';
    new bootstrap.Modal(document.getElementById('maintModal')).show();
}
</script>
</body>
</html>
