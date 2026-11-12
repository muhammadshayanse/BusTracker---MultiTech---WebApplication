<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

if ($_SERVER['REQUEST_METHOD']==='POST' && verifyCSRF($_POST['csrf_token']??'')) {
    $action = $_POST['action']??'';
    $data = [
        sanitize($_POST['device_id']),
        sanitize($_POST['device_name']),
        $_POST['bus_id']?:(null),
        sanitize($_POST['sim_number']??''),
        sanitize($_POST['firmware_version']??''),
        (int)($_POST['battery_level']??100),
        (int)($_POST['signal_strength']??100),
        sanitize($_POST['status']),
        $_POST['installed_date']?:null,
    ];
    if ($action==='add') {
        $pdo->prepare("INSERT INTO gps_devices (device_id,device_name,bus_id,sim_number,firmware_version,battery_level,signal_strength,status,installed_date) VALUES (?,?,?,?,?,?,?,?,?)")->execute($data);
        flashMessage('success','GPS device added.');
    } elseif ($action==='edit') {
        $id=(int)$_POST['id'];
        $pdo->prepare("UPDATE gps_devices SET device_id=?,device_name=?,bus_id=?,sim_number=?,firmware_version=?,battery_level=?,signal_strength=?,status=?,installed_date=? WHERE id=?")->execute(array_merge($data,[$id]));
        flashMessage('success','Device updated.');
    }
    redirect(APP_URL.'/admin/gps_devices.php');
}
if (isset($_GET['delete'])) {
    $pdo->prepare("DELETE FROM gps_devices WHERE id=?")->execute([(int)$_GET['delete']]);
    flashMessage('success','Device deleted.');
    redirect(APP_URL.'/admin/gps_devices.php');
}
if (isset($_GET['ping'])) {
    $pdo->prepare("UPDATE gps_devices SET last_ping=NOW() WHERE id=?")->execute([(int)$_GET['ping']]);
    flashMessage('success','Ping sent.');
    redirect(APP_URL.'/admin/gps_devices.php');
}

function dbQ($p,$s){try{return(int)$p->query($s)->fetchColumn();}catch(Exception $e){return 0;}}
$totalDevices  = dbQ($pdo,"SELECT COUNT(*) FROM gps_devices");
$activeDevices = dbQ($pdo,"SELECT COUNT(*) FROM gps_devices WHERE status='active'");
$offlineDevices= dbQ($pdo,"SELECT COUNT(*) FROM gps_devices WHERE status='offline'");
$faultyDevices = dbQ($pdo,"SELECT COUNT(*) FROM gps_devices WHERE status='faulty'");

try {
    $devices = $pdo->query("
        SELECT g.*, b.bus_number
        FROM gps_devices g
        LEFT JOIN buses b ON g.bus_id=b.id
        ORDER BY g.status='active' DESC, g.device_id
    ")->fetchAll();
    $buses = $pdo->query("SELECT id,bus_number FROM buses ORDER BY bus_number")->fetchAll();
} catch(Exception $e){ $devices=[]; $buses=[]; }

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>GPS Devices — <?= APP_NAME ?> Admin</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
    .health-bar { height:6px; border-radius:3px; background:var(--glass-border); overflow:hidden; margin-top:4px; }
    .health-fill { height:100%; border-radius:3px; transition:width .5s; }
    </style>
</head>
<body>
<?php require_once '../includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="admin-topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="btn p-0 d-lg-none" style="color:var(--text)" onclick="toggleSidebar()"><i class="fas fa-bars fa-lg"></i></button>
            <h5 style="margin:0;font-weight:700">GPS Devices</h5>
        </div>
        <button class="btn-primary-red" data-bs-toggle="modal" data-bs-target="#gpsDevModal"><i class="fas fa-plus"></i> Add Device</button>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-broadcast-tower"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <?php foreach([['Total',$totalDevices,'fa-broadcast-tower','blue'],['Active',$activeDevices,'fa-check-circle','green'],['Offline',$offlineDevices,'fa-wifi','gray'],['Faulty',$faultyDevices,'fa-exclamation-triangle','red']] as [$l,$v,$i,$c]):
            $colors=['blue'=>['rgba(37,99,235,.1)','#2563eb'],'green'=>['rgba(22,163,74,.1)','#16a34a'],'gray'=>['rgba(107,114,128,.1)','#6B7280'],'red'=>['rgba(239,68,68,.1)','#EF4444']];
            [$bg,$fg]=$colors[$c]; ?>
            <div class="col-6 col-md-3">
                <div class="glass-card d-flex align-items-center gap-3 p-3">
                    <div style="width:44px;height:44px;border-radius:10px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;font-size:1.1rem;flex-shrink:0"><i class="fas <?=$i?>"></i></div>
                    <div><div style="font-size:1.5rem;font-weight:900;color:var(--text)"><?=$v?></div><div style="font-size:.75rem;color:var(--text-muted)"><?=$l?></div></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Device Cards -->
        <div class="row g-3">
            <?php foreach($devices as $d):
                $sc=match($d['status']){'active'=>['#16a34a','badge-active'],'offline'=>['#6B7280','badge-inactive'],'faulty'=>['#EF4444','badge-danger'],default=>['#d97706','badge-pending']};
                $bat = (int)$d['battery_level'];
                $sig = (int)$d['signal_strength'];
                $batColor = $bat>60?'#16a34a':($bat>30?'#d97706':'#EF4444');
                $sigColor = $sig>60?'#16a34a':($sig>30?'#d97706':'#EF4444');
                $lastPing = $d['last_ping'] ? date('d M H:i',strtotime($d['last_ping'])) : 'Never';
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="glass-card" style="border-top:3px solid <?=$sc[0]?>">
                    <div class="d-flex align-items-start justify-content-between mb-3">
                        <div>
                            <div style="font-weight:800;font-size:.95rem;color:var(--text)"><?= htmlspecialchars($d['device_name']) ?></div>
                            <div style="font-size:.75rem;color:var(--text-muted);margin-top:2px"><?= htmlspecialchars($d['device_id']) ?></div>
                        </div>
                        <span class="<?=$sc[1]?>"><?= ucfirst($d['status']) ?></span>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px">Bus</div>
                            <div style="font-size:.85rem;font-weight:600;color:var(--primary)"><?= htmlspecialchars($d['bus_number']??'Unassigned') ?></div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:.7rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:.5px">Firmware</div>
                            <div style="font-size:.85rem;font-weight:600;color:var(--text)"><?= htmlspecialchars($d['firmware_version']??'—') ?></div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:.7rem;color:var(--text-muted);margin-bottom:2px">Battery <?=$bat?>%</div>
                            <div class="health-bar"><div class="health-fill" style="width:<?=$bat?>%;background:<?=$batColor?>"></div></div>
                        </div>
                        <div class="col-6">
                            <div style="font-size:.7rem;color:var(--text-muted);margin-bottom:2px">Signal <?=$sig?>%</div>
                            <div class="health-bar"><div class="health-fill" style="width:<?=$sig?>%;background:<?=$sigColor?>"></div></div>
                        </div>
                    </div>
                    <div style="font-size:.72rem;color:var(--text-muted);margin-bottom:.8rem">Last ping: <?=$lastPing?></div>
                    <div class="d-flex gap-2">
                        <a href="?ping=<?=$d['id']?>" class="btn-outline-red" style="padding:5px 10px;font-size:.78rem;flex:1;justify-content:center"><i class="fas fa-satellite-dish"></i> Ping</a>
                        <button class="btn-outline-red" style="padding:5px 10px;font-size:.78rem;flex:1;justify-content:center" onclick="editDev(<?= htmlspecialchars(json_encode($d)) ?>)"><i class="fas fa-edit"></i> Edit</button>
                        <a href="?delete=<?=$d['id']?>" class="btn-outline-red" style="padding:5px 10px;font-size:.78rem" onclick="return confirm('Delete device?')"><i class="fas fa-trash"></i></a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php if(empty($devices)): ?>
            <div class="col-12"><div class="glass-card text-center" style="padding:3rem;color:var(--text-muted)"><i class="fas fa-broadcast-tower" style="font-size:2.5rem;opacity:.3;display:block;margin-bottom:.8rem"></i>No GPS devices found. Add one to get started.</div></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade modal-dark" id="gpsDevModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="gpsDevTitle">Add GPS Device</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <form method="POST">
                <?= csrfField() ?>
                <input type="hidden" name="action" id="gpsDevAction" value="add">
                <input type="hidden" name="id" id="gpsDevId">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label">Device ID *</label><input type="text" name="device_id" id="gdId" class="form-control-dark form-control" required placeholder="GPS-KRB-006"></div>
                        <div class="col-md-6"><label class="form-label">Device Name *</label><input type="text" name="device_name" id="gdName" class="form-control-dark form-control" required></div>
                        <div class="col-md-6"><label class="form-label">Assign Bus</label>
                            <select name="bus_id" id="gdBus" class="form-control-dark form-select">
                                <option value="">— Unassigned —</option>
                                <?php foreach($buses as $b): ?><option value="<?=$b['id']?>"><?= htmlspecialchars($b['bus_number']) ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="col-md-6"><label class="form-label">SIM Number</label><input type="text" name="sim_number" id="gdSim" class="form-control-dark form-control"></div>
                        <div class="col-md-4"><label class="form-label">Firmware</label><input type="text" name="firmware_version" id="gdFw" class="form-control-dark form-control" placeholder="v2.4.1"></div>
                        <div class="col-md-4"><label class="form-label">Battery %</label><input type="number" name="battery_level" id="gdBat" class="form-control-dark form-control" min="0" max="100" value="100"></div>
                        <div class="col-md-4"><label class="form-label">Signal %</label><input type="number" name="signal_strength" id="gdSig" class="form-control-dark form-control" min="0" max="100" value="100"></div>
                        <div class="col-md-6"><label class="form-label">Status</label>
                            <select name="status" id="gdStatus" class="form-control-dark form-select">
                                <option value="active">Active</option><option value="inactive">Inactive</option>
                                <option value="offline">Offline</option><option value="faulty">Faulty</option>
                            </select></div>
                        <div class="col-md-6"><label class="form-label">Installed Date</label><input type="date" name="installed_date" id="gdDate" class="form-control-dark form-control"></div>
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
function editDev(d) {
    document.getElementById('gpsDevTitle').textContent = 'Edit GPS Device';
    document.getElementById('gpsDevAction').value = 'edit';
    document.getElementById('gpsDevId').value     = d.id;
    document.getElementById('gdId').value         = d.device_id;
    document.getElementById('gdName').value       = d.device_name;
    document.getElementById('gdBus').value        = d.bus_id || '';
    document.getElementById('gdSim').value        = d.sim_number || '';
    document.getElementById('gdFw').value         = d.firmware_version || '';
    document.getElementById('gdBat').value        = d.battery_level;
    document.getElementById('gdSig').value        = d.signal_strength;
    document.getElementById('gdStatus').value     = d.status;
    document.getElementById('gdDate').value       = d.installed_date || '';
    new bootstrap.Modal(document.getElementById('gpsDevModal')).show();
}
</script>
</body>
</html>
