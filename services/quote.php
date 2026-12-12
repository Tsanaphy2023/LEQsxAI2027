<?php
require_once __DIR__ . '/includes/db.php';
$pdo = services_db();

$quoteNo = trim($_GET['quote_no'] ?? '');
$stmt = $pdo->prepare('SELECT r.*, c.name AS category_name, c.icon AS category_icon
    FROM service_requests r JOIN service_categories c ON c.id = r.category_id
    WHERE r.quote_no = ?');
$stmt->execute([$quoteNo]);
$req = $stmt->fetch();

if (!$req) {
    http_response_code(404);
    echo '<h1>ไม่พบใบเสนอราคาหมายเลขนี้</h1>';
    exit;
}

$items = json_decode($req['items_json'], true) ?: [];
$statusLabel = [
    'new' => 'รอดำเนินการ',
    'quoted' => 'เสนอราคาแล้ว',
    'confirmed' => 'ยืนยันแล้ว',
    'in_progress' => 'กำลังวิเคราะห์',
    'done' => 'เสร็จสิ้น',
    'cancelled' => 'ยกเลิก',
][$req['status']] ?? $req['status'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>ใบเสนอราคา <?= htmlspecialchars($req['quote_no']) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="assets/css/services.css">
<link rel="stylesheet" href="assets/css/light-theme.css">
<style>
  .quote-box { max-width: 760px; margin: 40px auto; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 32px; }
  .quote-box h1 { font-family: var(--font-display); color: var(--text-primary); font-size: 1.4rem; margin-bottom: 4px; }
  .quote-box .quote-meta { color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 20px; }
  .quote-box table { width: 100%; border-collapse: collapse; margin: 16px 0; }
  .quote-box td, .quote-box th { padding: 8px 10px; border-bottom: 1px solid var(--border-subtle); color: var(--text-secondary); font-size: 0.88rem; }
  .quote-box th { color: var(--text-primary); text-align: left; }
  .quote-total { text-align: right; font-family: var(--font-mono); font-size: 1.1rem; color: var(--emerald-bright); margin-top: 10px; }
  @media print { .svc-back, .no-print { display: none; } }
</style>
</head>
<body>
  <div class="quote-box">
    <a class="svc-back no-print" href="index.php">← กลับหน้าบริการ</a>
    <h1>ใบเสนอราคา / คำขอรับบริการ</h1>
    <div class="quote-meta">
      หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น · <?= htmlspecialchars($req['category_icon']) ?> <?= htmlspecialchars($req['category_name']) ?><br>
      เลขที่: <strong><?= htmlspecialchars($req['quote_no']) ?></strong> · วันที่ออก: <?= htmlspecialchars($req['created_at']) ?> · สถานะ: <?= htmlspecialchars($statusLabel) ?>
    </div>

    <table>
      <tr><th>ผู้ขอรับบริการ</th><td><?= htmlspecialchars($req['customer_name']) ?></td></tr>
      <?php if ($req['organization']): ?><tr><th>หน่วยงาน</th><td><?= htmlspecialchars($req['organization']) ?></td></tr><?php endif; ?>
      <?php if ($req['phone']): ?><tr><th>โทรศัพท์</th><td><?= htmlspecialchars($req['phone']) ?></td></tr><?php endif; ?>
      <?php if ($req['email']): ?><tr><th>อีเมล</th><td><?= htmlspecialchars($req['email']) ?></td></tr><?php endif; ?>
      <?php if ($req['collector_name']): ?><tr><th>ผู้เก็บตัวอย่าง</th><td><?= htmlspecialchars($req['collector_name']) ?></td></tr><?php endif; ?>
      <?php if ($req['collection_date']): ?><tr><th>วันที่เก็บตัวอย่าง</th><td><?= htmlspecialchars($req['collection_date']) ?></td></tr><?php endif; ?>
      <?php if ($req['collection_location']): ?><tr><th>จุดเก็บตัวอย่าง</th><td><?= htmlspecialchars($req['collection_location']) ?></td></tr><?php endif; ?>
    </table>

    <table>
      <thead><tr><th>รายการ</th><th>วิธีมาตรฐานอ้างอิง</th><th>ราคา</th></tr></thead>
      <tbody>
        <?php foreach ($items as $it): ?>
        <tr>
          <td><?= htmlspecialchars($it['name']) ?></td>
          <td><?= htmlspecialchars($it['method_reference'] ?? '') ?></td>
          <td><?= $it['price'] === null ? 'ติดต่อสอบถาม' : number_format((float)$it['price'], 2) . ' บาท' ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="quote-total">รวมทั้งสิ้น: <?= number_format((float)$req['total_price'], 2) ?> บาท</div>

    <?php if ($req['note']): ?>
      <p style="margin-top:16px;color:var(--text-secondary);font-size:0.86rem;">หมายเหตุ: <?= htmlspecialchars($req['note']) ?></p>
    <?php endif; ?>

    <button class="btn btn-sm no-print" style="margin-top:20px;" onclick="window.print()">พิมพ์ใบเสนอราคา</button>
  </div>
</body>
</html>
