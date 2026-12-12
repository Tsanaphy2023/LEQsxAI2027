<?php
require_once __DIR__ . '/includes/security.php';
svc_session_start();
require_once __DIR__ . '/includes/db.php';
$pdo = services_db(); // ensure schema + seed exist
$csrfToken = csrf_token();

$categories = $pdo->query('SELECT * FROM service_categories WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
$categorySummaries = [];
foreach ($categories as $cat) {
    if ($cat['slug'] === 'smart-farm') {
        $categorySummaries[$cat['slug']] = ['priceLabel' => 'เปิดให้ทดลองใช้งาน', 'turnaroundLabel' => 'พร้อมใช้งานทันที'];
        continue;
    }
    $stmt = $pdo->prepare('SELECT price, turnaround_days FROM service_items WHERE category_id = ? AND is_active = 1');
    $stmt->execute([$cat['id']]);
    $catItems = $stmt->fetchAll();
    $positivePrices = array_filter(array_map(fn($it) => $it['price'], $catItems), fn($p) => $p !== null && (float)$p > 0);
    $priceLabel = $positivePrices ? 'เริ่มต้น ' . number_format((float)min($positivePrices), 0) . ' บาท' : 'สอบถามราคา';
    $turnaroundDays = array_map(fn($it) => (int)$it['turnaround_days'], $catItems);
    $turnaroundLabel = $turnaroundDays ? 'ทราบผลใน ' . min($turnaroundDays) . ' วัน' : 'สอบถามระยะเวลา';
    $categorySummaries[$cat['slug']] = ['priceLabel' => $priceLabel, 'turnaroundLabel' => $turnaroundLabel];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น | LEQs × xAI Agri-Envi 2027</title>
<meta name="description" content="ขอรับบริการวิเคราะห์คุณภาพน้ำ บริการวิชาการฟรี ปรึกษาปัญญาประดิษฐ์และ IoT สมาร์ตฟาร์ม และพัฒนาซอฟต์แวร์ กับหน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;500;600;700&family=Sarabun:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/style.css">
<link rel="stylesheet" href="assets/css/services.css">
<link rel="stylesheet" href="assets/css/light-theme.css">
</head>
<body>
  <main class="svc-shell">
    <a class="svc-back" href="../index.html#top">← กลับหน้าหลักระบบนิเวศดิจิทัล LEQs × xAI Agri-Envi 2027</a>

    <!-- ส่วนเปิดหน้า (Hero) -->
    <section class="svc-hero">
      <div class="svc-brand">
        <div class="svc-title">หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น</div>
      </div>
      <p class="svc-hero-lead">ขอรับบริการวิเคราะห์คุณภาพน้ำ คำปรึกษาปัญญาประดิษฐ์และ IoT สมาร์ตฟาร์ม หรือพัฒนาซอฟต์แวร์ กับทีมผู้เชี่ยวชาญของคณะวิทยาศาสตร์และเทคโนโลยี มรภ.รำไพพรรณี ได้ในที่เดียว</p>
      <div class="svc-hero-actions">
        <a class="btn btn-primary" href="#categories">ขอรับบริการ</a>
        <a class="btn btn-sm svc-hero-status-btn" href="status.php">🔎 ติดตามสถานะ</a>
      </div>
    </section>

    <!-- การ์ดสรุปบริการ 4 หมวด -->
    <section class="svc-overview-grid" id="categories" aria-label="หมวดบริการทั้งหมด">
      <?php foreach ($categories as $cat): $sum = $categorySummaries[$cat['slug']]; ?>
        <button type="button" class="svc-overview-card" data-goto-slug="<?= htmlspecialchars($cat['slug']) ?>">
          <div class="svc-overview-icon" aria-hidden="true"><?= htmlspecialchars($cat['icon']) ?></div>
          <div class="svc-overview-name"><?= htmlspecialchars($cat['name']) ?></div>
          <div class="svc-overview-price"><?= htmlspecialchars($sum['priceLabel']) ?></div>
          <div class="svc-overview-turnaround"><?= htmlspecialchars($sum['turnaroundLabel']) ?></div>
        </button>
      <?php endforeach; ?>
    </section>

    <div class="svc-tabs" id="svcTabs"></div>
    <div id="svcPanels"></div>

    <!-- ขั้นตอนการขอรับบริการ -->
    <section class="svc-steps-section" aria-label="ขั้นตอนการขอรับบริการ">
      <h2 class="svc-section-title">ขั้นตอนการขอรับบริการ</h2>
      <div class="svc-steps-grid">
        <div class="svc-step-card">
          <div class="svc-step-num">1</div>
          <h3>เลือกบริการ</h3>
          <p>เลือกหมวดและรายการที่ต้องการจากด้านบน ระบบจะคำนวณราคารวมให้ทันที</p>
        </div>
        <div class="svc-step-card">
          <div class="svc-step-num">2</div>
          <h3>กรอกข้อมูลติดต่อ</h3>
          <p>กรอกชื่อและช่องทางติดต่อของท่านในแบบฟอร์ม แล้วกดส่งคำขอ</p>
        </div>
        <div class="svc-step-card">
          <div class="svc-step-num">3</div>
          <h3>รอรับผล/ใบเสนอราคา</h3>
          <p>รับเลขที่ใบเสนอราคาทันที และติดตามสถานะได้ตลอดจนกว่าจะเสร็จสิ้น</p>
        </div>
      </div>
    </section>

    <!-- คำถามที่พบบ่อย -->
    <section class="svc-faq-section" aria-label="คำถามที่พบบ่อย">
      <h2 class="svc-section-title">คำถามที่พบบ่อย</h2>
      <details class="svc-faq-item">
        <summary>ใช้เวลานานเท่าไรจึงจะทราบผล?</summary>
        <p>ระยะเวลาขึ้นอยู่กับพารามิเตอร์ที่เลือก โดยทั่วไป 3-14 วันทำการ ดูระยะเวลาโดยประมาณได้ที่การ์ดบริการแต่ละหมวดด้านบน หรือระบุชัดเจนในรายการเมื่อเลือกบริการ</p>
      </details>
      <details class="svc-faq-item">
        <summary>ชำระเงินอย่างไร?</summary>
        <p>หลังส่งคำขอ ทีมงานจะติดต่อกลับเพื่อยืนยันรายละเอียดและแจ้งช่องทางชำระเงิน สามารถพิมพ์ใบเสนอราคาเพื่อใช้ประกอบการเบิกจ่ายของหน่วยงานได้ทันทีหลังส่งคำขอ</p>
      </details>
      <details class="svc-faq-item">
        <summary>บริการวิชาการฟรีมีเงื่อนไขอย่างไร?</summary>
        <p>บริการให้คำปรึกษา วิทยากร และยืมเครื่องมือภาคสนาม เปิดให้โรงเรียนและชุมชนในพื้นที่โดยไม่มีค่าใช้จ่าย ทีมงานจะติดต่อกลับเพื่อนัดหมายวันเวลาหลังส่งคำขอ</p>
      </details>
      <details class="svc-faq-item">
        <summary>ถ้าไม่ทราบราคาแน่นอนจะทำอย่างไร?</summary>
        <p>บางรายการ เช่น พัฒนาซอฟต์แวร์ ขึ้นกับขอบเขตงาน จะแสดงเป็น "สอบถามราคา" — ส่งคำขอพร้อมรายละเอียดเบื้องต้น ทีมงานจะติดต่อกลับเพื่อประเมินราคาให้</p>
      </details>
      <details class="svc-faq-item">
        <summary>ติดตามสถานะคำขอได้อย่างไร?</summary>
        <p>ใช้เลขที่ใบเสนอราคาที่ได้รับหลังส่งคำขอ ไปกรอกที่หน้า <a href="status.php">ติดตามสถานะ</a> เพื่อดูความคืบหน้าได้ตลอดเวลา</p>
      </details>
    </section>
  </main>

  <script>
    const SVC_CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
  </script>
  <script src="assets/js/services.js"></script>
</body>
</html>
