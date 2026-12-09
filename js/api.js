const API_BASE = 'http://localhost/cica/api';

async function apiFetch(path, options = {}) {
  const res = await fetch(API_BASE + path, {
    credentials: 'include',
  headers: { Accept: 'application/json', ...(options.headers || {}) },
    ...options,
  });
  const text = await res.text();
  let data = {};
  try {
    data = text ? JSON.parse(text) : {};
  } catch {
    data = { hiba: text || 'Ismeretlen hiba' };
  }
  if (!res.ok) {
    throw new Error(data.hiba || res.statusText);
  }
  return data;
}

function buildQuery(params) {
  const q = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== '' && v !== null && v !== undefined && v !== false) {
      q.set(k, v);
    }
  });
  const s = q.toString();
  return s ? '?' + s : '';
}

window.MenhelyApi = { API_BASE, apiFetch, buildQuery };