/* app.js — antarmuka KampusMart. Semua data diambil lewat objek API (js/api.js). */
const $ = (s) => document.querySelector(s),
  $$ = (s) => [...document.querySelectorAll(s)];
const rp = (n) => 'Rp ' + Number(n).toLocaleString('id-ID');
const esc = (s) =>
  String(s ?? '').replace(
    /[&<>"']/g,
    (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c],
  );
const PAGE = document.body.dataset.page,
  QS = new URLSearchParams(location.search);
const TC = { ORMAWA: 'pu', 'UKM RESMI': 'tl', DANUSAN: 'tl', MAHASISWA: 'or', 'JASA KAMPUS': 'pu' };
const bg = (p, o = 0) =>
  `linear-gradient(135deg,hsl(${(p.id * 47 + o) % 360} 80% 91%),hsl(${(p.id * 47 + 45 + o) % 360} 70% 80%))`;
const I = {
  bell: '<svg viewBox="0 0 24 24"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 0 0 4 0"/></svg>',
  cart: '<svg viewBox="0 0 24 24"><path d="M3 4h2l2.5 11h10L20 7H6M9 20h.01M17 20h.01"/></svg>',
  heart:
    '<svg viewBox="0 0 24 24"><path d="M12 20s-8-5-8-11a4.5 4.5 0 0 1 8-2.5A4.5 4.5 0 0 1 20 9c0 6-8 11-8 11z"/></svg>',
};
/* Ikon (gaya Lucide) + data tampilan kartu */
const IP = {
  search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
  bell: '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 8 3 8H3s3-1 3-8M10 20a2 2 0 0 0 4 0"/>',
  cart: '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
  receipt: '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
  basket: '<path d="m15 11-1 9M19 11l-4-7M2 11h20M3.5 11l1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4M5 11l4-7M9 11l1 9"/>',
  badge: '<path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z"/><path d="m9 12 2 2 4-4"/>',
  down: '<path d="M12 5v14M19 12l-7 7-7-7"/>',
  cash: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
  check: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
  landmark: '<path d="M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2 3 7h18z"/>',
  pen: '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
  ball: '<circle cx="12" cy="12" r="10"/><path d="m12 8 4 3-1.5 4.5h-5L8 11z"/><path d="M12 2v6M16 11l5.5-2M14.5 15.5 18 20M9.5 15.5 6 20M8 11 2.5 9"/>',
  cup: '<path d="M10 2v2M14 2v2M6 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/>',
  users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
  cap: '<path d="M22 10 12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5"/>',
  music: '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
  store: '<path d="M3 9l1.5-5h15L21 9"/><path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0M5 21V12M19 21V12M3 21h18"/>',
  target: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/>',
  pin: '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
  snow: '<path d="M12 2v20M4.9 7l14.2 10M4.9 17 19.1 7"/>',
  bolt: '<path d="M13 2 3 14h9l-1 8 10-12h-9z"/>',
  leaf: '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6"/>',
  star: '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8-6.2-3.3-6.2 3.3L7 14.2 2 9.3l6.9-1z"/>',
  shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
  logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
  clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
};
const ic = (k) => `<svg viewBox="0 0 24 24" aria-hidden="true">${IP[k]}</svg>`;
const LBL = { DANUSAN: 'DANUSAN UKM' };
const FG = { 'Pre-Order Batch 2': ['o', ''], 'Freshly Baked': ['g', 'leaf'], 'Dingin Siap Ambil': ['', 'snow'], 'Selesai 2 Jam': ['', 'bolt'] };
const SI = { 1: 'users', 2: 'cap', 3: 'ball', 4: 'music', 5: 'store', 6: 'cup', 7: 'users', 8: 'target' };
const MI = ['landmark', 'pen', 'ball', 'cup'];
const KAT = [
  ['semua', 'Semua'],
  ['barang', 'Barang & Merchandise'],
  ['makanan', 'Makanan & Minuman'],
  ['buku', 'Buku & Diktat'],
  ['jasa', 'Jasa Mahasiswa'],
];
const JUAL = [
  ['semua', 'Semua'],
  ['ormawa', 'Ormawa (BEM / HIMA)'],
  ['ukm', 'UKM Kampus'],
  ['mandiri', 'Mahasiswa Mandiri'],
];
const TIT = [
  ['semua', 'Semua Titik'],
  ['Lobi Gedung A', 'Lobi Gedung A'],
  ['Kantin Pusat', 'Kantin Pusat'],
  ['Gedung PKM', 'Gedung PKM / Student Center'],
];
const KATLBL = {
  barang: 'Merchandise & Pakaian',
  makanan: 'Makanan & Minuman',
  buku: 'Buku & Diktat',
  jasa: 'Jasa Mahasiswa',
};

function toast(m) {
  const t = $('#toast');
  t.textContent = m;
  t.classList.add('on');
  clearTimeout(toast.t);
  toast.t = setTimeout(() => t.classList.remove('on'), 2200);
}
function modal(h) {
  $('#modal').innerHTML = h
    ? `<div class="ov" onclick="if(event.target==this)modal()"><div class="md">${h}</div></div>`
    : '';
}
function qr(s) {
  let h = 2166136261,
    r = '';
  for (const c of s) {
    h ^= c.charCodeAt(0);
    h = Math.imul(h, 16777619);
  }
  for (let y = 0; y < 21; y++)
    for (let x = 0; x < 21; x++) {
      let on,
        f = 0,
        lx = x,
        ly = y;
      if (x < 7 && y < 7) f = 1;
      else if (x > 13 && y < 7) {
        f = 1;
        lx = x - 14;
      } else if (x < 7 && y > 13) {
        f = 1;
        ly = y - 14;
      }
      if (f)
        on = lx == 0 || ly == 0 || lx == 6 || ly == 6 || (lx > 1 && lx < 5 && ly > 1 && ly < 5);
      else {
        h = Math.imul(h ^ (x * 31 + y * 17 + 1), 2654435761) >>> 0;
        on = (h >>> 9) & 1;
      }
      if (on) r += `<rect x="${x}" y="${y}" width="1" height="1"/>`;
    }
  return `<svg class="qr" viewBox="-1 -1 23 23" fill="#111" role="img" aria-label="QR ${s}">${r}</svg>`;
}
const prodImgSrc = (p) => (p && p.gambar_produk ? p.gambar_produk : `img/produk-${p.id || p.pid}.jpg`);
const prodThumb = (p, extraStyle = '') => `
  <span class="em">${p.emoji || '📦'}</span>
  <img class="ph" src="${esc(prodImgSrc(p))}" alt="${esc(p.nama || '')}" style="${extraStyle}" loading="lazy" onerror="this.remove()">
`;

const card = (p) => {
  return `<a class="pc" href="produk.html?id=${p.id}">
    <div class="im" style="background:${bg(p)}">
      ${prodThumb(p)}
    </div>
    <div class="bd">
      <h3 class="pc-title">${esc(p.nama)}</h3>
      <div class="pc-price">${rp(p.harga)}</div>
      <div class="pc-seller">${ic('pin')} ${esc(p.penjual)} • ${esc(p.titik)}</div>
    </div>
  </a>`;
};

let SES;
async function keluar() {
  await API.logout();
  SES = null;
  try {
    localStorage.removeItem('kampusmart_cart_guest');
    localStorage.removeItem('kampusmart_voucher_guest');
  } catch (e) {}
  location.href = 'masuk.html';
}

/* ---------- Header & footer ---------- */
async function layout() {
  const u = SES,
    [c, o] = await Promise.all([API.cart(), API.orders()]);
  const act = o.filter((x) => x.status == 'Diproses' || x.status == 'Siap Diambil' || x.status == 'Menunggu Konfirmasi' || x.status == 'Menunggu Verifikasi Bayar').length;
  const logo = `<a class="logo" href="index.html"><i>${ic('basket')}</i><b class="lt"><span>Kampus</span>Mart</b></a>`;
  const searchBar = `<form class="srch" action="index.html">${ic('search')}<input name="q" value="${esc(QS.get('q'))}" placeholder="Cari kebutuhan kuliah, merchandise, makanan..." aria-label="Cari produk"></form>`;

  const userAction = u ? `
    <div class="usr">
      <i>${ic('user')}</i>
      <div>
        <b>${esc(u.nama)}</b>
        <small>${u.role === 'penjual' ? '<a href="penjual.html" style="color:var(--pr);font-weight:700;">Workspace Toko →</a>' : 'Pembeli'}</small>
      </div>
    </div>
    <button class="kl" onclick="keluar()" title="Keluar" aria-label="Keluar">${ic('logout')}</button>
  ` : `<a href="masuk.html" class="btn s">Masuk</a>`;

  $('#hdr').innerHTML = `
    <div class="wrap hd">
      ${logo}
      ${searchBar}
      <div class="acts">
        <a class="ib" href="keranjang.html" aria-label="Keranjang" title="Keranjang Belanja">
          ${ic('cart')}${c.items.length ? `<b>${c.items.length}</b>` : ''}
        </a>
        ${u && u.role === 'pembeli' ? `<a class="ib" href="chat.html" title="Chat dengan Admin" aria-label="Chat dengan Admin" style="font-size:1.15rem;text-decoration:none;position:relative;">💬<b id="chatBadge" style="display:none;"></b></a>` : ''}
        <a class="ps ${PAGE == 'pesanan' ? 'on' : ''}" href="pesanan.html" title="Pesanan Saya">
          ${ic('receipt')}<span class="pt">Pesanan Saya</span>${act ? `<span class="dot g" title="${act} pesanan aktif"></span>` : ''}
        </a>
        ${userAction}
      </div>
    </div>
  `;
  if (u && u.role === 'pembeli') {
    API.chatUnread().then((n) => {
      const b = $('#chatBadge');
      if (b && n > 0) {
        b.textContent = n;
        b.style.cssText = 'display:inline-block;position:absolute;top:-6px;right:-8px;background:#ef4444;color:#fff;border-radius:999px;font-size:.65rem;padding:1px 6px;font-weight:700;';
      }
    });
  }
  const cols = [
    [
      'Jelajah & Belanja',
      [
        ['Katalog Produk Kuliner', 'index.html#katalog'],
        ['Merchandise Resmi Ormawa', 'index.html#katalog'],
        ['Direktori Lembaga UKM', 'index.html#mitra'],
        ['Peluang Wirausaha Kampus', '#'],
      ],
    ],
    [
      'Titik Pengambilan & COD',
      [
        ['Lobi Gedung Kuliah Bersama', '#', 'pin'],
        ['Kantin Pusat / Student Center', '#', 'store'],
        ['Verifikasi Serah Terima QR Code', '#', 'shield'],
        ['Jadwal Ambil Fleksibel', '#', 'clock'],
      ],
    ],
    [
      'Bantuan & Edukasi',
      [
        ['Pusat Bantuan Mahasiswa', '#'],
        ['Panduan Buka Toko Ormawa', '#'],
        ['Kebijakan Pengambilan & Retur', '#'],
        ['Standar Mutu Produk Kampus', '#'],
      ],
    ],
  ];
  $('#ftr').innerHTML =
    `<div class="wrap ft"><div>${logo}<p>Platform marketplace resmi karya mahasiswa & organisasi kampus. Wadah kurasi terpercaya bagi ekonomi kreatif, atribut himpunan, dan kuliner mahasiswa.</p></div>${cols.map(([h, l]) => `<div><h4>${h}</h4>${l.map(([t, u, i]) => `<a href="${u}">${i ? ic(i) : ''}${t}</a>`).join('')}</div>`).join('')}</div><div class="wrap fb"><span>© 2025 KampusMart Politeknik Media Kreatif Jakarta. Seluruh Hak Cipta Dilindungi.</span><span><a href="#">Ketentuan Layanan</a><a href="#">Kebijakan Privasi</a></span></div>`;
}

/* ---------- Chat penjual (simulasi) ---------- */
const CH = {};
function chat(n) {
  CH[n] = CH[n] || ['Halo! Ada yang bisa kami bantu?'];
  drawChat(n);
}
function drawChat(n) {
  modal(
    `<h3>Chat dengan ${esc(n)}</h3><div class="cl">${CH[n].map((m) => `<p class="${m[0] == '>' ? 'u' : ''}">${esc(m.replace(/^>/, ''))}</p>`).join('')}</div><div class="row"><input id="cin" placeholder="Tulis pesan..." onkeydown="if(event.key=='Enter')kirimChat('${esc(n)}')"><button class="btn s" onclick="kirimChat('${esc(n)}')">Kirim</button></div>`,
  );
  const c = $('.cl');
  c.scrollTop = c.scrollHeight;
  $('#cin').focus();
}
function kirimChat(n) {
  const v = $('#cin').value.trim();
  if (!v) return;
  CH[n].push('>' + v);
  drawChat(n);
  setTimeout(() => {
    CH[n].push('Terima kasih, pesanmu sudah kami terima. Panitia akan membalas segera.');
    if ($('.cl')) drawChat(n);
  }, 700);
}

/* ---------- Beranda ---------- */
const F = { kat: 'semua', jual: 'semua', titik: 'semua', sort: 'pop', q: QS.get('q') || '' };
async function pBeranda() {
  $('#app').innerHTML = `
    <section class="wrap">
      <div class="bh">
        <div class="bh-l">
          <h1>Marketplace Mahasiswa & Ormawa Kampus</h1>
          <p>Belanja merchandise resmi himpunan, perlengkapan kuliah, dan kuliner mahasiswa dengan serah terima COD aman di titik kumpul kampus.</p>
        </div>
      </div>
    </section>

    <section class="wrap sec" id="katalog">
      <div class="kt">
        <div class="bsh">
          <div>
            <h2>Katalog Produk Kampus</h2>
            <small>Temukan merchandise ormawa, kebutuhan kuliah, dan kuliner terdekat</small>
          </div>
          <label class="srt">Urutkan: 
            <select id="srt">
              <option value="pop">Paling Populer</option>
              <option value="murah">Harga Terendah</option>
              <option value="mahal">Harga Tertinggi</option>
            </select>
          </label>
        </div>
        <div id="fil"></div>
      </div>
      <div class="grid" id="grid"></div>
    </section>
  `;
  $('#srt').onchange = (e) => {
    F.sort = e.target.value;
    drawKatalog();
  };
  drawKatalog();
}
async function drawKatalog() {
  const ch = (k, t, L) =>
    `<div class="cg ${k == 'titik' ? 't' : ''}"><b>${t}:</b>${L.map(([v, l]) => `<button class="ch ${F[k] == v ? 'on' : ''}" data-k="${k}" data-v="${v}">${l}</button>`).join('')}</div>`;
  $('#fil').innerHTML =
    ch('kat', 'KATEGORI', KAT) + ch('jual', 'PENJUAL', JUAL) + ch('titik', 'AMBIL DI', TIT);
  $$('#fil .ch').forEach(
    (b) =>
      (b.onclick = () => {
        F[b.dataset.k] = b.dataset.v;
        drawKatalog();
      }),
  );
  const L = await API.produk(F);
  $('#grid').innerHTML = L.length
    ? L.map(card).join('')
    : '<div class="empty kt">Produk tidak ditemukan. Ubah kata kunci atau filter di atas.</div>';
}

/* ---------- Detail produk ---------- */
let d, PD, REL;
async function pProduk() {
  PD = await API.produkById(+QS.get('id') || 1);
  if (!PD) {
    $('#app').innerHTML =
      '<div class="wrap cd empty">Produk tidak ditemukan. <a href="index.html">Kembali ke beranda</a></div>';
    return;
  }
  d = {
    w: PD.warna ? PD.warna[0] : '',
    u: PD.ukuran ? (PD.ukuran.includes('L') ? 'L' : PD.ukuran[0]) : '',
    q: 1,
    tab: 'desk',
    img: 0,
  };
  REL = await API.terkait();
  dProduk();
}
function bukaChatPenjual(toko, kontak = '', pj = '') {
  const cleanPhone = kontak ? kontak.replace(/[^0-9]/g, '') : '';
  const waLink = cleanPhone ? `https://wa.me/${cleanPhone.startsWith('0') ? '62' + cleanPhone.slice(1) : cleanPhone}` : '';
  modal(`
    <div style="max-width: 440px; margin: 0 auto;">
      <h3 style="margin-bottom: 0.25rem;">Chat & Kontak Penjual</h3>
      <p style="color: #64748b; font-size: 0.88rem; margin-bottom: 1rem;">Hubungi perwakilan toko mahasiswa untuk tanya ketersediaan stok atau janjian COD.</p>

      <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-bottom: 14px;">
        <b style="font-size: 1rem; color: #0f172a; display: block;">${esc(toko)}</b>
        ${pj ? `<small style="color: #64748b; margin-top: 2px;">PJ: ${esc(pj)}</small>` : ''}
        ${kontak ? `<p style="margin-top: 6px; font-size: 0.85rem;">📱 WhatsApp: <b>${esc(kontak)}</b></p>` : ''}
        ${waLink ? `<div style="margin-top: 8px;"><a href="${waLink}" target="_blank" class="btn s" style="background:#25d366; color:#fff; display:inline-block; font-size:12px;">Chat WhatsApp Langsung ↗</a></div>` : ''}
      </div>

      <div style="margin-bottom: 12px;">
        <label style="font-size: 0.82rem; font-weight: 600; color: #475569; display: block; margin-bottom: 4px;">Pesan Singkat</label>
        <textarea id="quickChatInput" rows="3" placeholder="Tuliskan pertanyaanmu untuk ${esc(toko)}..." style="width: 100%; border: 1px solid #cbd5e1; border-radius: 8px; padding: 8px; font-size: 0.9rem;"></textarea>
      </div>

      <div class="row" style="justify-content: flex-end; gap: 8px;">
        <button class="btn o s" onclick="modal()">Tutup</button>
        <button class="btn s" onclick="kirimQuickChat('${esc(toko)}')">Kirim Pesan</button>
      </div>
    </div>
  `);
}

function kirimQuickChat(toko) {
  const val = $('#quickChatInput') ? $('#quickChatInput').value.trim() : '';
  if (!val) return;
  modal();
  toast('Pesanmu telah terkirim ke ' + toko);
}

function dProduk() {
  const p = PD,
    pct = p.hargaNormal ? Math.round(100 - (p.harga / p.hargaNormal) * 100) : 0,
    tk = TITIK[p.titik] || { label: p.titik, buka: 'Jam operasional kampus' },
    toko = p.toko || p.penjual,
    nu = p.ulasanDetail || p.ulasan || 0;

  const opt = (k, L) =>
    `<div class="row wr">${L.map((v) => `<button class="ch ${d[k] == v ? 'on' : ''}" onclick="d.${k}='${v}';dProduk()">${v}</button>`).join('')}</div>`;

  const tabs = [
    ['desk', 'Deskripsi'],
    ['ulas', `Ulasan Pembeli (${nu})`],
  ];

  const rev = [
    ['Aulia (TI 2022)', 5, 'Kualitas barang sesuai deskripsi, serah terima di titik kampus sangat tepat waktu.'],
    ['Dimas (Sipil 2023)', 5, 'Sangat praktis untuk belanja merchandise kampus, transaksi COD lancar.'],
    ['Nadia (Arsitektur 2021)', 4, 'Sesuai foto. Penjual ramah dan responsif saat janjian COD.'],
  ];

  const body = {
    desk: `<div class="cd">
      <h3 style="margin-bottom: 0.75rem;">Deskripsi Produk</h3>
      ${(p.desk || [p.sub || 'Produk resmi karya mahasiswa Politeknik Media Kreatif Jakarta.']).map((t) => `<p class="gp">${esc(t)}</p>`).join('')}
    </div>`,
    ulas: `<div class="cd">
      <h3 style="margin-bottom: 0.75rem;">Ulasan Pembeli (${p.reviews && p.reviews.length ? p.reviews.length : rev.length})</h3>
      ${(p.reviews && p.reviews.length
        ? p.reviews.map((r) => `<div class="oi"><b>${esc(r.user_nama)}</b> <span class="stt">${'★'.repeat(r.rating)}</span> <small style="display:inline; color:#64748b;">${r.created_at}</small><p class="gp">${esc(r.teks)}</p></div>`)
        : rev.map((r) => `<div class="oi"><b>${r[0]}</b> <span class="stt">${'★'.repeat(r[1])}</span><p class="gp">${r[2]}</p></div>`)
      ).join('')}
    </div>`,
  }[d.tab] || '';

  $('#app').innerHTML = `
    <div class="wrap">
      <div class="sh">
        <div class="crumb"><a href="index.html">Beranda</a> / <a href="index.html#katalog">${KATLBL[p.kat] || p.kat}</a> / <b>${esc(p.nama)}</b></div>
      </div>

      <div class="det">
        <div>
          <div class="gal" style="background:${bg(p, d.img * 60)}">
            <i>${p.emoji}</i>
            <img class="ph" src="${esc(prodImgSrc(p))}" alt="${esc(p.nama)}" loading="lazy" onerror="this.remove()">
          </div>
          <div class="ths">${[0, 1, 2, 3].map((n) => `<button class="th ${d.img == n ? 'on' : ''}" style="background:${bg(p, n * 60)}; position:relative; overflow:hidden;" onclick="d.img=${n};dProduk()" aria-label="Foto ${n + 1}">${p.gambar_produk ? `<img src="${esc(p.gambar_produk)}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;" onerror="this.remove()">` : p.emoji}</button>`).join('')}</div>
        </div>

        <div class="cd pi">
          <h1>${esc(p.nama)}</h1>
          <small>★ ${p.rating.toFixed(1)} • ${nu} Ulasan • Stok: ${p.stok} pcs</small>
          
          <div class="row wr">
            <strong class="big" style="color:var(--pr);">${rp(p.harga)}</strong>
            ${p.hargaNormal ? `<s>${rp(p.hargaNormal)}</s><span class="bdg er">-${pct}%</span>` : ''}
          </div>

          ${p.warna ? `<div class="sh"><b>Pilihan Warna</b><small>${d.w}</small></div>${opt('w', p.warna)}` : ''}
          ${p.ukuran ? `<div class="sh"><b>Ukuran Pakaian</b></div>${opt('u', p.ukuran)}` : ''}

          <div class="sh"><b>Jumlah</b></div>
          <div class="qt">
            <button onclick="d.q=Math.max(1,d.q-1);dProduk()" aria-label="Kurangi">−</button>
            <span>${d.q}</span>
            <button onclick="d.q=Math.min(PD.stok,d.q+1);dProduk()" aria-label="Tambah">+</button>
          </div>

          <div class="cd in" style="margin-top:10px;">
            <b>Titik Serah Terima Kampus:</b>
            <small>${p.titik} • Janjian COD bebas ongkir di lingkungan kampus</small>
          </div>

          <div class="row" style="margin-top:10px;">
            <button class="btn o" onclick="addP(0)">+ Keranjang</button>
            <button class="btn" style="flex:1" onclick="addP(1)">Beli Sekarang</button>
          </div>
        </div>
      </div>

      <!-- Toko Card dengan 1 Tombol "Chat Penjual" Fungsional -->
      <div class="cd row sp wr sl2">
        <div class="row">
          <i class="av">${toko[0]}</i>
          <div>
            <b>${esc(toko)}</b>
            <small>${esc(p.lokasi || 'Sekretariat Gedung PKM Kampus')}</small>
          </div>
        </div>
        <div>
          <button class="btn o s" onclick="bukaChatPenjual('${esc(toko)}', '${esc(p.kontak || '')}', '${esc(p.pj || '')}')">Chat Penjual</button>
        </div>
      </div>

      <!-- Tab Deskripsi & Ulasan -->
      <div class="tabs">
        ${tabs.map(([k, t]) => `<button class="${d.tab == k ? 'on' : ''}" onclick="d.tab='${k}';dProduk()">${t}</button>`).join('')}
      </div>
      ${body}

      <div class="sh sec">
        <div>
          <h2>Produk Terkait Lainnya</h2>
          <small>Rilisan merchandise dan kuliner kampus pilihan lainnya</small>
        </div>
        <a class="lk" href="index.html#katalog">Lihat Semua</a>
      </div>
      <div class="g4">${REL.map(card).join('')}</div>
    </div>
  `;
}
async function addP(go) {
  const qty = Math.floor(Number(d.q));
  if (!Number.isFinite(qty) || qty <= 0) {
    toast('Jumlah produk harus bilangan bulat positif');
    return;
  }
  const c = await API.cart();
  const have = c.items.filter((i) => i.pid == PD.id).reduce((a, i) => a + Math.floor(Number(i.qty) || 0), 0);
  if (have + qty > PD.stok) {
    toast(`Jumlah melebihi stok tersedia (stok: ${PD.stok})`);
    return;
  }
  const r = await API.cartAdd({ pid: PD.id, warna: d.w, ukuran: d.u, qty });
  if (!r.ok) return toast(r.msg);
  if (go) location.href = 'keranjang.html';
  else {
    toast('Ditambahkan ke keranjang');
    layout();
  }
}

/* ---------- Keranjang ---------- */
let EMPTY = false;
async function pKeranjang() {
  drawCart();
}
async function drawCart() {
  const [c, rek] = await Promise.all([API.cart(), API.rekomendasi()]),
    show = c.items.length && !EMPTY;
  let main =
      '<div class="cd empty">Keranjangmu kosong. <a href="index.html#katalog">Pilih produk dulu</a>.</div>',
    side = '',
    nT = 0;
  if (show) {
    const G = {};
    c.items.forEach((i, x) => (G[i.p.titik] = G[i.p.titik] || []).push([i, x]));
    nT = Object.keys(G).length;
    const all = c.items.every((i) => i.sel);
    main =
      `<div class="cd row sp"><label class="row"><input type="checkbox" ${all ? 'checked' : ''} onchange="selCart(-1,this.checked)"> <b>Pilih Semua Produk (${c.items.reduce((a, i) => a + i.qty, 0)})</b></label><button class="dng" onclick="delCart(-1)">Hapus Pilihan</button></div>` +
      Object.entries(G)
        .map(
          ([
            t,
            L,
          ]) => `<div class="cd"><div class="row sp wr gh"><div class="row"><span class="tg ${TC[L[0][0].p.tipe] || 'pu'}">${L[0][0].p.tipe}</span><div><b>${[...new Set(L.map(([i]) => i.p.toko || i.p.penjual))].join(' & ')}</b><small>Titik Ambil: ${TITIK[t].label}</small></div></div><span class="bdg ok">${TITIK[t].jam}</span></div>
${L.map(([i, x]) => `<div class="row wr ci"><input type="checkbox" ${i.sel ? 'checked' : ''} onchange="selCart(${x},this.checked)" aria-label="Pilih item"><div class="th" style="background:${bg(i.p)}; position:relative; overflow:hidden;"><span>${i.p.emoji}</span><img class="ph" src="${esc(prodImgSrc(i.p))}" alt="${esc(i.p.nama)}" onerror="this.remove()"></div><div class="gf">${i.p.flag ? `<span class="bdg">${i.p.flag}</span>` : ''}<h3>${i.p.nama}</h3><small>${[i.ukuran && 'Ukuran: ' + i.ukuran, i.warna && 'Warna: ' + i.warna, i.varian].filter(Boolean).join(' • ') || i.p.sub || ''}</small><b>${rp(i.p.harga)}</b></div><div class="qt"><button onclick="qtyCart(${x},-1)" aria-label="Kurangi">−</button><span>${i.qty}</span><button onclick="qtyCart(${x},1)" aria-label="Tambah">+</button></div><div class="rt"><b>${rp(i.p.harga * i.qty)}</b><button class="dng" onclick="delCart(${x})">Hapus</button></div></div>`).join('')}</div>`,
        )
        .join('') +
      `<div class="cd in">Atur jumlah, varian, dan centang item yang ingin kamu beli sebelum lanjut ke halaman Checkout.</div>`;
    side = `<aside class="cd sm"><h3>Estimasi Keranjang</h3><div class="ln"><span>Total Item Dipilih</span><b>${c.qty} barang</b></div><div class="ln"><span>Subtotal Sementara</span><b>${rp(c.sub)}</b></div>${c.paket ? `<div class="ln"><span>Diskon Paket</span><b class="okt">-${rp(c.paket)}</b></div>` : ''}
<div class="ln tot"><b>Estimasi Total</b><strong class="big">${rp(c.sub - (c.paket || 0))}</strong></div><small>Jadwal COD, metode pembayaran, dan kode voucher diatur di halaman Checkout.</small><button class="btn lg" onclick="checkout()">Lanjut ke Checkout →</button></aside>`;
  }
  $('#app').innerHTML =
    `<div class="wrap"><div class="crumb"><a href="index.html">Beranda</a> / <b>Keranjang Belanja</b></div><div class="sh"><div><small class="pu">PESANAN LANGSUNG DI KAMPUS</small><h1>Keranjang Belanja Kamu <span class="bdg">${EMPTY ? 0 : c.items.length} Item</span></h1><small>Item dikelompokkan berdasarkan lokasi pos pickup & penjual Ormawa untuk kemudahan serah terima.</small></div><div class="col"><span class="bdg ok">Akun Mahasiswa Terverifikasi (NIM Aktif Politeknik Media Kreatif Jakarta)</span><button class="btn o s" onclick="EMPTY=!EMPTY;drawCart()">${EMPTY ? 'Kembali ke Isi Keranjang' : 'Beralih Preview Kosong'}</button></div></div>
<div class="${show ? 'two' : ''}"><div>${main}</div>${side}</div>
<div class="sh sec"><div><small class="pu">TAMBAH PELENGKAP HEMAT</small><h2>Rekomendasi Tambahan Untukmu</h2><small>Jajanan dan pernak pernik murah meriah dari spot yang searah dengan titik pickup kamu.</small></div><a class="lk" href="index.html#katalog">Lihat Semua Rekomendasi</a></div><div class="g4">${rek.map(card).join('')}</div></div>`;
}
async function selCart(x, v) {
  await API.cartSel(x, v);
  drawCart();
}
async function delCart(x) {
  await API.cartDel(x);
  drawCart();
  layout();
}
async function qtyCart(x, dl) {
  const delta = Math.trunc(Number(dl));
  if (!Number.isFinite(delta) || delta === 0) return;
  const r = await API.cartQty(x, delta);
  if (!r.ok) toast(r.msg);
  drawCart();
  layout();
}
async function useV() {
  const c = await API.cart();
  const selected = c.items.filter((i) => i.sel);
  if (!selected.length || c.sub <= 0) {
    toast('Pilih minimal satu produk sebelum menerapkan voucher');
    return;
  }
  const r = await API.voucher($('#vin').value);
  toast(r.msg);
  drawCart();
}
async function checkout() {
  const c = await API.cart();
  const selected = c.items.filter((i) => i.sel);
  if (!selected.length) {
    return toast('Pilih minimal satu produk di keranjang');
  }
  sessionStorage.setItem('km_checkout_data', JSON.stringify({
    items: selected,
    voucher: c.voucher || '',
    sub: c.sub,
    paket: c.paket,
    vc: c.vc,
    total: c.total,
    qty: c.qty,
  }));
  location.href = 'checkout.html';
}

/* ---------- Riwayat pesanan ---------- */
let OF = 'Semua',
  OQ = '',
  OY = '2026';
const SL = {
  'Menunggu Konfirmasi': 'Menunggu Konfirmasi',
  'Menunggu Verifikasi Bayar': 'Menunggu Verifikasi Bayar',
  Diproses: 'Sedang Diproses',
  'Siap Diambil': 'Siap Diambil di Titik Kampus',
  Selesai: 'Pesanan Selesai',
  Dibatalkan: 'Dibatalkan',
};
const SC = {
  'Menunggu Konfirmasi': 'wn',
  'Menunggu Verifikasi Bayar': 'wn',
  Diproses: 'pu',
  'Siap Diambil': 'tl',
  Selesai: 'ok',
  Dibatalkan: 'er',
};
const RT = { 5: 'Sangat Baik', 4: 'Baik', 3: 'Cukup', 2: 'Kurang', 1: 'Buruk' };

async function pPesanan() {
  $('#app').innerHTML = `
    <div class="wrap">
      <div class="sh">
        <div>
          <small class="pu">STATUS TRANSAKSI & SERAH TERIMA</small>
          <h1>Pesanan Saya</h1>
          <small>Pantau alur 4 tahap pesanan kampus: Konfirmasi → Diproses → Siap Diambil → Selesai.</small>
        </div>
        <div class="row" id="ost"></div>
      </div>
      <div class="cd row sp wr">
        <div class="row wr" id="otab"></div>
        <div class="row"><input id="osr" placeholder="Cari kode transaksi / produk..."></div>
      </div>
      <div id="olist"></div>
    </div>
  `;

  $('#osr').oninput = (e) => {
    OQ = e.target.value;
    drawOrders();
  };
  drawOrders();
}

async function drawOrders() {
  const all = await API.orders(),
    n = (s) => all.filter((o) => o.status == s).length;
  const L = all.filter(
    (o) =>
      (OF == 'Semua' || o.status == OF || (OF == 'Menunggu Konfirmasi' && o.status == 'Menunggu Verifikasi Bayar')) &&
      (!OQ ||
        (o.id + o.items.map((i) => i.nama).join(' ')).toLowerCase().includes(OQ.toLowerCase())),
  );

  $('#ost').innerHTML = `
    <div class="cd stt2"><small>Menunggu Konfirmasi</small><b>${n('Menunggu Konfirmasi') + n('Menunggu Verifikasi Bayar')} Pesanan</b></div>
    <div class="cd stt2"><small>Diproses / Siap</small><b>${n('Diproses') + n('Siap Diambil')} Pesanan</b></div>
    <div class="cd stt2"><small>Tuntas Selesai</small><b>${n('Selesai')} Pesanan</b></div>
  `;

  $('#otab').innerHTML = [
    ['Semua', ''],
    ['Menunggu Konfirmasi', n('Menunggu Konfirmasi') + n('Menunggu Verifikasi Bayar')],
    ['Diproses', n('Diproses')],
    ['Siap Diambil', n('Siap Diambil')],
    ['Selesai', n('Selesai')],
  ]
    .map(
      ([k, c]) =>
        `<button class="ch ${OF == k ? 'on' : ''}" onclick="OF='${k}';drawOrders()">${k} ${c !== '' ? `<span class="bdg">${c}</span>` : ''}</button>`,
    )
    .join('');

  $('#olist').innerHTML = L.length
    ? L.map(oc).join('')
    : '<div class="cd empty">Belum ada pesanan dengan status ini.</div>';
}

function oc(o) {
  const done = o.status == 'Selesai';
  let step = 1;
  if (o.status === 'Diproses') step = 2;
  else if (o.status === 'Siap Diambil') step = 3;
  else if (o.status === 'Selesai') step = 4;

  const isCOD = o.metode.toLowerCase().includes('cod') || o.metode.toLowerCase().includes('tunai');

  const loc = `
    <div class="cd in">
      <div class="row sp wr">
        <div>
          <small class="pu">TITIK TEMU SERAH TERIMA KAMPUS</small>
          <div style="font-size: 1rem; margin: 2px 0;"><b>${esc(o.titik)}</b></div>
          <small>🕒 Jam Ambil: <b>${esc(o.jadwal)}</b>${o.catatan_janjian ? ` • 💬 Catatan Janjian: "${esc(o.catatan_janjian)}"` : ''}</small>
        </div>
        <div style="text-align: right;">
          ${o.status === 'Siap Diambil' ? `<button class="btn o s" onclick="showQR('${o.id}')">Kode QR Ambil</button>` : ''}
          ${o.bukti_bayar ? `<div style="font-size:11px; color:#15803d; margin-top:4px;">✓ Bukti Bayar Terlampir</div>` : ''}
        </div>
      </div>
    </div>
    <div class="row sp" style="margin-top: 10px;">
      <small class="pu">4 TAHAPAN SERAH TERIMA PESANAN</small>
      <small>Status: <b>${SL[o.status] || o.status}</b></small>
    </div>
    <div class="prg">
      ${[
        '1. Menunggu Konfirmasi',
        '2. Diproses Penjual',
        '3. Siap Diambil di Titik Temu',
        '4. Selesai'
      ].map((t, i) => `<div class="${i < step ? 'on' : ''}"><span></span><small>${t}</small></div>`).join('')}
    </div>
  `;

  const items = o.items
    .map(
      (i, x) => `
        <div class="oi">
          <div class="row">
            <span class="tg ${TC[i.tipe] || 'pu'}">${i.tipe}</span>
            <small>${i.penjual}</small>
          </div>
          <div class="row sp" style="gap: 12px;">
            <div class="th" style="width:48px;height:48px;border-radius:10px;background:var(--ps);position:relative;overflow:hidden;flex-shrink:0;display:grid;place-items:center;font-size:22px;">
              <span>${i.emoji || '📦'}</span>
              <img class="ph" src="${esc(prodImgSrc(i))}" alt="${esc(i.nama)}" onerror="this.remove()">
            </div>
            <div style="flex:1;min-width:0;">
              <b>${esc(i.nama)}${done ? ' × ' + i.qty : ''}</b>
              <small>${i.varian}</small>
            </div>
            <div class="rt">
              ${done ? '' : '<small>Harga</small>'}
              <b>${rp(done ? i.harga * i.qty : i.harga)}</b>
            </div>
          </div>
          ${done ? (i.ulasan 
            ? `<div class="rv"><small>Ulasan Anda:</small><span class="stt">${'★'.repeat(i.ulasan.rating)}</span> ${esc(i.ulasan.teks)}</div>` 
            : `<div class="rv"><small>Beri Ulasan Produk Ini:</small><textarea id="rt-${o.id}-${x}" rows="2" placeholder="Bagaimana produk ${esc(i.nama)} ini?"></textarea><div class="row sp"><select id="rs-${o.id}-${x}">${[5, 4, 3, 2, 1].map((r) => `<option value="${r}">${r} ★ ${RT[r]}</option>`).join('')}</select><button class="btn s" onclick="kirim('${o.id}',${x})">Kirim Ulasan</button></div></div>`
          ) : ''}
        </div>
      `
    )
    .join('');

  let actionButtons = '';
  if (o.status === 'Siap Diambil') {
    actionButtons = `
      <button class="btn o s" onclick="bukaChatPenjual('${esc(o.items[0].penjual)}')">Hubungi Penjual</button>
      <small style="color:#64748b;">Temui penjual di titik COD. Penjual akan menandai pesanan selesai setelah serah terima.</small>
    `;
  } else if (o.status === 'Selesai') {
    actionButtons = `
      <button class="btn o s" onclick="toast('E-Struk ${o.id} berhasil diunduh')">E-Struk</button>
      <button class="btn s" onclick="beliLagi('${o.id}')">Beli Lagi</button>
    `;
  } else {
    actionButtons = `
      <button class="btn o s" onclick="bukaChatPenjual('${esc(o.items[0].penjual)}')">Hubungi Penjual</button>
      ${(o.status === 'Menunggu Konfirmasi' || o.status === 'Menunggu Verifikasi Bayar')
        ? `<button class="btn o s" style="color:#ef4444;" onclick="batalkanPesananSaya('${o.id}')">Batalkan Pesanan</button>` : ''}
      <small style="color: #64748b;">${o.status === 'Diproses' ? 'Barang disiapkan sesuai jadwal' : (o.status === 'Dibatalkan' ? ('Dibatalkan' + (o.alasan_batal ? ': ' + esc(o.alasan_batal) : '')) : 'Menunggu konfirmasi penjual')}</small>
    `;
  }

  const foot = `
    <div class="row sp wr" style="margin-top: 10px; border-top: 1px solid #f1f5f9; padding-top: 10px;">
      <div>
        <b>Total: <span class="big">${rp(o.total)}</span></b>
        <span class="bdg ${isCOD ? 'wn' : 'ok'}" style="margin-left: 6px;">${esc(o.metode)}</span>
      </div>
      <div class="row wr">${actionButtons}</div>
    </div>
  `;

  return `<div class="cd"><div class="row sp wr"><div><b>${o.id}</b> • <small style="display:inline;">${o.waktu}</small></div><span class="bdg ${SC[o.status] || 'pu'}">${SL[o.status] || o.status}</span></div>${loc}${items}${foot}</div>`;
}
function showQR(id) {
  modal(`
    <div style="text-align:center; max-width: 360px; margin: 0 auto;">
      <h3 style="margin-bottom: 4px;">Tiket Pengambilan COD</h3>
      <small style="color:#64748b; margin-bottom: 14px;">Tunjukkan kode atau QR ini kepada penjual saat serah terima di titik kampus.</small>
      <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:18px; margin-bottom:14px;">
        <div id="qrCanvasBox" style="display:inline-block; background:#fff; padding:10px; border-radius:10px; border:1px solid #e2e8f0;"></div>
        <div style="margin-top: 12px; font-size: 26px; font-weight: 800; letter-spacing: 0.06em; color: var(--pr);">${esc(id)}</div>
        <button type="button" class="btn o s" style="margin-top:8px;" onclick="navigator.clipboard?.writeText('${esc(id)}');toast('Kode ${esc(id)} berhasil disalin!')">Salin Kode</button>
      </div>
      <button class="btn" style="width:100%;" onclick="modal()">Tutup</button>
    </div>
  `);
  const box = document.getElementById('qrCanvasBox');
  if (box && typeof QRCode !== 'undefined') {
    new QRCode(box, {
      text: id,
      width: 168,
      height: 168,
      colorDark: '#1e1b2e',
      colorLight: '#ffffff',
      correctLevel: QRCode.CorrectLevel.M,
    });
  } else if (box) {
    box.innerHTML = qr(id);
  }
}
async function beliLagi(id) {
  const o = (await API.orders()).find((x) => x.id == id);
  let ok = 0;
  for (const i of o.items) {
    const r = await API.cartAdd({ pid: i.pid, qty: i.qty });
    if (r.ok) ok++;
  }
  if (ok) location.href = 'keranjang.html';
  else toast('Stok produk tidak mencukupi');
}
async function setSt(id, s) {
  const r = await API.orderStatus(id, s);
  if (!r.ok) { toast(r.msg || 'Gagal mengubah status pesanan'); return; }
  toast('Status pesanan: ' + SL[s]);
  drawOrders();
  layout();
}
async function batalkanPesananSaya(id) {
  if (!confirm('Batalkan pesanan ' + id + '? Stok akan dikembalikan ke penjual.')) return;
  const r = await API.orderStatus(id, 'Dibatalkan', 'Dibatalkan pembeli');
  toast(r.ok ? 'Pesanan dibatalkan' : (r.msg || 'Gagal membatalkan pesanan'));
  if (r.ok) { drawOrders(); layout(); }
}
async function kirim(id, x) {
  const r = await API.review(id, x, {
    rating: +$(`#rs-${id}-${x}`).value,
    teks: $(`#rt-${id}-${x}`).value,
  });
  toast(r.ok ? 'Ulasanmu sudah terkirim' : r.msg);
  if (r.ok) drawOrders();
}

/* ---------- Mulai ---------- */
(async () => {
  SES = await API.session();
  if (!SES) {
    location.replace('masuk.html');
    return;
  }
  await layout();
  const pageFn = ({ beranda: pBeranda, produk: pProduk, keranjang: pKeranjang, pesanan: pPesanan })[PAGE];
  if (pageFn) pageFn();
})();
