/**
 * ============================================================================
 * LEQs x xAI Agri-Envi 2027 — Google Apps Script Real-Time Database Backend
 * For GitHub Pages Static Web App + Optional Dual-Sync with PHP/SQLite
 * Supports: Multi-Sheet CRUD (list, insert, upsert, delete), LockService,
 *           Admin Key Protection, and Automatic JSON Snapshot to Google Drive.
 * ============================================================================
 * Setup (2 mins — use a personal @gmail.com account for public Anyone access):
 * 1. Create a new Google Sheet -> Extensions > Apps Script
 * 2. Paste this code, customize ADMIN_KEY below, and Save
 * 3. Deploy > New deployment > Type: Web app
 *    - Execute as: Me
 *    - Who has access: Anyone
 * 4. Copy the /exec URL into data/cloud-config.json ("gas_webapp_url")
 * 5. Verify in Incognito: <URL>?action=ping -> {"ok":true,...}
 * ============================================================================
 */

const SPREADSHEET_ID = ''; // ปล่อยว่างไว้เพื่อผูกกับ Google Sheet ปัจจุบันอัตโนมัติ
const ADMIN_KEY = 'CHANGE_ME_LEQS_ADMIN_KEY';
const DRIVE_FOLDER_NAME = 'LEQs_xAI2027_GSheets_JSON_DB';
const DRIVE_JSON_FILENAME = 'leqs_xai2027_database_snapshot.json';

// ตาราง (ชีต) และหัวคอลัมน์ของระบบ LEQs x xAI 2027 (สร้างให้อัตโนมัติเมื่อเรียกใช้งานครั้งแรก)
const TABLES_SCHEMA = {
  RoadmapProgress: ['task_id', 'done', 'updated_by', 'updated_at'],
  ServiceRequests: [
    'id',
    'tracking_code',
    'customer_name',
    'org',
    'phone',
    'email',
    'service_type',
    'sample_count',
    'status',
    'notes',
    'payload_json',
    'created_at',
    'updated_at'
  ],
  VisitorLogs: ['id', 'page', 'event', 'payload_json', 'created_at'],
  Settings: ['key', 'value', 'updated_at']
};

function getSpreadsheet_() {
  return SPREADSHEET_ID
    ? SpreadsheetApp.openById(SPREADSHEET_ID)
    : SpreadsheetApp.getActiveSpreadsheet();
}

function nowIso_() {
  return Utilities.formatDate(new Date(), 'Asia/Bangkok', 'yyyy-MM-dd HH:mm:ss');
}

function jsonOut_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function ensureTable_(ss, tableName) {
  if (!TABLES_SCHEMA[tableName]) {
    throw new Error('Unknown table: ' + tableName);
  }
  let sh = ss.getSheetByName(tableName);
  if (!sh) {
    sh = ss.insertSheet(tableName);
    sh.appendRow(TABLES_SCHEMA[tableName]);
    sh.setFrozenRows(1);
  }
  return sh;
}

function ensureAllTables_(ss) {
  const out = {};
  Object.keys(TABLES_SCHEMA).forEach(function (name) {
    out[name] = ensureTable_(ss, name);
  });
  return out;
}

function readTable_(sheet) {
  const vals = sheet.getDataRange().getValues();
  if (vals.length < 2) return [];
  const headers = vals[0].map(function (h) { return String(h).trim(); });
  const rows = [];
  for (let i = 1; i < vals.length; i++) {
    const obj = {};
    let empty = true;
    for (let c = 0; c < headers.length; c++) {
      const v = vals[i][c];
      if (v !== '' && v !== null && v !== undefined) empty = false;
      obj[headers[c]] = v;
    }
    if (!empty) rows.push(obj);
  }
  return rows;
}

function buildSnapshot_(ss) {
  const sheets = ensureAllTables_(ss);
  const tables = {};
  Object.keys(sheets).forEach(function (name) {
    tables[name] = readTable_(sheets[name]);
  });
  return {
    project: 'LEQs x xAI Agri-Envi 2027',
    exported_at: nowIso_(),
    spreadsheet_id: ss.getId(),
    tables: tables
  };
}

function saveSnapshotToDrive_(ss) {
  try {
    const snap = buildSnapshot_(ss);
    const folders = DriveApp.getFoldersByName(DRIVE_FOLDER_NAME);
    const folder = folders.hasNext() ? folders.next() : DriveApp.createFolder(DRIVE_FOLDER_NAME);
    const files = folder.getFilesByName(DRIVE_JSON_FILENAME);
    const content = JSON.stringify(snap, null, 2);
    const file = files.hasNext()
      ? (function () { const f = files.next(); f.setContent(content); return f; })()
      : folder.createFile(DRIVE_JSON_FILENAME, content, MimeType.PLAIN_TEXT);
    return { ok: true, file_id: file.getId(), file_url: file.getUrl(), updated_at: snap.exported_at };
  } catch (err) {
    return { ok: false, error: String(err) };
  }
}

function doGet(e) {
  try {
    const params = (e && e.parameter) ? e.parameter : {};
    const action = String(params.action || 'ping').trim();
    const ss = getSpreadsheet_();

    if (action === 'ping') {
      ensureAllTables_(ss);
      return jsonOut_({
        ok: true,
        service: 'LEQs-xAI2027 GSheets DB',
        tables: Object.keys(TABLES_SCHEMA),
        timestamp: nowIso_()
      });
    }

    if (action === 'list') {
      const table = String(params.table || 'RoadmapProgress').trim();
      const sh = ensureTable_(ss, table);
      let rows = readTable_(sh);
      if (params.filter_col && params.filter_val !== undefined) {
        const col = String(params.filter_col);
        const val = String(params.filter_val);
        rows = rows.filter(function (r) { return String(r[col]) === val; });
      }
      return jsonOut_({ ok: true, table: table, count: rows.length, rows: rows, timestamp: nowIso_() });
    }

    if (action === 'export_json') {
      if (String(params.admin_key || '') !== ADMIN_KEY) {
        return jsonOut_({ ok: false, error: 'Unauthorized admin_key' });
      }
      const snap = buildSnapshot_(ss);
      const drive = saveSnapshotToDrive_(ss);
      return jsonOut_({ ok: true, drive: drive, snapshot: snap });
    }

    return jsonOut_({ ok: false, error: 'Unknown GET action: ' + action });
  } catch (err) {
    return jsonOut_({ ok: false, error: String(err) });
  }
}

function doPost(e) {
  const lock = LockService.getScriptLock();
  try {
    lock.waitLock(15000);
    const body = JSON.parse((e && e.postData && e.postData.contents) ? e.postData.contents : '{}');
    const action = String(body.action || 'insert').trim();
    const table = String(body.table || 'RoadmapProgress').trim();
    const ss = getSpreadsheet_();
    const sh = ensureTable_(ss, table);
    const cols = TABLES_SCHEMA[table];
    const stamp = nowIso_();

    if (action === 'insert') {
      const data = body.row || {};
      const nextId = sh.getLastRow();
      const rowArr = cols.map(function (c) {
        if (c === 'id' && (data[c] === undefined || data[c] === '')) return nextId;
        if ((c === 'created_at' || c === 'updated_at') && !data[c]) return stamp;
        const v = data[c];
        return typeof v === 'object' && v !== null ? JSON.stringify(v) : (v !== undefined ? v : '');
      });
      sh.appendRow(rowArr);
      const drive = body.sync_drive === false ? null : saveSnapshotToDrive_(ss);
      return jsonOut_({ ok: true, action: 'insert', table: table, id: rowArr[0], drive: drive, timestamp: stamp });
    }

    if (action === 'upsert') {
      const keyCol = String(body.key_col || cols[0]);
      const data = body.row || {};
      const keyVal = String(data[keyCol] || '');
      if (!keyVal) return jsonOut_({ ok: false, error: 'Missing key value for ' + keyCol });
      const keyIdx = cols.indexOf(keyCol);
      if (keyIdx === -1) return jsonOut_({ ok: false, error: 'Invalid key_col: ' + keyCol });

      const vals = sh.getDataRange().getValues();
      let foundRow = -1;
      for (let r = 1; r < vals.length; r++) {
        if (String(vals[r][keyIdx]) === keyVal) { foundRow = r + 1; break; }
      }
      const rowArr = cols.map(function (c, i) {
        if ((c === 'updated_at' || (c === 'created_at' && foundRow === -1)) && !data[c]) return stamp;
        if (data[c] === undefined && foundRow !== -1) return vals[foundRow - 1][i];
        const v = data[c];
        return typeof v === 'object' && v !== null ? JSON.stringify(v) : (v !== undefined ? v : '');
      });
      if (foundRow !== -1) {
        sh.getRange(foundRow, 1, 1, cols.length).setValues([rowArr]);
      } else {
        sh.appendRow(rowArr);
      }
      const drive = body.sync_drive === false ? null : saveSnapshotToDrive_(ss);
      return jsonOut_({ ok: true, action: 'upsert', table: table, updated: foundRow !== -1, drive: drive, timestamp: stamp });
    }

    if (action === 'delete') {
      if (String(body.admin_key || '') !== ADMIN_KEY) {
        return jsonOut_({ ok: false, error: 'Unauthorized admin_key' });
      }
      const keyCol = String(body.key_col || 'id');
      const keyVal = String(body.key_val || '');
      const keyIdx = cols.indexOf(keyCol);
      if (keyIdx === -1 || !keyVal) return jsonOut_({ ok: false, error: 'Invalid delete key' });
      const vals = sh.getDataRange().getValues();
      for (let r = vals.length - 1; r >= 1; r--) {
        if (String(vals[r][keyIdx]) === keyVal) {
          sh.deleteRow(r + 1);
          saveSnapshotToDrive_(ss);
          return jsonOut_({ ok: true, deleted: keyVal });
        }
      }
      return jsonOut_({ ok: false, error: 'Row not found' });
    }

    return jsonOut_({ ok: false, error: 'Unknown POST action: ' + action });
  } catch (err) {
    return jsonOut_({ ok: false, error: String(err) });
  } finally {
    try { lock.releaseLock(); } catch (_) {}
  }
}
