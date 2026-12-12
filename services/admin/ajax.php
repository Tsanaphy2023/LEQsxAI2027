<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Admin AJAX endpoint
 * actions: bulk_update_price (ต้องล็อกอินแล้ว + CSRF token ถูกต้อง)
 */
require_once __DIR__ . '/../includes/security.php';
svc_session_start();
require_once __DIR__ . '/../includes/db.php';
$pdo = services_db();

header('Content-Type: application/json; charset=utf-8');

function ajax_respond($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['svc_admin_logged'])) {
    ajax_respond(['ok' => false, 'error' => 'ยังไม่ได้เข้าสู่ระบบ'], 401);
}

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw)) {
    ajax_respond(['ok' => false, 'error' => 'ข้อมูลคำขอไม่ถูกต้อง'], 400);
}

if (!verify_csrf($raw['csrf_token'] ?? null)) {
    ajax_respond(['ok' => false, 'error' => 'CSRF Token ไม่ตรงหรือหมดอายุ กรุณาโหลดหน้าใหม่'], 403);
}

$actorName = $_SESSION['svc_admin_user'] ?? 'admin';
$action = $raw['action'] ?? '';

if ($action === 'bulk_update_price') {
    $items = $raw['items'] ?? [];
    if (!is_array($items) || count($items) === 0) {
        ajax_respond(['ok' => false, 'error' => 'ไม่มีรายการให้บันทึก'], 400);
    }

    $stmt = $pdo->prepare('UPDATE service_items SET price = ? WHERE id = ?');
    $updated = 0;
    $detailParts = [];
    foreach ($items as $it) {
        $id = (int)($it['id'] ?? 0);
        if ($id <= 0) continue;
        $price = isset($it['price']) && $it['price'] !== null ? (float)$it['price'] : null;
        $stmt->execute([$price, $id]);
        $updated++;
        $detailParts[] = "id={$id} price=" . ($price ?? 'null');
    }

    write_audit_log($pdo, $actorName, 'bulk_update_price', implode(', ', $detailParts));
    ajax_respond(['ok' => true, 'updated' => $updated]);
}

ajax_respond(['ok' => false, 'error' => 'ไม่พบคำสั่งที่ร้องขอ'], 404);
