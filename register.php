<?php
require_once 'includes/auth_check.php';
checkAccess('Admin');
require_once 'config/db.php';
$roles = $pdo->query("SELECT Role_ID, Role_Name FROM ROLE ORDER BY Role_ID DESC")->fetchAll();
$roleMap = array_column($roles, 'Role_Name', 'Role_ID');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fname  = trim($_POST['first_name'] ?? '');
    $lname  = trim($_POST['last_name'] ?? '');
    $uname  = trim($_POST['username'] ?? '');
    $pw     = $_POST['password'] ?? '';
    $roleId = (int)($_POST['role_id'] ?? 0);

    if (mb_strlen($fname) < 2 || mb_strlen($fname) > 50) $errors[] = 'Enter a valid first name (2–50 characters).';
    if (mb_strlen($lname) < 2 || mb_strlen($lname) > 50) $errors[] = 'Enter a valid last name (2–50 characters).';
    if (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $uname)) $errors[] = 'Username: 3–30 letters, numbers, dot or underscore.';
    if (strlen($pw) < 8) $errors[] = 'Password must be at least 8 characters.';
    if (!isset($roleMap[$roleId])) $errors[] = 'Choose a valid role.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO STAFF_USER (First_Name, Last_Name, Username, Password_Hash, Role_ID) VALUES (?,?,?,?,?)")
                ->execute([$fname, $lname, $uname, password_hash($pw, PASSWORD_BCRYPT), $roleId]);
            log_activity($pdo, 'ACCOUNT_CREATED', "Account '$uname' ({$roleMap[$roleId]}) created for $fname $lname; inherits role defaults");
            $pdo->commit();
            flash("Account '$uname' created as {$roleMap[$roleId]}. Next, tick the services this officer handles in Access Control.");
            header('Location: admin_dashboard.php'); exit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getCode() === '23000' ? 'That username is already taken.' : 'Could not create the account.';
        }
    }
}
page_head('Register Account', true);
?>
<div class="card" style="max-width:520px;margin:auto">
  <h1>Register New Account</h1>
  <p class="muted">Create a staff login and assign its role. Only admins can do this.</p>
  <?php if ($errors): ?><div class="alert err"><ul><?php foreach ($errors as $e) echo '<li>' . h($e) . '</li>'; ?></ul></div><?php endif; ?>
  <form method="POST">
    <?= csrf_field() ?>
    <div class="row">
      <div><label>First name</label><input name="first_name" maxlength="50" required value="<?= h($_POST['first_name'] ?? '') ?>"></div>
      <div><label>Last name</label><input name="last_name" maxlength="50" required value="<?= h($_POST['last_name'] ?? '') ?>"></div>
    </div>
    <label>Username</label><input name="username" required value="<?= h($_POST['username'] ?? '') ?>">
    <label>Password (min. 8 characters)</label><input type="password" name="password" required autocomplete="new-password">
    <label>Role</label>
    <select name="role_id"><?= opts($roles, 'Role_ID', 'Role_Name', $_POST['role_id'] ?? null) ?></select>
    <button class="btn full">Create Account</button>
  </form>
  <p><a href="admin_dashboard.php">← Back to dashboard</a></p>
</div>
<?php page_foot(); ?>