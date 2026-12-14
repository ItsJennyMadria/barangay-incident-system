<?php
require_once 'includes/auth_check.php';
require_once 'config/db.php';
$hotlines = require 'config/hotlines.php';
$types = $pdo->query("SELECT t.*, s.Service_Name FROM INCIDENT_TYPE t JOIN SERVICE s ON t.Service_ID=s.Service_ID
    ORDER BY (t.Type_Name='Other'), s.Service_ID, t.Type_Name")->fetchAll();
$byId = array_column($types, null, 'Type_ID');
$puroks = $pdo->query("SELECT Purok_ID, Purok_Name FROM PUROK ORDER BY Purok_ID")->fetchAll();
$purokIds = array_map('intval', array_column($puroks, 'Purok_ID'));
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $fname   = trim($_POST['first_name'] ?? '');
    $mname   = trim($_POST['middle_name'] ?? '');
    $lname   = trim($_POST['last_name'] ?? '');
    $suffix  = trim($_POST['suffix'] ?? '');
    $contact = trim($_POST['contact'] ?? '');
    $resPurok = ($_POST['resident_purok_id'] ?? '') !== '' ? (int)$_POST['resident_purok_id'] : null;
    $incPurok = (int)($_POST['purok_id'] ?? 0);
    $landmark = trim($_POST['landmark'] ?? '');
    $type    = (int)($_POST['type_id'] ?? 0);
    $date    = $_POST['date'] ?? '';
    $time    = $_POST['time'] ?? '';
    $desc    = trim($_POST['description'] ?? '');
    $spec    = trim($_POST['other_specify'] ?? '');
    $t = $byId[$type] ?? null;
    $isOther = $t && $t['Type_Name'] === 'Other';

    if (mb_strlen($fname) < 2 || mb_strlen($fname) > 50) $errors[] = 'Please enter your first name (2 to 50 characters).';
    if (mb_strlen($mname) > 50) $errors[] = 'Middle name must be 50 characters or fewer.';
    if (mb_strlen($lname) < 2 || mb_strlen($lname) > 50) $errors[] = 'Please enter your last name (2 to 50 characters).';
    if (mb_strlen($suffix) > 10) $errors[] = 'Suffix must be 10 characters or fewer.';
    if (!preg_match('/^[0-9+\- ]{7,20}$/', $contact)) $errors[] = 'Please enter a valid contact number.';
    if ($resPurok !== null && !in_array($resPurok, $purokIds, true)) $errors[] = 'Choose a valid resident purok.';
    if (!in_array($incPurok, $purokIds, true)) $errors[] = 'Please choose the purok where the incident happened.';
    if (mb_strlen($landmark) > 100) $errors[] = 'Landmark details must be 100 characters or fewer.';
    if (!$t) $errors[] = 'Please choose an incident type.';
    if ($isOther && (mb_strlen($spec) < 3 || mb_strlen($spec) > 100)) $errors[] = 'You chose "Other": please specify briefly what kind of problem it is.';
    if (mb_strlen($desc) < ($isOther ? 20 : 10) || mb_strlen($desc) > 500) $errors[] = 'Please describe what happened (' . ($isOther ? '20' : '10') . ' to 500 characters).';
    $dt = DateTime::createFromFormat('Y-m-d H:i', "$date $time");
    if (!$dt || $dt->format('Y-m-d H:i') !== "$date $time") $errors[] = 'Please enter a valid date and time.';
    elseif ($dt > new DateTime()) $errors[] = 'That date and time has not happened yet. Please enter when the incident actually occurred.';

    if (!$errors) {
        try {
            $st = $pdo->prepare("CALL sp_submit_incident(?,?,?,?,?,?,?,?,?,?,?,?,?,@inc_id,@inc_ref)");
            $st->execute([
                $fname, $mname !== '' ? $mname : null, $lname, $suffix, $contact, $resPurok,
                $incPurok, $landmark !== '' ? $landmark : null, $dt->format('Y-m-d'), $dt->format('H:i:s'),
                $type, $isOther ? $spec : null, $desc
            ]);
            $st->closeCursor();
            $out = $pdo->query("SELECT @inc_id AS Incident_ID, @inc_ref AS Incident_Ref")->fetch();
            $ref = $out['Incident_Ref'];
            flash("Report submitted! Reference number: $ref. It was routed to {$t['Service_Name']}. Keep the number to track your report." . ($t['Is_Urgent'] ? ' If anyone is in danger, call 911 now.' : ''));
            header('Location: index.php?track=' . urlencode($ref)); exit();
        } catch (PDOException $e) {
            $errors[] = db_err($e, 'We could not save your report. Please try again.');
        }
    }
}

$track = null;
if (!empty($_GET['track'])) {
    $st = $pdo->prepare("SELECT * FROM vw_incident_current WHERE Incident_Ref = ?");
    $st->execute([strtoupper(trim($_GET['track']))]);
    $track = $st->fetch() ?: false;
}

$groups = [];
foreach ($types as $t) $groups[$t['Type_Name'] === 'Other' ? 'Not listed above' : $t['Service_Name']][] = $t;
$tel = fn($n) => 'tel:' . preg_replace('/\D/', '', $n);
page_head('Report an Incident');
show_flash();
?>
<div class="sos">
  <div><h2>Emergency? Call first, report later.</h2><p>If someone is in danger, fire, or needs medical help, call right away.</p></div>
  <div><a class="qbtn" href="tel:911">911</a><a class="qbtn" href="tel:09163137327">Police</a><a class="qbtn" href="tel:09352307289">Fire (BFP)</a><a class="qbtn" href="tel:09158139494">Rescue Team</a></div>
</div>
<div class="grid">
  <section class="card">
    <h1>Report an Incident</h1>
    <p class="muted">Fill in the details below. Your report goes to the barangay office, which assigns the right officer. No account needed.</p>
    <?php if ($errors): ?><div class="alert err"><ul><?php foreach ($errors as $e) echo '<li>' . h($e) . '</li>'; ?></ul></div><?php endif; ?>
    <form method="POST" action="index.php" id="rf">
      <?= csrf_field() ?>
      <div class="row">
        <div><label>First name</label><input name="first_name" maxlength="50" required value="<?= h($_POST['first_name'] ?? '') ?>"></div>
        <div><label>Last name</label><input name="last_name" maxlength="50" required value="<?= h($_POST['last_name'] ?? '') ?>"></div>
      </div>
      <div class="row">
        <div><label>Middle name <span class="muted">(optional)</span></label><input name="middle_name" maxlength="50" value="<?= h($_POST['middle_name'] ?? '') ?>"></div>
        <div><label>Suffix <span class="muted">(optional, e.g. Jr., III)</span></label><input name="suffix" maxlength="10" value="<?= h($_POST['suffix'] ?? '') ?>"></div>
      </div>
      <div class="row">
        <div><label>Contact number</label><input name="contact" maxlength="20" required placeholder="09XX-XXX-XXXX" value="<?= h($_POST['contact'] ?? '') ?>"></div>
        <div><label>Your purok <span class="muted">(leave blank if non-resident)</span></label>
          <select name="resident_purok_id"><?= opts($puroks, 'Purok_ID', 'Purok_Name', $_POST['resident_purok_id'] ?? '', '-- Non-resident / Not specified --') ?></select>
        </div>
      </div>
      <label>What kind of incident is it?</label>
      <select name="type_id" id="type" required>
        <option value="">-- Choose the closest match --</option>
        <?php foreach ($groups as $g => $ts): ?><optgroup label="<?= h($g) ?>"><?php foreach ($ts as $t): ?>
          <option value="<?= (int)$t['Type_ID'] ?>" <?= (int)($_POST['type_id'] ?? 0) === (int)$t['Type_ID'] ? 'selected' : '' ?>><?= h($t['Type_Name']) ?></option>
        <?php endforeach; ?></optgroup><?php endforeach; ?>
      </select>
      <div id="hint" class="hint" hidden></div>
      <div id="urgent" class="alert err" style="margin-top:10px" hidden><b>This may be an emergency.</b> If anyone is in danger right now, call <a href="tel:911"><b>911</b></a> first, then submit this report.</div>
      <div id="otherBox" hidden><label>What kind of problem is this?</label><input name="other_specify" id="spec" maxlength="100" placeholder="e.g. stray dogs, broken street light" value="<?= h($_POST['other_specify'] ?? '') ?>"></div>
      <div class="row">
        <div><label>Date it happened</label><input type="date" id="date" name="date" max="<?= date('Y-m-d') ?>" required value="<?= h($_POST['date'] ?? date('Y-m-d')) ?>"></div>
        <div><label>Estimated time</label><input type="time" id="time" name="time" required value="<?= h($_POST['time'] ?? date('H:i')) ?>"></div>
      </div>
      <div id="dtwarn" class="alert err" style="margin-top:10px" hidden>⚠️ That date and time has not happened yet. Please enter when the incident actually occurred. An estimate is fine.</div>
      <div class="row">
        <div><label>Purok where it happened</label>
          <select name="purok_id" required><?= opts($puroks, 'Purok_ID', 'Purok_Name', $_POST['purok_id'] ?? '', '-- Select Purok --') ?></select>
        </div>
        <div><label>Nearest landmark <span class="muted">(optional)</span></label>
          <input name="landmark" maxlength="100" placeholder="e.g. near the chapel" value="<?= h($_POST['landmark'] ?? '') ?>">
        </div>
      </div>
      <label>What happened?</label>
      <textarea name="description" rows="4" maxlength="500" required placeholder="Who or what was involved, what you saw or heard, any landmarks..."><?= h($_POST['description'] ?? '') ?></textarea>
      <button class="btn full" type="submit">Submit Report</button>
    </form>
  </section>
  <aside>
    <div class="card">
      <h2>Track a Report</h2>
      <p class="muted">Enter the reference number you received.</p>
      <form method="GET" class="inline"><input name="track" placeholder="INC-001" required value="<?= h($_GET['track'] ?? '') ?>"><button class="btn sm">Check</button></form>
      <?php if ($track): ?>
        <p><b><?= h($track['Incident_Ref']) ?></b> · <?= h($track['Type_Name']) ?> <span class="pill"><?= h($track['Urgency_Label']) ?></span><br>
        Happened: <?= h($track['Incident_Date'] . ' ' . substr($track['Incident_Time'] ?? '', 0, 5)) ?><br>
        Location: <?= h($track['Purok_Name'] . ($track['Landmark'] ? ' – ' . $track['Landmark'] : '')) ?><br>
        Service: <?= h($track['Service_Name']) ?><br>
        Status: <span class="pill"><?= h($track['Status_Name']) ?></span><br>
        Handled by: <?= h($track['Officer_Name'] ?? 'Awaiting assignment') ?><br>
        Follow-ups logged: <?= (int)$track['Followup_Count'] ?><br>
        Last follow-up: <?= h($track['Last_Followup_At'] ?? 'No updates yet') ?></p>
      <?php elseif ($track === false): ?><p class="muted">No report found with that reference.</p><?php endif; ?>
    </div>
    <div class="card"><h2>How it works</h2>
      <ol class="steps"><li>Describe what happened.</li><li>We send it to the right service (peace and order, fire, health, and so on).</li><li>The barangay assigns an officer.</li><li>Track progress with your reference number.</li></ol></div>
  </aside>
</div>
<div class="card">
  <h2>Emergency Hotlines</h2>
  <p class="muted">Tap a number on your phone to call. Please confirm numbers with the barangay office if a call does not connect.</p>
  <div class="hot-grid">
    <?php foreach ($hotlines as $grp => $items): foreach ($items as [$nm, $nums]): ?>
      <div class="hot"><small><?= h($grp) ?></small><div class="nm"><?= h($nm) ?></div>
        <?php foreach ($nums as $n) echo '<a class="tel" href="' . $tel($n) . '">' . h($n) . '</a>'; ?></div>
    <?php endforeach; endforeach; ?>
  </div>
</div>
<p class="muted center"><a href="login.php">Staff portal (admins and officers)</a></p>
<script>
const T = <?= json_encode(array_map(fn($t) => ['d' => $t['Description'], 's' => $t['Service_Name'], 'u' => (int)$t['Is_Urgent'], 'o' => $t['Type_Name'] === 'Other'], $byId)) ?>;
const $ = id => document.getElementById(id);
function upd() {
  var t = T[$('type').value];
  $('hint').hidden = !t; $('urgent').hidden = !(t && t.u); $('otherBox').hidden = !(t && t.o); $('spec').required = !!(t && t.o);
  if (t) $('hint').innerHTML = '<b>' + t.s + '</b> will handle this. ' + t.d;
}
function chkT() {
  var n = new Date(), p = x => String(x).padStart(2, '0'),
      today = n.getFullYear() + '-' + p(n.getMonth() + 1) + '-' + p(n.getDate()), now = p(n.getHours()) + ':' + p(n.getMinutes());
  var bad = $('date').value && $('time').value && ($('date').value > today || ($('date').value === today && $('time').value > now));
  $('dtwarn').hidden = !bad; $('time').max = $('date').value === today ? now : '';
  return !bad;
}
$('type').onchange = upd; $('date').onchange = $('time').onchange = $('time').oninput = chkT;
$('rf').onsubmit = function (e) { if (!chkT()) { e.preventDefault(); $('dtwarn').scrollIntoView({behavior: 'smooth', block: 'center'}); } };
upd(); chkT();
</script>
<?php page_foot(); ?>