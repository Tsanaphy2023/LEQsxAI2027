<?php
require_once __DIR__ . '/includes/db.php';
$pdo = services_db();

$quoteNo = trim($_GET['quote_no'] ?? '');
$req = null;
$notFound = false;

if ($quoteNo !== '') {
    $stmt = $pdo->prepare('SELECT r.*, c.name AS category_name, c.icon AS category_icon
        FROM service_requests r JOIN service_categories c ON c.id = r.category_id
        WHERE r.quote_no = ?');
    $stmt->execute([$quoteNo]);
    $req = $stmt->fetch();
    $notFound = !$req;
}

$steps = [
    'new' => 'รอดำเนินการ',
    'quoted' => 'เสนอราคาแล้ว',
    'confirmed' => 'ยืนยันแล้ว',
    'in_progress' => 'กำลังวิเคราะห์',
    'done' => 'เสร็จสิ้น',
];
$stepKeys = array_keys($steps);
$currentIdx = $req ? array_search($req['status'], $stepKeys, true) : false;
$isCancelled = $req && $req['status'] === 'cancelled';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ติดตามสถานะคำขอ | หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="assets/css/services.css">
<link rel="stylesheet" href="assets/css/light-theme.css">
<style>
  .status-box { max-width: 680px; margin: 40px auto; background: var(--bg-card); border: 1px solid var(--border-subtle); border-radius: var(--radius-lg); padding: 32px; }
  .status-box h1 { font-family: var(--font-display); font-size: 1.3rem; margin-bottom: 18px; }
  .status-form { display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap; }
  .status-form input { flex: 1; min-width: 220px; padding: 12px 14px; border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); font-size: 1rem; }
  .status-steps { display: flex; flex-wrap: wrap; gap: 8px; margin: 20px 0; }
  .status-step { flex: 1; min-width: 100px; text-align: center; padding: 10px 6px; border-radius: var(--radius-sm); border: 1px solid var(--border-subtle); color: var(--text-secondary); font-size: 0.82rem; background: var(--bg-surface); }
  .status-step.done { background: var(--emerald); color: #04120d; border-color: transparent; font-weight: 600; }
  .status-step.current { border-color: var(--border-glow); box-shadow: var(--shadow-glow); color: var(--text-primary); font-weight: 700; }
  .status-cancelled { background: rgba(244,63,94,0.12); border: 1px solid var(--rose); color: var(--rose); padding: 14px; border-radius: var(--radius-sm); margin: 16px 0; }
  .status-meta { color: var(--text-secondary); font-size: 0.92rem; margin-bottom: 10px; }
  .status-not-found { color: var(--rose); margin-bottom: 16px; }
</style>
</head>
<body>
  <div class="status-box">
    <a class="svc-back" href="index.php">← กลับหน้าบริการ</a>
    <h1>ติดตามสถานะคำขอรับบริการ</h1>
    <form class="status-form" method="get" role="search">
      <label for="quote_no" class="sr-only">เลขที่ใบเสนอราคา</label>
      <input type="text" id="quote_no" name="quote_no" placeholder="กรอกเลขที่ใบเสนอราคา เช่น QT-202612-001" value="<?= htmlspecialchars($quoteNo) ?>" aria-label="เลขที่ใบเสนอราคา" required>
      <button class="btn btn-primary" type="submit">ตรวจสอบสถานะ</button>
    </form>

    <?php if ($notFound): ?>
      <p class="status-not-found" role="alert">⚠️ ไม่พบคำขอที่ใช้เลขที่ใบเสนอราคานี้ กรุณาตรวจสอบเลขที่อีกครั้ง</p>
    <?php endif; ?>

    <?php if ($req): ?>
      <div class="status-meta">
        เลขที่: <strong><?= htmlspecialchars($req['quote_no']) ?></strong> ·
        <?= htmlspecialchars($req['category_icon']) ?> <?= htmlspecialchars($req['category_name']) ?> ·
        ผู้ขอรับบริการ: <?= htmlspecialchars($req['customer_name']) ?><br>
        วันที่ยื่นคำขอ: <?= htmlspecialchars($req['created_at']) ?>
      </div>

      <?php if ($isCancelled): ?>
        <div class="status-cancelled">คำขอนี้ถูกยกเลิกแล้ว</div>
      <?php else: ?>
        <div class="status-steps">
          <?php foreach ($stepKeys as $i => $k): ?>
            <div class="status-step<?= $i < $currentIdx ? ' done' : '' ?><?= $i === $currentIdx ? ' current' : '' ?>"><?= htmlspecialchars($steps[$k]) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <p><a class="btn btn-sm" href="quote.php?quote_no=<?= urlencode($req['quote_no']) ?>" target="_blank">ดูใบเสนอราคา</a></p>
    <?php endif; ?>
  </div>
</body>
</html>
