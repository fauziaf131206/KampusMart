/* api.js — Lapisan Komunikasi Backend REST API KampusMart (PHP Native + MySQL).
   Menyediakan fungsi asynchronous yang kompatibel 100% dengan js/app.js dan js/auth.js.
*/

const API_BASE = 'api';

// Helper Titik COD KampusMart
const TITIK = {
  'Lobi Gedung A': {
    label: 'Lobi Gedung Kuliah Bersama (Gedung A)',
    jam: 'Pickup: 13.00–16.30 WIB',
    buka: 'Jam 10.00–16.00 WIB',
  },
  'Kantin Pusat': {
    label: 'Kantin Pusat / Spot COD Perpustakaan Utama',
    jam: 'Siap Diambil Jam Makan Siang',
    buka: 'Jam 11.00–14.00 WIB',
  },
  'Gedung PKM': {
    label: 'Gedung PKM / Student Center',
    jam: 'Pickup: 10.00–16.00 WIB',
    buka: 'Jam 10.00–16.00 WIB',
  },
};

// Keranjang belanja dan voucher client-side (terisolasi per user di localStorage)
let _cartUserKey = 'guest';

function setCartUser(user) {
  _cartUserKey = user && (user.id || user.user_uid) ? String(user.id || user.user_uid) : 'guest';
}

function getCartStorageKey() {
  return `kampusmart_cart_${_cartUserKey}`;
}

function getVoucherStorageKey() {
  return `kampusmart_voucher_${_cartUserKey}`;
}

function getLocalCart() {
  try {
    return JSON.parse(localStorage.getItem(getCartStorageKey())) || [];
  } catch (e) {
    return [];
  }
}

function saveLocalCart(cart) {
  try {
    localStorage.setItem(getCartStorageKey(), JSON.stringify(cart));
  } catch (e) {}
}

function getLocalVoucher() {
  try {
    return localStorage.getItem(getVoucherStorageKey()) || null;
  } catch (e) {
    return null;
  }
}

function saveLocalVoucher(voucher) {
  try {
    if (voucher) {
      localStorage.setItem(getVoucherStorageKey(), voucher);
    } else {
      localStorage.removeItem(getVoucherStorageKey());
    }
  } catch (e) {}
}

// Request helper dengan session cookie credentials
async function req(url, options = {}) {
  const opt = {
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(options.headers || {}),
    },
    ...options,
  };
  let res;
  try {
    res = await fetch(url, opt);
  } catch (err) {
    console.error('API Network Error:', err);
    return { ok: false, msg: 'Gagal terhubung ke server backend' };
  }

  const rawText = await res.text();
  try {
    return JSON.parse(rawText);
  } catch (parseErr) {
    console.error('API Invalid JSON Response (HTTP ' + res.status + '):', rawText);
    return {
      ok: false,
      msg: `Respon server tidak valid (HTTP ${res.status}). Periksa log server.`,
    };
  }
}

const API = {
  // Sesi pengguna aktif: GET api/auth.php?action=me
  async session() {
    const res = await req(`${API_BASE}/auth.php?action=me`);
    if (res.ok && res.data) {
      setCartUser(res.data);
      return res.data;
    }
    setCartUser(null);
    return null;
  },

  // Pendaftaran: POST api/auth.php?action=register
  async register(f) {
    const res = await req(`${API_BASE}/auth.php?action=register`, {
      method: 'POST',
      body: JSON.stringify(f),
    });
    if (res.ok && res.data) setCartUser(res.data);
    return res;
  },

  // Masuk: POST api/auth.php?action=login
  async login(f) {
    const res = await req(`${API_BASE}/auth.php?action=login`, {
      method: 'POST',
      body: JSON.stringify(f),
    });
    if (res.ok && res.data) setCartUser(res.data);
    return res;
  },

  // Keluar: POST api/auth.php?action=logout
  async logout() {
    await req(`${API_BASE}/auth.php?action=logout`, { method: 'POST' });
    saveLocalVoucher(null);
    setCartUser(null);
    try {
      sessionStorage.removeItem('km_checkout_data');
    } catch (e) {}
  },

  // Mitra Penjual Resmi: GET api/products.php?action=mitra
  async mitra() {
    const res = await req(`${API_BASE}/products.php?action=mitra`);
    return res.ok ? res.data : [];
  },

  // Titik COD: GET api/products.php?action=titik_cod
  async titikCOD() {
    const res = await req(`${API_BASE}/products.php?action=titik_cod`);
    return res.ok ? res.data : [];
  },

  // List Produk dengan filter: GET api/products.php
  async produk(f = {}) {
    const params = new URLSearchParams();
    if (f.kat && f.kat !== 'semua') params.set('kat', f.kat);
    if (f.jual && f.jual !== 'semua') params.set('jual', f.jual);
    if (f.titik && f.titik !== 'semua') params.set('titik', f.titik);
    if (f.seller_id) params.set('seller_id', f.seller_id);
    if (f.q) params.set('q', f.q);
    if (f.sort) params.set('sort', f.sort);
    if (f.all) params.set('all', '1');

    const res = await req(`${API_BASE}/products.php?${params.toString()}`);
    return res.ok ? res.data : [];
  },

  // Detail Produk berdasarkan ID: GET api/products.php?id=:id
  async produkById(id) {
    const res = await req(`${API_BASE}/products.php?id=${id}`);
    return res.ok ? res.data : null;
  },

  // Produk Terkait: GET api/products.php?action=terkait
  async terkait(excludeId, kat) {
    const params = new URLSearchParams({ action: 'terkait' });
    if (excludeId) params.set('exclude_id', excludeId);
    if (kat) params.set('kat', kat);
    const res = await req(`${API_BASE}/products.php?${params.toString()}`);
    return res.ok ? res.data : [];
  },

  // Rekomendasi Produk: GET api/products.php?action=rekomendasi
  async rekomendasi() {
    const res = await req(`${API_BASE}/products.php?action=rekomendasi`);
    return res.ok ? res.data : [];
  },

  // Simpan / Edit / Hapus Produk (Penjual) - Mendukung FormData (upload foto) maupun JSON
  async saveProduct(p) {
    if (p instanceof FormData) {
      try {
        const resp = await fetch(`${API_BASE}/products.php`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
          body: p,
        });
        const txt = await resp.text();
        try {
          return JSON.parse(txt);
        } catch (e) {
          console.error('Invalid JSON saveProduct:', txt);
          return { ok: false, msg: `Respon server tidak valid (HTTP ${resp.status})` };
        }
      } catch (err) {
        console.error('API Network Error:', err);
        return { ok: false, msg: 'Gagal terhubung ke server backend' };
      }
    }
    if (p.id) {
      return await req(`${API_BASE}/products.php`, {
        method: 'PUT',
        body: JSON.stringify(p),
      });
    } else {
      return await req(`${API_BASE}/products.php`, {
        method: 'POST',
        body: JSON.stringify(p),
      });
    }
  },

  async deleteProduct(id) {
    return await req(`${API_BASE}/products.php?id=${id}`, {
      method: 'DELETE',
    });
  },

  // ================= KERANJANG BELANJA =================
  async cart() {
    const cart = getLocalCart();
    const voucher = getLocalVoucher();

    // Dapatkan data produk terbaru dari server untuk setiap item di keranjang
    const items = [];
    for (const item of cart) {
      const p = await this.produkById(item.pid);
      if (p) {
        items.push({
          ...item,
          p,
        });
      }
    }

    const s = items.filter((i) => i.sel);
    const sub = s.reduce((a, i) => a + i.p.harga * i.qty, 0);
    const paket = s.reduce((a, i) => a + (i.p.paket ? Math.floor(i.qty / 2) * 10000 : 0), 0);
    const vc = voucher && sub ? Math.min(10000, sub - paket) : 0;
    const total = Math.max(0, sub - paket - vc);

    return {
      items,
      voucher,
      sub,
      paket,
      vc,
      total,
      qty: s.reduce((a, i) => a + i.qty, 0),
      n: s.length,
    };
  },

  async cartAdd({ pid, warna = '', ukuran = '', varian = '', qty = 1 }) {
    const q = Math.floor(Number(qty));
    if (!Number.isFinite(q) || q <= 0) {
      return { ok: false, msg: 'Jumlah produk harus bilangan bulat positif' };
    }

    const p = await this.produkById(pid);
    if (!p) return { ok: false, msg: 'Produk tidak ditemukan' };

    const cart = getLocalCart();
    const have = cart.filter((i) => i.pid == pid).reduce((a, i) => a + Math.floor(Number(i.qty) || 0), 0);
    if (have + q > p.stok) {
      return { ok: false, msg: `Jumlah melebihi stok tersedia (stok: ${p.stok})` };
    }

    const ex = cart.find(
      (i) =>
        i.pid == pid &&
        (i.warna || '') == warna &&
        (i.ukuran || '') == ukuran &&
        (i.varian || '') == varian,
    );
    if (ex) {
      ex.qty = Math.floor(Number(ex.qty) || 0) + q;
      ex.sel = 1;
    } else {
      cart.push({ pid, warna, ukuran, varian, qty: q, sel: 1 });
    }
    saveLocalCart(cart);
    return { ok: true };
  },

  async cartQty(x, d) {
    const delta = Math.trunc(Number(d));
    if (!Number.isFinite(delta) || delta === 0) {
      return { ok: false, msg: 'Perubahan jumlah tidak valid' };
    }

    const cart = getLocalCart();
    const i = cart[x];
    if (!i) return { ok: false, msg: 'Item tidak ditemukan di keranjang' };

    const p = await this.produkById(i.pid);
    if (!p) return { ok: false, msg: 'Produk tidak ditemukan' };

    const have = cart.filter((c) => c.pid == i.pid).reduce((a, c) => a + Math.floor(Number(c.qty) || 0), 0);
    if (delta > 0 && have + delta > p.stok) {
      return { ok: false, msg: `Jumlah melebihi stok tersedia (stok: ${p.stok})` };
    }

    i.qty = Math.floor(Number(i.qty) || 0) + delta;
    if (i.qty < 1) cart.splice(x, 1);
    saveLocalCart(cart);
    return { ok: true };
  },

  async cartSel(x, v) {
    const cart = getLocalCart();
    (x < 0 ? cart : [cart[x]]).forEach((i) => {
      if (i) i.sel = v ? 1 : 0;
    });
    saveLocalCart(cart);
  },

  async cartDel(x) {
    let cart = getLocalCart();
    if (x < 0) {
      cart = cart.filter((i) => !i.sel);
    } else {
      cart.splice(x, 1);
    }
    saveLocalCart(cart);
  },

  // Validasi Voucher
  async voucher(kode) {
    if (!kode || !kode.trim()) {
      saveLocalVoucher(null);
      return { ok: true, msg: 'Voucher dilepas' };
    }
    const cartData = await this.cart();
    const selected = cartData.items.filter((i) => i.sel);
    if (!selected.length || cartData.sub <= 0) {
      return { ok: false, msg: 'Pilih minimal satu produk sebelum menerapkan voucher' };
    }
    if (kode.trim().toUpperCase() !== 'KAMPUSHEMAT') {
      return { ok: false, msg: 'Kode voucher tidak valid' };
    }
    saveLocalVoucher('KAMPUSHEMAT');
    return { ok: true, msg: 'Voucher dipakai, hemat Rp 10.000' };
  },

  // ================= PESANAN (ORDERS) =================
  // GET Riwayat Pesanan: GET api/orders.php
  async orders() {
    const res = await req(`${API_BASE}/orders.php`);
    return res.ok ? res.data : [];
  },

  // POST Checkout Pesanan: POST api/orders.php (Mendukung JSON atau FormData untuk upload bukti bayar)
  async orderCreate(payload) {
    const cart = getLocalCart();
    let res;

    if (payload instanceof FormData) {
      try {
        const resp = await fetch(`${API_BASE}/orders.php`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'application/json' },
          body: payload,
        });
        res = await resp.json();
      } catch (err) {
        console.error('API Fetch Error:', err);
        res = { ok: false, msg: 'Gagal terhubung ke server backend' };
      }
    } else {
      const { metode, titik_ambil = '', jadwal, catatan_janjian = '', bukti_bayar = '' } = payload;
      const selected = cart.filter((i) => i.sel);
      if (!selected.length) return { ok: false, msg: 'Pilih minimal satu item' };

      const voucher = getLocalVoucher();
      res = await req(`${API_BASE}/orders.php`, {
        method: 'POST',
        body: JSON.stringify({
          metode,
          titik_ambil,
          jadwal,
          catatan_janjian,
          bukti_bayar,
          voucher,
          items: selected,
        }),
      });
    }

    if (res.ok) {
      // Hapus item yang sudah di-checkout dari keranjang lokal
      const remainingCart = cart.filter((i) => !i.sel);
      saveLocalCart(remainingCart);
      saveLocalVoucher(null);
    }
    return res;
  },

  // Update Status Pesanan: POST api/orders.php?action=status
  async orderStatus(id, status, alasan = '') {
    return await req(`${API_BASE}/orders.php?action=status`, {
      method: 'POST',
      body: JSON.stringify({ id, status, alasan }),
    });
  },

  // Beri Ulasan: POST api/reviews.php
  async review(id, x, { rating, teks }) {
    return await req(`${API_BASE}/reviews.php`, {
      method: 'POST',
      body: JSON.stringify({
        order_code: id,
        item_index: x,
        rating,
        teks,
      }),
    });
  },

  // Moderasi Ulasan (Admin): PUT api/reviews.php
  async moderateReview(id, is_visible) {
    return await req(`${API_BASE}/reviews.php`, {
      method: 'PUT',
      body: JSON.stringify({ id, is_visible }),
    });
  },

  // Ulasan & Rating Toko Penjual: GET api/reviews.php
  async sellerReviews() {
    const res = await req(`${API_BASE}/reviews.php`);
    return res.ok ? res.data : { avg_rating: 0, total_reviews: 0, reviews: [] };
  },

  // Catatan Keuangan Penjual: GET api/finance.php
  async finance() {
    const res = await req(`${API_BASE}/finance.php`);
    return res.ok ? res.data : { total_pemasukan: 0, total_pengeluaran: 0, saldo_bersih: 0, transaksi: [] };
  },

  // Pengaturan Toko Penjual: GET & POST api/seller.php
  async sellerSettings(sellerId = null) {
    const q = sellerId ? `?seller_id=${sellerId}` : '';
    const res = await req(`${API_BASE}/seller.php${q}`);
    return res.ok ? res.data : null;
  },

  async saveSellerSettings(formData) {
    try {
      const resp = await fetch(`${API_BASE}/seller.php`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
        body: formData,
      });
      return await resp.json();
    } catch (err) {
      console.error('API Fetch Error:', err);
      return { ok: false, msg: 'Gagal menyimpan pengaturan toko' };
    }
  },

  // Endpoint Admin: GET & POST api/admin.php
  // ---------- Chat Pembeli <-> Admin (api/chat.php) ----------
  async chatThread(afterId = 0) {
    const res = await req(`${API_BASE}/chat.php?after_id=${afterId}`);
    return res.ok ? res.data : null;
  },
  async chatSend(pesan) {
    return await req(`${API_BASE}/chat.php`, { method: 'POST', body: JSON.stringify({ pesan }) });
  },
  async chatUnread() {
    const res = await req(`${API_BASE}/chat.php?action=unread`);
    return res.ok ? res.unread : 0;
  },
  async chatAdminThreads() {
    const res = await req(`${API_BASE}/chat.php?action=threads`);
    return res.ok ? res.data : [];
  },
  async chatAdminThread(buyerId, afterId = 0) {
    const res = await req(`${API_BASE}/chat.php?buyer_id=${buyerId}&after_id=${afterId}`);
    return res.ok ? res.data : null;
  },
  async chatAdminSend(buyerId, pesan) {
    return await req(`${API_BASE}/chat.php`, { method: 'POST', body: JSON.stringify({ buyer_id: buyerId, pesan }) });
  },

  // Catat keuangan manual penjual
  async financeAdd(tipe, nominal, keterangan, tanggal = '') {
    return await req(`${API_BASE}/finance.php`, {
      method: 'POST',
      body: JSON.stringify({ tipe, nominal, keterangan, tanggal }),
    });
  },

  async adminData(action) {
    const res = await req(`${API_BASE}/admin.php?action=${action}`);
    return res.ok ? res.data : [];
  },

  async verifySeller(seller_id, is_verified) {
    return await req(`${API_BASE}/admin.php`, {
      method: 'POST',
      body: JSON.stringify({
        action: 'verify_seller',
        seller_id,
        is_verified,
      }),
    });
  },
};
