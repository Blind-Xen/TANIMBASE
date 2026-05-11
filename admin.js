/* ══════════════════════════════════════════
   admin.js — TanimBase Admin (Redesigned)
══════════════════════════════════════════ */

let allPlants = [];
let filteredPlants = [];
let currentFilter = 'all';
let searchQuery = '';
let deleteTargetId = null;

/* ── Init ── */
document.addEventListener('DOMContentLoaded', () => {
  checkAuth();
  loadPlants();
});

function checkAuth() {
  const auth = sessionStorage.getItem('tanimbase_admin');
  if (auth !== 'ok') {
    const pw = prompt('Enter admin password:');
    if (pw !== 'admin123') {
      alert('Access denied.');
      window.location.href = 'tanimbase.html';
      return;
    }
    sessionStorage.setItem('tanimbase_admin', 'ok');
  }
}

/* ── Load plants from API ── */
async function loadPlants() {
  document.getElementById('adm-loading').style.display = 'flex';
  document.getElementById('adm-plant-grid').innerHTML = '';
  document.getElementById('adm-empty').style.display = 'none';

  try {
    const res = await fetch('api.php');
    const data = await res.json();
    if (!data.success) throw new Error('API error');
    allPlants = data.plants;
    applyFilters();
    updateStats();
    updateCategoryCounts();
    updateSettingsStatus(true);
  } catch (e) {
    document.getElementById('adm-loading').style.display = 'none';
    document.getElementById('adm-empty').style.display = 'block';
    updateSettingsStatus(false);
    showToast('Could not connect to database.', true);
  }
}

/* ── Stats ── */
function updateStats() {
  const total  = allPlants.length;
  const med    = allPlants.filter(p => parseTags(p.tags).includes('medicinal')).length;
  const edible = allPlants.filter(p => parseTags(p.tags).includes('edible')).length;
  const crop   = allPlants.filter(p => parseTags(p.tags).includes('crop')).length;

  document.getElementById('s-total').textContent  = total;
  document.getElementById('s-med').textContent    = med;
  document.getElementById('s-edible').textContent = edible;
  document.getElementById('s-crop').textContent   = crop;
  document.getElementById('nav-badge-plants').textContent = total;
  document.getElementById('db-count').textContent = total + ' plants';
}

function updateCategoryCounts() {
  const cats = ['medicinal', 'edible', 'crop', 'ornamental', 'timber', 'aromatic'];
  cats.forEach(c => {
    const count = allPlants.filter(p => parseTags(p.tags).includes(c)).length;
    const el = document.getElementById('cat-' + c);
    if (el) el.textContent = count + (count === 1 ? ' plant' : ' plants');
  });
}

function updateSettingsStatus(ok) {
  const el = document.getElementById('db-status');
  if (!el) return;
  el.textContent = ok ? 'Connected' : 'Disconnected';
  el.className   = 'adm-status-badge ' + (ok ? 'success' : 'error');
}

/* ── Filter & Search ── */
function setAdminFilter(filter, btn) {
  currentFilter = filter;
  document.querySelectorAll('.adm-filter').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  applyFilters();
}

function handleAdminSearch(val) {
  searchQuery = val.toLowerCase().trim();
  applyFilters();
}

function applyFilters() {
  let result = [...allPlants];
  if (currentFilter !== 'all') {
    result = result.filter(p => parseTags(p.tags).includes(currentFilter));
  }
  if (searchQuery) {
    result = result.filter(p =>
      (p.localName   || '').toLowerCase().includes(searchQuery) ||
      (p.sciName     || '').toLowerCase().includes(searchQuery) ||
      (p.description || '').toLowerCase().includes(searchQuery)
    );
  }
  filteredPlants = result;
  renderGrid();
}

function parseTags(tags) {
  if (!tags) return [];
  if (Array.isArray(tags)) return tags;
  try { return JSON.parse(tags); } catch { return []; }
}

/* ── Render plant cards ── */
function renderGrid() {
  const grid    = document.getElementById('adm-plant-grid');
  const loading = document.getElementById('adm-loading');
  const empty   = document.getElementById('adm-empty');
  const meta    = document.getElementById('adm-results-meta');

  loading.style.display = 'none';

  if (filteredPlants.length === 0) {
    grid.innerHTML = '';
    empty.style.display = 'block';
    meta.innerHTML = '';
    return;
  }

  empty.style.display = 'none';
  meta.innerHTML = `Showing <strong>${filteredPlants.length}</strong> of <strong>${allPlants.length}</strong> plants`;

  grid.innerHTML = filteredPlants.map(p => {
    const tags     = parseTags(p.tags);
    const tagPills = tags.map(t => `<span class="ptag ptag-${t}">${t}</span>`).join('');
    const desc     = p.description || 'No description available.';
    const thumb    = p.image
      ? `<img src="uploads/plants/${p.image}" alt="${p.localName}"
             style="width:48px;height:48px;object-fit:cover;border-radius:8px;flex-shrink:0;"
             onerror="this.outerHTML='<span style=\'font-size:28px\'>${p.emoji || '🌿'}</span>'">`
      : `<span style="font-size:28px">${p.emoji || '🌿'}</span>`;

    return `
      <div class="adm-plant-card">
        <div class="adm-card-header">
          <div style="display:flex;align-items:center;gap:12px;">
            ${thumb}
            <div>
              <div class="adm-card-id">#${p.id}</div>
              <div class="adm-card-name">${p.localName || '—'}</div>
              <div class="adm-card-sci">${p.sciName || ''}</div>
            </div>
          </div>
          <div class="adm-card-actions">
            <button class="adm-action-btn edit" onclick="openEditModal(${p.id})" title="Edit">
              <i class="material-icons">edit</i>
            </button>
            <button class="adm-action-btn delete" onclick="openDeleteConfirm(${p.id}, '${(p.localName || '').replace(/'/g, "\\'")}')" title="Delete">
              <i class="material-icons">delete</i>
            </button>
          </div>
        </div>
        <div class="adm-card-body">
          <div class="adm-card-desc">${desc}</div>
          <div class="adm-card-tags">${tagPills}</div>
        </div>
      </div>
    `;
  }).join('');
}

/* ── Tab switching ── */
function switchTab(tab) {
  document.querySelectorAll('.adm-tab-content').forEach(el => el.classList.remove('active'));
  document.querySelectorAll('.adm-nav-item').forEach(el => el.classList.remove('active'));
  document.getElementById('tab-' + tab).classList.add('active');

  document.querySelectorAll('.adm-nav-item').forEach(item => {
    if (item.getAttribute('onclick') && item.getAttribute('onclick').includes(tab)) {
      item.classList.add('active');
    }
  });

  document.querySelector('.adm-topbar-right').style.display =
    tab === 'plants' ? 'flex' : 'none';

  if (window.innerWidth <= 768) {
    document.getElementById('adm-sidebar').classList.remove('mobile-open');
    document.getElementById('sidebar-backdrop').style.display = 'none';
  }
}

/* ── Sidebar mobile ── */
function toggleAdminSidebar() {
  const sidebar  = document.getElementById('adm-sidebar');
  const backdrop = document.getElementById('sidebar-backdrop');
  const isOpen   = sidebar.classList.contains('mobile-open');
  sidebar.classList.toggle('mobile-open');
  backdrop.style.display = isOpen ? 'none' : 'block';
}

/* ── Add modal ── */
function openAddModal() {
  document.getElementById('field-id').value = '';
  document.getElementById('plant-form').reset();
  document.getElementById('drawer-title').textContent = 'Add New Plant';
  document.getElementById('drawer-sub').textContent   = 'Fill in the plant details below';
  document.getElementById('save-label').textContent   = 'Save Plant';

  /* CHANGE 1: reset image input and hide preview on Add */
  document.getElementById('field-image').value                = '';
  document.getElementById('current-image-wrap').style.display = 'none';

  /* Reset care guide fields */
  document.getElementById('field-care-planting').value    = '';
  document.getElementById('field-care-watering').value    = '';
  document.getElementById('field-care-pruning').value     = '';
  document.getElementById('field-care-fertilizing').value = '';

  openDrawer();
}

/* ── Edit modal ── */
async function openEditModal(id) {
  // Fetch fresh single-plant data (includes careGuide from plant_care table)
  let plant;
  try {
    const res  = await fetch(`api.php?id=${id}`);
    const data = await res.json();
    if (!data.success) throw new Error();
    plant = data.plant;
  } catch {
    showToast('Could not load plant data.', true);
    return;
  }

  document.getElementById('field-id').value          = plant.id;
  document.getElementById('field-local-name').value  = plant.localName    || '';
  document.getElementById('field-sci-name').value    = plant.sciName      || '';
  document.getElementById('field-family').value      = plant.family       || '';
  document.getElementById('field-also-known').value  = (plant.alsoKnown  || []).join(', ');
  document.getElementById('field-emoji').value       = plant.emoji        || '';
  document.getElementById('field-description').value = plant.description  || '';

  const uses = plant.uses;
  document.getElementById('field-uses').value = Array.isArray(uses) ? uses.join('\n') : (uses || '');

  document.getElementById('field-warnings').value    = plant.warnings     || '';
  document.getElementById('field-water').value       = plant.careWater    || '';
  document.getElementById('field-light').value       = plant.careLight    || '';
  document.getElementById('field-soil').value        = plant.careSoil     || '';
  document.getElementById('field-growth').value      = plant.careGrowth   || '';
  document.getElementById('field-difficulty').value  = plant.careDifficulty || '';
  document.getElementById('field-regions').value     = (plant.regions     || []).join(', ');
  document.getElementById('field-height').value      = plant.height       || '';
  document.getElementById('field-lifespan').value    = plant.lifespan     || '';
  document.getElementById('field-flower-color').value = plant.flowerColor || '';
  document.getElementById('field-harvest-time').value = plant.harvestTime || '';

  const tags = parseTags(plant.tags);
  document.querySelectorAll('[name="tags"]').forEach(cb => {
    cb.checked = tags.includes(cb.value);
  });

  /* CHANGE 2: show current image preview if plant has a photo */
  const imgWrap    = document.getElementById('current-image-wrap');
  const imgPreview = document.getElementById('current-image-preview');
  if (plant.image) {
    imgPreview.src           = 'uploads/plants/' + plant.image;
    imgWrap.style.display    = 'block';
  } else {
    imgWrap.style.display    = 'none';
  }
  /* Reset file input so stale selection from a previous edit doesn't carry over */
  document.getElementById('field-image').value = '';

  /* Care guide fields (may be null if not yet written) */
  document.getElementById('field-care-planting').value    = plant.careGuide?.planting    || '';
  document.getElementById('field-care-watering').value    = plant.careGuide?.watering    || '';
  document.getElementById('field-care-pruning').value     = plant.careGuide?.pruning     || '';
  document.getElementById('field-care-fertilizing').value = plant.careGuide?.fertilizing || '';

  document.getElementById('drawer-title').textContent = 'Edit Plant';
  document.getElementById('drawer-sub').textContent   = plant.localName || '';
  document.getElementById('save-label').textContent   = 'Update Plant';
  openDrawer();
}

function openDrawer() {
  document.getElementById('adm-drawer').classList.add('active');
  document.getElementById('drawer-backdrop').classList.add('active');
  document.body.style.overflow = 'hidden';
}

function closeDrawer() {
  document.getElementById('adm-drawer').classList.remove('active');
  document.getElementById('drawer-backdrop').classList.remove('active');
  document.body.style.overflow = '';
}

/* ── Submit form (CHANGE 3: replaced with FormData version) ── */
async function submitForm(e) {
  e.preventDefault();

  const id   = document.getElementById('field-id').value;
  const tags = [...document.querySelectorAll("input[name='tags']:checked")]
    .map(cb => cb.value);

  if (tags.length === 0) {
    showToast('Please select at least one tag.', true);
    return;
  }

  const uses = document.getElementById('field-uses').value
    .split('\n').map(u => u.trim()).filter(u => u !== '');

  /* Parse also_known and regions into arrays then JSON-stringify,
     matching exactly what the PHP UPDATE query expects. */
  const alsoKnown = document.getElementById('field-also-known').value
    .split(',').map(s => s.trim()).filter(Boolean);
  const regions = document.getElementById('field-regions').value
    .split(',').map(s => s.trim()).filter(Boolean);

  const action = id ? 'update' : 'add';

  /* Use FormData so the image file can be included */
  const formData = new FormData();
  formData.append('action', action);
  formData.append('id',     id); /* always send — PHP needs it even for 'add' safety check */
  formData.append('local_name',      document.getElementById('field-local-name').value.trim());
  formData.append('sci_name',        document.getElementById('field-sci-name').value.trim());
  formData.append('family',          document.getElementById('field-family').value.trim());
  formData.append('also_known',      alsoKnown.join(', '));
  formData.append('emoji',           document.getElementById('field-emoji').value.trim());
  formData.append('tags',            tags.join(','));
  formData.append('description',     document.getElementById('field-description').value.trim());
  formData.append('uses',            JSON.stringify(uses));
  formData.append('care_water',      document.getElementById('field-water').value.trim());
  formData.append('care_light',      document.getElementById('field-light').value.trim());
  formData.append('care_soil',       document.getElementById('field-soil').value.trim());
  formData.append('care_growth',     document.getElementById('field-growth').value.trim());
  formData.append('care_difficulty', document.getElementById('field-difficulty').value);
  formData.append('warnings',        document.getElementById('field-warnings').value.trim());
  formData.append('regions',         regions.join(', '));
  formData.append('height',          document.getElementById('field-height').value.trim());
  formData.append('lifespan',        document.getElementById('field-lifespan').value.trim());
  formData.append('flower_color',    document.getElementById('field-flower-color').value.trim());
  formData.append('harvest_time',    document.getElementById('field-harvest-time').value.trim());
  formData.append('care_planting',   document.getElementById('field-care-planting').value.trim());
  formData.append('care_watering',   document.getElementById('field-care-watering').value.trim());
  formData.append('care_pruning',    document.getElementById('field-care-pruning').value.trim());
  formData.append('care_fertilizing',document.getElementById('field-care-fertilizing').value.trim());

  /* Append image file only if one was selected */
  const imageFile = document.getElementById('field-image').files[0];
  if (imageFile) {
    formData.append('image', imageFile);
  }

  const saveBtn  = document.querySelector('.adm-drawer-actions .adm-btn-primary');
  const origHTML = saveBtn.innerHTML;
  saveBtn.innerHTML = '<span class="adm-spinner" style="border-color:#fff3;border-top-color:#fff"></span> Saving…';
  saveBtn.disabled  = true;

  try {
    /* NOTE: Do NOT set Content-Type — browser sets it automatically with the correct boundary.
       action is now in the FormData body, NOT just the query string. */
    const res  = await fetch(`admin_api.php?action=${action}`, { method: 'POST', body: formData });
    const data = await res.json();

    if (data.success) {
      showToast(id ? 'Plant updated successfully!' : 'Plant added successfully!');
      closeDrawer();
      loadPlants();
    } else {
      showToast('Error: ' + (data.error || 'Something went wrong.'), true);
    }
  } catch (err) {
    showToast('Could not connect to the database.', true);
  } finally {
    saveBtn.innerHTML = origHTML;
    saveBtn.disabled  = false;
  }
}

/* ── Delete (unchanged — still uses JSON, no file involved) ── */
function openDeleteConfirm(id, name) {
  deleteTargetId = id;
  document.getElementById('confirm-msg').textContent =
    `"${name}" will be permanently removed from the database.`;
  document.getElementById('confirm-modal').classList.add('active');
}

function closeConfirm() {
  document.getElementById('confirm-modal').classList.remove('active');
  deleteTargetId = null;
}

async function confirmDelete() {
  if (!deleteTargetId) return;
  try {
    /* Send as FormData — admin_api.php reads $_POST, not php://input,
       so the old JSON body was silently ignored and delete never fired. */
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id',     deleteTargetId);

    const res  = await fetch('admin_api.php?action=delete', { method: 'POST', body: fd });
    const data = await res.json();
    if (data.success) {
      closeConfirm();
      showToast('Plant deleted.');
      loadPlants();
    } else {
      throw new Error(data.error || data.message || 'Delete failed');
    }
  } catch (err) {
    showToast('Error: ' + err.message, true);
  }
}

/* ── Toast ── */
function showToast(msg, isError = false) {
  const t = document.getElementById('toast');
  t.textContent    = msg;
  t.style.background = isError ? '#3e1a1a' : '#1a2e1a';
  t.style.color      = isError ? '#ef9a9a' : '#7ed87f';
  t.style.display    = 'block';
  setTimeout(() => { t.style.display = 'none'; }, 3000);
}