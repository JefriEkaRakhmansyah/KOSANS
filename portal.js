const $ = (s) => document.querySelector(s);
const nav = [
  ["beranda", "⌂", "Beranda"],
  ["kamar", "▤", "Kamar Saya"],
  ["pembayaran", "▣", "Pembayaran"],
  ["reservasi", "▦", "Reservasi"],
  ["fasilitas", "⚒", "Fasilitas"],
  ["pengumuman", "♧", "Pengumuman"],
];

// Ambil sesi penghuni yang login dari masuk.html
let profile = null;
try {
  profile = JSON.parse(sessionStorage.getItem("kos_profile"));
} catch {}

// Jika belum login, kembalikan ke halaman masuk.html
if (!profile || !profile.id_customer) {
  alert("Silakan login sebagai penghuni terlebih dahulu.");
  location.href = "masuk.html";
}

$("#tenantName").textContent = profile.name;
$("#pageTitle").textContent = "Portal Penghuni";
$("#portalNav").innerHTML = nav
  .map(
    (x, i) =>
      `<a class="${i === 0 ? "active" : ""}" href="#tenant-${x[0]}"><span>${x[1]}</span>${x[2]}</a>`,
  )
  .join("");

const money = (n) => "Rp" + Number(n || 0).toLocaleString("id-ID");
const toast = (m) => {
  let t = $("#portalToast");
  t.textContent = m;
  t.classList.add("show");
  setTimeout(() => t.classList.remove("show"), 2600);
};

let bills = [];
let reservations = [];
let repairs = [];
let ann = [];

const roomGrade = String(profile.room || "A")
  .charAt(0)
  .toUpperCase();
const roomPrices = { A: 1200000, B: 1000000, C: 800000 };

const panel = (title, body) =>
  `<section class="portal-card"><h3>${title}</h3>${body}</section>`;
const block = (id, title, body) =>
  `<section class="portal-section" id="tenant-${id}"><div class="portal-section-heading"><div><small>KOSAN'S · PORTAL PENGHUNI</small><h2>${title}</h2></div><span class="section-heading-mark" aria-hidden="true">⌂</span></div><div class="portal-section-body">${body}</div></section>`;

async function loadPortalData() {
  try {
    const res = await fetch(
      `api/portal.php?action=init&id_customer=${encodeURIComponent(profile.id_customer)}`,
    );
    const data = await res.json();
    bills = data.bills || [];
    reservations = data.reservations || [];
    repairs = data.repairs || [];
    ann = data.announcements || [];
    renderPortal();
  } catch (err) {
    console.error("Gagal memuat data portal:", err);
    toast("Gagal memuat data dari server.");
  }
}

function renderPortal() {
  const unpaidBill = bills.find((b) => b.status !== "Lunas") || bills[0];
  let sections = [];

  sections.push(
    block(
      "beranda",
      "Selamat Datang",
      `
    <div class="portal-hero portal-hero-photo"><div><p>PORTAL PENGHUNI KOSAN'S</p><h2>Selamat datang, ${profile.name}!</h2><p>Semua kebutuhan tempat tinggalmu dapat dikelola dari satu halaman. Pilih menu di sebelah kiri untuk menuju bagian yang kamu perlukan.</p></div></div>
    <div class="portal-stats">
      <article><small>Kamar Saya</small><b>${profile.room || "Belum ditentukan"}</b><span>Kos khusus pria</span></article>
      <article><small>Tagihan berikutnya</small><b>${money(unpaidBill?.amount || 0)}</b><span>${unpaidBill?.period || "Tidak ada tagihan"}</span></article>
      <article><small>Status pembayaran</small><b>${unpaidBill?.status || "Lunas / Kosong"}</b><span>Periksa menu pembayaran</span></article>
      <article><small>Pengajuan aktif</small><b>${reservations.filter((r) => r.status === "Menunggu").length}</b><span>Reservasi menunggu</span></article>
    </div>
    <div class="portal-dashboard-grid">
      <article class="portal-info-tile"><small>Fasilitas hunian</small><b>Wi-Fi · Parkir</b><span>Fasilitas bersama tersedia</span></article>
      <article class="portal-info-tile"><small>Keluhan berjalan</small><b>${repairs.filter((r) => r.status !== "Selesai").length}</b><span>Laporan perbaikan kamu</span></article>
      <article class="portal-info-tile"><small>Pengumuman terbaru</small><b>${ann.length}</b><span>Informasi dari pengelola</span></article>
    </div>
    <div class="portal-card"><h3>Akses Cepat</h3><div class="portal-actions"><a href="#tenant-pembayaran">Lihat Tagihan</a><a href="#tenant-reservasi">Ajukan Reservasi</a><a href="#tenant-fasilitas">Lapor Perbaikan</a></div></div>
  `,
    ),
  );

  sections.push(
    block(
      "kamar",
      "Informasi Kamar",
      panel(
        "Detail Hunian",
        `
    <div class="portal-room"><div><span class="tag">KOS KHUSUS PRIA</span><h3>${profile.room || "Belum ada kamar"}</h3><p>Hunian KOSAN'S · Surabaya</p><p>Kelas kamar: ${roomGrade}</p><p>Harga sewa: <b>${money(roomPrices[roomGrade] || 1200000)} / bulan</b></p><p><b>Status:</b> Aktif</p></div></div>
    <p>Untuk perubahan kamar, silakan ajukan permintaan melalui bagian Reservasi.</p>
  `,
      ),
    ),
  );

  sections.push(
    block(
      "pembayaran",
      "Tagihan & Riwayat Pembayaran",
      panel(
        "Daftar Tagihan",
        `${bills.length ? `<div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>Periode</th><th>Nominal</th><th>Jatuh Tempo</th><th>Status</th><th>Aksi</th></tr></thead><tbody>${bills.map((b, i) => `<tr><td>${b.period || "-"}</td><td>${money(b.amount)}</td><td>${b.due || "-"}</td><td><span class="status-pill">${b.status}</span></td><td>${b.status === "Menunggu" ? `<button class="portal-btn" onclick="pay(${i})">Bayar</button>` : "-"}</td></tr>`).join("")}</tbody></table></div>` : "Belum ada tagihan."}`,
      ),
    ),
  );

  sections.push(
    block(
      "reservasi",
      "Reservasi & Perpanjangan",
      panel(
        "Ajukan Permintaan",
        `
    <form id="reservationForm" class="portal-form">
      <label>Jenis pengajuan<select name="type"><option>Perpanjangan sewa</option><option>Pindah kamar</option><option>Reservasi kamar tambahan</option></select></label>
      <label>Tanggal mulai<input type="date" name="date" required></label>
      <label>Durasi / keterangan<input name="duration" placeholder="Contoh: 6 bulan" required></label>
      <label>Catatan<textarea name="note"></textarea></label>
      <button class="portal-btn">Kirim Pengajuan</button>
    </form>
    <h3>Riwayat Pengajuan</h3>
    ${reservations.map((r) => `<p class="portal-list-item"><b>${r.type}</b> · ${r.date} (${r.duration}) — <span class="status-pill">${r.status}</span></p>`).join("") || "<p>Belum ada pengajuan.</p>"}
  `,
      ),
    ),
  );

  sections.push(
    block(
      "fasilitas",
      "Fasilitas & Laporan Perbaikan",
      panel(
        "Fasilitas Bersama",
        `
    <div class="portal-facilities"><span>Wi-Fi</span><span>Laundry</span><span>Dapur bersama</span><span>Ruang santai</span><span>Parkir</span><span>CCTV</span></div>
    <hr>
    <h3>Laporkan Perbaikan</h3>
    <form id="repairForm" class="portal-form">
      <label>Lokasi<select name="area"><option>Kamar</option><option>Kamar mandi</option><option>Dapur bersama</option><option>Area umum</option></select></label>
      <label>Deskripsi kendala<textarea name="desc" required></textarea></label>
      <button class="portal-btn">Kirim Laporan</button>
    </form>
    <h3>Riwayat Laporan</h3>
    ${repairs.map((r) => `<p class="portal-list-item"><b>${r.area}</b>: ${r.desc} — <span class="status-pill">${r.status}</span></p>`).join("") || "<p>Belum ada laporan.</p>"}
  `,
      ),
    ),
  );

  sections.push(
    block(
      "pengumuman",
      "Pengumuman Pengelola",
      ann
        .map(
          (a) =>
            `<article class="portal-ann"><small>${a.date}</small><h3>${a.title}</h3><p>${a.body || ""}</p></article>`,
        )
        .join("") || "<p>Belum ada pengumuman.</p>",
    ),
  );

  $("#portalContent").innerHTML = sections.join("");
  bindPortalEvents();
}

window.pay = (i) => {
  const bill = bills[i];
  if (!bill || bill.status !== "Menunggu") return;
  const old = document.querySelector(".tenant-payment-modal");
  if (old) old.remove();

  const modal = document.createElement("div");
  modal.className = "tenant-payment-modal";
  modal.innerHTML = `<div class="tenant-payment-dialog" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
    <button type="button" class="tenant-payment-close" aria-label="Tutup">×</button>
    <p class="eyebrow">KOSAN'S · PEMBAYARAN</p><h2 id="paymentTitle">Selesaikan Pembayaran</h2>
    <p class="tenant-payment-subtitle">Pindai QR Code pembayaran melalui aplikasi e-wallet atau mobile banking yang mendukung QRIS.</p>
    <div class="tenant-payment-summary"><span>Periode tagihan</span><b>${bill.period || "-"}</b><span>Total pembayaran</span><strong>${money(bill.amount)}</strong><span>Jatuh tempo</span><b>${bill.due || "-"}</b></div>
    <div class="tenant-qris-placeholder"><div class="tenant-qris-icon"><span>▦</span></div><b>QRIS KOSAN'S</b><p>QR Code pembayaran akan ditampilkan di area ini setelah QRIS resmi milik pengelola dihubungkan.</p><small>Belum tersedia · Prototype</small></div>
    <div class="tenant-payment-note">Jangan melakukan transfer ke rekening atau QR yang belum dikonfirmasi oleh pengelola.</div>
    <div class="tenant-payment-actions"><button type="button" class="portal-btn secondary" data-close>Batalkan</button><button type="button" class="portal-btn" data-paid>Saya Sudah Bayar</button></div>
  </div>`;
  document.body.append(modal);

  const close = () => modal.remove();
  modal.querySelector(".tenant-payment-close").onclick = close;
  modal.querySelector("[data-close]").onclick = close;
  modal.addEventListener("click", (e) => {
    if (e.target === modal) close();
  });

  modal.querySelector("[data-paid]").onclick = async () => {
    await fetch("api/portal.php?action=pay_bill", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ id: bill.id }),
    });
    close();
    toast("Konfirmasi pembayaran dicatat. Menunggu verifikasi admin.");
    loadPortalData();
  };
};

function bindPortalEvents() {
  $("#reservationForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    let d = Object.fromEntries(new FormData(e.target));
    await fetch("api/portal.php?action=add_reservation", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...d, id_customer: profile.id_customer }),
    });
    toast("Pengajuan reservasi berhasil dikirim.");
    e.target.reset();
    loadPortalData();
  });

  $("#repairForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    let d = Object.fromEntries(new FormData(e.target));
    await fetch("api/portal.php?action=add_repair", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...d, id_customer: profile.id_customer }),
    });
    toast("Laporan perbaikan berhasil dikirim.");
    e.target.reset();
    loadPortalData();
  });

  const links = [...document.querySelectorAll("#portalNav a")];
  const targets = nav.map((x) => document.getElementById("tenant-" + x[0]));
  function activateSection(id) {
    links.forEach((a) => {
      const active = a.hash === "#" + id;
      a.classList.toggle("active", active);
    });
    const item = nav.find((x) => "#tenant-" + x[0] === "#" + id);
    if (item) $("#pageTitle").textContent = item[2];
  }
  links.forEach((a) =>
    a.addEventListener("click", () => activateSection(a.hash.slice(1))),
  );
  const observer = new IntersectionObserver(
    (entries) => {
      const visible = entries
        .filter((en) => en.isIntersecting)
        .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
      if (visible) activateSection(visible.target.id);
    },
    { rootMargin: "-18% 0px -65% 0px", threshold: [0, 0.1, 0.25, 0.5] },
  );
  targets.forEach((t) => t && observer.observe(t));
}

// Muat seluruh data penghuni dari database saat halaman dibuka
loadPortalData();
