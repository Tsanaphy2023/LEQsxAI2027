<?php
/**
 * หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Notification layer
 * โหมดจำลอง (simulation): ไม่ส่ง LINE/Email จริง บันทึกเป็น log ที่ data/notify_log.txt แทน
 * หน้าตั้งค่า admin ยังเก็บไว้สำหรับต่อยอดในอนาคต
 */

function get_line_config(string $file): array {
    $defaults = [
        'enabled' => false,
        'channel_access_token' => '',
        'target_id' => '', // User ID / Group ID (เว้นว่าง = broadcast)
        'notify_mode' => 'messaging_api', // messaging_api หรือ line_notify (legacy)
        'last_status' => 'standby (กรุณาระบุ Channel Access Token)',
        'last_sent' => null,
    ];
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if (is_array($data)) {
            return array_merge($defaults, $data);
        }
    }
    return $defaults;
}

function save_line_config(string $file, array $cfg): bool {
    $ok = (bool)@file_put_contents($file, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    @chmod($file, 0666);
    return $ok;
}

function get_email_config(string $file): array {
    $defaults = [
        'enabled' => false,
        'to_email' => '',
        'last_status' => 'standby',
        'last_sent' => null,
    ];
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if (is_array($data)) {
            return array_merge($defaults, $data);
        }
    }
    return $defaults;
}

function save_email_config(string $file, array $cfg): bool {
    $ok = (bool)@file_put_contents($file, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    @chmod($file, 0666);
    return $ok;
}

function build_service_request_message(array $req): string {
    $msg = "📢 มีคำขอรับบริการใหม่!\n";
    $msg .= "หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น\n";
    $msg .= "-----------------------------\n";
    $msg .= "📄 เลขที่: {$req['quote_no']}\n";
    $msg .= "📂 หมวด: {$req['category_name']}\n";
    $msg .= "👤 ผู้ขอรับบริการ: {$req['customer_name']}\n";
    $msg .= "🏢 หน่วยงาน: " . ($req['organization'] ?: '-') . "\n";
    $msg .= "📞 โทร: " . ($req['phone'] ?: '-') . "\n";
    $msg .= "💰 รวม: " . number_format((float)($req['total_price'] ?? 0), 2) . " บาท\n";
    $msg .= "⏰ เวลา: " . date('d/m/Y H:i:s') . " น.\n";
    $msg .= "-----------------------------\n";
    $msg .= "ดูรายละเอียด: " . ($req['quote_url'] ?? '-');
    return $msg;
}

function write_notify_log(string $channel, array $req, string $msg): void {
    $logFile = __DIR__ . '/../data/notify_log.txt';
    $line = sprintf("[%s] (%s) %s — %s\n", date('Y-m-d H:i:s'), $channel, $req['quote_no'] ?? '-', str_replace("\n", ' | ', $msg));
    @file_put_contents($logFile, $line, FILE_APPEND);
    @chmod($logFile, 0666);
}

// บันทึก log เท่านั้น — ไม่ส่ง LINE/Email จริงตามนโยบายของระบบนี้ (ยังคงหน้าตั้งค่าไว้สำหรับอนาคต)
function send_line_service_request_notify(array $req, string $configFile): array {
    $cfg = get_line_config($configFile);
    if (empty($cfg['enabled']) || empty($cfg['channel_access_token'])) {
        return ['status' => 'skipped', 'message' => 'LINE Notification is disabled or token is empty'];
    }

    $msg = build_service_request_message($req);
    write_notify_log('LINE', $req, $msg);

    $cfg['last_sent'] = date('Y-m-d H:i:s');
    $cfg['last_status'] = 'logged (โหมดจำลอง — ไม่ส่งออกจริง บันทึกไว้ที่ data/notify_log.txt)';
    save_line_config($configFile, $cfg);

    return ['status' => 'logged'];
}

// บันทึก log เท่านั้น — ไม่ส่งอีเมลจริงตามนโยบายของระบบนี้ (ยังคงหน้าตั้งค่าไว้สำหรับอนาคต)
function send_email_service_request_notify(array $req, string $configFile): array {
    $cfg = get_email_config($configFile);
    if (empty($cfg['enabled']) || empty($cfg['to_email'])) {
        return ['status' => 'skipped', 'message' => 'Email notification is disabled or recipient is empty'];
    }

    $msg = build_service_request_message($req);
    write_notify_log('Email -> ' . $cfg['to_email'], $req, $msg);

    $cfg['last_sent'] = date('Y-m-d H:i:s');
    $cfg['last_status'] = 'logged (โหมดจำลอง — ไม่ส่งออกจริง บันทึกไว้ที่ data/notify_log.txt)';
    save_email_config($configFile, $cfg);

    return ['status' => 'logged'];
}
