<?php
require_once 'includes/auth_check.php';
checkAccess('Admin');
require_once 'config/db.php';

$perms    = $pdo->query("SELECT * FROM PERMISSION ORDER BY Permission_ID")->fetchAll();
$services = $pdo->query("SELECT * FROM SERVICE ORDER BY Service_ID")->fetchAll();
$roles    = $pdo->query("SELECT * FROM ROLE ORDER BY Role_ID")->fetchAll();
$codes    = array_column($perms, 'Permission_Code', 'Permission_ID');
$roleMap  = array_column($roles, 'Role_Name', 'Role_ID');

$roleDefaults = [];
foreach ($pdo->query("SELECT Role_ID, Permission_ID FROM ROLE_PERMISSION") as $rp) {
    $roleDefaults[(int)$rp['Role_ID']][] = (int)$rp['Permission_ID'];
}

function effective_perms($pdo, $uid, $perms) {
    $out = [];
    $st = $pdo->prepare("SELECT fn_staff_has_permission(?, ?)");
    foreach ($perms as $p) {
        $st->execute([$uid, $p['Permission_Code']]);
        if ((int)$st->fetchColumn() === 1) $out[] = (int)$p['Permission_ID'];
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $uid      = (int)($_POST['user_id'] ?? 0);
    $roleId   = (int)($_POST['role_id'] ?? 0);
    $isActive = isset($_POST['is_active']) ? 1 : 0;
    $chosen   = array_values(array_intersect(array_map('intval', (array)($_POST['perm'] ?? [])), array_keys($codes)));
    $svcNow   = array_values(array_intersect(array_map('intval', (array)($_POST['svc'] ?? [])), array_map('intval', array_column($services, 'Service_ID'))));

    $u = $pdo->prepare("SELECT u.Username, u.Role_ID, r.Role_Name, u.Is_Active FROM STAFF_USER u JOIN ROLE r ON u.Role_ID=r.Role_ID WHERE u.User_ID=?");
    $u->execute([$uid]);
    $target = $u->fetch();

    if (!$target || !isset($roleMap[$roleId])) flash('Invalid request.', 'err');
    elseif ($uid === (int)$_SESSION['user_id']) flash('You cannot change your own access.', 'err');
    else {
        try {
            $before = effective_perms($pdo, $uid, $perms);
            $defaults = $roleDefaults[$roleId] ?? [];

            $pdo->beginTransaction();
            $pdo->prepare("UPDATE STAFF_USER SET Role_ID=?, Is_Active=? WHERE User_ID=?")->execute([$roleId, $isActive, $uid]);

            // Store only per-user exceptions relative to ROLE_PERMISSION defaults
            $pdo->prepare("DELETE FROM STAFF_PERMISSION WHERE User_ID=?")->execute([$uid]);
            $ins = $pdo->prepare("INSERT INTO STAFF_PERMISSION (User_ID, Permission_ID, Is_Allowed, Granted_By) VALUES (?,?,?,?)");
            foreach (array_keys($codes) as $pid) {
                $pid = (int)$pid;
                $want = in_array($pid, $chosen, true);
                $def  = in_array($pid, $defaults, true);
                if ($want !== $def) {
                    $ins->execute([$uid, $pid, $want ? 1 : 0, $_SESSION['user_id']]);
                }
            }

            $pdo->prepare("DELETE FROM STAFF_SERVICE WHERE User_ID=?")->execute([$uid]);
            $si = $pdo->prepare("INSERT INTO STAFF_SERVICE (User_ID, Service_ID) VALUES (?,?)");
            foreach ($svcNow as $sid) $si->execute([$uid, $sid]);

            $names = fn($ids) => $ids ? implode(', ', array_map(fn($i) => $codes[$i], $ids)) : 'none';
            $statusTxt = $isActive ? 'Active' : 'Deactivated';
            log_activity($pdo, 'ACCESS_CHANGED', "Target {$target['Username']} (ID $uid). Role {$target['Role_Name']} -> {$roleMap[$roleId]}. Status: $statusTxt. Access: " . $names($before) . ' -> ' . $names($chosen) . '. Services: ' . ($svcNow ? implode(',', $svcNow) : 'none'));
            $pdo->commit();
            flash("Confirmed: access for {$target['Username']} updated. Role: {$roleMap[$roleId]} ($statusTxt). Access now: " . $names($chosen) . '.');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash(db_err($e, 'Could not save access changes.'), 'err');
        }
    }
    header('Location: access_control.php'); exit();
}

$users = $pdo->query("SELECT u.User_ID, u.First_Name, u.Last_Name, u.Username, u.Role_ID, r.Role_Name, u.Is_Active
    FROM STAFF_USER u JOIN ROLE r ON u.Role_ID=r.Role_ID ORDER BY u.User_ID")->fetchAll();

page_head('Access Control', true);
show_flash();
?>
<h1>Access Control</h1>
<p><a class="btn sm" href="register.php">+ Register New Account</a></p>
<div class="card">
  <h2>What each access allows</h2>
  <?php foreach ($perms as $p): ?><p><b><?= h($p['Permission_Name']) ?></b> <span class="muted">(<?= h($p['Permission_Code']) ?>)</span><br><?= h($p['Description']) ?></p><?php endforeach; ?>
  <p class="muted">Roles supply default permissions via <code>ROLE_PERMISSION</code>. Any checkbox differing from the role's default is saved as a per-user override in <code>STAFF_PERMISSION</code>.</p>
</div>
<?php foreach ($users as $u):
    $uid = (int)$u['User_ID'];
    $mine = effective_perms($pdo, $uid, $perms);
    $self = $uid === (int)$_SESSION['user_id'];
    $ov = $pdo->prepare("SELECT Permission_ID, Is_Allowed FROM STAFF_PERMISSION WHERE User_ID=?");
    $ov->execute([$uid]);
    $overrides = array_column($ov->fetchAll(), 'Is_Allowed', 'Permission_ID');
    $mySvc = $pdo->prepare("SELECT Service_ID FROM STAFF_SERVICE WHERE User_ID=?");
    $mySvc->execute([$uid]);
    $mySvc = array_map('intval', $mySvc->fetchAll(PDO::FETCH_COLUMN));
?>
<div class="ucard">
  <form method="POST" data-user="<?= h($u['Username']) ?>" onsubmit="return conf(this)"><?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= $uid ?>">
    <h3><?= h($u['Username']) ?> <span class="muted">– <?= h($u['First_Name'] . ' ' . $u['Last_Name']) ?> (User ID <?= $uid ?>)</span>
      <?= $self ? ' <span class="pill">you</span>' : '' ?>
      <?= !(int)$u['Is_Active'] ? ' <span class="pill" style="background:#fecdd3;color:#be123c">Inactive</span>' : '' ?>
    </h3>
    <div class="row" style="max-width:480px">
      <div>
        <label>Role</label>
        <select name="role_id" <?= $self ? 'disabled' : '' ?>><?= opts($roles, 'Role_ID', 'Role_Name', $u['Role_ID']) ?></select>
      </div>
      <div>
        <label>Account status</label>
        <label class="perm" style="margin:0"><input type="checkbox" name="is_active" value="1" <?= (int)$u['Is_Active'] ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>><span><b>Active account</b>Uncheck to deactivate without deleting history</span></label>
      </div>
    </div>
    <label>Effective permissions</label>
    <?php foreach ($perms as $p): $pid = (int)$p['Permission_ID']; ?>
      <label class="perm"><input type="checkbox" name="perm[]" value="<?= $pid ?>" <?= in_array($pid, $mine, true) ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>>
      <span><b><?= h($p['Permission_Name']) ?><?= array_key_exists($pid, $overrides) ? ' <small class="muted">(override)</small>' : '' ?></b><?= h($p['Description']) ?></span></label>
    <?php endforeach; ?>
    <label>Services this staff member handles <span class="muted">(used to recommend the right officer for each incident)</span></label>
    <?php foreach ($services as $s): ?>
      <label class="perm"><input type="checkbox" name="svc[]" value="<?= (int)$s['Service_ID'] ?>" <?= in_array((int)$s['Service_ID'], $mySvc, true) ? 'checked' : '' ?> <?= $self ? 'disabled' : '' ?>>
      <span><b><?= h($s['Service_Name']) ?></b><?= h($s['Description']) ?></span></label>
    <?php endforeach; ?>
    <?php if (!$self): ?><button class="btn sm" style="margin-top:8px">Save access</button><?php endif; ?>
  </form>
</div>
<?php endforeach; ?>
<script>
function conf(f) {
  return confirm('Confirm access change for "' + f.dataset.user + '"?\n\nThe new role, status, and permissions take effect immediately and will be recorded in the history log under your admin ID.');
}
</script>
<?php page_foot(); ?>