<?php
require_once 'includes/auth_check.php';
checkAccess('Officer');
require_once 'config/db.php';
$me = (int)$_SESSION['user_id'];
$statuses = $pdo->query("SELECT * FROM INCIDENT_STATUS ORDER BY Status_ID")->fetchAll();
$sn = array_column($statuses, 'Status_Name', 'Status_ID');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $incId = (int)($_POST['incident_id'] ?? 0);
    $act = $_POST['action'] ?? '';
    $own = $pdo->prepare("SELECT Incident_Ref, Status_ID FROM vw_incident_current WHERE Incident_ID=? AND Assigned_User_ID=?");
    $own->execute([$incId, $me]);
    $cur = $own->fetch();
    try {
        if (!$cur || !can($pdo, 'VIEW_ASSIGNED')) {
            flash('That incident is not assigned to you.', 'err');
        } elseif ($act === 'status') {
            $new = (int)($_POST['status_id'] ?? 0);
            $remarks = trim($_POST['remarks'] ?? '');
            $st = $pdo->prepare("CALL sp_update_incident_status(?, ?, ?, ?)");
            $st->execute([$incId, $new, $me, $remarks]);
            $st->closeCursor();
            flash("Status of {$cur['Incident_Ref']} updated.");
        } elseif ($act === 'followup') {
            $note = trim($_POST['note'] ?? '');
            if (!can($pdo, 'ADD_FOLLOWUP')) flash('You do not have access to add follow-ups.', 'err');
            elseif ($note === '' || mb_strlen($note) > 255) flash('Enter a note (max 255 characters).', 'err');
            else {
                $pdo->prepare("INSERT INTO INCIDENT_FOLLOWUP (Incident_ID, User_ID, Followup_Note) VALUES (?,?,?)")
                    ->execute([$incId, $me, $note]);
                log_activity($pdo, 'FOLLOWUP_ADDED', $note, $incId);
                flash("Follow-up added to {$cur['Incident_Ref']}.");
            }
        }
    } catch (PDOException $e) {
        flash(db_err($e, 'Update failed.'), 'err');
    }
    header('Location: officer_dashboard.php'); exit();
}

$cases = []; $notes = [];
if (can($pdo, 'VIEW_ASSIGNED')) {
    $st = $pdo->prepare("SELECT * FROM vw_incident_current WHERE Assigned_User_ID=? ORDER BY Incident_Date DESC, Incident_ID DESC");
    $st->execute([$me]);
    $cases = $st->fetchAll();

    $fu = $pdo->prepare("SELECT f.Incident_ID, f.Followup_At, f.Followup_Note, CONCAT(u.First_Name,' ',u.Last_Name) AS Author
        FROM INCIDENT_FOLLOWUP f
        JOIN STAFF_USER u ON f.User_ID=u.User_ID
        JOIN INCIDENT_ASSIGNMENT ia ON ia.Incident_ID=f.Incident_ID AND ia.Unassigned_At IS NULL
        WHERE ia.User_ID=? ORDER BY f.Followup_At, f.Followup_ID");
    $fu->execute([$me]);
    foreach ($fu->fetchAll() as $f) $notes[(int)$f['Incident_ID']][] = $f;
}

$closed = count(array_filter($cases, fn($c) => $c['Status_Name'] === 'Closed'));
$all = can($pdo, 'VIEW_ALL')
    ? $pdo->query("SELECT Incident_Ref, Incident_Date, Type_Name, Purok_Name, Landmark, Status_Name, Officer_Name FROM vw_incident_current ORDER BY Incident_Date DESC, Incident_ID DESC")->fetchAll()
    : null;

$ma = $pdo->prepare("SELECT Permission_Name, Description FROM PERMISSION WHERE fn_staff_has_permission(?, Permission_Code)=1 ORDER BY Permission_ID");
$ma->execute([$me]);
$myAccess = $ma->fetchAll();

$rl = $pdo->prepare("SELECT Action, Incident_Ref, Details, Logged_At FROM vw_activity_log_details WHERE User_ID=? ORDER BY Log_ID DESC LIMIT 8");
$rl->execute([$me]);
$recent = $rl->fetchAll();

$canS = can($pdo, 'UPDATE_STATUS');
$canF = can($pdo, 'ADD_FOLLOWUP');
page_head('Officer Dashboard', true);
show_flash();
?>
<h1>My Assigned Cases</h1>
<div class="stats">
  <div class="stat"><b><?= count($cases) ?></b>Assigned to me</div>
  <div class="stat"><b><?= count($cases) - $closed ?></b>Still in progress</div>
  <div class="stat"><b><?= $closed ?></b>Closed</div>
</div>
<?php if (!can($pdo, 'VIEW_ASSIGNED')): ?><div class="alert err">You do not currently have access to view assigned cases. Please ask the admin.</div><?php else: ?>
<div class="card"><div class="tbl"><table>
  <tr><th>Ref</th><th>Date</th><th>Type</th><th>Location</th><th>Complainant</th><th>Status</th><th>Follow-ups</th></tr>
  <?php foreach ($cases as $c): $cid = (int)$c['Incident_ID']; ?>
  <tr>
    <td><b><?= h($c['Incident_Ref']) ?></b><br><span class="muted"><?= h($c['Urgency_Label']) ?></span></td>
    <td><?= h($c['Incident_Date']) ?><br><span class="muted"><?= h(substr($c['Incident_Time'] ?? '', 0, 5)) ?></span></td>
    <td><b><?= h($c['Type_Name']) ?></b><?= $c['Other_Specify'] ? ': ' . h($c['Other_Specify']) : '' ?><?php if ($c['Description']): ?><details><summary>Details</summary><?= h($c['Description']) ?></details><?php endif; ?></td>
    <td><?= h($c['Purok_Name']) ?><?php if ($c['Landmark']): ?><br><span class="muted"><?= h($c['Landmark']) ?></span><?php endif; ?></td>
    <td><?= h($c['Resident_Name']) ?><br><span class="muted"><?= h($c['Contact']) ?></span></td>
    <td><?php if ($canS): ?><form method="POST" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="incident_id" value="<?= $cid ?>">
      <select name="status_id"><?= opts($statuses, 'Status_ID', 'Status_Name', $c['Status_ID']) ?></select>
      <input name="remarks" maxlength="255" placeholder="Remarks (optional)" style="max-width:140px">
      <button class="btn sm">Save</button></form>
      <?php else: echo h($c['Status_Name']); endif; ?></td>
    <td><details><summary><?= (int)$c['Followup_Count'] ?> logged</summary>
      <?php foreach ($notes[$cid] ?? [] as $n) echo '<div class="muted">' . h(substr($n['Followup_At'], 0, 16)) . ' (' . h($n['Author']) . ') – ' . h($n['Followup_Note']) . '</div>'; ?>
      <?php if ($canF): ?><form method="POST" class="inline" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="followup"><input type="hidden" name="incident_id" value="<?= $cid ?>">
        <input name="note" maxlength="255" placeholder="New follow-up note" required><button class="btn sm">Add</button></form><?php endif; ?></details></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$cases): ?><tr><td colspan="7">No incidents currently assigned to you.</td></tr><?php endif; ?>
</table></div></div>
<?php endif; ?>
<?php if ($all !== null): ?>
<div class="card"><h2>All incidents (read-only)</h2><div class="tbl"><table>
  <tr><th>Ref</th><th>Date</th><th>Type</th><th>Location</th><th>Status</th><th>Officer</th></tr>
  <?php foreach ($all as $a) echo '<tr><td><b>' . h($a['Incident_Ref']) . '</b></td><td>' . h($a['Incident_Date']) . '</td><td>' . h($a['Type_Name']) . '</td><td>' . h($a['Purok_Name'] . ($a['Landmark'] ? ' – ' . $a['Landmark'] : '')) . '</td><td>' . h($a['Status_Name']) . '</td><td>' . h($a['Officer_Name'] ?? 'Unassigned') . '</td></tr>'; ?>
</table></div></div>
<?php endif; ?>
<div class="grid">
  <div class="card"><h2>My access</h2>
    <?php foreach ($myAccess as $m) echo '<p><b>' . h($m['Permission_Name']) . '</b><br><span class="muted">' . h($m['Description']) . '</span></p>'; ?>
    <?php if (!$myAccess) echo '<p class="muted">No access granted yet.</p>'; ?></div>
  <div class="card"><h2>My recent activity</h2>
    <?php foreach ($recent as $r) echo '<p class="muted">' . h($r['Logged_At']) . ' – <b>' . h($r['Action']) . '</b> ' . h($r['Incident_Ref'] ?? '') . ' ' . h($r['Details']) . '</p>'; ?></div>
</div>
<?php page_foot(); ?>