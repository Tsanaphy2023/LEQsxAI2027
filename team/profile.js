/* ==========================================================================
   Individual Researcher Sub-Site Renderer
   ========================================================================== */

document.addEventListener('DOMContentLoaded', async () => {
  const memberId = window.MEMBER_ID || new URLSearchParams(window.location.search).get('id') || 'nantaporn';
  try {
    const res = await fetch('../data/team_profiles.json');
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const data = await res.json();
    const member = data.members.find(m => m.id === memberId) || data.members[0];
    renderProfile(member);
    renderSwitcher(data.members, member.id);
  } catch (err) {
    console.error('Failed to load team_profiles.json', err);
    const root = document.getElementById('profileRoot');
    if (root) {
      root.innerHTML = `<div class="info-panel" style="text-align:center;">ไม่สามารถโหลดข้อมูลโปรไฟล์ได้ กรุณาเปิดผ่าน XAMPP (<code>http://localhost/LOQs-xAI2027/team/${memberId}.html</code>)</div>`;
    }
  }
});

function renderProfile(m) {
  document.title = `${m.nameTh} | ทีมวิจัย LEQs × xAI Agri-Envi 2027`;
  const root = document.getElementById('profileRoot');
  if (!root) return;

  root.innerHTML = `
    <div class="profile-banner ${m.isLeader ? 'is-leader' : ''}" style="--member-accent:${m.accent}">
      <div class="profile-photo-wrap">
        <img class="profile-photo" src="${m.photo}" alt="${esc(m.nameTh)}">
      </div>
      <div>
        <div class="profile-badges">
          ${m.isLeader ? '<span class="badge-pill leader">👑 หัวหน้าทีม (Team Leader)</span>' : ''}
          <span class="badge-pill">${esc(m.sphere)}</span>
        </div>
        <h1 class="profile-title-th">${esc(m.nameTh)}</h1>
        <div class="profile-title-en">${esc(m.nameEn)}</div>
        <div class="profile-dept">${esc(m.department)} • ${esc(m.faculty)}</div>
        <p class="profile-bio">${esc(m.bio)}</p>
      </div>
    </div>

    <div class="profile-content-grid" style="--member-accent:${m.accent}">
      <!-- Education -->
      <section class="info-panel">
        <h2 class="panel-heading">🎓 ประวัติการศึกษา (Education)</h2>
        <div class="edu-timeline">
          ${m.education.map(e => `
            <div class="edu-item">
              <div class="edu-top">
                <span class="edu-level">${esc(e.level)}</span>
                <span class="edu-year">${esc(e.year)}</span>
              </div>
              <div class="edu-degree">${esc(e.degree)}</div>
              <div class="edu-inst">${esc(e.institution)}</div>
              ${e.note ? `<div class="edu-note">${esc(e.note)}</div>` : ''}
            </div>
          `).join('')}
        </div>
      </section>

      <!-- Roles & Responsibilities -->
      <section class="info-panel">
        <h2 class="panel-heading">🧭 บทบาทหน้าที่ในโครงการ LEQs × xAI 2027</h2>
        <ul class="role-list">
          ${m.responsibilities.map(r => `
            <li>
              <span class="role-bullet">▸</span>
              <span>${esc(r)}</span>
            </li>
          `).join('')}
        </ul>
        <div style="margin-top:18px;">
          <div style="font-family:var(--font-display);font-size:0.84rem;color:var(--text-muted);margin-bottom:8px;">
            สาขาความเชี่ยวชาญ (Research Expertise)
          </div>
          <div class="tech-tags">
            ${m.researchAreas.map(tag => `<span class="tech-tag">${esc(tag)}</span>`).join('')}
          </div>
        </div>
      </section>

      <!-- Selected Research & Publications -->
      <section class="info-panel full-span">
        <h2 class="panel-heading">📚 ผลงานวิจัยและบทความทางวิชาการที่สำคัญ (Selected Research)</h2>
        <div class="pub-list">
          ${m.publications.map(p => `
            <article class="pub-card">
              <div class="pub-meta">
                <span class="pub-type">${esc(p.type)}</span>
                <span class="pub-year">${esc(p.year)}</span>
              </div>
              <div class="pub-title">${esc(p.title)}</div>
              <div class="pub-venue">${esc(p.venue)}</div>
            </article>
          `).join('')}
        </div>
      </section>

      <!-- Related Systems in Ecosystem -->
      <section class="info-panel full-span">
        <h2 class="panel-heading">🚀 ระบบและโครงการที่ร่วมขับเคลื่อนในระบบนิเวศ</h2>
        <div class="proj-grid">
          ${m.projects.map(pr => `
            <a class="proj-card" href="${pr.link}" target="_blank" rel="noopener">
              <strong>${esc(pr.name)}</strong>
              <span>${esc(pr.role)}</span>
              <span style="color:var(--emerald-bright);font-weight:600;margin-top:4px;">เปิดระบบ →</span>
            </a>
          `).join('')}
        </div>
      </section>
    </div>
  `;
}

function renderSwitcher(members, currentId) {
  const wrap = document.getElementById('teamSwitcher');
  if (!wrap) return;
  wrap.innerHTML = members.map(m => `
    <a class="switcher-item ${m.id === currentId ? 'current' : ''}" href="${m.id}.html">
      <img src="${m.photo}" alt="${esc(m.nameTh)}">
      <span>${m.isLeader ? '👑 ' : ''}${esc(m.nameTh)}</span>
    </a>
  `).join('');
}

function esc(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
