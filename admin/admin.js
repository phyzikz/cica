const api = window.MenhelyApi;

const loginView = document.getElementById('loginView');
const appView = document.getElementById('appView');
const animalModal = new bootstrap.Modal('#animalModal');
let editingId = null;
let currentPhotos = [];
let pendingPhotos = [];
let dragPhotoId = null;

const allapotOptions = [
  ['orokbefogadhato', 'Örökbefogadható'],
  ['van_jelolt', 'Van gazdi jelölt'],
  ['gazdisodott', 'Gazdisodott'],
  ['ideiglenes', 'Ideiglenes'],
  ['karanten', 'Karantén'],
];

function animalFormHtml(data = {}) {
  return `
    <div class="col-md-6"><label class="form-label">Név</label><input name="nev" class="form-control" required value="${data.nev || ''}" /></div>
    <div class="col-md-3"><label class="form-label">Faj</label><select name="faj" class="form-select"><option value="0" ${data.faj == 0 ? 'selected' : ''}>Macska</option><option value="1" ${data.faj == 1 ? 'selected' : ''}>Kutya</option></select></div>
    <div class="col-md-3"><label class="form-label">Nem</label><select name="nem" class="form-select">
      <option value="him">Hím</option><option value="nosteny">Nőstény</option>
      <option value="ivartalan_him">Iv. hím</option><option value="ivartalan_nosteny">Iv. nőstény</option>
    </select></div>
    <div class="col-md-4"><label class="form-label">Kor egység</label><select id="korEgyseg" class="form-select"><option value="honap">Hónap</option><option value="ev">Év</option></select></div>
    <div class="col-md-4"><label class="form-label">Kor érték (0 = ismeretlen)</label><input type="number" min="0" id="korErtek" class="form-control" value="0" /></div>
    <input type="hidden" name="kor_honap" id="korHonap" value="${data.kor_honap || 0}" />
    <div class="col-md-4"><label class="form-label">Állapot</label><select name="allapot" class="form-select">${allapotOptions.map(([v,t]) => `<option value="${v}">${t}</option>`).join('')}</select></div>
    <div class="col-md-4"><label class="form-label">Chipszám</label><input name="chipszam" class="form-control" value="${data.chipszam || ''}" /></div>
    <div class="col-md-4"><label class="form-label">Oltási könyv</label><input name="oltasi_konyv" class="form-control" value="${data.oltasi_konyv || ''}" /></div>
    <div class="col-md-4"><label class="form-label">Törzskönyv</label><input name="torzskonyv" class="form-control" value="${data.torzskonyv || ''}" /></div>
    <div class="col-md-6"><label class="form-label">Fajta (üres = keverék)</label><input name="fajta" class="form-control" value="${data.fajta || ''}" /></div>
    <div class="col-12"><label class="form-label">Egészség (üres = egészséges)</label><textarea name="egeszseg" class="form-control" rows="2">${data.egeszseg || ''}</textarea></div>
    <div class="col-12"><label class="form-label">Jellem (max 200)</label><input name="jellem" maxlength="200" class="form-control" value="${data.jellem || ''}" /></div>
    <div class="col-12"><label class="form-label">Egyéb</label><textarea name="egyeb" class="form-control" rows="2">${data.egyeb || ''}</textarea></div>`;
}

function korToForm(honap) {
  const ev = document.getElementById('korErtek');
  const eg = document.getElementById('korEgyseg');
  const hidden = document.getElementById('korHonap');
  honap = parseInt(honap, 10) || 0;
  hidden.value = honap;
  if (honap >= 12 && honap % 12 === 0) {
    eg.value = 'ev';
    ev.value = honap / 12;
  } else {
    eg.value = 'honap';
    ev.value = honap;
  }
}

function syncKorHidden() {
  const val = parseInt(document.getElementById('korErtek').value, 10) || 0;
  const eg = document.getElementById('korEgyseg').value;
  document.getElementById('korHonap').value = val === 0 ? 0 : eg === 'ev' ? val * 12 : val;
}

function formToObject(form) {
  syncKorHidden();
  const fd = new FormData(form);
  const o = Object.fromEntries(fd.entries());
  o.faj = parseInt(o.faj, 10);
  o.kor_honap = parseInt(o.kor_honap, 10) || 0;
  ['egeszseg', 'jellem', 'egyeb', 'fajta', 'chipszam', 'oltasi_konyv', 'torzskonyv'].forEach((k) => {
    if (o[k] === '') o[k] = null;
  });
  return o;
}

async function requireSession() {
  const s = await api.apiFetch('/session');
  if (!s.bejelentkezve) return false;
  loginView.classList.add('d-none');
  appView.classList.remove('d-none');
  await loadAnimals();
  await loadShelterForm();
  return true;
}

document.getElementById('loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  document.getElementById('loginErr').textContent = '';
  try {
    await api.apiFetch('/belepes', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ nev: document.getElementById('user').value, jelszo: document.getElementById('pass').value }),
    });
    await requireSession();
  } catch (err) {
    document.getElementById('loginErr').textContent = err.message;
  }
});

document.getElementById('logoutBtn').addEventListener('click', async (e) => {
  e.preventDefault();
  await api.apiFetch('/kilepes', { method: 'POST' });
  location.reload();
});

function showTab(tab) {
  document.getElementById('animalsTab').classList.toggle('d-none', tab !== 'animals');
  document.getElementById('shelterTab').classList.toggle('d-none', tab !== 'shelter');
  document.getElementById('apiTab').classList.toggle('d-none', tab !== 'api');
  document.querySelectorAll('.admin-sidebar .nav-link').forEach((link) => {
    link.classList.toggle('active', link.dataset.tab === tab);
  });
}

document.querySelectorAll('[data-tab]').forEach((el) => {
  el.addEventListener('click', (e) => {
    e.preventDefault();
    showTab(el.dataset.tab);
  });
});

function showToast(message, success) {
  const toast = document.getElementById('appToast');
  toast.classList.remove('text-bg-success', 'text-bg-warning');
  toast.classList.add(success ? 'text-bg-success' : 'text-bg-warning');
  document.getElementById('appToastBody').textContent = message;
  bootstrap.Toast.getOrCreateInstance(toast, { delay: 4000 }).show();
}

async function loadAnimals() {
  const data = await api.apiFetch('/allatok' + api.buildQuery({ minden: 1 }));
  document.getElementById('animalTable').innerHTML = data.allatok.map((a) => `
    <tr>
      <td>${a.id}</td><td>${a.nev}</td><td>${a.faj_szoveg}</td><td>${a.allapot}</td><td>${a.kor_szoveg}</td>
      <td class="text-nowrap">
        <button class="btn btn-sm btn-outline-light" data-edit="${a.id}">Szerk.</button>
        <button class="btn btn-sm btn-outline-danger" data-del="${a.id}">Törlés</button>
      </td>
    </tr>`).join('');
}

document.getElementById('animalTable').addEventListener('click', async (e) => {
  const edit = e.target.closest('[data-edit]');
  const del = e.target.closest('[data-del]');
  if (edit) openAnimalModal(parseInt(edit.dataset.edit, 10));
  if (del && confirm('Biztosan törlöd?')) {
    await api.apiFetch('/allatok/' + del.dataset.del, { method: 'DELETE' });
    await loadAnimals();
  }
});

document.getElementById('newAnimalBtn').addEventListener('click', () => openAnimalModal(null));

async function openAnimalModal(id) {
  editingId = id;
  clearPendingPhotos();
  const form = document.getElementById('animalForm');
  let data = {};
  currentPhotos = [];
  document.getElementById('photoError').textContent = '';
  if (id) {
    data = await api.apiFetch('/allatok/' + id);
    currentPhotos = data.kepek || [];
    document.getElementById('animalModalTitle').textContent = 'Szerkesztés: ' + data.nev;
  } else {
    document.getElementById('animalModalTitle').textContent = 'Új állat';
  }
  form.innerHTML = animalFormHtml(data);
  if (id) {
    form.querySelector('[name=nem]').value = data.nem;
    form.querySelector('[name=allapot]').value = data.allapot;
    korToForm(data.kor_honap);
  }
  bindKorHandlers();
  renderPhotos();
  animalModal.show();
}

function bindKorHandlers() {
  document.getElementById('korErtek')?.addEventListener('input', syncKorHidden);
  document.getElementById('korEgyseg')?.addEventListener('change', syncKorHidden);
}

function clearPendingPhotos() {
  pendingPhotos.forEach((photo) => URL.revokeObjectURL(photo.url));
  pendingPhotos = [];
}

function photoTotal() {
  return currentPhotos.length + pendingPhotos.length;
}

function showPhotoError(message) {
  document.getElementById('photoError').textContent = message || '';
}

function renderPhotos() {
  const box = document.getElementById('photoList');
  const saved = currentPhotos.map((photo) => ({
    kind: 'saved',
    id: String(photo.id),
    url: photo.url,
  }));
  const queued = pendingPhotos.map((photo) => ({
    kind: 'pending',
    id: photo.localId,
    url: photo.url,
  }));
  const items = saved.concat(queued);
  document.getElementById('photoEmpty').classList.toggle('d-none', items.length > 0);
  document.getElementById('photoCount').textContent = photoTotal() + ' / 5';
  box.innerHTML = items.map((item, index) => `
    <div class="photo-row d-flex align-items-center gap-2 mb-2 border border-secondary rounded p-2" draggable="true" data-photo-id="${item.id}" data-kind="${item.kind}">
      <i class="bi bi-grip-vertical text-secondary" aria-hidden="true"></i>
      <img src="${item.url}" height="48" alt="" />
      <span class="small text-secondary">${index + 1}.</span>
      <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-rm="${item.id}" data-kind="${item.kind}">Törlés</button>
    </div>`).join('');
}

async function refreshSavedPhotos() {
  const fresh = await api.apiFetch('/allatok/' + editingId);
  currentPhotos = fresh.kepek || [];
  renderPhotos();
}

async function uploadSavedFile(file) {
  const body = new FormData();
  body.append('kep', file);
  const response = await fetch(api.API_BASE + '/allatok/' + editingId + '/kepek', {
    method: 'POST',
    credentials: 'include',
    body,
  });
  const data = await response.json();
  if (!response.ok) {
    throw new Error(data.hiba || 'A kép feltöltése sikertelen.');
  }
}

async function acceptFiles(fileList) {
  showPhotoError('');
  const files = Array.from(fileList || []).filter((file) => file.type === 'image/jpeg' || file.type === 'image/png');
  if (!files.length) {
    showPhotoError('Csak JPG és PNG tölthető fel.');
    return;
  }
  for (const file of files) {
    if (photoTotal() >= 5) {
      showPhotoError('Egy állathoz legfeljebb 5 kép tölthető fel.');
      break;
    }
    if (!editingId) {
      pendingPhotos.push({
        localId: 'p' + Date.now() + Math.random().toString(16).slice(2),
        file,
        url: URL.createObjectURL(file),
      });
      renderPhotos();
      continue;
    }
    try {
      await uploadSavedFile(file);
      await refreshSavedPhotos();
    } catch (error) {
      showPhotoError(error.message);
      break;
    }
  }
}

async function persistOrder(ids) {
  await api.apiFetch('/allatok/' + editingId + '/kepek/sorrend', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ sorrend: ids.map((id) => parseInt(id, 10)) }),
  });
  await refreshSavedPhotos();
}

document.getElementById('photoList').addEventListener('click', async (event) => {
  const remove = event.target.closest('[data-rm]');
  if (!remove) return;
  event.stopPropagation();
  showPhotoError('');
  if (remove.dataset.kind === 'pending') {
    const index = pendingPhotos.findIndex((photo) => photo.localId === remove.dataset.rm);
    if (index >= 0) {
      URL.revokeObjectURL(pendingPhotos[index].url);
      pendingPhotos.splice(index, 1);
    }
    renderPhotos();
    return;
  }
  await api.apiFetch('/kepek/' + remove.dataset.rm, { method: 'DELETE' });
  await refreshSavedPhotos();
});

document.getElementById('photoList').addEventListener('dragstart', (event) => {
  const row = event.target.closest('[data-photo-id]');
  if (!row) return;
  dragPhotoId = row.dataset.photoId;
  row.classList.add('is-dragging');
  event.dataTransfer.effectAllowed = 'move';
});

document.getElementById('photoList').addEventListener('dragend', (event) => {
  const row = event.target.closest('[data-photo-id]');
  if (row) row.classList.remove('is-dragging');
  dragPhotoId = null;
});

document.getElementById('photoList').addEventListener('dragover', (event) => {
  const row = event.target.closest('[data-photo-id]');
  if (!row || !dragPhotoId || row.dataset.photoId === dragPhotoId) return;
  event.preventDefault();
});

document.getElementById('photoList').addEventListener('drop', async (event) => {
  const row = event.target.closest('[data-photo-id]');
  if (!row || !dragPhotoId || row.dataset.photoId === dragPhotoId) return;
  event.preventDefault();
  event.stopPropagation();
  const kind = row.dataset.kind;
  if (kind === 'pending') {
    const from = pendingPhotos.findIndex((photo) => photo.localId === dragPhotoId);
    const to = pendingPhotos.findIndex((photo) => photo.localId === row.dataset.photoId);
    if (from < 0 || to < 0) return;
    const [moved] = pendingPhotos.splice(from, 1);
    pendingPhotos.splice(to, 0, moved);
    renderPhotos();
    return;
  }
  const ids = currentPhotos.map((photo) => String(photo.id));
  const from = ids.indexOf(dragPhotoId);
  const to = ids.indexOf(row.dataset.photoId);
  if (from < 0 || to < 0) return;
  const [moved] = ids.splice(from, 1);
  ids.splice(to, 0, moved);
  try {
    await persistOrder(ids);
  } catch (error) {
    showPhotoError(error.message);
  }
});

const photoDrop = document.getElementById('photoDrop');
const photoInput = document.getElementById('photoInput');

photoDrop.addEventListener('click', (event) => {
  if (event.target.closest('button, .photo-row')) return;
  photoInput.click();
});

photoDrop.addEventListener('dragover', (event) => {
  if (![...event.dataTransfer.types].includes('Files')) return;
  event.preventDefault();
  photoDrop.classList.add('is-over');
});

photoDrop.addEventListener('dragleave', () => photoDrop.classList.remove('is-over'));

photoDrop.addEventListener('drop', async (event) => {
  if (![...event.dataTransfer.types].includes('Files')) return;
  event.preventDefault();
  photoDrop.classList.remove('is-over');
  await acceptFiles(event.dataTransfer.files);
});

photoInput.addEventListener('change', async (event) => {
  await acceptFiles(event.target.files);
  event.target.value = '';
});

document.getElementById('saveAnimalBtn').addEventListener('click', async () => {
  const form = document.getElementById('animalForm');
  const payload = formToObject(form);
  const isNew = !editingId;
  if (!payload.nev) {
    showToast('A név kötelező, az állat nem került mentésre.', false);
    return;
  }
  try {
    if (editingId) {
      await api.apiFetch('/allatok/' + editingId, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
    } else {
      const created = await api.apiFetch('/allatok', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
      editingId = created.id;
    }
    while (pendingPhotos.length) {
      if (currentPhotos.length >= 5) {
        throw new Error('Egy állathoz legfeljebb 5 kép tölthető fel.');
      }
      await uploadSavedFile(pendingPhotos[0].file);
      URL.revokeObjectURL(pendingPhotos[0].url);
      pendingPhotos.shift();
      await refreshSavedPhotos();
    }
    await loadAnimals();
    animalModal.hide();
    showToast(isNew ? 'Az új állat rögzítése sikerült.' : 'Az állat módosítása sikerült.', true);
  } catch (error) {
    showToast(error.message || 'A mentés nem sikerült.', false);
  }
});

async function loadShelterForm() {
  const m = await api.apiFetch('/menhely');
  document.getElementById('shelterForm').innerHTML = `
    <div class="col-12"><label class="form-label">Név</label><input name="nev" class="form-control" value="${m.nev}" /></div>
    <div class="col-md-4"><label class="form-label">Ir.sz.</label><input name="iranyitoszam" class="form-control" value="${m.iranyitoszam}" /></div>
    <div class="col-md-8"><label class="form-label">Város</label><input name="varos" class="form-control" value="${m.varos}" /></div>
    <div class="col-md-8"><label class="form-label">Utca</label><input name="utca" class="form-control" value="${m.utca}" /></div>
    <div class="col-md-4"><label class="form-label">Házszám</label><input name="hazszam" class="form-control" value="${m.hazszam}" /></div>
    <div class="col-md-6"><label class="form-label">Email</label><input name="email" class="form-control" value="${m.email}" /></div>
    <div class="col-md-6"><label class="form-label">Telefon</label><input name="telefon" class="form-control" value="${m.telefon}" /></div>
    <div class="col-12"><button class="btn btn-success" type="submit">Mentés</button></div>`;
}

document.getElementById('shelterForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const payload = Object.fromEntries(new FormData(e.target).entries());
  await api.apiFetch('/menhely', { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
  alert('Mentve.');
});

document.getElementById('loadManualBtn').addEventListener('click', async () => {
  const host = document.getElementById('manualHost');
  if (host.dataset.loaded === '1') return;
  const button = document.getElementById('loadManualBtn');
  button.disabled = true;
  try {
    const response = await fetch('kezikonyv.html');
    if (!response.ok) throw new Error('A kézikönyv nem tölthető be.');
    host.innerHTML = await response.text();
    host.dataset.loaded = '1';
    button.classList.add('d-none');
  } catch (error) {
    showToast(error.message, false);
    button.disabled = false;
  }
});

document.getElementById('manualHost').addEventListener('click', async (event) => {
  const button = event.target.closest('[data-copy]');
  if (!button) return;
  const code = button.parentElement.querySelector('pre').innerText;
  await navigator.clipboard.writeText(code);
  button.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i>';
  setTimeout(() => {
    button.innerHTML = '<i class="bi bi-clipboard" aria-hidden="true"></i>';
  }, 1500);
});

document.getElementById('loadManualBtn').addEventListener('click', async () => {
  const host = document.getElementById('manualHost');
  if (host.dataset.loaded === '1') {
    return;
  }
  const button = document.getElementById('loadManualBtn');
  button.disabled = true;
  try {
    const response = await fetch('kezikonyv.html');
    if (!response.ok) {
      throw new Error('A kézikönyv nem tölthető be.');
    }
    host.innerHTML = await response.text();
    host.dataset.loaded = '1';
  } catch (error) {
    showToast(error.message, false);
    button.disabled = false;
  }
});

document.getElementById('manualHost').addEventListener('click', async (event) => {
  const button = event.target.closest('[data-copy]');
  if (!button) {
    return;
  }
  const code = button.parentElement.querySelector('pre').innerText;
  await navigator.clipboard.writeText(code);
  const icon = button.querySelector('i');
  icon.className = 'bi bi-clipboard-check';
  setTimeout(() => {
    icon.className = 'bi bi-clipboard';
  }, 1200);
});

requireSession().catch(() => {});