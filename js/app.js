/* ==========================================================================
   LEQs x xAI Agri-Envi 2027 — Interactive Ecosystem Controller
   ========================================================================== */

const STORAGE_KEY = 'leqs_xai_2027_roadmap_state_v1';

const ACRONYM_MAP = {
  L: 'L — Learning & Teacher Literacy: การเรียนรู้เชิงรุก (Active Learning) และเสริมสมรรถนะครู-เยาวชนในศตวรรษที่ 21 (TPACK / วPA / TCAS)',
  E: 'E — Edge AI & Digital Electronics: ปัญญาประดิษฐ์ประมวลผลบนชิปฝังตัว (ESP32-S3 TinyML) และวงจรดิจิทัลควบคุม RS485/I2C',
  Q: 'Q — Quantitative Sensing & Physics: การตรวจวัดเชิงปริมาณทางฟิสิกส์สิ่งแวดล้อม (VPD, PAR, Dual-Depth Soil Physics, GLOBE 4 Spheres)',
  s: 's — Smart IoT & Sustainability: แพลตฟอร์มเปิด HandySense, Dual-Backend Cloud และความยั่งยืนตามเป้าหมาย 7 UN SDGs',
  xAI: 'xAI — Explainable Artificial Intelligence: ปัญญาประดิษฐ์ที่อธิบายเหตุผลเชิงกายภาพได้อย่างโปร่งใส ตรวจสอบได้จริงในแปลงเกษตรและสิ่งแวดล้อม'
};

let catalogData = null;
let activePillar = 'all';
let searchQuery = '';
let roadmapState = {};

document.addEventListener('DOMContentLoaded', async () => {
  initNav();
  initAcronymPills();
  initXaiSimulator();
  initModal();
  await loadCatalog();
});

async function loadCatalog() {
  try {
    const res = await fetch('data/ecosystem_catalog.json');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    catalogData = await res.json();
  } catch (err) {
    console.warn('Fallback catalog notice:', err);
    return;
  }
  loadRoadmapState();
  renderKpis();
  renderPillarTabs();
  renderAssets();
  renderSimulators();
  renderRoadmap();
  renderTeam();
  renderSdgs();
}

/* ---------- Acronym Interactive Pills ---------- */
function initAcronymPills() {
  const pills = document.querySelectorAll('.acronym-pill');
  const detail = document.getElementById('acronymDetail');
  pills.forEach(btn => {
    btn.addEventListener('click', () => {
      pills.forEach(p => p.classList.remove('active'));
      btn.classList.add('active');
      const key = btn.dataset.key;
      if (detail && ACRONYM_MAP[key]) {
        detail.textContent = ACRONYM_MAP[key];
      }
    });
  });
}

/* ---------- KPIs ---------- */
function renderKpis() {
  const wrap = document.getElementById('kpiStrip');
  if (!wrap || !catalogData) return;
  wrap.innerHTML = catalogData.meta.kpis.map(k => `
    <div class="kpi-card">
      <div class="kpi-value">${k.value}</div>
      <div class="kpi-label">${k.label}</div>
      <div class="kpi-sub">${k.sub}</div>
    </div>
  `).join('');
}

/* ---------- Pillar Tabs & Search ---------- */
function renderPillarTabs() {
  const wrap = document.getElementById('pillarTabs');
  const searchInput = document.getElementById('assetSearch');
  if (!wrap || !catalogData) return;

  wrap.innerHTML = catalogData.pillars.map(p => `
    <button class="pillar-tab ${p.id === activePillar ? 'active' : ''}" data-pillar="${p.id}">
      ${p.icon} ${p.name}
    </button>
  `).join('');

  wrap.querySelectorAll('.pillar-tab').forEach(btn => {
    btn.addEventListener('click', () => {
      activePillar = btn.dataset.pillar;
      wrap.querySelectorAll('.pillar-tab').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      renderAssets();
    });
  });

  if (searchInput) {
    searchInput.addEventListener('input', e => {
      searchQuery = e.target.value.trim().toLowerCase();
      renderAssets();
    });
  }
}

/* ---------- Asset Cards ---------- */
function renderAssets() {
  const grid = document.getElementById('assetGrid');
  const countEl = document.getElementById('assetCount');
  if (!grid || !catalogData) return;

  const filtered = catalogData.assets.filter(item => {
    const matchPillar = activePillar === 'all' || item.pillar === activePillar;
    const hay = `${item.title} ${item.subtitle} ${item.description} ${item.tech.join(' ')}`.toLowerCase();
    const matchSearch = !searchQuery || hay.includes(searchQuery);
    return matchPillar && matchSearch;
  });

  if (countEl) {
    countEl.textContent = `แสดง ${filtered.length} จาก ${catalogData.assets.length} รายการหลัก`;
  }

  if (filtered.length === 0) {
    grid.innerHTML = `<div style="grid-column:1/-1;text-align:center;padding:40px;color:var(--text-muted);">ไม่พบรายการที่ตรงกับคำค้นหา "${escapeHtml(searchQuery)}"</div>`;
    return;
  }

  grid.innerHTML = filtered.map(item => {
    const badgeClass = item.statusType === 'online'
      ? 'status-online'
      : item.statusType === 'doc' ? 'status-doc' : 'status-ready';

    return `
      <article class="asset-card">
        <div class="asset-thumb">
          <img src="${item.image}" alt="${escapeHtml(item.title)}" loading="lazy">
          <span class="status-badge ${badgeClass}">${escapeHtml(item.status)}</span>
        </div>
        <div class="asset-body">
          <h3>${escapeHtml(item.title)}</h3>
          <div class="asset-subtitle">${escapeHtml(item.subtitle)}</div>
          <p class="asset-desc">${escapeHtml(item.description)}</p>
          <div class="tech-tags">
            ${item.tech.map(t => `<span class="tech-tag">${escapeHtml(t)}</span>`).join('')}
          </div>
          <div class="asset-actions">
            ${item.localUrl ? `<a class="btn btn-primary btn-sm" href="${item.localUrl}" target="_blank" rel="noopener">เปิดใน Localhost</a>` : ''}
            ${item.cloudUrl ? `<a class="btn btn-outline btn-sm" href="${item.cloudUrl}" target="_blank" rel="noopener">เปิด Cloud</a>` : ''}
            <button class="btn btn-outline btn-sm" onclick="openAssetModal('${item.id}')">ดู Path / รายละเอียด</button>
          </div>
        </div>
      </article>
    `;
  }).join('');
}

/* ---------- 8 Simulators ---------- */
function renderSimulators() {
  const grid = document.getElementById('simGrid');
  if (!grid || !catalogData) return;
  grid.innerHTML = catalogData.simulators.map(s => `
    <a class="sim-card" href="${s.path}" target="_blank" rel="noopener">
      <div class="sim-icon">${s.icon}</div>
      <h4>${escapeHtml(s.name)}</h4>
      <p>${escapeHtml(s.desc)}</p>
      <span class="sim-link">เปิดห้องปฏิบัติการเสมือน →</span>
    </a>
  `).join('');
}

/* ---------- Interactive 4D-AgriEnvi xAI Simulator ---------- */
function initXaiSimulator() {
  const ids = ['inTemp', 'inRh', 'inSoilSurf', 'inSoilRoot', 'inPar'];
  ids.forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('input', updateXaiPhysics);
  });
  updateXaiPhysics();
}

function updateXaiPhysics() {
  const T = parseFloat(document.getElementById('inTemp')?.value ?? 32);
  const RH = parseFloat(document.getElementById('inRh')?.value ?? 58);
  const sSurf = parseFloat(document.getElementById('inSoilSurf')?.value ?? 36);
  const sRoot = parseFloat(document.getElementById('inSoilRoot')?.value ?? 44);
  const PAR = parseFloat(document.getElementById('inPar')?.value ?? 920);

  // Update labels (Single-Decimal Soil Standard, Dual-Decimal Air Standard)
  setText('valTemp', `${T.toFixed(2)} °C`);
  setText('valRh', `${RH.toFixed(2)} %`);
  setText('valSoilSurf', `${sSurf.toFixed(1)} %`);
  setText('valSoilRoot', `${sRoot.toFixed(1)} %`);
  setText('valPar', `${Math.round(PAR)} µmol/m²/s`);

  // Tetens Formula for VPD (kPa)
  const es = 0.6108 * Math.exp((17.27 * T) / (T + 237.3));
  const vpd = es * (1 - RH / 100);

  // Compute CWSI (0.00 - 1.00) from Dual-Depth Moisture + VPD + PAR
  const surfDeficit = Math.max(0, (55 - sSurf) / 45);
  const rootDeficit = Math.max(0, (50 - sRoot) / 40);
  const vpdStress = Math.max(0, (vpd - 1.2) / 1.8);
  const parLoad = Math.min(1, PAR / 1600);

  const cwsi = Math.min(1, Math.max(0,
    0.38 * rootDeficit + 0.24 * surfDeficit + 0.26 * vpdStress + 0.12 * parLoad
  ));

  // Recommended Pump Duration (seconds) with Physics-Aware Guardrails
  let pumpSec = 0;
  if (sRoot < 45 && sSurf < 65) {
    pumpSec = Math.round(cwsi * 180);
  }
  const mistOn = vpd > 1.85 || T > 36;

  setText('outVpd', `${vpd.toFixed(2)} kPa`);
  setText('outCwsi', `${(cwsi * 100).toFixed(0)} %`);
  setText('outPump', pumpSec > 0 ? `${pumpSec} วินาที` : 'ปิด (Standby)');

  const decBox = document.getElementById('xaiDecisionBox');
  const decTitle = document.getElementById('xaiDecisionTitle');
  const decText = document.getElementById('xaiDecisionText');

  if (decBox && decTitle && decText) {
    decBox.classList.remove('warn', 'danger');
    if (cwsi >= 0.65 || vpd > 2.2) {
      decBox.classList.add('danger');
      decTitle.textContent = '🚨 สภาวะเครียดน้ำระดับวิกฤต — สั่งเปิดปั๊มชลประทาน + พ่นหมอกลด VPD';
      decText.textContent = `xAI Reasoner: ค่าความดันไอขาดดุล VPD อยู่ที่ ${vpd.toFixed(2)} kPa (ปากใบพืชเสี่ยงปิด) และความชื้นเขตรากลึกเหลือ ${sRoot.toFixed(1)}% ระบบแนะนำเปิดวาล์วน้ำ ${pumpSec} วินาที และเปิดพ่นหมอกลดความร้อนเรือนยอดทันที`;
    } else if (cwsi >= 0.35 || mistOn) {
      decBox.classList.add('warn');
      decTitle.textContent = `⚡ สภาวะเฝ้าระวัง — ${pumpSec > 0 ? `เปิดน้ำเสริม ${pumpSec} วินาที` : 'คงระดับน้ำ'} ${mistOn ? '+ พ่นหมอกคลายร้อน' : ''}`;
      decText.textContent = `xAI Reasoner: ความชื้นผิวดิน (${sSurf.toFixed(1)}%) และเขตราก (${sRoot.toFixed(1)}%) เริ่มลดลงภายใต้แสง PAR ${Math.round(PAR)} µmol/m²/s แนะนำเติมน้ำพอดีความจุอุ้มน้ำเพื่อประหยัดน้ำ 20–30%`;
    } else {
      decTitle.textContent = '✅ สภาวะสมดุลทางสรีรวิทยาพืช (Optimal Zone — Guardrail Active)';
      decText.textContent = `xAI Reasoner: ค่า VPD (${vpd.toFixed(2)} kPa) อยู่ในช่วงเหมาะสมต่อการคายน้ำและสังเคราะห์แสง ความชื้นเขตรากลึก (${sRoot.toFixed(1)}%) เพียงพอ ระบบตัดการทำงานปั๊มอัตโนมัติเพื่อป้องกันรากเน่าและลดการชะล้างปุ๋ย`;
    }
  }

  // Feature contribution bars
  const total = Math.max(0.01, rootDeficit * 0.38 + surfDeficit * 0.24 + vpdStress * 0.26 + parLoad * 0.12);
  setBar('barRoot', 'pctRoot', (rootDeficit * 0.38 / total) * 100);
  setBar('barSurf', 'pctSurf', (surfDeficit * 0.24 / total) * 100);
  setBar('barVpd', 'pctVpd', (vpdStress * 0.26 / total) * 100);
  setBar('barPar', 'pctPar', (parLoad * 0.12 / total) * 100);
}

function setBar(barId, pctId, pct) {
  const clamped = Math.max(4, Math.min(100, Math.round(pct)));
  const bar = document.getElementById(barId);
  const txt = document.getElementById(pctId);
  if (bar) bar.style.width = clamped + '%';
  if (txt) txt.textContent = clamped + '%';
}

/* ---------- Roadmap Interactive Checklist ---------- */
function loadRoadmapState() {
  try {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (saved) {
      roadmapState = JSON.parse(saved);
      return;
    }
  } catch (_) {}
  roadmapState = {};
  catalogData.roadmap.forEach(ph => {
    ph.tasks.forEach(t => { roadmapState[t.id] = !!t.done; });
  });
}

function saveRoadmapState() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(roadmapState));
  } catch (_) {}
}

function renderRoadmap() {
  const grid = document.getElementById('roadmapGrid');
  if (!grid || !catalogData) return;

  let total = 0;
  let done = 0;

  grid.innerHTML = catalogData.roadmap.map(ph => {
    const itemsHtml = ph.tasks.map(t => {
      total++;
      const isDone = !!roadmapState[t.id];
      if (isDone) done++;
      return `
        <label class="task-item ${isDone ? 'done' : ''}">
          <input type="checkbox" ${isDone ? 'checked' : ''} onchange="toggleTask('${t.id}')">
          <span>${escapeHtml(t.text)}</span>
        </label>
      `;
    }).join('');

    return `
      <div class="phase-card ${ph.status === 'active' ? 'active' : ''}">
        <div class="phase-head">
          <span class="phase-badge">${escapeHtml(ph.phase)}</span>
          <span class="phase-period">${escapeHtml(ph.period)}</span>
        </div>
        <h3>${escapeHtml(ph.title)}</h3>
        <div class="phase-sub">${escapeHtml(ph.subtitle)}</div>
        <div class="task-list">${itemsHtml}</div>
      </div>
    `;
  }).join('');

  const pct = total ? Math.round((done / total) * 100) : 0;
  setText('roadmapPct', `${pct}% (${done}/${total} งาน)`);
  const fill = document.getElementById('roadmapFill');
  if (fill) fill.style.width = pct + '%';
}

window.toggleTask = function(taskId) {
  roadmapState[taskId] = !roadmapState[taskId];
  saveRoadmapState();
  renderRoadmap();
};

window.resetRoadmap = function() {
  localStorage.removeItem(STORAGE_KEY);
  loadRoadmapState();
  renderRoadmap();
  showToast('รีเซ็ตสถานะแผนพัฒนาเรียบร้อยแล้ว');
};

window.exportRoadmapJson = function() {
  const payload = {
    project: 'LEQs x xAI Agri-Envi 2027',
    exportedAt: new Date().toISOString(),
    progress: roadmapState
  };
  const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'LEQs_xAI_2027_Roadmap_Progress.json';
  a.click();
  showToast('ส่งออกไฟล์ JSON สถานะแผนงานแล้ว');
};

/* ---------- Team (6 Members) ---------- */
function renderTeam() {
  const grid = document.getElementById('teamGrid');
  if (!grid || !catalogData || !catalogData.team) return;
  grid.innerHTML = catalogData.team.map(m => `
    <article class="team-card ${m.isLeader ? 'is-leader' : ''}" style="--member-accent:${m.accent}">
      ${m.isLeader ? '<span class="leader-ribbon">👑 หัวหน้าทีม</span>' : ''}
      <div class="team-avatar">
        <img src="${m.photo}" alt="${escapeHtml(m.nameTh)}" loading="lazy">
      </div>
      <span class="team-sphere">${escapeHtml(m.sphere)}</span>
      <h3>${escapeHtml(m.nameTh)}</h3>
      <div class="team-en">${escapeHtml(m.nameEn)}</div>
      <div class="team-role">${escapeHtml(m.role)}</div>
      <p class="team-expertise">${escapeHtml(m.expertise)}</p>
      <div class="team-tags" style="margin-bottom:16px;">
        ${m.tags.map(t => `<span class="tech-tag">${escapeHtml(t)}</span>`).join('')}
      </div>
      <a class="btn ${m.isLeader ? 'btn-primary' : 'btn-outline'} btn-sm" style="width:100%;" href="team/${m.id}.html">
        ดูประวัติการศึกษาและงานวิจัย →
      </a>
    </article>
  `).join('');
}

/* ---------- SDGs ---------- */
function renderSdgs() {
  const grid = document.getElementById('sdgGrid');
  if (!grid || !catalogData) return;
  grid.innerHTML = catalogData.sdgs.map(s => `
    <div class="sdg-card" style="--sdg-color:${s.color}">
      <div class="sdg-num">${escapeHtml(s.num)}</div>
      <div class="sdg-title">${escapeHtml(s.title)}</div>
      <p>${escapeHtml(s.desc)}</p>
    </div>
  `).join('');
}

/* ---------- Navigation (hamburger + "เพิ่มเติม" dropdown) ---------- */
function initNav() {
  const toggle = document.getElementById('navToggle');
  const panel = document.getElementById('navPanel');
  const moreWrap = document.querySelector('.nav-more');
  const moreBtn = document.getElementById('navMoreBtn');

  function closePanel() {
    if (!panel || !toggle) return;
    panel.classList.remove('open');
    toggle.setAttribute('aria-expanded', 'false');
  }

  function closeMore() {
    if (!moreWrap || !moreBtn) return;
    moreWrap.classList.remove('open');
    moreBtn.setAttribute('aria-expanded', 'false');
  }

  if (toggle && panel) {
    toggle.addEventListener('click', () => {
      const willOpen = !panel.classList.contains('open');
      panel.classList.toggle('open', willOpen);
      toggle.setAttribute('aria-expanded', String(willOpen));
      if (!willOpen) closeMore();
    });

    panel.querySelectorAll('.nav-links > li > a').forEach(link => {
      link.addEventListener('click', () => {
        closePanel();
        closeMore();
      });
    });
  }

  if (moreBtn && moreWrap) {
    moreBtn.addEventListener('click', () => {
      const willOpen = !moreWrap.classList.contains('open');
      moreWrap.classList.toggle('open', willOpen);
      moreBtn.setAttribute('aria-expanded', String(willOpen));
    });

    moreWrap.querySelectorAll('.nav-more-menu a').forEach(link => {
      link.addEventListener('click', () => {
        closeMore();
        closePanel();
      });
    });
  }

  document.addEventListener('click', e => {
    if (moreWrap && !moreWrap.contains(e.target)) closeMore();
    if (panel && toggle && !panel.contains(e.target) && !toggle.contains(e.target)) closePanel();
  });

  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    closeMore();
    closePanel();
  });

  window.addEventListener('resize', () => {
    if (window.innerWidth > 1200) closePanel();
  });
}

/* ---------- Modal ---------- */
function initModal() {
  const backdrop = document.getElementById('assetModal');
  const closeBtn = document.getElementById('modalCloseBtn');
  if (closeBtn) closeBtn.addEventListener('click', closeAssetModal);
  if (backdrop) {
    backdrop.addEventListener('click', e => {
      if (e.target === backdrop) closeAssetModal();
    });
  }
}

window.openAssetModal = function(id) {
  const item = catalogData?.assets.find(a => a.id === id);
  if (!item) return;
  setText('modalTitle', item.title);
  setText('modalSubtitle', item.subtitle);
  setText('modalDesc', item.description);
  setText('modalPath', item.localPath);
  const copyBtn = document.getElementById('modalCopyPath');
  if (copyBtn) {
    copyBtn.onclick = () => {
      navigator.clipboard?.writeText(item.localPath);
      showToast('คัดลอก Path ลงคลิปบอร์ดแล้ว');
    };
  }
  document.getElementById('assetModal')?.classList.add('open');
};

function closeAssetModal() {
  document.getElementById('assetModal')?.classList.remove('open');
}

/* ---------- Helpers ---------- */
function setText(id, text) {
  const el = document.getElementById(id);
  if (el) el.textContent = text;
}

function escapeHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function showToast(msg) {
  const t = document.getElementById('toast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 2600);
}
