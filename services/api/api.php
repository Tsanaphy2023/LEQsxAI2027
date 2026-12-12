<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Public API
 * actions: list_categories | list_items | submit_request
 */
require_once __DIR__ . '/../includes/security.php';
svc_session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

$pdo = services_db();
$action = $_GET['action'] ?? $_POST['action'] ?? '';

function respond($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

try {
    if ($action === 'list_categories') {
        $rows = $pdo->query('SELECT * FROM service_categories WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
        respond(['ok' => true, 'categories' => $rows]);
    }

    if ($action === 'list_items') {
        $slug = $_GET['category'] ?? '';
        $stmt = $pdo->prepare('SELECT si.* FROM service_items si
            JOIN service_categories sc ON sc.id = si.category_id
            WHERE sc.slug = ? AND si.is_active = 1
            ORDER BY si.sort_order ASC');
        $stmt->execute([$slug]);
        respond(['ok' => true, 'items' => $stmt->fetchAll()]);
    }

    if ($action === 'submit_request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf($_POST['csrf_token'] ?? null)) {
            respond(['ok' => false, 'error' => 'คำขอไม่ถูกต้อง (CSRF Token ไม่ตรงหรือหมดอายุ) กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง'], 403);
        }

        $categorySlug = trim($_POST['category'] ?? '');
        $catStmt = $pdo->prepare('SELECT id, name FROM service_categories WHERE slug = ?');
        $catStmt->execute([$categorySlug]);
        $category = $catStmt->fetch();
        if (!$category) {
            respond(['ok' => false, 'error' => 'ไม่พบหมวดบริการที่เลือก'], 400);
        }

        $customerName = trim($_POST['customer_name'] ?? '');
        $itemIds = json_decode($_POST['item_ids'] ?? '[]', true);
        if ($customerName === '' || !is_array($itemIds) || count($itemIds) === 0) {
            respond(['ok' => false, 'error' => 'กรุณากรอกชื่อผู้ขอรับบริการและเลือกรายการอย่างน้อย 1 รายการ'], 400);
        }

        $ids = array_map('intval', $itemIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $itemStmt = $pdo->prepare("SELECT * FROM service_items WHERE id IN ($placeholders) AND category_id = ?");
        $itemStmt->execute([...$ids, $category['id']]);
        $selectedItems = $itemStmt->fetchAll();
        if (count($selectedItems) === 0) {
            respond(['ok' => false, 'error' => 'รายการที่เลือกไม่ถูกต้อง'], 400);
        }

        $total = 0;
        $itemsSnapshot = [];
        foreach ($selectedItems as $it) {
            $price = $it['price'] !== null ? (float)$it['price'] : null;
            $total += $price ?? 0;
            $itemsSnapshot[] = [
                'id' => (int)$it['id'],
                'name' => $it['name'],
                'unit' => $it['unit'],
                'price' => $price,
                'method_reference' => $it['method_reference'],
                'turnaround_days' => (int)$it['turnaround_days'],
            ];
        }

        $quoteNo = next_quote_no($pdo);
        $ins = $pdo->prepare('INSERT INTO service_requests
            (quote_no, category_id, customer_name, organization, phone, email, address, collector_name, collection_date, collection_location, note, items_json, total_price, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([
            $quoteNo,
            $category['id'],
            $customerName,
            trim($_POST['organization'] ?? ''),
            trim($_POST['phone'] ?? ''),
            trim($_POST['email'] ?? ''),
            trim($_POST['address'] ?? ''),
            trim($_POST['collector_name'] ?? ''),
            trim($_POST['collection_date'] ?? ''),
            trim($_POST['collection_location'] ?? ''),
            trim($_POST['note'] ?? ''),
            json_encode($itemsSnapshot, JSON_UNESCAPED_UNICODE),
            $total,
            'new',
        ]);

        try {
            require_once __DIR__ . '/../includes/notify.php';
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = rtrim(str_replace('/api/api.php', '', $_SERVER['SCRIPT_NAME'] ?? ''), '/');
            $quoteUrl = "{$scheme}://{$host}{$basePath}/quote.php?quote_no=" . urlencode($quoteNo);

            $notifyPayload = [
                'quote_no' => $quoteNo,
                'category_name' => $category['name'],
                'customer_name' => $customerName,
                'organization' => trim($_POST['organization'] ?? ''),
                'phone' => trim($_POST['phone'] ?? ''),
                'email' => trim($_POST['email'] ?? ''),
                'total_price' => $total,
                'quote_url' => $quoteUrl,
            ];
            send_line_service_request_notify($notifyPayload, __DIR__ . '/../data/line_config.json');
            send_email_service_request_notify($notifyPayload, __DIR__ . '/../data/email_config.json');
        } catch (Throwable $notifyErr) {
            // การแจ้งเตือนล้มเหลวต้องไม่ทำให้คำขอรับบริการล้มเหลวตามไปด้วย
        }

        respond(['ok' => true, 'quote_no' => $quoteNo]);
    }

    respond(['ok' => false, 'error' => 'ไม่พบคำสั่งที่ร้องขอ (unknown action)'], 404);
} catch (Throwable $e) {
    respond(['ok' => false, 'error' => $e->getMessage()], 500);
}
