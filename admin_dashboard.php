<?php
require_once 'includes/auth_check.php';
checkAccess('Admin');
require_once 'config/db.php';
const WARN = "Saving changes to this incident may interfere with the officer on duty. Please coordinate with the officer first, since this case has not been resolved.";
$views = ['all', 'unassigned', 'pending', 'closed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $incId = (int)($_POST['incident_id'] ?? 0);
    $newUid = ($_POST['user_id'] ?? '') === '' ? null : (int)$_POST['user_id'];
    $ack = ($_POST['ack'] ?? '') === '1' ? 1 : 0;
    try {
        $prev = $pdo->prepare("SELECT Incident_Ref, Officer_Name FROM vw_incident_current WHERE Incident_ID=?");
        $prev->execute([$incId]);
        $before = $prev->fetch();

        $st = $pdo->prepare("CALL sp_assign_officer(?, ?, ?, ?)");
        $st->execute([$incId, $newUid, $_SESSION['user_id'], $ack]);
        $st->closeCursor();

        $newName = 'unassigned';
        if ($newUid !== null) {
            $nu = $pdo->prepare("SELECT CONCAT(First_Name,' ',Last_Name) FROM STAFF_USER WHERE User_ID=?");
            $nu->execute([$newUid]);
            $newName = $nu->fetchColumn() ?: "User #$newUid";
        }
        $ref = $before['Incident_Ref'] ?? "#$incId";
        log_activity($pdo, 'INCIDENT_ASSIGNED', ($before['Officer_Name'] ?? 'unassigned') . ' -> ' . $newName . ($ack ? ' (admin acknowledged on-duty warning)' : ''), $incId);
        flash("$ref officer assignment saved and logged.");
    } catch (PDOException $e) {
        flash(db_err($e, 'Update failed. Please check your input.'), 'err');
    }
    $v = $_POST['view'] ?? 'all';
    $q = trim($_POST['q'] ?? '');
    header('Location: admin_dashboard.php?view=' . (in_array($v, $views, true) ? $v : 'all') . ($q !== '' ? '&q=' . urlencode($q) : '')); exit();
}

$view = in_array($_GET['view'] ?? '', $views, true) ? $_GET['view'] : 'all';
$q = trim($_GET['q'] ?? '');
$svcMap = [];
foreach ($pdo->query("SELECT User_ID, Service_ID FROM STAFF_SERVICE") as $r) $svcMap[(int)$r['User_ID']][] = (int)$r['Service_ID'];

function officer_opts($officers, $svcMap, $svc, $sel) {
    $rec = $oth = '';
    foreach ($officers as $o) {
        $uid = (int)$o['User_ID'];
        $m = in_array((int)$svc, $svcMap[$uid] ?? [], true);
        $x = '<option value="' . $uid . '"' . ($uid === (int)$sel ? ' selected' : '') . ($m ? ' data-m="1"' : '') . '>' . h($o['Full_Name']) . '</option>';
        if ($m) $rec .= $x; else $oth .= $x;
    }
    return '<option value="">-- Unassigned --</option>'
        . ($rec ? '<optgroup label="✔ Recommended (handles this service)">' . $rec . '</optgroup>' : '')
        . ($oth ? '<optgroup label="Other active officers">' . $oth . '</optgroup>' : '');
}

$stat = fn($sql) => $pdo->query($sql)->fetchColumn();
$officers = $pdo->query("SELECT u.User_ID, CONCAT(u.First_Name,' ',u.Last_Name) AS Full_Name
    FROM STAFF_USER u JOIN ROLE r ON u.Role_ID=r.Role_ID
    WHERE r.Role_Name='Officer' AND u.Is_Active=1 ORDER BY u.Last_Name, u.First_Name")->fetchAll();

$st = $pdo->prepare("CALL sp_search_incidents(?, ?)");
$st->execute([$view, $q]);
$incidents = $st->fetchAll();
$st->closeCursor();

$summary = $pdo->query("SELECT * FROM vw_service_summary ORDER BY Service_ID")->fetchAll();

page_head('Admin Dashboard', true);
show_flash();
?>
<h1>Incident Tracking &amp; Oversight</h1>
<p class="muted">Admins monitor all incidents, dispatch officers, review the history log and manage access. Case status and follow-ups are handled by officers only.</p>
<div class="stats">
  <div class="stat"><b><?= $stat("SELECT COUNT(*) FROM vw_incident_current") ?></b>Total incidents</div>
  <div class="stat"><b><?= $stat("SELECT COUNT(*) FROM vw_incident_current WHERE Assigned_User_ID IS NULL") ?></b>Unassigned complaints</div>
  <div class="stat"><b><?= $stat("SELECT COUNT(*) FROM vw_incident_current WHERE Status_Name<>'Closed'") ?></b>Pending cases</div>
  <div class="stat"><b><?= $stat("SELECT COUNT(*) FROM STAFF_USER WHERE Is_Active=1") ?></b>Active staff accounts</div>
</div>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px">
    <div class="tabs" style="margin-bottom:0"><?php foreach (['all' => 'All', 'unassigned' => 'Unassigned', 'pending' => 'Pending', 'closed' => 'Closed'] as $k => $l) echo '<a class="' . ($view === $k ? 'on' : '') . '" href="?view=' . $k . ($q !== '' ? '&q=' . urlencode($q) : '') . '">' . $l . '</a>'; ?></div>
    <form method="GET" class="inline">
      <input type="hidden" name="view" value="<?= h($view) ?>">
      <input name="q" placeholder="Search ref, purok, resident..." value="<?= h($q) ?>">
      <button class="btn sm">Search</button>
      <?php if ($q !== ''): ?><a class="btn sm ghost" href="?view=<?= h($view) ?>">Clear</a><?php endif; ?>
    </form>
  </div>
  <div class="tbl"><table>
    <tr><th>Ref</th><th>When</th><th>Type &amp; service</th><th>Location</th><th>Complainant</th><th>Status</th><th>Assigned officer</th><th>History</th></tr>
    <?php foreach ($incidents as $i): $onDuty = $i['Assigned_User_ID'] !== null && $i['Status_Name'] !== 'Closed'; ?>
    <tr class="<?= $i['Assigned_User_ID'] === null ? 'new' : '' ?>">
      <td><b><?= h($i['Incident_Ref']) ?></b><?= $i['Assigned_User_ID'] === null ? ' <span class="pill">NEW</span>' : '' ?><br>
        <span class="muted"><?= h($i['Urgency_Label']) ?> · <?= (int)$i['Followup_Count'] ?> notes</span></td>
      <td><?= h($i['Incident_Date']) ?><br><span class="muted"><?= h(substr($i['Incident_Time'] ?? '', 0, 5)) ?></span></td>
      <td><b><?= h($i['Type_Name']) ?></b><?= $i['Other_Specify'] ? ': ' . h($i['Other_Specify']) : '' ?><br><span class="muted"><?= h($i['Service_Name']) ?></span><?php if ($i['Description']): ?><details><summary>Details</summary><?= h($i['Description']) ?></details><?php endif; ?></td>
      <td><?= h($i['Purok_Name']) ?><?php if ($i['Landmark']): ?><br><span class="muted"><?= h($i['Landmark']) ?></span><?php endif; ?></td>
      <td><?= h($i['Resident_Name']) ?><br><span class="muted"><?= h($i['Contact']) ?></span></td>
      <td><?= h($i['Status_Name']) ?></td>
      <td><form method="POST" class="inline" data-warn="<?= $onDuty ? 1 : 0 ?>" data-service="<?= h($i['Service_Name']) ?>" onsubmit="return chk(this)"><?= csrf_field() ?>
        <input type="hidden" name="incident_id" value="<?= (int)$i['Incident_ID'] ?>"><input type="hidden" name="view" value="<?= h($view) ?>"><input type="hidden" name="q" value="<?= h($q) ?>"><input type="hidden" name="ack" value="">
        <select name="user_id" data-orig="<?= h($i['Assigned_User_ID'] ?? '') ?>"><?= officer_opts($officers, $svcMap, $i['Service_ID'], $i['Assigned_User_ID']) ?></select>
        <button class="btn sm">Save</button></form></td>
      <td><a href="history.php?incident=<?= h($i['Incident_Ref']) ?>">View</a></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$incidents): ?><tr><td colspan="8">No incidents match this filter.</td></tr><?php endif; ?>
  </table></div>
</div>
<div class="card">
  <h2>Service Workload Summary</h2>
  <div class="tbl"><table>
    <tr><th>Service</th><th>Total</th><th>Unassigned</th><th>Pending</th><th>Closed</th><th>Urgent</th></tr>
    <?php foreach ($summary as $s): ?>
    <tr>
      <td><b><?= h($s['Service_Name']) ?></b></td>
      <td><?= (int)$s['Total_Incidents'] ?></td>
      <td><?= (int)$s['Unassigned_Count'] ?></td>
      <td><?= (int)$s['Pending_Count'] ?></td>
      <td><?= (int)$s['Closed_Count'] ?></td>
      <td><?= (int)$s['Urgent_Count'] ?></td>
    </tr>
    <?php endforeach; ?>
  </table></div>
</div>
<script>
const WARN = <?= json_encode(WARN) ?>;
function chk(f) {
  var s = f.user_id;
  if (s.value === s.dataset.orig) return true;
  if (f.dataset.warn === '1') {
    if (!confirm('WARNING\n\n' + WARN + '\n\nPress OK only if you have coordinated with the officer.')) return false;
    f.ack.value = '1';
  }
  if (s.value !== '' && s.options[s.selectedIndex].dataset.m !== '1' && !confirm('This officer is not listed under "' + f.dataset.service + '". Assign anyway?')) return false;
  return true;
}
</script>
<?php page_foot(); ?>