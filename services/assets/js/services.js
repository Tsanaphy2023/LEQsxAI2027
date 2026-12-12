/* หน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่น — Services module client logic */

const SVC_CATEGORIES = [
  { slug: 'water-analysis', label: '🧪 วิเคราะห์ตัวอย่าง', type: 'priced', coc: true },
  { slug: 'free-academic', label: '🎓 บริการวิชาการฟรี', type: 'priced', coc: false },
  { slug: 'smart-farm', label: '🤖 AI + IoT Smart Farm', type: 'catalog', coc: false },
  { slug: 'software-dev', label: '💻 พัฒนาซอฟต์แวร์', type: 'priced', coc: false, portfolio: ['leqs-globe-2027', 'npxai-soil-analyzer', 'edge-xaiot-agrienvi'] },
];

let cart = {}; // { [categorySlug]: Set(itemId) }
let itemsCache = {}; // { [categorySlug]: [items] }

document.addEventListener('DOMContentLoaded', () => {
  renderTabs();
  showPanel(SVC_CATEGORIES[0].slug);
  initFormHandlers();
  initOverviewCards();
});

function initOverviewCards() {
  document.querySelectorAll('.svc-overview-card').forEach(card => {
    card.addEventListener('click', () => {
      const slug = card.dataset.gotoSlug;
      showPanel(slug);
      document.getElementById('svcTabs')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });
}

function renderTabs() {
  const tabWrap = document.getElementById('svcTabs');
  const panelWrap = document.getElementById('svcPanels');
  tabWrap.innerHTML = '';
  panelWrap.innerHTML = '';

  SVC_CATEGORIES.forEach((cat, idx) => {
    const btn = document.createElement('button');
    btn.className = 'svc-tab' + (idx === 0 ? ' active' : '');
    btn.textContent = cat.label;
    btn.dataset.slug = cat.slug;
    btn.addEventListener('click', () => showPanel(cat.slug));
    tabWrap.appendChild(btn);

    const panel = document.createElement('div');
    panel.className = 'svc-panel' + (idx === 0 ? ' active' : '');
    panel.id = 'panel-' + cat.slug;
    panel.innerHTML = '<p class="svc-panel-intro">กำลังโหลดข้อมูล...</p>';
    panelWrap.appendChild(panel);
  });
}

function showPanel(slug) {
  document.querySelectorAll('.svc-tab').forEach(b => b.classList.toggle('active', b.dataset.slug === slug));
  document.querySelectorAll('.svc-panel').forEach(p => p.classList.toggle('active', p.id === 'panel-' + slug));
  const cat = SVC_CATEGORIES.find(c => c.slug === slug);
  if (!itemsCache[slug]) {
    if (cat.type === 'catalog') {
      loadSmartFarmPanel(slug);
    } else {
      loadPricedPanel(slug, cat);
    }
  }
}

async function loadPricedPanel(slug, cat) {
  const panel = document.getElementById('panel-' + slug);
  try {
    const itemsRes = await fetch(`api/api.php?action=list_items&category=${encodeURIComponent(slug)}`);
    const itemsData = await itemsRes.json();
    if (!itemsData.ok) throw new Error(itemsData.error || 'โหลดข้อมูลไม่สำเร็จ');
    itemsCache[slug] = itemsData.items;
    cart[slug] = new Set();

    let portfolioAssets = [];
    if (cat.portfolio && cat.portfolio.length) {
      try {
        const catalogRes = await fetch('../data/ecosystem_catalog.json');
        const catalogData = await catalogRes.json();
        const byId = new Map((catalogData.assets || []).map(a => [a.id, a]));
        portfolioAssets = cat.portfolio.map(id => byId.get(id)).filter(Boolean);
      } catch (_) {
        portfolioAssets = [];
      }
    }

    renderPricedPanel(slug, cat, itemsData.items, portfolioAssets);
  } catch (e) {
    panel.innerHTML = `<p class="svc-panel-intro">⚠️ ไม่สามารถโหลดข้อมูลได้: ${escapeHtml(e.message)}</p>`;
  }
}

function renderPortfolioSection(assets) {
  if (!assets.length) return '';
  const cards = assets.map(a => `
    <div class="svc-card">
      <h4>${escapeHtml(a.title)}</h4>
      <p>${escapeHtml(a.subtitle || '')}</p>
      <div class="svc-card-price">${escapeHtml((a.tech || []).join(' · '))}</div>
      ${a.cloudUrl ? `<a class="btn btn-sm" href="${escapeHtml(a.cloudUrl)}" target="_blank" rel="noopener">ดูผลงาน</a>` : (a.localUrl ? `<a class="btn btn-sm" href="${escapeHtml(a.localUrl)}" target="_blank">ดูผลงาน</a>` : '')}
    </div>
  `).join('');
  return `
    <h3 style="font-family:var(--font-display);color:var(--text-primary);margin:28px 0 12px;">ผลงานพัฒนาที่ผ่านมา</h3>
    <div class="svc-card-grid">${cards}</div>
  `;
}

function renderPricedPanel(slug, cat, items, portfolioAssets = []) {
  const panel = document.getElementById('panel-' + slug);
  const hasFreePricing = items.every(it => it.price === null || Number(it.price) === 0);

  const rows = items.map(it => `
    <tr>
      <td><input type="checkbox" class="svc-check" data-slug="${slug}" data-id="${it.id}" data-price="${it.price ?? 0}" aria-label="เลือก ${escapeHtml(it.name)}"></td>
      <td>${escapeHtml(it.name)}<br><span class="method">${escapeHtml(it.method_reference || it.description || '')}</span></td>
      <td>${escapeHtml(it.unit)}</td>
      <td class="price">${it.price === null ? 'ติดต่อสอบถาม' : (Number(it.price) === 0 ? 'ฟรี' : Number(it.price).toLocaleString('th-TH') + ' บาท')}</td>
    </tr>
  `).join('');

  panel.innerHTML = `
    <p class="svc-panel-intro">${hasFreePricing ? 'เลือกบริการที่ต้องการแล้วส่งคำขอ ทีมงานจะติดต่อกลับเพื่อนัดวัน/เวลา' : 'เลือกพารามิเตอร์ที่ต้องการวิเคราะห์ ระบบจะคำนวณราคารวมและออกเลขใบเสนอราคาให้ทันที'}</p>
    <div class="svc-table-wrap">
      <table class="svc-table">
        <thead><tr><th></th><th>รายการ</th><th>หน่วย</th><th>ราคา</th></tr></thead>
        <tbody>${rows}</tbody>
      </table>
    </div>
    <div class="svc-summary-bar">
      <span>เลือกแล้ว <strong id="count-${slug}">0</strong> รายการ</span>
      <span class="svc-total">รวม: <span id="total-${slug}">0</span> บาท</span>
      <button class="btn btn-primary btn-sm" id="requestBtn-${slug}" disabled>ขอรับบริการ / ขอใบเสนอราคา</button>
    </div>
    <form class="svc-form" id="form-${slug}" data-slug="${slug}" novalidate>
      <h3>แบบฟอร์มขอรับบริการ</h3>
      <div class="svc-form-grid">
        <div>
          <label for="customer_name-${slug}">ชื่อผู้ขอรับบริการ *</label>
          <input type="text" id="customer_name-${slug}" name="customer_name" aria-label="ชื่อผู้ขอรับบริการ (จำเป็น)" aria-required="true" required>
          <div class="svc-field-error" id="err-customer_name-${slug}" role="alert"></div>
        </div>
        <div><label for="organization-${slug}">หน่วยงาน/องค์กร</label><input type="text" id="organization-${slug}" name="organization" aria-label="หน่วยงานหรือองค์กร"></div>
        <div><label for="phone-${slug}">เบอร์โทรศัพท์</label><input type="text" id="phone-${slug}" name="phone" aria-label="เบอร์โทรศัพท์"></div>
        <div><label for="email-${slug}">อีเมล</label><input type="email" id="email-${slug}" name="email" aria-label="อีเมล"></div>
        <div style="grid-column:1/-1"><label for="address-${slug}">ที่อยู่สำหรับออกใบเสนอราคา/รับตัวอย่าง</label><input type="text" id="address-${slug}" name="address" aria-label="ที่อยู่สำหรับออกใบเสนอราคาหรือรับตัวอย่าง"></div>
      </div>
      <div class="svc-form-grid svc-coc-fields${cat.coc ? ' show' : ''}">
        <div><label for="collector_name-${slug}">ผู้เก็บตัวอย่าง (Chain of Custody)</label><input type="text" id="collector_name-${slug}" name="collector_name" aria-label="ผู้เก็บตัวอย่าง"></div>
        <div><label for="collection_date-${slug}">วันที่/เวลาเก็บตัวอย่าง</label><input type="text" id="collection_date-${slug}" name="collection_date" placeholder="เช่น 2026-12-15 09:00" aria-label="วันที่และเวลาเก็บตัวอย่าง"></div>
        <div><label for="collection_location-${slug}">จุดเก็บตัวอย่าง/พิกัด</label><input type="text" id="collection_location-${slug}" name="collection_location" placeholder="เช่น คลองประแส, GPS" aria-label="จุดเก็บตัวอย่างหรือพิกัด"></div>
      </div>
      <div class="svc-form-grid">
        <div style="grid-column:1/-1"><label for="note-${slug}">หมายเหตุเพิ่มเติม</label><textarea id="note-${slug}" name="note" rows="3" aria-label="หมายเหตุเพิ่มเติม"></textarea></div>
      </div>
      <button type="submit" class="btn btn-primary" id="submitBtn-${slug}">ส่งคำขอ</button>
      <button type="button" class="btn btn-sm svc-cancel-btn">ยกเลิก</button>
      <div class="svc-form-error" id="formError-${slug}" role="alert" aria-live="assertive"></div>
    </form>
    <div class="svc-success" id="success-${slug}" style="display:none" aria-live="polite"></div>
    ${renderPortfolioSection(portfolioAssets)}
  `;

  panel.querySelectorAll('.svc-check').forEach(chk => chk.addEventListener('change', () => updateCart(slug)));
  document.getElementById(`requestBtn-${slug}`).addEventListener('click', () => {
    document.getElementById(`form-${slug}`).classList.add('open');
  });
  panel.querySelector('.svc-cancel-btn').addEventListener('click', () => {
    document.getElementById(`form-${slug}`).classList.remove('open');
  });
}

function updateCart(slug) {
  const panel = document.getElementById('panel-' + slug);
  const checked = [...panel.querySelectorAll('.svc-check:checked')];
  cart[slug] = new Set(checked.map(c => c.dataset.id));
  const total = checked.reduce((sum, c) => sum + Number(c.dataset.price || 0), 0);
  document.getElementById(`count-${slug}`).textContent = checked.length;
  document.getElementById(`total-${slug}`).textContent = total.toLocaleString('th-TH');
  document.getElementById(`requestBtn-${slug}`).disabled = checked.length === 0;
}

function validateSvcForm(form, slug) {
  const nameInput = document.getElementById(`customer_name-${slug}`);
  const errBox = document.getElementById(`err-customer_name-${slug}`);
  if (!nameInput.value.trim()) {
    nameInput.classList.add('svc-invalid');
    errBox.textContent = 'กรุณากรอกชื่อผู้ขอรับบริการ';
    nameInput.focus();
    return false;
  }
  nameInput.classList.remove('svc-invalid');
  errBox.textContent = '';

  const emailInput = document.getElementById(`email-${slug}`);
  if (emailInput.value.trim() && !emailInput.checkValidity()) {
    emailInput.classList.add('svc-invalid');
    document.getElementById(`formError-${slug}`).textContent = 'รูปแบบอีเมลไม่ถูกต้อง';
    emailInput.focus();
    return false;
  }
  emailInput.classList.remove('svc-invalid');
  return true;
}

function initFormHandlers() {
  document.getElementById('svcPanels').addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.classList.contains('svc-form')) return;
    e.preventDefault();
    const slug = form.dataset.slug;
    const formErrorBox = document.getElementById(`formError-${slug}`);
    formErrorBox.textContent = '';

    if (!validateSvcForm(form, slug)) return;

    const itemIds = [...cart[slug]];
    const fd = new FormData(form);
    fd.append('category', slug);
    fd.append('item_ids', JSON.stringify(itemIds));
    fd.append('csrf_token', SVC_CSRF_TOKEN);

    const submitBtn = document.getElementById(`submitBtn-${slug}`);
    const originalLabel = submitBtn.textContent;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="svc-spinner" aria-hidden="true"></span>กำลังส่งคำขอ...';
    submitBtn.setAttribute('aria-busy', 'true');

    try {
      const res = await fetch('api/api.php?action=submit_request', { method: 'POST', body: fd });
      const data = await res.json();
      if (!data.ok) throw new Error(data.error || 'ส่งคำขอไม่สำเร็จ');
      form.classList.remove('open');
      form.reset();
      const successBox = document.getElementById(`success-${slug}`);
      successBox.style.display = 'block';
      successBox.innerHTML = `
        <h3>✅ ส่งคำขอสำเร็จ</h3>
        <p>เลขที่ใบเสนอราคาของคุณคือ</p>
        <div class="svc-quote-no">${escapeHtml(data.quote_no)}</div>
        <p>ทีมงานหน่วยบริการวิเคราะห์คุณภาพสิ่งแวดล้อมเพื่อท้องถิ่นจะติดต่อกลับโดยเร็วที่สุด</p>
        <p>
          <a class="btn btn-sm" href="quote.php?quote_no=${encodeURIComponent(data.quote_no)}" target="_blank">พิมพ์ใบเสนอราคา</a>
          <a class="btn btn-sm" href="status.php?quote_no=${encodeURIComponent(data.quote_no)}" target="_blank">ติดตามสถานะ</a>
        </p>
      `;
    } catch (err) {
      formErrorBox.textContent = '⚠️ ' + err.message;
    } finally {
      submitBtn.disabled = false;
      submitBtn.textContent = originalLabel;
      submitBtn.removeAttribute('aria-busy');
    }
  });
}

const SMART_FARM_FLAGSHIP_ID = 'edge-xaiot-agrienvi';
const SMART_FARM_MOBILE_ID = 'mobile-edge-xai-4d';

function statusBadge(a) {
  const online = (a.statusType === 'online') || /online/i.test(a.status || '');
  const cls = online ? 'svc-badge-online' : 'svc-badge-ready';
  return `<span class="${cls}">${escapeHtml(a.status || '')}</span>`;
}

function assetCard(a, { big = false } = {}) {
  return `
    <div class="svc-card${big ? ' svc-card-flagship' : ''}">
      <h4>${escapeHtml(a.title)}</h4>
      <p>${escapeHtml(a.subtitle || '')}</p>
      <div class="svc-card-price">${statusBadge(a)}</div>
      ${a.cloudUrl ? `<a class="btn btn-sm" href="${escapeHtml(a.cloudUrl)}" target="_blank" rel="noopener">เปิดระบบ (Cloud)</a>` : ''}
      ${a.localUrl ? ` <a class="btn btn-sm" href="${escapeHtml(a.localUrl)}" target="_blank">เปิดระบบ (Local)</a>` : ''}
    </div>
  `;
}

async function loadSmartFarmPanel(slug) {
  const panel = document.getElementById('panel-' + slug);
  try {
    const res = await fetch('../data/ecosystem_catalog.json');
    const data = await res.json();
    const assets = data.assets || [];
    const simulators = data.simulators || [];
    itemsCache[slug] = assets;

    const edgeAssets = assets.filter(a => a.pillar === 'edge-xaiot');
    const flagship = edgeAssets.find(a => a.id === SMART_FARM_FLAGSHIP_ID);
    const otherSystems = edgeAssets.filter(a => a.id !== SMART_FARM_FLAGSHIP_ID);
    const mobileApp = assets.find(a => a.id === SMART_FARM_MOBILE_ID);

    const labCards = simulators.map(s => `
      <div class="svc-card">
        <h4>${escapeHtml(s.icon || '🧪')} ${escapeHtml(s.name)}</h4>
        <p>${escapeHtml(s.desc || '')}</p>
        <a class="btn btn-sm" href="${escapeHtml(s.path)}" target="_blank">เปิดห้องแล็บเสมือน</a>
      </div>
    `).join('');

    panel.innerHTML = `
      <p class="svc-panel-intro">ระบบ AI + IoT Smart Farm ที่พัฒนาและใช้งานจริงแล้วภายใต้หน่วยบริการ — เปิดทดลองใช้งานหรือติดต่อขอคำปรึกษาการติดตั้งในพื้นที่ของท่าน</p>

      ${flagship ? `
        <h3 style="font-family:var(--font-display);color:var(--text-primary);margin-bottom:12px;">🚀 ระบบหลัก</h3>
        <div class="svc-card-grid">${assetCard(flagship, { big: true })}</div>
      ` : ''}

      ${otherSystems.length ? `
        <h3 style="font-family:var(--font-display);color:var(--text-primary);margin:28px 0 12px;">ระบบ AIoT อื่นๆ ที่พัฒนาแล้ว</h3>
        <div class="svc-card-grid">${otherSystems.map(a => assetCard(a)).join('')}</div>
      ` : ''}

      ${labCards ? `
        <h3 style="font-family:var(--font-display);color:var(--text-primary);margin:28px 0 12px;">🧪 ห้องปฏิบัติการเสมือน 8 แล็บ</h3>
        <div class="svc-card-grid">${labCards}</div>
      ` : ''}

      ${mobileApp ? `
        <h3 style="font-family:var(--font-display);color:var(--text-primary);margin:28px 0 12px;">📱 แอปพลิเคชันมือถือ</h3>
        <div class="svc-card-grid">${assetCard(mobileApp)}</div>
      ` : ''}
    `;
  } catch (e) {
    panel.innerHTML = `<p class="svc-panel-intro">⚠️ ไม่สามารถโหลดข้อมูลได้: ${escapeHtml(e.message)}</p>`;
  }
}

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[m]));
}
