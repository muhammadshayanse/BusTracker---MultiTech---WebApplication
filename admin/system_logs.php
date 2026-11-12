<?php
require_once '../includes/config.php';
require_once '../includes/session.php';
requireAdmin();

// Log this page visit
try {
    $pdo->prepare("INSERT INTO system_logs (user_type,user_id,user_name,action,module,ip_address,level) VALUES ('admin',?,?,?,?,?,?)")
        ->execute([$_SESSION['admin_id'],$_SESSION['admin_name'],'Viewed System Logs','System Logs',$_SERVER['REMOTE_ADDR']??'','info']);
} catch(Exception $e){}

if (isset($_GET['clear']) && $_GET['clear']==='old') {
    $pdo->query("DELETE FROM system_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    flashMessage('success','Logs older than 30 days cleared.');
    redirect(APP_URL.'/admin/system_logs.php');
}

function dbQ($p,$s){try{return(int)$p->query($s)->fetchColumn();}catch(Exception $e){return 0;}}
$totalLogs   = dbQ($pdo,"SELECT COUNT(*) FROM system_logs");
$errorLogs   = dbQ($pdo,"SELECT COUNT(*) FROM system_logs WHERE level IN ('error','critical')");
$todayLogs   = dbQ($pdo,"SELECT COUNT(*) FROM system_logs WHERE DATE(created_at)=CURDATE()");
$adminLogins = dbQ($pdo,"SELECT COUNT(*) FROM system_logs WHERE action LIKE '%logged in%'");

$level  = sanitize($_GET['level']??'');
$module = sanitize($_GET['module']??'');
$search = sanitize($_GET['search']??'');
$page   = max(1,(int)($_GET['page']??1));
$limit  = 20; $offset=($page-1)*$limit;

$where="WHERE 1=1"; $params=[];
if($level) {$where.=" AND level=?";$params[]=$level;}
if($module){$where.=" AND module=?";$params[]=$module;}
if($search){$where.=" AND (action LIKE ? OR user_name LIKE ? OR ip_address LIKE ?)";$params=array_merge($params,["%$search%","%$search%","%$search%"]);}

try {
    $total=$pdo->prepare("SELECT COUNT(*) FROM system_logs $where");$total->execute($params);$total=$total->fetchColumn();
    $pages=max(1,ceil($total/$limit));
    $logs=$pdo->prepare("SELECT * FROM system_logs $where ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
    $logs->execute($params);$logs=$logs->fetchAll();
    $modules=$pdo->query("SELECT DISTINCT module FROM system_logs WHERE module IS NOT NULL ORDER BY module")->fetchAll(PDO::FETCH_COLUMN);
} catch(Exception $e){$logs=[];$total=0;$pages=1;$modules=[];}

$flash=getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>System Logs — <?= APP_NAME ?> Admin</title>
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
            <h5 style="margin:0;font-weight:700">System Logs</h5>
        </div>
        <a href="?clear=old" class="btn-outline-red" style="padding:7px 14px;font-size:.83rem" onclick="return confirm('Clear logs older than 30 days?')">
            <i class="fas fa-trash-alt"></i> Clear Old Logs
        </a>
    </div>
    <div class="admin-page-content">
        <?php if($flash): ?>
        <div class="alert-custom alert-<?= $flash['type'] ?> mb-3"><i class="fas fa-history"></i> <?= htmlspecialchars($flash['message']) ?></div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <?php foreach([['Total Logs',$totalLogs,'fa-history','blue'],['Errors',$errorLogs,'fa-exclamation-circle','red'],["Today's",$todayLogs,'fa-calendar-day','green'],['Admin Logins',$adminLogins,'fa-sign-in-alt','purple']] as [$l,$v,$i,$c]):
            $colors=['blue'=>['rgba(37,99,235,.1)','#2563eb'],'red'=>['rgba(239,68,68,.1)','#EF4444'],'green'=>['rgba(22,163,74,.1)','#16a34a'],'purple'=>['rgba(124,58,237,.1)','#7c3aed']];
            [$bg,$fg]=$colors[$c]; ?>
            <div class="col-6 col-md-3">
                <div class="glass-card d-flex align-items-center gap-3 p-3">
                    <div style="width:44px;height:44px;border-radius:10px;background:<?=$bg?>;display:flex;align-items:center;justify-content:center;color:<?=$fg?>;font-size:1.1rem;flex-shrink:0"><i class="fas <?=$i?>"></i></div>
                    <div><div style="font-size:1.4rem;font-weight:900;color:var(--text)"><?= number_format($v) ?></div><div style="font-size:.75rem;color:var(--text-muted)"><?=$l?></div></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Filters -->
        <div class="glass-card mb-4">
            <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
                <div style="flex:1;min-width:180px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">SEARCH</label>
                    <input type="text" name="search" class="form-control-dark form-control" placeholder="Action, user, IP..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <div style="min-width:130px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">LEVEL</label>
                    <select name="level" class="form-control-dark form-select">
                        <option value="">All Levels</option>
                        <option value="info"     <?=$level==='info'    ?'selected':''?>>Info</option>
                        <option value="warning"  <?=$level==='warning' ?'selected':''?>>Warning</option>
                        <option value="error"    <?=$level==='error'   ?'selected':''?>>Error</option>
                        <option value="critical" <?=$level==='critical'?'selected':''?>>Critical</option>
                    </select>
                </div>
                <div style="min-width:130px">
                    <label style="font-size:.75rem;color:var(--text-muted);font-weight:600;display:block;margin-bottom:4px">MODULE</label>
                    <select name="module" class="form-control-dark form-select">
                        <option value="">All Modules</option>
                        <?php foreach($modules as $m): ?><option value="<?= htmlspecialchars($m) ?>" <?=$module===$m?'selected':''?>><?= htmlspecialchars($m) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn-primary-red"><i class="fas fa-search"></i> Filter</button>
                <a href="system_logs.php" class="btn-outline-red">Clear</a>
            </form>
        </div>

        <!-- Table -->
        <div class="glass-card">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span style="font-size:.85rem;color:var(--text-muted)"><?= number_format($total) ?> log entries</span>
            </div>
            <div class="table-responsive">
                <table class="table-dark-custom w-100">
                    <thead><tr><th>Level</th><th>Action</th><th>Module</th><th>User</th><th>IP Address</th><th>Time</th></tr></thead>
                    <tbody>
                    <?php foreach($logs as $l):
                        $lc=match($l['level']){'info'=>['badge-inactive','fa-info-circle','#2563eb'],'warning'=>['badge-pending','fa-exclamation-triangle','#d97706'],'error'=>['badge-danger','fa-times-circle','#EF4444'],'critical'=>['badge-danger','fa-skull-crossbones','#EF4444'],default=>['badge-inactive','fa-circle','#6B7280']};
                    ?>
                    <tr>
                        <td><span class="<?=$lc[0]?>" style="display:inline-flex;align-items:center;gap:4px"><i class="fas <?=$lc[1]?>" style="color:<?=$lc[2]?>"></i><?= ucfirst($l['level']) ?></span></td>
                        <td style="font-size:.85rem;max-width:220px"><?= htmlspecialchars($l['action']) ?></td>
                        <td><span class="route-badge" style="font-size:.72rem"><?= htmlspecialchars($l['module']??'—') ?></span></td>
                        <td style="font-size:.83rem">
                            <div><?= htmlspecialchars($l['user_name']??'System') ?></div>
                            <div style="font-size:.72rem;color:var(--text-muted)"><?= ucfirst($l['user_type']) ?></div>
                        </td>
                        <td style="font-size:.8rem;color:var(--text-muted);font-family:monospace"><?= htmlspecialchars($l['ip_address']??'—') ?></td>
                        <td style="font-size:.78rem;color:var(--text-muted);white-space:nowrap"><?= date('d M Y H:i:s',strtotime($l['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($logs)): ?><tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--text-muted)">No logs found.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if($pages>1): ?>
            <div class="d-flex justify-content-center gap-2 mt-4 flex-wrap">
                <?php for($i=1;$i<=$pages;$i++): ?>
                <a href="?page=<?=$i?>&level=<?= urlencode($level) ?>&module=<?= urlencode($module) ?>&search=<?= urlencode($search) ?>"
                   style="width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;background:<?=$i===$page?'var(--primary)':'var(--bg)'?>;color:<?=$i===$page?'#fff':'var(--text-muted)'?>;border:1.5px solid <?=$i===$page?'var(--primary)':'var(--glass-border)'?>;text-decoration:none;font-size:.82rem;font-weight:600">
                    <?=$i?>
                </a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= APP_URL ?>/assets/js/main.js"></script>
</body>
</html>
