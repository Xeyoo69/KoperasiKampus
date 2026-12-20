'use strict';
/* Tampilan Koperasi Kampus. Semua teks dari server disisipkan dengan textContent (aman dari XSS). */

const API = 'api/';
const $ = (s, r = document) => r.querySelector(s);
const rp = n => 'Rp' + Number(n).toLocaleString('id-ID');

function el(tag, attrs = {}, ...kids) {
  const e = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (k === 'class') e.className = v;
    else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (v === true) e.setAttribute(k, '');
    else if (v !== false && v != null) e.setAttribute(k, v);
  }
  for (const kid of kids.flat()) if (kid != null) e.append(kid.nodeType ? kid : document.createTextNode(String(kid)));
  return e;
}
function fill(node, ...kids) { node.replaceChildren(...kids.flat().filter(k => k != null)); }

function toast(msg, galat = false) {
  const t = el('div', { class: galat ? 'galat' : '' }, msg);
  $('#toast').append(t);
  setTimeout(() => t.remove(), galat ? 7000 : 3500);
}

async function api(path, { method = 'GET', body } = {}) {
  let res;
  try {
    res = await fetch(API + path, {
      method, credentials: 'same-origin',
      headers: body !== undefined ? { 'Content-Type': 'application/json' } : {},
      body: body !== undefined ? JSON.stringify(body) : undefined,
    });
  } catch (e) {
    throw { kode: 'jaringan', pesan: 'Tidak bisa menghubungi server. Pastikan Apache dan MySQL menyala.' };
  }
  let j = null;
  try { j = await res.json(); } catch (e) { /* bukan JSON */ }
  if (!j) throw { kode: 'respons_aneh', pesan: 'Server memberi jawaban yang tidak dikenal (HTTP ' + res.status + ').' };
  if (!j.ok) {
    if (res.status === 401 && j.error.kode === 'belum_login') showLogin();
    throw j.error;
  }
  return j.data;
}
function galatTeks(e) {
  let t = e.pesan || 'Terjadi galat.';
  if (e.detail && typeof e.detail === 'object') {
    const d = Object.values(e.detail).filter(x => typeof x === 'string');
    if (d.length) t += ' ' + d.join(' ');
  }
  return t;
}
const gagal = e => toast(galatTeks(e), true);

// ------------------------------------------------------------ Navigasi
let user = null;
const TABS = ['kasir', 'barang', 'hampir', 'transaksi'];
function show(view) {
  for (const v of ['login', ...TABS, 'riwayat']) $('#v-' + v).hidden = v !== view;
  document.querySelectorAll('#nav button').forEach(b => b.classList.toggle('aktif', b.dataset.tab === view));
}
function showLogin() { user = null; $('#bar').hidden = true; show('login'); }
function openTab(t) {
  show(t);
  ({ kasir: loadKasir, barang: loadBarang, hampir: loadHampir, transaksi: loadTransaksi })[t]();
}
document.querySelectorAll('#nav button').forEach(b => b.addEventListener('click', () => openTab(b.dataset.tab)));

// ------------------------------------------------------------ Login
$('#f-login').addEventListener('submit', async ev => {
  ev.preventDefault();
  const f = new FormData(ev.target);
  try {
    user = await api('login.php', { method: 'POST', body: { username: f.get('username'), password: f.get('password') } });
    ev.target.reset();
    enter();
  } catch (e) { gagal(e); }
});
$('#btn-keluar').addEventListener('click', async () => {
  try { await api('logout.php', { method: 'POST' }); } catch (e) { /* abaikan */ }
  cart.clear(); showLogin();
});
function enter() {
  $('#bar').hidden = false;
  $('#user').textContent = user.nama + ' (' + user.role + ')';
  openTab('kasir');
}

// ------------------------------------------------------------ Tabel barang (dipakai di beberapa tab)
function badgeStok(b) {
  if (b.habis) return el('span', { class: 'lencana habis' }, 'Habis');
  if (b.hampir_habis) return el('span', { class: 'lencana hampir' }, 'Hampir habis');
  return el('span', { class: 'lencana ok' }, 'Tersedia');
}
function tabel(heads, rows, rowClass) {
  if (!rows.length) return el('div', { class: 'kosong' }, 'Tidak ada data.');
  return el('table', {},
    el('thead', {}, el('tr', {}, heads.map(h => el('th', { class: h.startsWith('#') ? 'angka' : '' }, h.replace(/^#/, ''))))),
    el('tbody', {}, rows.map(r => el('tr', { class: rowClass ? rowClass(r) : '' }, r.cells.map((c, i) =>
      el('td', { class: heads[i].startsWith('#') ? 'angka' : '' }, c))))));
}

// ------------------------------------------------------------ KASIR
const cart = new Map(); // barang_id -> {barang, jumlah}
let kasirBarang = [];
let tmr;
const debounce = fn => () => { clearTimeout(tmr); tmr = setTimeout(fn, 250); };

async function loadKasir() {
  const p = new URLSearchParams();
  if ($('#k-q').value.trim()) p.set('q', $('#k-q').value.trim());
  if ($('#k-kat').value.trim()) p.set('kategori', $('#k-kat').value.trim());
  try { kasirBarang = await api('barang.php?' + p); } catch (e) { return gagal(e); }
  renderKasirList(); renderCart();
}
function renderKasirList() {
  const rows = kasirBarang.map(b => ({
    b, cells: [
      b.nama, b.kategori, rp(b.harga), b.stok, badgeStok(b),
      el('button', { class: 'kecil', disabled: !b.bisa_dijual, onclick: () => addCart(b, 1) }, 'Tambah'),
      el('button', { class: 'kecil sekunder', onclick: () => bukaRiwayat(b.id) }, 'Riwayat'),
    ]
  }));
  fill($('#k-list'), tabel(['Nama', 'Kategori', '#Harga', '#Stok', 'Status', '', ''], rows, r => r.b.habis ? 'habis' : ''));
}
function addCart(b, n) {
  if (!b.bisa_dijual) return toast(b.nama + ' habis, tidak bisa dijual.', true);
  const cur = cart.get(b.id);
  const jumlah = Math.min(b.stok, (cur ? cur.jumlah : 0) + n);
  if (cur && cur.jumlah + n > b.stok) toast('Jumlah dibatasi sesuai stok (' + b.stok + ').', true);
  cart.set(b.id, { barang: b, jumlah });
  renderCart();
}
function renderCart() {
  const box = $('#k-cart');
  if (!cart.size) { fill(box, el('div', { class: 'kosong' }, 'Keranjang kosong.')); $('#k-simpan').disabled = true; return; }
  let total = 0;
  const rows = [...cart.values()].map(({ barang: b, jumlah }) => {
    total += b.harga * jumlah;
    const inp = el('input', { class: 'qty', type: 'number', min: 1, max: b.stok, step: 1, value: jumlah });
    inp.addEventListener('change', () => {
      let v = parseInt(inp.value, 10);
      if (!Number.isInteger(v) || v < 1) v = 1;
      if (v > b.stok) { v = b.stok; toast('Jumlah dibatasi sesuai stok (' + b.stok + ').', true); }
      cart.set(b.id, { barang: b, jumlah: v }); renderCart();
    });
    return { cells: [b.nama, rp(b.harga), inp, rp(b.harga * jumlah), el('button', { class: 'kecil bahaya', onclick: () => { cart.delete(b.id); renderCart(); } }, 'Hapus')] };
  });
  fill(box, tabel(['Barang', '#Harga', 'Jumlah', '#Subtotal', ''], rows), el('div', { class: 'total' }, 'Total: ' + rp(total)));
  $('#k-simpan').disabled = false;
}
$('#k-q').addEventListener('input', debounce(loadKasir));
$('#k-kat').addEventListener('input', debounce(loadKasir));
$('#k-simpan').addEventListener('click', async () => {
  if (!cart.size) return;
  const items = [...cart.values()].map(c => ({ barang_id: c.barang.id, jumlah: c.jumlah }));
  try {
    const t = await api('transaksi.php', { method: 'POST', body: { items, catatan: $('#k-catatan').value } });
    toast('Tersimpan: ' + t.kode + ' (' + rp(t.total) + '). Stok berkurang otomatis.');
    cart.clear(); $('#k-catatan').value = ''; fill($('#ai-hasil'));
    loadKasir();
  } catch (e) { gagal(e); loadKasir(); }
});

// Saran AI
$('#ai-btn').addEventListener('click', async () => {
  const kebutuhan = $('#ai-keb').value.trim();
  const uang = $('#ai-uang').value.trim();
  const out = $('#ai-hasil');
  if (kebutuhan.length < 3) return toast('Tulis kebutuhan pembeli dulu.', true);
  if (!/^\d+$/.test(uang) || Number(uang) < 1) return toast('Uang pembeli harus bilangan bulat (rupiah).', true);
  const btn = $('#ai-btn');
  btn.disabled = true; btn.textContent = 'Meminta saran...';
  fill(out);
  try {
    const d = await api('rekomendasi.php', { method: 'POST', body: { kebutuhan, uang: Number(uang) } });
    const rows = d.saran.map(s => ({ cells: [s.nama, rp(s.harga), s.jumlah, rp(s.subtotal), s.alasan || '-'] }));
    const altRows = (d.alternatif || []).map(a => ({ cells: [a.nama, rp(a.harga), a.jumlah, rp(a.subtotal), el('strong', {}, 'Kurang ' + rp(a.kekurangan)), a.alasan || '-'] }));
    const box = el('div', { class: 'kotak-info' },
      d.ringkasan ? el('p', {}, d.ringkasan) : null,
      d.saran.length ? tabel(['Barang', '#Harga', '#Jml', '#Subtotal', 'Alasan'], rows) : el('p', {}, 'Belum ada barang yang cukup dengan uang pembeli.'),
      d.saran.length ? el('div', { class: 'total' }, 'Total ' + rp(d.total) + ' dari ' + rp(d.uang) + ' (sisa ' + rp(d.sisa_uang) + ')') : null,
      altRows.length ? el('h3', {}, 'Alternatif (uang kurang)') : null,
      altRows.length ? tabel(['Barang', '#Harga', '#Jml', '#Subtotal', '#Kekurangan', 'Alasan'], altRows) : null,
      d.catatan.length ? el('p', { class: 'redup' }, d.catatan.join(' ')) : null,
      el('p', { class: 'redup' }, d.pesan),
      d.saran.length ? el('button', { onclick: () => terapkanSaran(d.saran) }, 'Masukkan ke keranjang') : null);
    fill(out, box);
  } catch (e) {
    fill(out, el('div', { class: 'kotak-galat' }, galatTeks(e)));
  } finally { btn.disabled = false; btn.textContent = 'Minta saran'; }
});
async function terapkanSaran(saran) {
  await loadKasir();
  for (const s of saran) {
    const b = kasirBarang.find(x => x.id === s.barang_id) || (await api('barang.php?id=' + s.barang_id));
    if (b.bisa_dijual) cart.set(b.id, { barang: b, jumlah: Math.min(s.jumlah, b.stok) });
  }
  renderCart();
  toast('Saran dimasukkan ke keranjang. Silakan ubah bila perlu sebelum dijual.');
}

// ------------------------------------------------------------ BARANG (kelola)
let editing = null;
async function loadBarang() {
  const p = new URLSearchParams();
  if ($('#b-q').value.trim()) p.set('q', $('#b-q').value.trim());
  if ($('#b-kat').value.trim()) p.set('kategori', $('#b-kat').value.trim());
  try {
    const [list, kats] = await Promise.all([api('barang.php?' + p), api('kategori.php')]);
    fill($('#dl-kat'), kats.map(k => el('option', { value: k.nama })));
    const rows = list.map(b => ({
      b, cells: [b.nama, b.kategori, rp(b.harga), b.stok, b.batas_minimum, badgeStok(b),
        el('span', { class: 'baris' },
          el('button', { class: 'kecil sekunder', onclick: () => mulaiUbah(b) }, 'Ubah'),
          el('button', { class: 'kecil sekunder', onclick: () => bukaRiwayat(b.id) }, 'Riwayat'),
          el('button', { class: 'kecil bahaya', onclick: () => hapusBarang(b) }, 'Hapus'))]
    }));
    fill($('#b-list'), tabel(['Nama', 'Kategori', '#Harga', '#Stok', '#Batas min.', 'Status', ''], rows, r => r.b.habis ? 'habis' : ''));
  } catch (e) { gagal(e); }
}
function mulaiUbah(b) {
  editing = b.id;
  const f = $('#f-barang');
  f.id.value = b.id; f.nama.value = b.nama; f.kategori.value = b.kategori;
  f.harga.value = b.harga; f.stok.value = b.stok; f.batas_minimum.value = b.batas_minimum;
  $('#b-judul').textContent = 'Ubah barang: ' + b.nama; $('#b-batal').hidden = false;
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
function resetFormBarang() {
  editing = null; $('#f-barang').reset(); $('#f-barang').batas_minimum.value = 5;
  $('#b-judul').textContent = 'Tambah barang'; $('#b-batal').hidden = true;
}
$('#b-batal').addEventListener('click', resetFormBarang);
$('#f-barang').addEventListener('submit', async ev => {
  ev.preventDefault();
  const f = ev.target;
  const body = { nama: f.nama.value, kategori: f.kategori.value, harga: f.harga.value, stok: f.stok.value, batas_minimum: f.batas_minimum.value };
  try {
    if (editing) await api('barang.php?id=' + editing, { method: 'PATCH', body });
    else await api('barang.php', { method: 'POST', body });
    toast(editing ? 'Barang diubah.' : 'Barang ditambahkan.');
    resetFormBarang(); loadBarang();
  } catch (e) { gagal(e); }
});
async function hapusBarang(b) {
  if (!confirm('Hapus barang "' + b.nama + '"?')) return;
  try { await api('barang.php?id=' + b.id, { method: 'DELETE' }); toast('Barang dihapus.'); loadBarang(); } catch (e) { gagal(e); }
}
$('#b-q').addEventListener('input', debounce(loadBarang));
$('#b-kat').addEventListener('input', debounce(loadBarang));

// ------------------------------------------------------------ HAMPIR HABIS
async function loadHampir() {
  try {
    const list = await api('barang_hampir_habis.php');
    fill($('#h-list'), tabel(['Nama', 'Kategori', '#Stok', '#Batas min.', 'Status'],
      list.map(b => ({ b, cells: [b.nama, b.kategori, b.stok, b.batas_minimum, badgeStok(b)] })), r => r.b.habis ? 'habis' : ''));
  } catch (e) { gagal(e); }
}

// ------------------------------------------------------------ TRANSAKSI
async function loadTransaksi() {
  const s = $('#t-status').value;
  try {
    const list = await api('transaksi.php' + (s ? '?status=' + s : ''));
    const rows = list.map(t => ({
      cells: [t.kode, t.dibuat_pada, t.kasir, rp(t.total),
        el('span', { class: 'lencana ' + (t.status === 'selesai' ? 'ok' : 'batal') }, t.status),
        el('span', { class: 'baris' },
          el('button', { class: 'kecil sekunder', onclick: () => detailTransaksi(t.id) }, 'Detail'),
          t.status === 'selesai' ? el('button', { class: 'kecil bahaya', onclick: () => batalTransaksi(t) }, 'Batalkan') : null)]
    }));
    fill($('#t-list'), tabel(['Kode', 'Waktu', 'Kasir', '#Total', 'Status', ''], rows));
  } catch (e) { gagal(e); }
}
$('#t-status').addEventListener('change', loadTransaksi);
async function detailTransaksi(id) {
  try {
    const t = await api('transaksi.php?id=' + id);
    const rows = t.items.map(i => ({ cells: [i.nama_barang, rp(i.harga), i.jumlah, rp(i.subtotal)] }));
    const box = $('#t-detail'); box.hidden = false;
    fill(box, el('h2', {}, 'Detail ' + t.kode),
      el('p', { class: 'redup' }, t.dibuat_pada + ' oleh ' + t.kasir + (t.catatan ? ' - ' + t.catatan : '')),
      t.status === 'dibatalkan' ? el('p', {}, 'Dibatalkan pada ' + t.dibatalkan_pada + (t.alasan_batal ? ': ' + t.alasan_batal : '') + '. Catatan tetap tersimpan.') : null,
      tabel(['Barang', '#Harga', '#Jumlah', '#Subtotal'], rows),
      el('div', { class: 'total' }, 'Total: ' + rp(t.total)));
    box.scrollIntoView({ behavior: 'smooth' });
  } catch (e) { gagal(e); }
}
async function batalTransaksi(t) {
  const alasan = prompt('Batalkan ' + t.kode + '? Stok akan kembali, catatan tetap ada.\nAlasan (boleh kosong):');
  if (alasan === null) return;
  try {
    await api('transaksi_batal.php', { method: 'POST', body: { id: t.id, alasan } });
    toast(t.kode + ' dibatalkan, stok dikembalikan.'); $('#t-detail').hidden = true; loadTransaksi();
  } catch (e) { gagal(e); }
}

// ------------------------------------------------------------ RIWAYAT PER BARANG
let kembaliKe = 'kasir';
async function bukaRiwayat(id) {
  kembaliKe = TABS.find(t => !$('#v-' + t).hidden) || 'kasir';
  try {
    const d = await api('riwayat_barang.php?barang_id=' + id);
    show('riwayat');
    const rows = d.riwayat.map(r => ({
      r, cells: [r.waktu, r.kode, r.jumlah, rp(r.subtotal),
        el('span', { class: 'lencana ' + (r.status === 'selesai' ? 'ok' : 'batal') }, r.status === 'selesai' ? 'Terjual' : 'Dibatalkan'),
        r.status === 'dibatalkan' ? (r.dibatalkan_pada + (r.alasan_batal ? ' - ' + r.alasan_batal : '')) : '']
    }));
    fill($('#r-isi'), el('h2', {}, 'Riwayat: ' + d.barang.nama),
      el('p', { class: 'redup' }, 'Stok sekarang ' + d.barang.stok + ' | terjual ' + d.ringkasan.total_terjual + ' | dibatalkan ' + d.ringkasan.total_dibatalkan),
      tabel(['Waktu', 'Kode', '#Jumlah', '#Subtotal', 'Status', 'Keterangan batal'], rows, r => r.r.status === 'dibatalkan' ? 'habis' : ''));
  } catch (e) { gagal(e); }
}
$('#r-kembali').addEventListener('click', () => openTab(kembaliKe));

// ------------------------------------------------------------ Mulai
(async () => {
  try { user = await api('me.php'); enter(); } catch (e) { showLogin(); }
})();