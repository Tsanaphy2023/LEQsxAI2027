<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น (LEQs x xAI Agri-Envi 2027)
 * Services module database layer — PDO SQLite
 */

function services_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dataDir = __DIR__ . '/../data';
    if (!is_dir($dataDir)) {
        @mkdir($dataDir, 0777, true);
    }
    @chmod($dataDir, 0777);

    $dbFile = $dataDir . '/services.db';
    // SQLite ต้องเขียนไฟล์นี้ได้จากทุก process ที่อาจสร้างไฟล์ไว้คนละ user (เช่น Apache ตัวติดตั้งจริงรันเป็น
    // daemon/www-data แต่ไฟล์อาจถูกสร้างไว้ก่อนโดย user อื่นตอนทดสอบผ่าน CLI) — chmod ซ้ำทุกครั้งให้ self-heal
    if (!file_exists($dbFile)) {
        @touch($dbFile);
    }
    @chmod($dbFile, 0666);

    $pdo = new PDO('sqlite:' . $dbFile);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        slug TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL,
        icon TEXT DEFAULT '🧪',
        description TEXT DEFAULT '',
        sort_order INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        category_id INTEGER NOT NULL,
        name TEXT NOT NULL,
        unit TEXT DEFAULT 'ต่อพารามิเตอร์',
        price REAL DEFAULT NULL,
        method_reference TEXT DEFAULT '',
        turnaround_days INTEGER DEFAULT 7,
        description TEXT DEFAULT '',
        sort_order INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES service_categories(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS service_requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        quote_no TEXT UNIQUE NOT NULL,
        category_id INTEGER NOT NULL,
        customer_name TEXT NOT NULL,
        organization TEXT DEFAULT '',
        phone TEXT DEFAULT '',
        email TEXT DEFAULT '',
        address TEXT DEFAULT '',
        collector_name TEXT DEFAULT '',
        collection_date TEXT DEFAULT '',
        collection_location TEXT DEFAULT '',
        note TEXT DEFAULT '',
        items_json TEXT NOT NULL,
        total_price REAL DEFAULT 0,
        status TEXT DEFAULT 'new',
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (category_id) REFERENCES service_categories(id)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS certificates (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cert_no TEXT UNIQUE NOT NULL,
        request_id INTEGER NOT NULL,
        results_json TEXT NOT NULL,
        issued_by TEXT DEFAULT '',
        issued_at TEXT DEFAULT CURRENT_TIMESTAMP,
        verification_hash TEXT NOT NULL,
        FOREIGN KEY (request_id) REFERENCES service_requests(id)
    )");

    // บัญชีผู้ดูแลเดียว — ไม่มีรหัสผ่านฝังในโค้ด ผู้ใช้ตั้งรหัสผ่านเองในหน้าตั้งค่าครั้งแรก
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_account (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        username TEXT NOT NULL,
        password_hash TEXT NOT NULL,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ip TEXT NOT NULL,
        attempted_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS audit_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        actor TEXT NOT NULL,
        action TEXT NOT NULL,
        detail TEXT DEFAULT '',
        created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )");

    $count = (int)$pdo->query('SELECT COUNT(*) FROM service_categories')->fetchColumn();
    if ($count === 0) {
        seed_services($pdo);
    }

    return $pdo;
}

function seed_services(PDO $pdo): void {
    $categories = [
        ['water-analysis', 'วิเคราะห์ตัวอย่าง', '🧪', 'บริการวิเคราะห์คุณภาพน้ำตามพารามิเตอร์มาตรฐาน คิดราคาต่อพารามิเตอร์ ปีแรกเปิดให้บริการเฉพาะตัวอย่างน้ำ', 1],
        ['free-academic', 'บริการวิชาการฟรี', '🎓', 'บริการให้คำปรึกษา วิทยากร และยืมเครื่องมือภาคสนามโดยไม่มีค่าใช้จ่าย สำหรับโรงเรียนและชุมชน', 2],
        ['smart-farm', 'AI + IoT Smart Farm', '🤖', 'ระบบ Edge xAIoT สมาร์ทฟาร์มที่ใช้งานจริงแล้ว เปิดให้ทดลองใช้และขอรับคำปรึกษาการติดตั้ง', 3],
        ['software-dev', 'พัฒนาซอฟต์แวร์', '💻', 'บริการออกแบบและพัฒนาเว็บ/ระบบฐานข้อมูล/แดชบอร์ด IoT ตามความต้องการเฉพาะหน่วยงาน', 4],
    ];
    $catIds = [];
    $insCat = $pdo->prepare('INSERT INTO service_categories (slug, name, icon, description, sort_order) VALUES (?, ?, ?, ?, ?)');
    foreach ($categories as $c) {
        $insCat->execute($c);
        $catIds[$c[0]] = (int)$pdo->lastInsertId();
    }

    $insItem = $pdo->prepare('INSERT INTO service_items (category_id, name, unit, price, method_reference, turnaround_days, description, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');

    // หมวด 1: วิเคราะห์ตัวอย่างน้ำ — พารามิเตอร์มาตรฐาน + ราคาตั้งต้น (แอดมินปรับได้)
    $waterParams = [
        ['pH (ความเป็นกรด-เบส)', 'ต่อพารามิเตอร์', 150, 'APHA 4500-H+ B', 3],
        ['อุณหภูมิและค่าการนำไฟฟ้า (EC)', 'ต่อพารามิเตอร์', 150, 'APHA 2510 B', 3],
        ['ความขุ่น (Turbidity)', 'ต่อพารามิเตอร์', 200, 'APHA 2130 B', 3],
        ['ของแข็งละลายทั้งหมด (TDS)', 'ต่อพารามิเตอร์', 200, 'APHA 2540 C', 3],
        ['ออกซิเจนละลาย (DO)', 'ต่อพารามิเตอร์', 250, 'APHA 4500-O G', 3],
        ['ความสกปรกทางเคมี (COD)', 'ต่อพารามิเตอร์', 450, 'APHA 5220 D', 7],
        ['ความสกปรกทางชีวภาพ (BOD)', 'ต่อพารามิเตอร์', 500, 'APHA 5210 B', 7],
        ['ของแข็งแขวนลอยทั้งหมด (TSS)', 'ต่อพารามิเตอร์', 250, 'APHA 2540 D', 5],
        ['ไนเตรท (Nitrate-N)', 'ต่อพารามิเตอร์', 350, 'APHA 4500-NO3- E', 5],
        ['ฟอสเฟต (Phosphate)', 'ต่อพารามิเตอร์', 350, 'APHA 4500-P E', 5],
        ['โคลิฟอร์มแบคทีเรียทั้งหมด (Total Coliform)', 'ต่อพารามิเตอร์', 400, 'APHA 9221 B', 5],
        ['อีโคไล (E. coli)', 'ต่อพารามิเตอร์', 450, 'APHA 9221 F', 5],
        ['ความกระด้างทั้งหมด (Total Hardness)', 'ต่อพารามิเตอร์', 300, 'APHA 2340 C', 5],
        ['เหล็กและแมงกานีส (Fe, Mn)', 'ต่อพารามิเตอร์', 400, 'APHA 3500-Fe/Mn B', 7],
        ['คลอรีนคงเหลือ (Residual Chlorine)', 'ต่อพารามิเตอร์', 200, 'APHA 4500-Cl G', 3],
    ];
    foreach ($waterParams as $i => $p) {
        $insItem->execute([$catIds['water-analysis'], $p[0], $p[1], $p[2], $p[3], $p[4], '', $i]);
    }

    // หมวด 2: บริการวิชาการฟรี
    $freeItems = [
        ['ให้คำปรึกษาเบื้องต้นด้านคุณภาพน้ำและสิ่งแวดล้อม', 'ต่อครั้ง', 'พบผู้เชี่ยวชาญเพื่อประเมินปัญหาเบื้องต้นก่อนส่งตัวอย่างวิเคราะห์จริง', 3],
        ['ยืมชุดเครื่องมือภาคสนามเพื่อการเรียนการสอน', 'ต่อชุด/สัปดาห์', 'ชุดวัดคุณภาพน้ำภาคสนามสำหรับโรงเรียนและเครือข่าย GLOBE', 7],
        ['วิทยากรบรรยาย/อบรมเชิงปฏิบัติการด้านสิ่งแวดล้อม', 'ต่อครั้ง', 'บริการวิชาการแก่โรงเรียนและชุมชนในพื้นที่จังหวัดจันทบุรีและภาคตะวันออก', 14],
    ];
    foreach ($freeItems as $i => $p) {
        $insItem->execute([$catIds['free-academic'], $p[0], $p[1], 0, '', $p[3], $p[2], $i]);
    }

    // หมวด 4: พัฒนาซอฟต์แวร์ — ราคาตามข้อตกลง (price = NULL)
    $softwareItems = [
        ['พัฒนาเว็บแอประบบจัดการข้อมูล/ลงทะเบียน', 'ต่อโครงการ', 'ออกแบบและพัฒนาเว็บแอป PHP/ฐานข้อมูล ตามความต้องการเฉพาะหน่วยงาน', 0],
        ['พัฒนาระบบแดชบอร์ด IoT/Telemetry เฉพาะกิจ', 'ต่อโครงการ', 'เชื่อมต่อเซนเซอร์ ESP32 กับแดชบอร์ดเว็บและมือถือ', 1],
        ['ให้คำปรึกษาระบบฐานข้อมูลและ AI เบื้องต้น', 'ต่อครั้ง', 'ให้คำปรึกษาด้านสถาปัตยกรรมระบบ ก่อนเริ่มพัฒนาจริง', 2],
    ];
    foreach ($softwareItems as $i => $p) {
        $insItem->execute([$catIds['software-dev'], $p[0], $p[1], null, '', 14, $p[2], $i]);
    }
}

function get_admin_account(PDO $pdo): ?array {
    $row = $pdo->query('SELECT * FROM admin_account WHERE id = 1')->fetch();
    return $row ?: null;
}

function set_admin_account(PDO $pdo, string $username, string $passwordHash): void {
    $stmt = $pdo->prepare('INSERT INTO admin_account (id, username, password_hash, updated_at) VALUES (1, ?, ?, CURRENT_TIMESTAMP)
        ON CONFLICT(id) DO UPDATE SET username = excluded.username, password_hash = excluded.password_hash, updated_at = CURRENT_TIMESTAMP');
    $stmt->execute([$username, $passwordHash]);
}

function next_quote_no(PDO $pdo): string {
    $prefix = 'QT-' . date('Ym') . '-';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM service_requests WHERE quote_no LIKE ?");
    $stmt->execute([$prefix . '%']);
    $seq = (int)$stmt->fetchColumn() + 1;
    return $prefix . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
}

// รูปแบบเลขที่เดียวกับที่ใช้จริงในระบบพี่น้อง (LEQS-CERT-YYYYMM-NNN)
function next_cert_no(PDO $pdo): string {
    $prefix = 'LEQS-CERT-' . date('Ym') . '-';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM certificates WHERE cert_no LIKE ?");
    $stmt->execute([$prefix . '%']);
    $seq = (int)$stmt->fetchColumn() + 1;
    return $prefix . str_pad((string)$seq, 3, '0', STR_PAD_LEFT);
}
