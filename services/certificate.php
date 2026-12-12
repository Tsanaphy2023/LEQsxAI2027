<?php
require_once __DIR__ . '/includes/db.php';
$pdo = services_db();

$certNo = trim($_GET['cert_no'] ?? '');
$stmt = $pdo->prepare('SELECT cert.*, r.quote_no, r.customer_name, r.organization, r.collector_name, r.collection_date, r.collection_location,
        c.name AS category_name, c.icon AS category_icon
    FROM certificates cert
    JOIN service_requests r ON r.id = cert.request_id
    JOIN service_categories c ON c.id = r.category_id
    WHERE cert.cert_no = ?');
$stmt->execute([$certNo]);
$cert = $stmt->fetch();

if (!$cert) {
    http_response_code(404);
    echo '<h1>ไม่พบใบรับรองผลหมายเลขนี้ในระบบ</h1>';
    exit;
}

$results = json_decode($cert['results_json'], true) ?: [];
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$selfUrl = "{$scheme}://{$host}{$_SERVER['SCRIPT_NAME']}?cert_no=" . urlencode($certNo);
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=' . urlencode($selfUrl);
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>ใบรับรองผลวิเคราะห์ <?= htmlspecialchars($cert['cert_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="assets/css/services.css">
<link rel="stylesheet" href="assets/css/light-theme.css">
<style>
  .cert-box { max-width: 780px; margin: 40px auto; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 32px; }
  .cert-box h1 { font-family: var(--font-display); color: var(--text-primary); font-size: 1.3rem; margin-bottom: 4px; }
  .cert-meta { color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 20px; }
  .cert-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; flex-wrap: wrap; }
  .cert-head img { border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); background: #fff; padding: 6px; }
  .cert-verified { display: inline-flex; align-items: center; gap: 6px; background: rgba(16,185,129,0.15); border: 1px solid var(--border-glow); color: var(--emerald-bright); padding: 6px 14px; border-radius: 999px; font-size: 0.82rem; margin-top: 8px; }
  .cert-box table { width: 100%; border-collapse: collapse; margin: 16px 0; }
  .cert-box td, .cert-box th { padding: 8px 10px; border-bottom: 1px solid var(--border-subtle); color: var(--text-secondary); font-size: 0.88rem; }
  .cert-box th { color: var(--text-primary); text-align: left; }
  .cert-hash { font-family: var(--font-mono); font-size: 0.78rem; color: var(--text-muted); margin-top: 10px; word-break: break-all; }
  @media print { .svc-back, .no-print { display: none; } }
</style>
</head>
<body>
  <div class="cert-box">
    <a class="svc-back no-print" href="index.php">← กลับหน้าบริการ</a>

    <div class="cert-head">
      <div>
        <h1>ใบรับรองผลวิเคราะห์ (Certificate of Analysis)</h1>
        <div class="cert-meta">
          หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น · <?= htmlspecialchars($cert['category_icon']) ?> <?= htmlspecialchars($cert['category_name']) ?><br>
          เลขที่ใบรับรอง: <strong><?= htmlspecialchars($cert['cert_no']) ?></strong><br>
          อ้างอิงใบเสนอราคา: <?= htmlspecialchars($cert['quote_no']) ?> · วันที่ออก: <?= htmlspecialchars($cert['issued_at']) ?>
        </div>
        <div class="cert-verified">✅ ตรวจสอบกับฐานข้อมูลหน่วยบริการแล้ว — ใบรับรองนี้ถูกต้อง</div>
      </div>
      <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR ตรวจสอบใบรับรอง" width="120" height="120" class="no-print">
    </div>

    <table>
      <tr><th>ผู้ขอรับบริการ</th><td><?= htmlspecialchars($cert['customer_name']) ?></td></tr>
      <?php if ($cert['organization']): ?><tr><th>หน่วยงาน</th><td><?= htmlspecialchars($cert['organization']) ?></td></tr><?php endif; ?>
      <?php if ($cert['collector_name']): ?><tr><th>ผู้เก็บตัวอย่าง</th><td><?= htmlspecialchars($cert['collector_name']) ?></td></tr><?php endif; ?>
      <?php if ($cert['collection_date']): ?><tr><th>วันที่เก็บตัวอย่าง</th><td><?= htmlspecialchars($cert['collection_date']) ?></td></tr><?php endif; ?>
      <?php if ($cert['collection_location']): ?><tr><th>จุดเก็บตัวอย่าง</th><td><?= htmlspecialchars($cert['collection_location']) ?></td></tr><?php endif; ?>
    </table>

    <table>
      <thead><tr><th>พารามิเตอร์</th><th>วิธีมาตรฐานอ้างอิง</th><th>หน่วย</th><th>ผลวิเคราะห์</th></tr></thead>
      <tbody>
        <?php foreach ($results as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['name']) ?></td>
          <td><?= htmlspecialchars($r['method_reference'] ?? '') ?></td>
          <td><?= htmlspecialchars($r['unit'] ?? '') ?></td>
          <td><strong><?= htmlspecialchars($r['result_value'] !== '' ? $r['result_value'] : '-') ?></strong></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <div class="cert-hash">รหัสตรวจสอบ (Verification Hash): <?= htmlspecialchars($cert['verification_hash']) ?><br>ออกโดย: <?= htmlspecialchars($cert['issued_by']) ?></div>

    <button class="btn btn-sm no-print" style="margin-top:20px;" onclick="window.print()">พิมพ์ใบรับรองผล</button>
  </div>
</body>
</html>
