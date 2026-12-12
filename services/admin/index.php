<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Admin CMS
 * จัดการหมวดบริการ / รายการบริการและราคา / คำขอรับบริการ / ความปลอดภัย
 */
require_once __DIR__ . '/../includes/security.php';
svc_session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/notify.php';
$pdo = services_db();
$lineConfigFile = __DIR__ . '/../data/line_config.json';
$emailConfigFile = __DIR__ . '/../data/email_config.json';
$ip = client_ip();

// ---- Logout ----
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit();
}

$account = get_admin_account($pdo);
$loginError = '';
$setupError = '';

// ---- First-time setup: ยังไม่มีบัญชีผู้ดูแล ----
if ($account === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setup_admin') {
        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            $setupError = 'คำขอไม่ถูกต้อง (CSRF Token ไม่ตรงหรือหมดอายุ) กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
        } else {
            $u = trim($_POST['username'] ?? '');
            $p = $_POST['password'] ?? '';
            $p2 = $_POST['password_confirm'] ?? '';
            if ($u === '') {
                $setupError = 'กรุณาระบุชื่อผู้ใช้งาน';
            } elseif (strlen($p) < 8) {
                $setupError = 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร';
            } elseif ($p !== $p2) {
                $setupError = 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน';
            } else {
                set_admin_account($pdo, $u, password_hash($p, PASSWORD_DEFAULT));
                write_audit_log($pdo, $u, 'setup_admin', 'สร้างบัญชีผู้ดูแลเริ่มต้น');
                session_regenerate_id(true);
                $_SESSION['svc_admin_logged'] = true;
                $_SESSION['svc_admin_user'] = $u;
                header('Location: index.php');
                exit();
            }
        }
    }
    ?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ตั้งค่าบัญชีผู้ดูแลครั้งแรก · หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</title>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../css/style.css">
<link rel="stylesheet" href="../assets/css/services.css">
<style>
  .adm-login { max-width: 420px; margin: 80px auto; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 28px; }
  .adm-login input { width: 100%; padding: 10px 12px; margin-bottom: 12px; border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); }
  .adm-login label { display:block; font-size:0.8rem; color: var(--text-secondary); margin-bottom: 4px; }
  .adm-hint { font-size: 0.78rem; color: var(--text-muted); margin-bottom: 16px; }
</style>
</head>
<body>
  <div class="adm-login">
    <h2 style="font-family:var(--font-display);color:var(--text-primary);margin-bottom:10px;">ตั้งค่าบัญชีผู้ดูแลครั้งแรก</h2>
    <p class="adm-hint">ยังไม่มีบัญชีผู้ดูแลในระบบ กรุณาตั้งชื่อผู้ใช้งานและรหัสผ่าน (อย่างน้อย 8 ตัวอักษร) เพื่อเริ่มใช้งานหลังบ้าน — ระบบจะไม่เก็บรหัสผ่านนี้ไว้ในโค้ดหรือเอกสารใดๆ</p>
    <?php if ($setupError): ?><p style="color:var(--rose);font-size:0.82rem;margin-bottom:12px;"><?= htmlspecialchars($setupError) ?></p><?php endif; ?>
    <form method="post">
      <input type="hidden" name="action" value="setup_admin">
      <?= csrf_field() ?>
      <label>ชื่อผู้ใช้งาน</label>
      <input type="text" name="username" value="admin" required autocomplete="username">
      <label>รหัสผ่าน</label>
      <input type="password" name="password" required minlength="8" autocomplete="new-password">
      <label>ยืนยันรหัสผ่าน</label>
      <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password">
      <button class="btn btn-primary" type="submit" style="width:100%;margin-top:6px;">สร้างบัญชีผู้ดูแล</button>
    </form>
  </div>
</body>
</html>
<?php
    exit();
}

// ---- Login (มีบัญชีผู้ดูแลแล้ว) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $loginError = 'คำขอไม่ถูกต้อง (CSRF Token ไม่ตรงหรือหมดอายุ) กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง';
    } else {
        $attempts = recent_login_attempt_count($pdo, $ip, 15);
        if ($attempts >= 5) {
            $loginError = 'ลองเข้าสู่ระบบผิดมากเกินไป กรุณารอประมาณ 15 นาทีแล้วลองใหม่';
        } else {
            $u = trim($_POST['username'] ?? '');
            $p = $_POST['password'] ?? '';
            record_login_attempt($pdo, $ip);
            if ($u === $account['username'] && password_verify($p, $account['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['svc_admin_logged'] = true;
                $_SESSION['svc_admin_user'] = $u;
                write_audit_log($pdo, $u, 'login', "เข้าสู่ระบบสำเร็จ (IP: {$ip})");
                header('Location: index.php');
                exit();
            } else {
                $loginError = 'ชื่อผู้ใช้งานหรือรหัสผ่านไม่ถูกต้อง';
                write_audit_log($pdo, $u !== '' ? $u : '-', 'login_failed', "เข้าสู่ระบบไม่สำเร็จ (IP: {$ip})");
            }
        }
    }
}

$isLogged = !empty($_SESSION['svc_admin_logged']);
$actorName = $_SESSION['svc_admin_user'] ?? 'admin';

// ---- CRUD actions (only when logged in) ----
$flash = '';
$flashIsError = false;
if ($isLogged && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action !== 'login' && !verify_csrf($_POST['csrf_token'] ?? null)) {
        $flash = 'คำขอไม่ถูกต้อง (CSRF Token ไม่ตรงหรือหมดอายุ) กรุณาลองใหม่';
        $flashIsError = true;
    } else {

    if ($action === 'save_category') {
        $id = (int)($_POST['id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE service_categories SET name=?, icon=?, description=?, is_active=? WHERE id=?');
        $stmt->execute([
            trim($_POST['name'] ?? ''),
            trim($_POST['icon'] ?? '🧪'),
            trim($_POST['description'] ?? ''),
            isset($_POST['is_active']) ? 1 : 0,
            $id,
        ]);
        write_audit_log($pdo, $actorName, 'save_category', "id={$id} name=" . trim($_POST['name'] ?? ''));
        $flash = 'บันทึกหมวดบริการเรียบร้อยแล้ว';
    }

    if ($action === 'save_item') {
        $id = (int)($_POST['id'] ?? 0);
        $price = trim($_POST['price'] ?? '');
        $priceVal = $price === '' ? null : (float)$price;
        $fields = [
            trim($_POST['name'] ?? ''),
            trim($_POST['unit'] ?? ''),
            $priceVal,
            trim($_POST['method_reference'] ?? ''),
            (int)($_POST['turnaround_days'] ?? 7),
            trim($_POST['description'] ?? ''),
            (int)($_POST['sort_order'] ?? 0),
            isset($_POST['is_active']) ? 1 : 0,
        ];
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE service_items SET name=?, unit=?, price=?, method_reference=?, turnaround_days=?, description=?, sort_order=?, is_active=? WHERE id=?');
            $stmt->execute([...$fields, $id]);
            write_audit_log($pdo, $actorName, 'save_item', "id={$id} name={$fields[0]} price=" . ($priceVal ?? 'null'));
            $flash = 'บันทึกรายการบริการเรียบร้อยแล้ว';
        } else {
            $catId = (int)($_POST['category_id'] ?? 0);
            $stmt = $pdo->prepare('INSERT INTO service_items (category_id, name, unit, price, method_reference, turnaround_days, description, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$catId, ...$fields]);
            write_audit_log($pdo, $actorName, 'create_item', "category_id={$catId} name={$fields[0]} price=" . ($priceVal ?? 'null'));
            $flash = 'เพิ่มรายการบริการใหม่เรียบร้อยแล้ว';
        }
    }

    if ($action === 'delete_item') {
        $delId = (int)($_POST['id'] ?? 0);
        $nameStmt = $pdo->prepare('SELECT name FROM service_items WHERE id=?');
        $nameStmt->execute([$delId]);
        $delName = $nameStmt->fetchColumn();
        $stmt = $pdo->prepare('DELETE FROM service_items WHERE id=?');
        $stmt->execute([$delId]);
        write_audit_log($pdo, $actorName, 'delete_item', "id={$delId} name=" . ($delName ?: '-'));
        $flash = 'ลบรายการบริการเรียบร้อยแล้ว';
    }

    if ($action === 'update_status') {
        $reqId = (int)($_POST['id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? 'new');
        $stmt = $pdo->prepare('UPDATE service_requests SET status=? WHERE id=?');
        $stmt->execute([$newStatus, $reqId]);
        write_audit_log($pdo, $actorName, 'update_status', "request_id={$reqId} status={$newStatus}");
        $flash = 'อัปเดตสถานะคำขอเรียบร้อยแล้ว';
    }

    if ($action === 'save_notify_config') {
        $lineCfg = get_line_config($lineConfigFile);
        $lineCfg['enabled'] = isset($_POST['line_enabled']);
        $lineCfg['channel_access_token'] = trim($_POST['channel_access_token'] ?? '');
        $lineCfg['target_id'] = trim($_POST['target_id'] ?? '');
        $lineCfg['notify_mode'] = trim($_POST['notify_mode'] ?? 'messaging_api');
        save_line_config($lineConfigFile, $lineCfg);

        $emailCfg = get_email_config($emailConfigFile);
        $emailCfg['enabled'] = isset($_POST['email_enabled']);
        $emailCfg['to_email'] = trim($_POST['to_email'] ?? '');
        save_email_config($emailConfigFile, $emailCfg);

        write_audit_log($pdo, $actorName, 'save_notify_config', 'line_enabled=' . ($lineCfg['enabled'] ? '1' : '0') . ' email_enabled=' . ($emailCfg['enabled'] ? '1' : '0'));
        $flash = 'บันทึกการตั้งค่าการแจ้งเตือนเรียบร้อยแล้ว';
    }

    if ($action === 'test_notify') {
        $testReq = [
            'quote_no' => 'TEST-' . date('His'),
            'category_name' => 'ทดสอบระบบแจ้งเตือน',
            'customer_name' => 'ระบบทดสอบแอดมิน',
            'organization' => '-',
            'phone' => '-',
            'email' => '-',
            'total_price' => 0,
            'quote_url' => '#',
        ];
        $lineRes = send_line_service_request_notify($testReq, $lineConfigFile);
        $emailRes = send_email_service_request_notify($testReq, $emailConfigFile);
        write_audit_log($pdo, $actorName, 'test_notify', 'LINE: ' . ($lineRes['status'] ?? '-') . ' | Email: ' . ($emailRes['status'] ?? '-'));
        $flash = 'ผลทดสอบแจ้งเตือน (โหมดจำลอง ไม่ส่งออกจริง) — LINE: ' . ($lineRes['status'] ?? '-') . ' | Email: ' . ($emailRes['status'] ?? '-');
    }

    if ($action === 'issue_certificate') {
        $requestId = (int)($_POST['request_id'] ?? 0);
        $reqStmt = $pdo->prepare('SELECT * FROM service_requests WHERE id = ?');
        $reqStmt->execute([$requestId]);
        $targetReq = $reqStmt->fetch();

        if ($targetReq) {
            $snapshot = json_decode($targetReq['items_json'], true) ?: [];
            $resultValues = $_POST['result_value'] ?? [];
            $results = [];
            foreach ($snapshot as $it) {
                $results[] = [
                    'name' => $it['name'],
                    'unit' => $it['unit'],
                    'method_reference' => $it['method_reference'] ?? '',
                    'result_value' => trim($resultValues[$it['id']] ?? ''),
                ];
            }

            $certNo = next_cert_no($pdo);
            $hash = substr(hash('sha256', $certNo . $targetReq['quote_no'] . time()), 0, 16);
            $ins = $pdo->prepare('INSERT INTO certificates (cert_no, request_id, results_json, issued_by, verification_hash) VALUES (?, ?, ?, ?, ?)');
            $ins->execute([$certNo, $requestId, json_encode($results, JSON_UNESCAPED_UNICODE), $actorName . ' (หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น)', $hash]);

            $upd = $pdo->prepare("UPDATE service_requests SET status='done' WHERE id=?");
            $upd->execute([$requestId]);

            write_audit_log($pdo, $actorName, 'issue_certificate', "request_id={$requestId} cert_no={$certNo}");
            $flash = "ออกใบรับรองผลเรียบร้อยแล้ว เลขที่ {$certNo} (ดูได้จากปุ่ม \"ดูใบรับรองผล\" ในแถวคำขอนี้)";
        }
    }

    if ($action === 'change_password') {
        $current = $_POST['current_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password_confirm'] ?? '';
        if (!password_verify($current, $account['password_hash'])) {
            $flash = 'รหัสผ่านปัจจุบันไม่ถูกต้อง';
            $flashIsError = true;
        } elseif (strlen($new) < 8) {
            $flash = 'รหัสผ่านใหม่ต้องมีความยาวอย่างน้อย 8 ตัวอักษร';
            $flashIsError = true;
        } elseif ($new !== $new2) {
            $flash = 'รหัสผ่านใหม่และการยืนยันไม่ตรงกัน';
            $flashIsError = true;
        } else {
            set_admin_account($pdo, $account['username'], password_hash($new, PASSWORD_DEFAULT));
            write_audit_log($pdo, $actorName, 'change_password', 'เปลี่ยนรหัสผ่านสำเร็จ');
            $flash = 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว';
            $account = get_admin_account($pdo);
        }
    }

    }
}

if (!$isLogged) {
    ?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>เข้าสู่ระบบแอดมิน · หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</title>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../css/style.css">
<link rel="stylesheet" href="../assets/css/services.css">
<style>
  .adm-login { max-width: 380px; margin: 80px auto; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 28px; }
  .adm-login input { width: 100%; padding: 10px 12px; margin-bottom: 12px; border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); }
</style>
</head>
<body>
  <div class="adm-login">
    <h2 style="font-family:var(--font-display);color:var(--text-primary);margin-bottom:16px;">เข้าสู่ระบบแอดมิน</h2>
    <?php if ($loginError): ?><p style="color:var(--rose);font-size:0.82rem;margin-bottom:12px;"><?= htmlspecialchars($loginError) ?></p><?php endif; ?>
    <form method="post">
      <input type="hidden" name="action" value="login">
      <?= csrf_field() ?>
      <input type="text" name="username" placeholder="Username" required autocomplete="username">
      <input type="password" name="password" placeholder="Password" required autocomplete="current-password">
      <button class="btn btn-primary" type="submit" style="width:100%;">เข้าสู่ระบบ</button>
    </form>
  </div>
</body>
</html>
<?php
    exit();
}

// ---- หน้าหลังบ้าน (logged in) ----
$tab = $_GET['tab'] ?? 'overview';
$categories = $pdo->query('SELECT * FROM service_categories ORDER BY sort_order ASC')->fetchAll();
$activeCategoryId = (int)($_GET['category_id'] ?? ($categories[0]['id'] ?? 0));
$itemsStmt = $pdo->prepare('SELECT * FROM service_items WHERE category_id = ? ORDER BY sort_order ASC');
$itemsStmt->execute([$activeCategoryId]);
$items = $itemsStmt->fetchAll();

// ---- Requests: ค้นหา/กรอง ----
function request_is_overdue(array $req): bool {
    $snap = json_decode($req['items_json'], true) ?: [];
    $maxDays = 7;
    foreach ($snap as $sIt) {
        $maxDays = max($maxDays, (int)($sIt['turnaround_days'] ?? 7));
    }
    $deadline = (new DateTime($req['created_at']))->modify("+{$maxDays} days");
    return $deadline < new DateTime();
}

$filterStatus = trim($_GET['f_status'] ?? '');
$filterFrom = trim($_GET['f_from'] ?? '');
$filterTo = trim($_GET['f_to'] ?? '');
$filterName = trim($_GET['f_name'] ?? '');

$reqSql = 'SELECT r.*, c.name AS category_name, c.slug AS category_slug FROM service_requests r JOIN service_categories c ON c.id=r.category_id WHERE 1=1';
$reqParams = [];
if ($filterStatus === 'overdue') {
    $reqSql .= " AND r.status NOT IN ('done','cancelled')";
} elseif ($filterStatus !== '') {
    $reqSql .= ' AND r.status = ?'; $reqParams[] = $filterStatus;
}
if ($filterFrom !== '') { $reqSql .= ' AND date(r.created_at) >= date(?)'; $reqParams[] = $filterFrom; }
if ($filterTo !== '') { $reqSql .= ' AND date(r.created_at) <= date(?)'; $reqParams[] = $filterTo; }
if ($filterName !== '') { $reqSql .= ' AND r.customer_name LIKE ?'; $reqParams[] = '%' . $filterName . '%'; }
$reqSql .= ' ORDER BY r.id DESC';
$reqStmtFiltered = $pdo->prepare($reqSql);
$reqStmtFiltered->execute($reqParams);
$requests = $reqStmtFiltered->fetchAll();
if ($filterStatus === 'overdue') {
    $requests = array_values(array_filter($requests, 'request_is_overdue'));
}

$certByRequestId = [];
foreach ($pdo->query('SELECT request_id, cert_no FROM certificates')->fetchAll() as $cert) {
    $certByRequestId[(int)$cert['request_id']] = $cert['cert_no'];
}

$certificatesList = $pdo->query("SELECT cert.*, r.quote_no, r.customer_name, c.name AS category_name
    FROM certificates cert
    JOIN service_requests r ON r.id = cert.request_id
    JOIN service_categories c ON c.id = r.category_id
    ORDER BY cert.id DESC")->fetchAll();

$certForId = (int)($_GET['cert_for'] ?? 0);
$certForRequest = null;
if ($certForId > 0) {
    $certForStmt = $pdo->prepare('SELECT r.*, c.name AS category_name FROM service_requests r JOIN service_categories c ON c.id=r.category_id WHERE r.id = ?');
    $certForStmt->execute([$certForId]);
    $certForRequest = $certForStmt->fetch();
}

$lineConfig = get_line_config($lineConfigFile);
$emailConfig = get_email_config($emailConfigFile);

// ---- Dashboard summary ----
$totalRequests = (int)$pdo->query('SELECT COUNT(*) FROM service_requests')->fetchColumn();
$monthRequests = (int)$pdo->query("SELECT COUNT(*) FROM service_requests WHERE strftime('%Y-%m', created_at) = strftime('%Y-%m', 'now')")->fetchColumn();
$monthRevenue = (float)$pdo->query("SELECT COALESCE(SUM(total_price),0) FROM service_requests WHERE strftime('%Y-%m', created_at) = strftime('%Y-%m', 'now') AND status != 'cancelled'")->fetchColumn();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM service_requests WHERE status IN ('new','quoted','confirmed','in_progress')")->fetchColumn();
$newCount = (int)$pdo->query("SELECT COUNT(*) FROM service_requests WHERE status = 'new'")->fetchColumn();
$inProgressCount = (int)$pdo->query("SELECT COUNT(*) FROM service_requests WHERE status = 'in_progress'")->fetchColumn();

// "เกินกำหนด" = ยังไม่เสร็จ/ยกเลิก และผ่านระยะเวลาดำเนินการที่ยาวที่สุดในรายการ (turnaround_days) ของคำขอนั้นไปแล้ว
// (รายการเก่าก่อนมี turnaround_days ใน snapshot จะถือค่าเริ่มต้น 7 วัน)
$openReqs = $pdo->query("SELECT id, created_at, items_json FROM service_requests WHERE status NOT IN ('done','cancelled')")->fetchAll();
$overdueCount = count(array_filter($openReqs, 'request_is_overdue'));

// ---- กราฟคำขอรายเดือน (6 เดือนล่าสุด) ----
$monthlyStmt = $pdo->query("SELECT strftime('%Y-%m', created_at) AS ym, COUNT(*) AS cnt
    FROM service_requests
    WHERE created_at >= date('now', '-6 months', 'start of month')
    GROUP BY ym ORDER BY ym ASC");
$monthlyRaw = [];
foreach ($monthlyStmt->fetchAll() as $row) {
    $monthlyRaw[$row['ym']] = (int)$row['cnt'];
}
$monthlyChart = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = (new DateTime())->modify("-{$i} months")->format('Y-m');
    $monthlyChart[] = ['label' => (new DateTime($ym . '-01'))->format('M Y'), 'count' => $monthlyRaw[$ym] ?? 0];
}
$monthlyMax = max(1, max(array_column($monthlyChart, 'count')));

$auditEntries = fetch_audit_log($pdo, 200);
$csrfToken = csrf_token();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin · หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</title>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../../css/style.css">
<link rel="stylesheet" href="../assets/css/services.css">
<style>
  * { box-sizing: border-box; }
  body { margin: 0; }
  .adm-layout { display: flex; min-height: 100vh; }
  .adm-sidebar {
    width: 240px; flex-shrink: 0; background: var(--bg-card); border-right: 1px solid var(--border-subtle);
    display: flex; flex-direction: column; padding: 18px 12px; position: sticky; top: 0; height: 100vh; overflow-y: auto;
    transition: width 0.2s ease;
  }
  .adm-sidebar.collapsed { width: 68px; }
  .adm-sidebar-brand { padding: 6px 10px 18px; color: var(--text-primary); font-family: var(--font-display); font-weight: 700; font-size: 0.95rem; white-space: nowrap; overflow: hidden; }
  .adm-sidebar.collapsed .adm-sidebar-brand-text { display: none; }
  .adm-nav { display: flex; flex-direction: column; gap: 4px; flex: 1; }
  .adm-nav-link {
    display: flex; align-items: center; gap: 12px; padding: 10px 10px; border-radius: 10px;
    color: var(--text-secondary); text-decoration: none; font-size: 0.88rem; white-space: nowrap; overflow: hidden;
  }
  .adm-nav-link .adm-nav-icon { font-size: 1.1rem; flex-shrink: 0; width: 22px; text-align: center; }
  .adm-nav-link:hover { background: var(--bg-card-hover); color: var(--text-primary); }
  .adm-nav-link.active { background: var(--emerald); color: #04120d; font-weight: 600; }
  .adm-sidebar.collapsed .adm-nav-label { display: none; }
  .adm-sidebar-collapse-btn {
    margin-top: 10px; background: transparent; border: 1px solid var(--border-subtle); color: var(--text-secondary);
    border-radius: 10px; padding: 8px; cursor: pointer; font-size: 0.8rem;
  }
  .adm-logout { display: block; margin-top: 10px; padding: 10px; color: var(--text-muted); font-size: 0.8rem; text-decoration: none; white-space: nowrap; overflow: hidden; }
  .adm-logout:hover { color: var(--rose); }
  .adm-mobile-toggle {
    display: none; position: fixed; top: 14px; left: 14px; z-index: 60; width: 44px; height: 44px;
    background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: 10px; color: var(--text-primary);
    font-size: 1.2rem; cursor: pointer; align-items: center; justify-content: center;
  }
  .adm-sidebar-backdrop { display: none; }
  .adm-main { flex: 1; min-width: 0; padding: 28px 28px 80px; }
  .adm-main h2 { font-family: var(--font-display); color: var(--text-primary); margin: 0 0 4px; }
  .adm-main > p.adm-sub { color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 20px; }

  .adm-flash { background: rgba(16,185,129,0.15); border: 1px solid var(--border-glow); color: var(--emerald-bright); padding: 10px 16px; border-radius: var(--radius-sm); margin-bottom: 16px; font-size: 0.86rem; }
  .adm-flash.is-error { background: rgba(244,63,94,0.12); border-color: rgba(244,63,94,0.45); color: var(--rose); }

  .adm-table { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
  .adm-table th, .adm-table td { padding: 8px 10px; border-bottom: 1px solid var(--border-subtle); font-size: 0.85rem; color: var(--text-secondary); text-align: left; }
  .adm-table th { color: var(--text-primary); }
  .adm-table input, .adm-table textarea { width: 100%; padding: 6px 8px; background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 6px; color: var(--text-primary); font-size: 0.82rem; }
  .adm-cat-pills { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
  .adm-cat-pills a { padding: 6px 14px; border-radius: 999px; border: 1px solid var(--border-subtle); color: var(--text-secondary); text-decoration: none; font-size: 0.82rem; }
  .adm-cat-pills a.active { background: var(--cyan); color: #04120d; border-color: transparent; }

  .adm-stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-bottom: 24px; }
  .adm-stat-card { background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 18px; text-decoration: none; display: block; transition: transform 0.15s ease, border-color 0.15s ease; }
  a.adm-stat-card:hover { transform: translateY(-2px); border-color: var(--border-glow); }
  .adm-stat-card .stat-label { font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 6px; }
  .adm-stat-card .stat-value { font-family: var(--font-mono); font-size: 1.6rem; color: var(--emerald-bright); }
  .adm-stat-card.stat-overdue .stat-value { color: var(--rose); }

  .adm-chart-box { background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 20px; margin-bottom: 24px; }
  .adm-chart-box h4 { color: var(--text-primary); margin: 0 0 16px; }
  .adm-chart { display: flex; align-items: flex-end; gap: 14px; height: 160px; }
  .adm-chart-col { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 6px; }
  .adm-chart-bar { width: 100%; max-width: 44px; background: linear-gradient(180deg, var(--emerald-bright), var(--emerald)); border-radius: 6px 6px 0 0; min-height: 3px; }
  .adm-chart-col .chart-count { font-size: 0.78rem; color: var(--text-primary); font-family: var(--font-mono); }
  .adm-chart-col .chart-label { font-size: 0.72rem; color: var(--text-muted); white-space: nowrap; }

  .adm-filter-bar { display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin-bottom: 18px; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 14px; }
  .adm-filter-bar label { display:block; font-size: 0.76rem; color: var(--text-secondary); margin-bottom: 4px; }
  .adm-filter-bar input, .adm-filter-bar select { padding: 7px 10px; border-radius: 8px; border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); font-size: 0.82rem; }

  .bulk-price-box { background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 16px; margin: 20px 0; }
  .bulk-price-box h4 { color: var(--text-primary); margin-bottom: 10px; }
  .bulk-row { display: flex; align-items: center; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--border-subtle); }
  .bulk-row span { flex: 1; color: var(--text-secondary); font-size: 0.85rem; }
  .bulk-row input { width: 110px; padding: 6px 8px; border-radius: 6px; border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); }
  #bulkPriceMsg { font-size: 0.82rem; margin-top: 10px; min-height: 1.2em; }
  #bulkPriceMsg.ok { color: var(--emerald-bright); }
  #bulkPriceMsg.err { color: var(--rose); }
  .audit-table td { font-size: 0.8rem; }

  .status-badge { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.76rem; font-weight: 600; white-space: nowrap; }
  .status-new { background: rgba(148,163,184,0.18); color: #cbd5e1; }
  .status-quoted { background: rgba(6,182,212,0.16); color: var(--cyan); }
  .status-confirmed { background: rgba(167,139,250,0.18); color: #c4b5fd; }
  .status-in_progress { background: rgba(245,158,11,0.18); color: var(--gold); }
  .status-done { background: rgba(16,185,129,0.18); color: var(--emerald-bright); }
  .status-cancelled { background: rgba(244,63,94,0.15); color: var(--rose); }
  .status-overdue-flag { color: var(--rose); font-size: 0.74rem; font-weight: 600; margin-left: 6px; }

  .adm-category-edit { background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-md); padding: 16px; margin-bottom: 18px; }
  .adm-category-edit h4 { color: var(--text-primary); margin: 0 0 10px; }

  .adm-toast-wrap { position: fixed; top: 16px; right: 16px; z-index: 300; display: flex; flex-direction: column; gap: 10px; }
  .adm-toast {
    background: #0b231a; border: 1px solid var(--border-glow); color: var(--emerald-bright);
    padding: 12px 18px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.4); font-size: 0.86rem;
    max-width: 340px; opacity: 0; transform: translateY(-8px); transition: all 0.25s ease;
  }
  .adm-toast.show { opacity: 1; transform: translateY(0); }
  .adm-toast.is-error { border-color: rgba(244,63,94,0.5); color: var(--rose); }

  @media (max-width: 900px) {
    .adm-sidebar { position: fixed; left: 0; top: 0; z-index: 70; transform: translateX(-100%); transition: transform 0.2s ease; width: 240px !important; }
    .adm-sidebar.mobile-open { transform: translateX(0); }
    .adm-sidebar.collapsed .adm-nav-label, .adm-sidebar.collapsed .adm-sidebar-brand-text { display: inline; }
    .adm-sidebar-collapse-btn { display: none; }
    .adm-mobile-toggle { display: flex; }
    .adm-sidebar-backdrop.show { display: block; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 65; }
    .adm-main { padding: 70px 16px 60px; }

    .req-table thead { display: none; }
    .req-table, .req-table tbody, .req-table tr, .req-table td { display: block; width: 100%; }
    .req-table tr { border: 1px solid var(--border-subtle); border-radius: var(--radius-md); margin-bottom: 14px; padding: 10px; background: var(--bg-card); }
    .req-table td { border-bottom: none; padding: 6px 2px; }
    .req-table td[data-label]::before { content: attr(data-label); display: block; font-size: 0.72rem; color: var(--text-muted); margin-bottom: 2px; }
  }
</style>
</head>
<body>
  <button type="button" class="adm-mobile-toggle" id="admMobileToggle" aria-label="เปิดเมนู" aria-expanded="false" aria-controls="admSidebar">☰</button>
  <div class="adm-sidebar-backdrop" id="admSidebarBackdrop"></div>

  <div class="adm-toast-wrap" id="admToastWrap" aria-live="polite"></div>

  <div class="adm-layout">
    <aside class="adm-sidebar" id="admSidebar">
      <div class="adm-sidebar-brand"><span class="adm-sidebar-brand-text">หน่วยบริการฯ Admin</span></div>
      <nav class="adm-nav">
        <a href="?tab=overview" class="adm-nav-link <?= $tab === 'overview' ? 'active' : '' ?>"><span class="adm-nav-icon">📊</span><span class="adm-nav-label">ภาพรวม</span></a>
        <a href="?tab=requests" class="adm-nav-link <?= $tab === 'requests' ? 'active' : '' ?>"><span class="adm-nav-icon">📋</span><span class="adm-nav-label">คำขอ (<?= $totalRequests ?>)</span></a>
        <a href="?tab=items&category_id=<?= $activeCategoryId ?>" class="adm-nav-link <?= $tab === 'items' ? 'active' : '' ?>"><span class="adm-nav-icon">🧾</span><span class="adm-nav-label">บริการและราคา</span></a>
        <a href="?tab=certificates" class="adm-nav-link <?= $tab === 'certificates' ? 'active' : '' ?>"><span class="adm-nav-icon">📜</span><span class="adm-nav-label">ใบรับรองผล</span></a>
        <a href="?tab=auditlog" class="adm-nav-link <?= $tab === 'auditlog' ? 'active' : '' ?>"><span class="adm-nav-icon">🕒</span><span class="adm-nav-label">บันทึกการใช้งาน</span></a>
        <a href="?tab=security" class="adm-nav-link <?= $tab === 'security' ? 'active' : '' ?>"><span class="adm-nav-icon">🔒</span><span class="adm-nav-label">ความปลอดภัย</span></a>
      </nav>
      <button type="button" class="adm-sidebar-collapse-btn" id="admSidebarCollapseBtn" aria-label="ย่อเมนูเป็นไอคอน">« ย่อเมนู</button>
      <a href="index.php?logout=1" class="adm-logout">ออกจากระบบ (<?= htmlspecialchars($actorName) ?>)</a>
    </aside>

    <main class="adm-main">
    <h2>หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</h2>
    <p class="adm-sub">จัดการหมวดบริการ รายการ/ราคา และคำขอรับบริการที่เข้ามา</p>

    <?php if ($flash): ?><div class="adm-flash is-hidden-source" data-toast data-error="<?= $flashIsError ? '1' : '0' ?>"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

    <?php if ($tab === 'overview'): ?>
      <div class="adm-stat-grid">
        <a class="adm-stat-card" href="?tab=requests&f_status=new"><div class="stat-label">คำขอใหม่</div><div class="stat-value"><?= number_format($newCount) ?></div></a>
        <a class="adm-stat-card" href="?tab=requests&f_status=in_progress"><div class="stat-label">กำลังดำเนินการ</div><div class="stat-value"><?= number_format($inProgressCount) ?></div></a>
        <a class="adm-stat-card stat-overdue" href="?tab=requests&f_status=overdue"><div class="stat-label">เกินกำหนด</div><div class="stat-value"><?= number_format($overdueCount) ?></div></a>
        <div class="adm-stat-card"><div class="stat-label">รายได้เดือนนี้ (บาท)</div><div class="stat-value"><?= number_format($monthRevenue, 2) ?></div></div>
      </div>

      <div class="adm-chart-box">
        <h4>คำขอรายเดือน (6 เดือนล่าสุด)</h4>
        <div class="adm-chart">
          <?php foreach ($monthlyChart as $m): ?>
            <div class="adm-chart-col">
              <span class="chart-count"><?= $m['count'] ?></span>
              <div class="adm-chart-bar" style="height: <?= max(4, round($m['count'] / $monthlyMax * 120)) ?>px;"></div>
              <span class="chart-label"><?= htmlspecialchars($m['label']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <p style="color:var(--text-muted);font-size:0.8rem;">รวมคำขอทั้งหมด <?= number_format($totalRequests) ?> รายการ · เดือนนี้ <?= number_format($monthRequests) ?> รายการ · "รายได้เดือนนี้" คำนวณจากคำขอที่สร้างในเดือนปัจจุบันและไม่ถูกยกเลิก (รวมรายการราคา "ติดต่อสอบถาม" เป็น 0 บาท จนกว่าจะมีการตกลงราคาจริง) · "เกินกำหนด" คำนวณจากระยะเวลาดำเนินการที่ยาวที่สุดของรายการในคำขอนั้นเทียบกับวันที่ยื่นคำขอ</p>
    <?php endif; ?>

    <?php if ($tab === 'items'): ?>
      <div class="adm-cat-pills">
        <?php foreach ($categories as $c): ?>
          <a href="?tab=items&category_id=<?= $c['id'] ?>" class="<?= $activeCategoryId === (int)$c['id'] ? 'active' : '' ?>"><?= htmlspecialchars($c['icon'] . ' ' . $c['name']) ?></a>
        <?php endforeach; ?>
      </div>

      <?php $activeCat = array_values(array_filter($categories, fn($c) => (int)$c['id'] === $activeCategoryId))[0] ?? null; ?>
      <?php if ($activeCat): ?>
        <div class="adm-category-edit">
          <h4>ข้อมูลหมวดบริการ</h4>
          <form method="post">
            <input type="hidden" name="action" value="save_category">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $activeCat['id'] ?>">
            <div class="svc-form-grid" style="margin-bottom:12px;">
              <div><label>ไอคอน</label><input type="text" name="icon" value="<?= htmlspecialchars($activeCat['icon']) ?>"></div>
              <div><label>ชื่อหมวด</label><input type="text" name="name" value="<?= htmlspecialchars($activeCat['name']) ?>"></div>
              <div style="grid-column:1/-1"><label>คำอธิบาย</label><input type="text" name="description" value="<?= htmlspecialchars($activeCat['description']) ?>"></div>
              <div><label><input type="checkbox" name="is_active" <?= $activeCat['is_active'] ? 'checked' : '' ?> style="width:auto;display:inline-block;"> เปิดใช้งานหมวดนี้</label></div>
            </div>
            <button class="btn btn-sm" type="submit">บันทึกข้อมูลหมวด</button>
          </form>
        </div>
      <?php endif; ?>

      <table class="adm-table">
        <thead><tr><th>ชื่อรายการ</th><th>หน่วย</th><th>ราคา (เว้นว่าง=ติดต่อสอบถาม)</th><th>วิธีมาตรฐานอ้างอิง</th><th>ลำดับ</th><th>เปิดใช้งาน</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($items as $it): ?>
          <form method="post">
            <input type="hidden" name="action" value="save_item">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $it['id'] ?>">
            <input type="hidden" name="category_id" value="<?= $activeCategoryId ?>">
            <tr>
              <td><input type="text" name="name" value="<?= htmlspecialchars($it['name']) ?>" aria-label="ชื่อรายการ"></td>
              <td style="width:110px;"><input type="text" name="unit" value="<?= htmlspecialchars($it['unit']) ?>" aria-label="หน่วย"></td>
              <td style="width:110px;"><input type="number" step="0.01" name="price" value="<?= $it['price'] === null ? '' : htmlspecialchars($it['price']) ?>" aria-label="ราคา"></td>
              <td style="width:160px;"><input type="text" name="method_reference" value="<?= htmlspecialchars($it['method_reference']) ?>" aria-label="วิธีมาตรฐานอ้างอิง"></td>
              <td style="width:60px;"><input type="number" name="sort_order" value="<?= $it['sort_order'] ?>" aria-label="ลำดับการแสดง"></td>
              <td style="width:60px;text-align:center;"><input type="checkbox" name="is_active" <?= $it['is_active'] ? 'checked' : '' ?> aria-label="เปิดใช้งานรายการ"></td>
              <td style="width:140px;white-space:nowrap;">
                <button class="btn btn-sm" type="submit">บันทึก</button>
              </td>
            </tr>
          </form>
        <?php endforeach; ?>
        </tbody>
      </table>

      <div class="bulk-price-box">
        <h4>แก้ไขราคาหลายรายการพร้อมกัน (ไม่โหลดหน้าใหม่)</h4>
        <div id="bulkPriceRows">
          <?php foreach ($items as $it): ?>
            <div class="bulk-row">
              <span><?= htmlspecialchars($it['name']) ?></span>
              <input type="number" step="0.01" data-item-id="<?= $it['id'] ?>" class="bulk-price-input" value="<?= $it['price'] === null ? '' : htmlspecialchars($it['price']) ?>" placeholder="เว้นว่าง=ติดต่อสอบถาม" aria-label="ราคาใหม่ของ <?= htmlspecialchars($it['name']) ?>">
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-primary btn-sm" id="bulkPriceSaveBtn" style="margin-top:10px;">บันทึกราคาทั้งหมด</button>
        <span id="bulkPriceMsg" role="status" aria-live="polite"></span>
      </div>

      <details style="margin-bottom:20px;">
        <summary style="color:var(--emerald-bright);cursor:pointer;margin-bottom:10px;">+ เพิ่มรายการบริการใหม่ในหมวดนี้</summary>
        <form method="post" class="svc-form open" style="margin-top:10px;">
          <input type="hidden" name="action" value="save_item">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="0">
          <input type="hidden" name="category_id" value="<?= $activeCategoryId ?>">
          <div class="svc-form-grid">
            <div><label>ชื่อรายการ</label><input type="text" name="name" required></div>
            <div><label>หน่วย</label><input type="text" name="unit" value="ต่อพารามิเตอร์"></div>
            <div><label>ราคา (เว้นว่าง = ติดต่อสอบถาม)</label><input type="number" step="0.01" name="price"></div>
            <div><label>วิธีมาตรฐานอ้างอิง</label><input type="text" name="method_reference"></div>
            <div><label>ระยะเวลาดำเนินการ (วัน)</label><input type="number" name="turnaround_days" value="7"></div>
            <div><label>ลำดับการแสดง</label><input type="number" name="sort_order" value="0"></div>
          </div>
          <button class="btn btn-primary btn-sm" type="submit">เพิ่มรายการ</button>
        </form>
      </details>

      <h4 style="color:var(--text-primary);margin-bottom:10px;">ลบรายการ</h4>
      <table class="adm-table">
        <tbody>
        <?php foreach ($items as $it): ?>
          <tr>
            <td><?= htmlspecialchars($it['name']) ?></td>
            <td style="width:100px;">
              <form method="post" onsubmit="return confirm('ยืนยันการลบ: <?= htmlspecialchars($it['name']) ?>?')">
                <input type="hidden" name="action" value="delete_item">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $it['id'] ?>">
                <button class="btn btn-sm" type="submit" style="color:var(--rose);">ลบ</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <?php if ($tab === 'requests'): ?>
      <?php if ($certForRequest): ?>
        <?php $certForItems = json_decode($certForRequest['items_json'], true) ?: []; ?>
        <form method="post" class="svc-form open" style="margin-bottom:20px;">
          <input type="hidden" name="action" value="issue_certificate">
          <?= csrf_field() ?>
          <input type="hidden" name="request_id" value="<?= $certForRequest['id'] ?>">
          <h3>ออกใบรับรองผลวิเคราะห์ — <?= htmlspecialchars($certForRequest['quote_no']) ?> (<?= htmlspecialchars($certForRequest['customer_name']) ?>)</h3>
          <table class="adm-table">
            <thead><tr><th>พารามิเตอร์</th><th>วิธีมาตรฐานอ้างอิง</th><th>หน่วย</th><th>ผลวิเคราะห์</th></tr></thead>
            <tbody>
            <?php foreach ($certForItems as $it): ?>
              <tr>
                <td><?= htmlspecialchars($it['name']) ?></td>
                <td><?= htmlspecialchars($it['method_reference'] ?? '') ?></td>
                <td><?= htmlspecialchars($it['unit'] ?? '') ?></td>
                <td><input type="text" name="result_value[<?= (int)$it['id'] ?>]" placeholder="เช่น 7.2"></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          <button class="btn btn-primary btn-sm" type="submit">ออกใบรับรองผลและปิดงาน</button>
          <a class="btn btn-sm" href="?tab=requests">ยกเลิก</a>
        </form>
      <?php endif; ?>

      <form method="get" class="adm-filter-bar">
        <input type="hidden" name="tab" value="requests">
        <div>
          <label for="f_status">สถานะ</label>
          <select name="f_status" id="f_status">
            <option value="">ทั้งหมด</option>
            <?php foreach (['new'=>'รอดำเนินการ','quoted'=>'เสนอราคาแล้ว','confirmed'=>'ยืนยันแล้ว','in_progress'=>'กำลังวิเคราะห์','done'=>'เสร็จสิ้น','cancelled'=>'ยกเลิก','overdue'=>'เกินกำหนด'] as $k=>$label): ?>
              <option value="<?= $k ?>" <?= $filterStatus === $k ? 'selected' : '' ?>><?= $label ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label for="f_from">วันที่เริ่ม</label><input type="date" name="f_from" id="f_from" value="<?= htmlspecialchars($filterFrom) ?>"></div>
        <div><label for="f_to">ถึงวันที่</label><input type="date" name="f_to" id="f_to" value="<?= htmlspecialchars($filterTo) ?>"></div>
        <div><label for="f_name">ชื่อลูกค้า</label><input type="text" name="f_name" id="f_name" value="<?= htmlspecialchars($filterName) ?>" placeholder="ค้นหาชื่อ"></div>
        <button class="btn btn-sm" type="submit">ค้นหา/กรอง</button>
        <a class="btn btn-sm" href="?tab=requests">ล้างตัวกรอง</a>
      </form>

      <table class="adm-table req-table">
        <thead><tr><th>เลขที่</th><th>หมวด</th><th>ผู้ขอรับบริการ</th><th>ติดต่อ</th><th>รวม (บาท)</th><th>สถานะ</th><th>วันที่</th><th colspan="2"></th></tr></thead>
        <tbody>
        <?php foreach ($requests as $r): ?>
          <?php $isOverdue = !in_array($r['status'], ['done', 'cancelled'], true) && request_is_overdue($r); ?>
          <tr>
            <td data-label="เลขที่"><?= htmlspecialchars($r['quote_no']) ?></td>
            <td data-label="หมวด"><?= htmlspecialchars($r['category_name']) ?></td>
            <td data-label="ผู้ขอรับบริการ"><?= htmlspecialchars($r['customer_name']) ?><br><small><?= htmlspecialchars($r['organization']) ?></small></td>
            <td data-label="ติดต่อ"><?= htmlspecialchars($r['phone']) ?><br><small><?= htmlspecialchars($r['email']) ?></small></td>
            <td data-label="รวม (บาท)"><?= number_format((float)$r['total_price'], 2) ?></td>
            <td data-label="สถานะ">
              <span class="status-badge status-<?= htmlspecialchars($r['status']) ?>"><?= htmlspecialchars(['new'=>'รอดำเนินการ','quoted'=>'เสนอราคาแล้ว','confirmed'=>'ยืนยันแล้ว','in_progress'=>'กำลังวิเคราะห์','done'=>'เสร็จสิ้น','cancelled'=>'ยกเลิก'][$r['status']] ?? $r['status']) ?></span>
              <?php if ($isOverdue): ?><span class="status-overdue-flag">⚠️ เกินกำหนด</span><?php endif; ?>
              <form method="post" style="margin-top:6px;">
                <input type="hidden" name="action" value="update_status">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <select name="status" onchange="this.form.submit()" aria-label="เปลี่ยนสถานะคำขอ <?= htmlspecialchars($r['quote_no']) ?>">
                  <?php foreach (['new'=>'รอดำเนินการ','quoted'=>'เสนอราคาแล้ว','confirmed'=>'ยืนยันแล้ว','in_progress'=>'กำลังวิเคราะห์','done'=>'เสร็จสิ้น','cancelled'=>'ยกเลิก'] as $k=>$label): ?>
                    <option value="<?= $k ?>" <?= $r['status'] === $k ? 'selected' : '' ?>><?= $label ?></option>
                  <?php endforeach; ?>
                </select>
              </form>
            </td>
            <td data-label="วันที่"><?= htmlspecialchars($r['created_at']) ?></td>
            <td data-label="ใบเสนอราคา"><a class="btn btn-sm" href="../quote.php?quote_no=<?= urlencode($r['quote_no']) ?>" target="_blank">ดูใบเสนอราคา</a></td>
            <td data-label="ใบรับรองผล">
              <?php if (isset($certByRequestId[(int)$r['id']])): ?>
                <a class="btn btn-sm" href="../certificate.php?cert_no=<?= urlencode($certByRequestId[(int)$r['id']]) ?>" target="_blank">ดูใบรับรองผล</a>
              <?php elseif ($r['category_slug'] === 'water-analysis'): ?>
                <a class="btn btn-sm" href="?tab=requests&cert_for=<?= $r['id'] ?>">ออกใบรับรองผล</a>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$requests): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--text-muted);">ไม่พบคำขอที่ตรงกับเงื่อนไข</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <?php if ($tab === 'certificates'): ?>
      <table class="adm-table">
        <thead><tr><th>เลขที่ใบรับรอง</th><th>อ้างอิงใบเสนอราคา</th><th>หมวด</th><th>ผู้ขอรับบริการ</th><th>วันที่ออก</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($certificatesList as $cert): ?>
          <tr>
            <td><?= htmlspecialchars($cert['cert_no']) ?></td>
            <td><?= htmlspecialchars($cert['quote_no']) ?></td>
            <td><?= htmlspecialchars($cert['category_name']) ?></td>
            <td><?= htmlspecialchars($cert['customer_name']) ?></td>
            <td><?= htmlspecialchars($cert['issued_at']) ?></td>
            <td><a class="btn btn-sm" href="../certificate.php?cert_no=<?= urlencode($cert['cert_no']) ?>" target="_blank">ดูใบรับรองผล</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$certificatesList): ?>
          <tr><td colspan="6" style="text-align:center;color:var(--text-muted);">ยังไม่มีใบรับรองผลที่ออกแล้ว — ออกใบรับรองได้จากแท็บ "คำขอ" (เฉพาะหมวดวิเคราะห์ตัวอย่าง)</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>

    <?php if ($tab === 'security'): ?>
      <h4 style="color:var(--text-primary);margin-bottom:10px;">เปลี่ยนรหัสผ่านผู้ดูแล</h4>
      <form method="post" style="max-width:420px;">
        <input type="hidden" name="action" value="change_password">
        <?= csrf_field() ?>
        <div class="svc-form-grid" style="margin-bottom:16px;">
          <div style="grid-column:1/-1"><label>รหัสผ่านปัจจุบัน</label><input type="password" name="current_password" required autocomplete="current-password"></div>
          <div style="grid-column:1/-1"><label>รหัสผ่านใหม่ (อย่างน้อย 8 ตัวอักษร)</label><input type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
          <div style="grid-column:1/-1"><label>ยืนยันรหัสผ่านใหม่</label><input type="password" name="new_password_confirm" required minlength="8" autocomplete="new-password"></div>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">เปลี่ยนรหัสผ่าน</button>
      </form>
      <p style="color:var(--text-muted);font-size:0.78rem;margin-top:16px;">บัญชีผู้ดูแลปัจจุบัน: <strong><?= htmlspecialchars($account['username']) ?></strong> (เก็บเฉพาะ password hash ในฐานข้อมูล ไม่มีรหัสผ่านฝังในโค้ด)</p>
      <p style="color:var(--text-muted);font-size:0.78rem;margin-top:6px;margin-bottom:28px;">การเข้าสู่ระบบผิดพลาดซ้ำจะถูกจำกัดที่ 5 ครั้งต่อ 15 นาทีต่อ IP โดยอัตโนมัติ</p>

      <h4 style="color:var(--text-primary);margin-bottom:10px;">การแจ้งเตือน</h4>
      <form method="post">
        <input type="hidden" name="action" value="save_notify_config">
        <?= csrf_field() ?>
        <h4 style="color:var(--text-primary);margin-bottom:10px;font-size:0.95rem;">LINE Messaging API</h4>
        <p style="color:var(--text-muted);font-size:0.78rem;margin-bottom:12px;">⚠️ โหมดจำลอง (log-only): ระบบนี้จะไม่ส่งข้อความ LINE ออกจริงไม่ว่าจะตั้งค่าอย่างไร จะบันทึกเป็น log ภายในเท่านั้น</p>
        <div class="svc-form-grid" style="margin-bottom:16px;">
          <div><label><input type="checkbox" name="line_enabled" <?= $lineConfig['enabled'] ? 'checked' : '' ?>> เปิดใช้งานแจ้งเตือน LINE (จำลอง)</label></div>
          <div><label>Channel Access Token</label><input type="text" name="channel_access_token" value="<?= htmlspecialchars($lineConfig['channel_access_token']) ?>"></div>
          <div><label>Target ID (User/Group — เว้นว่าง = Broadcast)</label><input type="text" name="target_id" value="<?= htmlspecialchars($lineConfig['target_id']) ?>"></div>
          <div><label>โหมด</label>
            <select name="notify_mode" style="width:100%;padding:10px;border-radius:8px;border:1px solid var(--border-subtle);background:var(--bg-surface);color:var(--text-primary);">
              <option value="messaging_api" <?= $lineConfig['notify_mode'] === 'messaging_api' ? 'selected' : '' ?>>Messaging API (แนะนำ)</option>
              <option value="line_notify" <?= $lineConfig['notify_mode'] === 'line_notify' ? 'selected' : '' ?>>LINE Notify (Legacy)</option>
            </select>
          </div>
        </div>
        <p style="color:var(--text-muted);font-size:0.78rem;margin-bottom:16px;">สถานะล่าสุด: <?= htmlspecialchars($lineConfig['last_status']) ?> <?= $lineConfig['last_sent'] ? '· ล่าสุด ' . htmlspecialchars($lineConfig['last_sent']) : '' ?></p>

        <h4 style="color:var(--text-primary);margin-bottom:10px;">Email</h4>
        <div class="svc-form-grid" style="margin-bottom:16px;">
          <div><label><input type="checkbox" name="email_enabled" <?= $emailConfig['enabled'] ? 'checked' : '' ?>> เปิดใช้งานแจ้งเตือนอีเมล (จำลอง)</label></div>
          <div><label>อีเมลผู้รับแจ้งเตือน</label><input type="email" name="to_email" value="<?= htmlspecialchars($emailConfig['to_email']) ?>"></div>
        </div>
        <p style="color:var(--text-muted);font-size:0.78rem;margin-bottom:16px;">สถานะล่าสุด: <?= htmlspecialchars($emailConfig['last_status']) ?> <?= $emailConfig['last_sent'] ? '· ล่าสุด ' . htmlspecialchars($emailConfig['last_sent']) : '' ?></p>

        <button class="btn btn-primary btn-sm" type="submit">บันทึกการตั้งค่า</button>
      </form>
      <form method="post" style="margin-top:12px;">
        <input type="hidden" name="action" value="test_notify">
        <?= csrf_field() ?>
        <button class="btn btn-sm" type="submit">ส่งทดสอบแจ้งเตือน (จำลอง)</button>
      </form>
    <?php endif; ?>

    <?php if ($tab === 'auditlog'): ?>
      <h4 style="color:var(--text-primary);margin-bottom:10px;">บันทึกการใช้งาน (ล่าสุด <?= count($auditEntries) ?> รายการ)</h4>
      <table class="adm-table audit-table">
        <thead><tr><th>เวลา</th><th>ผู้ใช้งาน</th><th>การทำงาน</th><th>รายละเอียด</th></tr></thead>
        <tbody>
        <?php foreach ($auditEntries as $a): ?>
          <tr>
            <td style="white-space:nowrap;"><?= htmlspecialchars($a['created_at']) ?></td>
            <td><?= htmlspecialchars($a['actor']) ?></td>
            <td><?= htmlspecialchars($a['action']) ?></td>
            <td><?= htmlspecialchars($a['detail']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$auditEntries): ?>
          <tr><td colspan="4" style="text-align:center;color:var(--text-muted);">ยังไม่มีบันทึกการใช้งาน</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    <?php endif; ?>
    </main>
  </div>

  <script>
    const ADM_CSRF = <?= json_encode($csrfToken) ?>;

    // ---- Sidebar: ย่อเป็นไอคอน (desktop) / เปิด-ปิดแบบเลื่อน (มือถือ) ----
    const sidebar = document.getElementById('admSidebar');
    const collapseBtn = document.getElementById('admSidebarCollapseBtn');
    const mobileToggle = document.getElementById('admMobileToggle');
    const backdrop = document.getElementById('admSidebarBackdrop');
    const SIDEBAR_KEY = 'adm_sidebar_collapsed';

    if (collapseBtn) {
      if (localStorage.getItem(SIDEBAR_KEY) === '1') sidebar.classList.add('collapsed');
      collapseBtn.addEventListener('click', () => {
        const collapsed = sidebar.classList.toggle('collapsed');
        localStorage.setItem(SIDEBAR_KEY, collapsed ? '1' : '0');
        collapseBtn.textContent = collapsed ? '»' : '« ย่อเมนู';
      });
      if (sidebar.classList.contains('collapsed')) collapseBtn.textContent = '»';
    }

    function closeMobileSidebar() {
      sidebar.classList.remove('mobile-open');
      backdrop.classList.remove('show');
      mobileToggle.setAttribute('aria-expanded', 'false');
    }

    if (mobileToggle) {
      mobileToggle.addEventListener('click', () => {
        const willOpen = !sidebar.classList.contains('mobile-open');
        sidebar.classList.toggle('mobile-open', willOpen);
        backdrop.classList.toggle('show', willOpen);
        mobileToggle.setAttribute('aria-expanded', String(willOpen));
      });
      backdrop.addEventListener('click', closeMobileSidebar);
      document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMobileSidebar(); });
    }

    // ---- Toast: แปลงข้อความแจ้งผลเป็นกล่องลอยมุมจอแทน popup ----
    const toastSource = document.querySelector('[data-toast]');
    if (toastSource) {
      const wrap = document.getElementById('admToastWrap');
      const toast = document.createElement('div');
      toast.className = 'adm-toast' + (toastSource.dataset.error === '1' ? ' is-error' : '');
      toast.textContent = toastSource.textContent;
      toastSource.remove();
      wrap.appendChild(toast);
      requestAnimationFrame(() => toast.classList.add('show'));
      setTimeout(() => {
        toast.classList.remove('show');
        setTimeout(() => toast.remove(), 300);
      }, 5000);
    }

    const bulkBtn = document.getElementById('bulkPriceSaveBtn');
    if (bulkBtn) {
      bulkBtn.addEventListener('click', async () => {
        const msg = document.getElementById('bulkPriceMsg');
        const inputs = document.querySelectorAll('.bulk-price-input');
        const items = [...inputs].map(inp => ({ id: Number(inp.dataset.itemId), price: inp.value.trim() === '' ? null : Number(inp.value) }));
        bulkBtn.disabled = true;
        bulkBtn.textContent = 'กำลังบันทึก...';
        msg.className = '';
        msg.textContent = '';
        try {
          const res = await fetch('ajax.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'bulk_update_price', csrf_token: ADM_CSRF, items }),
          });
          const data = await res.json();
          if (!data.ok) throw new Error(data.error || 'บันทึกไม่สำเร็จ');
          msg.className = 'ok';
          msg.textContent = `บันทึกราคาเรียบร้อย ${data.updated} รายการ (ไม่โหลดหน้าใหม่)`;
        } catch (e) {
          msg.className = 'err';
          msg.textContent = '⚠️ ' + e.message;
        } finally {
          bulkBtn.disabled = false;
          bulkBtn.textContent = 'บันทึกราคาทั้งหมด';
        }
      });
    }
  </script>
</body>
</html>
