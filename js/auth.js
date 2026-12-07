/* auth.js — Layar Masuk & Daftar KampusMart (Terhubung ke API Backend PHP).
   Mendukung masuk/daftar khusus Pembeli (NIM) dan Penjual (Ormawa HIMA, BEM, MPM, UKM, Personal).
*/

const $ = (s) => document.querySelector(s);
const esc = (s) =>
  String(s ?? '').replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  );

const IC = {
  rumah: '<path d="M4 21V10l8-7 8 7v11M9 21v-6h6v6M3 21h18"/>',
  keranjang: '<path d="M3 4h2l2.5 11h10L20 7H6M9 20h.01M17 20h.01"/>',
  topi: '<path d="M22 10 12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5"/>',
  target: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/>',
  orang: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
};

const svg = (k) => `<svg viewBox="0 0 24 24">${IC[k] || IC.orang}</svg>`;

const ORG = {
  HIMA: { ic: 'topi', hint: 'Nama HIMA, contoh: Multimedia' },
  BEM: { ic: 'rumah', hint: 'Fakultas atau bidang, contoh: Fakultas Teknik' },
  MPM: { ic: 'rumah', hint: 'Nama MPM, contoh: Universitas' },
  UKM: {
    ic: 'target',
    hint: 'Pilih cabang UKM',
    opsi: ['Futsal', 'Musik', 'Tari', 'Seni Rupa', 'Robotika'],
  },
  Personal: { ic: 'orang', hint: 'Nama usaha atau nama kamu' },
};

const S = { step: 'role', role: '', tipe: '', mode: 'masuk', err: '' };

function draw() {
  const app = $('#app');
  if (S.step === 'role') {
    app.innerHTML = `<p class="eb">SELAMAT DATANG DI KAMPUSMART</p><h1>Kamu masuk sebagai apa?</h1><p class="sub">Pilih salah satu peran di bawah untuk melanjutkan belanja atau mengelola toko kampus.</p>
<div class="cards two">
  <button class="oc" onclick="pilihPeran('pembeli')">
    <i class="ic">${svg('keranjang')}</i>
    <b>Masuk sebagai Pembeli</b>
    <span class="d">Belanja kebutuhan kuliah, merchandise ormawa, dan kuliner kampus praktis dengan sistem COD.</span>
  </button>
  <button class="oc" onclick="pilihPeran('penjual')">
    <i class="ic">${svg('rumah')}</i>
    <b>Masuk sebagai Penjual</b>
    <span class="d">Kelola katalog produk, pantau pesanan & serah terima COD, serta rekap catatan keuangan tokomu.</span>
  </button>
</div>`;
  } else if (S.step === 'org') {
    app.innerHTML = `<p class="eb">MASUK SEBAGAI PENJUAL</p><h1>Kamu dari delegasi mana?</h1><p class="sub">Pilih asal organisasi mahasiswa, cabang UKM, atau pilih Personal jika berjualan mandiri.</p>
<div class="cards">${Object.entries(ORG)
      .map(
        ([k, o]) =>
          `<button class="oc" onclick="pilihOrg('${k}')"><i class="ic">${svg(o.ic)}</i><b>${k}</b><span class="d">${o.hint}</span></button>`,
      )
      .join('')}</div><button class="lnk" onclick="balik('role')">Kembali</button>`;
  } else {
    form(app);
  }
}

function form(app) {
  const jual = S.role === 'penjual',
    daftar = S.mode === 'daftar',
    o = ORG[S.tipe] || {};

  const f = (id, lb, ph, type = 'text') =>
    `<label for="${id}">${lb}</label><input id="${id}" type="${type}" placeholder="${ph}" autocomplete="${type === 'password' ? (daftar ? 'new-password' : 'current-password') : 'off'}" required>`;

  const fields = jual
    ? (o.opsi
        ? `<label for="org">${o.hint}</label><select id="org" required><option value="">${o.hint}</option>${o.opsi.map((x) => `<option value="${x}">${x}</option>`).join('')}</select>`
        : f('org', o.hint, o.hint)) + f('pj', 'Nama penanggung jawab', 'Nama lengkap')
    : (daftar ? f('nama', 'Nama lengkap', 'Nama sesuai KTM') : '') +
      f('nim', 'Nomor Induk Mahasiswa (NIM)', 'Contoh: 21120122130001');

  app.innerHTML = `<form class="fm" onsubmit="kirim(event)" novalidate>
<div class="fh"><i class="ic">${svg(jual ? o.ic : 'keranjang')}</i><div><p class="eb">${daftar ? 'DAFTAR' : 'MASUK'} ${jual ? 'PENJUAL' : 'PEMBELI'}</p><h2>${jual ? S.tipe : 'Akun Pembeli Mahasiswa'}</h2></div></div>
${fields}${f('sandi', 'Kata sandi', 'Minimal 6 karakter', 'password')}${S.err ? `<div class="err" role="alert">${esc(S.err)}</div>` : ''}
<button class="go" type="submit">${daftar ? 'Daftar Sekarang' : 'Masuk'}</button>
<button class="lnk" type="button" onclick="S.mode='${daftar ? 'masuk' : 'daftar'}';S.err='';draw()">${daftar ? 'Sudah punya akun? Masuk' : 'Belum punya akun? Daftar'}</button>
<button class="lnk" type="button" onclick="balik('${jual ? 'org' : 'role'}')">Kembali</button>
</form>`;
}

function pilihPeran(r) {
  S.role = r;
  S.err = '';
  S.step = r === 'penjual' ? 'org' : 'form';
  draw();
}

function pilihOrg(t) {
  S.tipe = t;
  S.err = '';
  S.step = 'form';
  draw();
}

function balik(s) {
  S.step = s;
  S.err = '';
  S.mode = 'masuk';
  draw();
}

async function kirim(e) {
  e.preventDefault();
  const v = (id) => (document.getElementById(id) || {}).value || '';
  const d = {
    role: S.role,
    tipe: S.tipe,
    org: v('org'),
    pj: v('pj'),
    nama: v('nama'),
    nim: v('nim'),
    sandi: v('sandi'),
  };

  const btn = e.target.querySelector('button[type="submit"]');
  if (btn) {
    btn.disabled = true;
    btn.textContent = 'Memproses...';
  }

  try {
    const r = await (S.mode === 'daftar' ? API.register(d) : API.login(d));

    if (!r.ok) {
      S.err = r.msg || 'Terjadi kesalahan saat masuk';
      draw();
      return;
    }

    // Arahkan ke halaman sesuai role: penjual -> penjual.html, pembeli -> index.html
    const sessionUser = await API.session();
    if (sessionUser && sessionUser.role === 'penjual') {
      location.href = 'penjual.html';
    } else {
      location.href = 'index.html';
    }
  } catch (err) {
    console.error('Auth error:', err);
    S.err = 'Terjadi kesalahan saat memproses autentikasi.';
    draw();
  }
}

// Inisialisasi: Jika sudah ada sesi aktif, langsung arahkan ke beranda yang sesuai
(async () => {
  const user = await API.session();
  if (user) {
    if (user.role === 'admin') {
      location.replace('admin.html');
    } else if (user.role === 'penjual') {
      location.replace('penjual.html');
    } else {
      location.replace('index.html');
    }
    return;
  }
  draw();
})();
