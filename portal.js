const $ = (s) => document.querySelector(s);
const nav = [
  ["beranda", "⌂", "Beranda"],
  ["kamar", "▤", "Kamar Saya"],
  ["pembayaran", "▣", "Pembayaran"],
  ["reservasi", "▦", "Reservasi"],
  ["fasilitas", "⚒", "Fasilitas"],
  ["pengumuman", "♧", "Pengumuman"],
];

let profile = null;
const money = (n) => "Rp" + Number(n || 0).toLocaleString("id-ID");
const escapeHtml = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (char) => {
    const entities = {
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    };
    return entities[char];
  });
const toast = (m) => {
  let t = $("#portalToast");
  t.textContent = m;
  t.classList.add("show");
  setTimeout(() => t.classList.remove("show"), 2600);
};

let authRedirectStarted = false;
function handlePortalAuthFailure(status) {
  if (authRedirectStarted) return;
  authRedirectStarted = true;
  toast(
    status === 401
      ? "Sesi login telah berakhir. Silakan masuk kembali."
      : "Akses penghuni ditolak. Silakan masuk kembali.",
  );
  setTimeout(() => location.replace("masuk.html"), 1400);
}

async function requestPortal(url, options) {
  let response;
  try {
    response = await fetch(url, options);
  } catch {
    throw new Error("Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.");
  }

  let data;
  try {
    data = await response.json();
  } catch {
    data = null;
  }

  if (response.status === 401 || response.status === 403) {
    handlePortalAuthFailure(response.status);
    throw new Error("Sesi portal tidak valid.");
  }
  if (!response.ok || !data || data.success !== true) {
    throw new Error(
      data && typeof data.message === "string"
        ? data.message
        : "Permintaan gagal diproses. Silakan coba lagi.",
    );
  }

  return data;
}

async function postPortalAction(action, payload) {
  return requestPortal(`api/portal.php?action=${encodeURIComponent(action)}`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });
}

let bills = [];
let reservations = [];
let repairs = [];
let ann = [];

let roomGrade = "A";
const roomPrices = { A: 1200000, B: 1000000, C: 800000 };

const panel = (title, body) =>
  `<section class="portal-card"><h3>${escapeHtml(title)}</h3>${body}</section>`;
const block = (id, title, body) =>
  `<section class="portal-section" id="tenant-${escapeHtml(id)}"><div class="portal-section-heading"><div><small>KOSAN'S · PORTAL PENGHUNI</small><h2>${escapeHtml(title)}</h2></div><span class="section-heading-mark" aria-hidden="true">⌂</span></div><div class="portal-section-body">${body}</div></section>`;

async function loadPortalData() {
  try {
    const data = await requestPortal("api/portal.php?action=init");
    if (
      !data.profile ||
      typeof data.profile.id_customer !== "string" ||
      !Array.isArray(data.bills) ||
      !Array.isArray(data.reservations) ||
      !Array.isArray(data.repairs) ||
      !Array.isArray(data.announcements)
    ) {
      throw new Error("Respons data portal tidak lengkap atau tidak valid.");
    }

    profile = data.profile;
    roomGrade = String(profile.room || "A").charAt(0).toUpperCase();
    $("#tenantName").textContent = profile.name || "Penghuni";
    $("#pageTitle").textContent = "Portal Penghuni";
    $("#portalNav").innerHTML = nav
      .map(
        (x, i) =>
          `<a class="${i === 0 ? "active" : ""}" href="#tenant-${x[0]}"><span>${x[1]}</span>${x[2]}</a>`,
      )
      .join("");
    bills = data.bills;
    reservations = data.reservations;
    repairs = data.repairs;
    ann = data.announcements;
    renderPortal();
  } catch (err) {
    if (!authRedirectStarted) {
      console.error("Gagal memuat data portal:", err);
      toast(err instanceof Error ? err.message : "Gagal memuat data portal.");
    }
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
    <div class="portal-hero portal-hero-photo"><div><p>PORTAL PENGHUNI KOSAN'S</p><h2>Selamat datang, ${escapeHtml(profile.name)}!</h2><p>Semua kebutuhan tempat tinggalmu dapat dikelola dari satu halaman. Pilih menu di sebelah kiri untuk menuju bagian yang kamu perlukan.</p></div></div>
    <div class="portal-stats">
      <article><small>Kamar Saya</small><b>${escapeHtml(profile.room || "Belum ditentukan")}</b><span>Kos khusus pria</span></article>
      <article><small>Tagihan berikutnya</small><b>${unpaidBill ? money(unpaidBill.amount) : "-"}</b><span>${escapeHtml(unpaidBill?.period || "Belum ada tagihan")}</span></article>
      <article><small>Status pembayaran</small><b>${escapeHtml(unpaidBill?.status || "Belum ada tagihan")}</b><span>Periksa menu pembayaran</span></article>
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
    <div class="portal-room"><div><span class="tag">KOS KHUSUS PRIA</span><h3>${escapeHtml(profile.room || "Belum ada kamar")}</h3><p>Hunian KOSAN'S · Surabaya</p><p>Kelas kamar: ${escapeHtml(roomGrade)}</p><p>Harga sewa: <b>${money(roomPrices[roomGrade] || 1200000)} / bulan</b></p><p><b>Status:</b> Aktif</p></div></div>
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
        "Tagihan dan Invoice",
        `${bills.length ? `<div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>ID Tagihan</th><th>Periode</th><th>Nominal</th><th>Metode</th><th>Jatuh Tempo</th><th>Dilaporkan</th><th>Dikonfirmasi</th><th>Status</th><th>Nomor Invoice / PDF</th><th>Aksi</th></tr></thead><tbody>${bills.map((b, i) => {
          const invoice = b.invoice_status === "Berhasil" && b.invoice_file_available && b.invoice_id
            ? `<div class="invoice-actions"><a class="portal-btn secondary invoice-action" aria-label="Buka invoice PDF" target="_blank" rel="noopener" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M2.5 10s2.7-5 7.5-5 7.5 5 7.5 5-2.7 5-7.5 5-7.5-5-7.5-5Z"/><circle cx="10" cy="10" r="2.2"/></svg><span>Buka PDF</span></a><a class="portal-btn secondary invoice-action" aria-label="Unduh invoice PDF" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}&download=1"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M10 2.5v9m0 0 3.5-3.5M10 11.5 6.5 8M3 13v3.5h14V13"/></svg><span>Unduh PDF</span></a></div>`
            : b.status === "Lunas"
              ? `<span class="portal-muted">${b.invoice_status === "Berhasil" ? "PDF tidak tersedia; admin perlu memulihkannya" : `PDF ${escapeHtml(b.invoice_status || "belum tersedia")}`}</span>`
              : "-";
          const statusNote = b.status === "Ditolak" && b.note
            ? `<br><small class="portal-muted">${escapeHtml(b.note)}</small>`
            : "";
          const action = b.status === "Menunggu"
            ? `<button class="portal-btn" onclick="pay(${i})">Bayar / Pilih Metode</button>`
            : b.status === "Menunggu verifikasi admin"
              ? '<span class="portal-muted">Menunggu verifikasi admin</span>'
              : "-";
          return `<tr><td>${escapeHtml(b.display_id || "-")}</td><td>${escapeHtml(b.period || "-")}</td><td>${money(b.amount)}</td><td>${escapeHtml(b.method || "-")}</td><td>${escapeHtml(b.due || "-")}</td><td>${escapeHtml(b.reported_at || "-")}</td><td>${escapeHtml(b.confirmed_at || "-")}</td><td><span class="status-pill">${escapeHtml(b.status)}</span>${statusNote}</td><td>${b.invoice_number ? `<span class="invoice-display-id">${escapeHtml(b.invoice_number)}</span><br>` : escapeHtml("-")}${invoice}</td><td>${action}</td></tr>`;
        }).join("")}</tbody></table></div>` : "Belum ada tagihan."}`,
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
    ${reservations.map((r) => `<p class="portal-list-item"><b>${escapeHtml(r.type)}</b> · ${escapeHtml(r.date)} (${escapeHtml(r.duration)}) — <span class="status-pill">${escapeHtml(r.status)}</span></p>`).join("") || "<p>Belum ada pengajuan.</p>"}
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
    ${repairs.map((r) => `<p class="portal-list-item"><b>${escapeHtml(r.area)}</b>: ${escapeHtml(r.desc)} — <span class="status-pill">${escapeHtml(r.status)}</span></p>`).join("") || "<p>Belum ada laporan.</p>"}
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
            `<article class="portal-ann"><small>${escapeHtml(a.date)}</small><h3>${escapeHtml(a.title)}</h3><p>${escapeHtml(a.body || "")}</p></article>`,
        )
        .join("") || "<p>Belum ada pengumuman.</p>",
    ),
  );

  $("#portalContent").innerHTML = sections.join("");
  bindPortalEvents();
}

window.pay = async (i) => {
  const bill = bills[i];
  if (!bill || bill.status !== "Menunggu") return;
  if (!bill.method) {
    try {
      const result = await postPortalAction("set_payment_method", {
        id: bill.id,
        method: "QRIS",
      });
      bill.method = result.method;
    } catch (error) {
      if (!authRedirectStarted) {
        toast(error instanceof Error ? error.message : "Metode QRIS gagal disimpan.");
      }
      return;
    }
  }

  const old = document.querySelector(".tenant-payment-modal");
  if (old) old.remove();

  const whatsappNumber = window.KOSANS_CONTACT?.adminWhatsApp;
  const whatsappUrl =
    typeof whatsappNumber === "string" && /^\d{8,20}$/.test(whatsappNumber)
      ? `https://wa.me/${whatsappNumber}?text=${encodeURIComponent([
          "Halo Admin KOSAN'S, saya ingin melakukan pembayaran sewa kos secara offline.",
          "",
          "Berikut detail tagihan saya:",
          "",
          `Nama Penghuni: ${profile?.name || "-"}`,
          `Nomor Kamar: ${bill.room || profile?.room || "-"}`,
          `ID Tagihan: ${bill.display_id || "-"}`,
          `Periode Tagihan: ${bill.period || "-"}`,
          `Total Pembayaran: ${money(bill.amount)}`,
          "Metode Pembayaran: Offline",
          "",
          "Mohon informasi mengenai prosedur pembayaran offline.",
          "",
          "Terima kasih.",
        ].join("\n"))}`
      : null;

  const modal = document.createElement("div");
  modal.className = "tenant-payment-modal";
  modal.innerHTML = `<div class="tenant-payment-dialog" role="dialog" aria-modal="true" aria-labelledby="paymentTitle">
    <button type="button" class="tenant-payment-close" aria-label="Tutup">×</button>
    <p class="eyebrow">KOSAN'S · PEMBAYARAN</p><h2 id="paymentTitle">Selesaikan Pembayaran</h2>
    <p class="tenant-payment-subtitle">Pilih QRIS atau pembayaran langsung melalui admin.</p>
    <div class="tenant-payment-summary"><span>ID tagihan</span><b>${escapeHtml(bill.display_id || "-")}</b><span>Periode tagihan</span><b>${escapeHtml(bill.period || "-")}</b><span>Total pembayaran</span><strong>${money(bill.amount)}</strong><span>Jatuh tempo</span><b>${escapeHtml(bill.due || "-")}</b></div>
    <div class="tenant-payment-methods" role="group" aria-label="Pilih metode pembayaran">
      <button type="button" class="tenant-payment-method" data-method="QRIS">QRIS<small>Bayar dengan pindai kode</small></button>
      <button type="button" class="tenant-payment-method" data-method="Offline">Offline<small>Hubungi admin via WhatsApp</small></button>
    </div>
    <div class="tenant-payment-content"></div>
    <div class="tenant-payment-note">Jangan melakukan transfer ke rekening atau QR yang belum dikonfirmasi oleh pengelola.</div>
    <div class="tenant-payment-actions"><button type="button" class="portal-btn secondary" data-close>Batalkan</button></div>
  </div>`;
  document.body.append(modal);

  const close = () => modal.remove();
  modal.querySelector(".tenant-payment-close").onclick = close;
  modal.querySelector("[data-close]").onclick = close;
  modal.addEventListener("click", (e) => {
    if (e.target === modal) close();
  });

  const renderPaymentMethod = (method) => {
    modal.querySelectorAll("[data-method]").forEach((button) => {
      const selected = button.dataset.method === method;
      button.classList.toggle("active", selected);
      button.setAttribute("aria-pressed", selected ? "true" : "false");
    });

    const content = modal.querySelector(".tenant-payment-content");
    if (method === "QRIS") {
      content.innerHTML = `<div class="tenant-qris-panel">
        <b>QRIS KOSAN'S</b>
        <img class="tenant-qris-image" src="assets/images/qris-kosans.jpeg" alt="QRIS KOSAN'S">
        <p>QRIS ini bersifat statis. Masukkan nominal <strong>${money(bill.amount)}</strong> secara manual sesuai tagihan.</p>
        <ol><li>Buka aplikasi mobile banking atau e-wallet yang mendukung QRIS.</li><li>Pindai kode QRIS di atas.</li><li>Masukkan nominal tagihan secara manual dan periksa nama merchant sebelum membayar.</li></ol>
        <button type="button" class="portal-btn" data-paid>Saya Sudah Bayar</button>
      </div>`;
      return;
    }

    content.innerHTML = `<div class="tenant-offline-panel">
      <b>Pembayaran Offline</b>
      <p>Pembayaran dilakukan secara langsung melalui admin. Membuka WhatsApp tidak mengubah status tagihan.</p>
      <ol><li>Hubungi admin dan ikuti prosedur pembayaran.</li><li>Lakukan pembayaran langsung kepada admin.</li><li>Setelah pembayaran diterima, tekan “Saya Sudah Bayar” untuk meminta verifikasi.</li></ol>
      ${whatsappUrl
        ? `<a class="portal-btn secondary" href="${escapeHtml(whatsappUrl)}" target="_blank" rel="noopener noreferrer">Hubungi Admin via WhatsApp</a>`
        : '<p class="portal-muted">Nomor WhatsApp admin belum tersedia. Hubungi pengelola melalui kanal resmi.</p>'}
      <button type="button" class="portal-btn" data-paid>Saya Sudah Bayar</button>
    </div>`;
  };

  modal.querySelectorAll("[data-method]").forEach((button) => {
    button.addEventListener("click", async () => {
      const method = button.dataset.method;
      if (bill.method === method) {
        renderPaymentMethod(method);
        return;
      }
      modal.querySelectorAll("[data-method]").forEach((option) => {
        option.disabled = true;
      });
      try {
        const result = await postPortalAction("set_payment_method", {
          id: bill.id,
          method,
        });
        bill.method = result.method;
        renderPaymentMethod(result.method);
      } catch (error) {
        if (!authRedirectStarted) {
          toast(error instanceof Error ? error.message : "Metode pembayaran gagal diperbarui.");
        }
      } finally {
        modal.querySelectorAll("[data-method]").forEach((option) => {
          option.disabled = false;
        });
      }
    });
  });

  renderPaymentMethod(bill.method || "QRIS");

  modal.addEventListener("click", async (event) => {
    const button = event.target.closest("[data-paid]");
    if (!button) return;
    button.disabled = true;
    try {
      await postPortalAction("pay_bill", { id: bill.id });
      close();
      toast("Konfirmasi pembayaran dicatat. Menunggu verifikasi admin.");
      await loadPortalData();
    } catch (error) {
      button.disabled = false;
      if (!authRedirectStarted) {
        toast(error instanceof Error ? error.message : "Konfirmasi pembayaran gagal.");
      }
    }
  });
};

function bindPortalEvents() {
  $("#reservationForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const d = Object.fromEntries(new FormData(form));
    try {
      await postPortalAction("add_reservation", d);
      toast("Pengajuan reservasi berhasil dikirim.");
      form.reset();
      await loadPortalData();
    } catch (error) {
      if (!authRedirectStarted) {
        toast(error instanceof Error ? error.message : "Pengajuan reservasi gagal.");
      }
    }
  });

  $("#repairForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const d = Object.fromEntries(new FormData(form));

    try {
      const data = await postPortalAction("add_repair", d);
      toast(data.message || "Laporan perbaikan berhasil dikirim.");
      form.reset();
      await loadPortalData();
    } catch (error) {
      if (!authRedirectStarted) {
        console.error("Gagal mengirim keluhan:", error);
        toast(error instanceof Error ? error.message : "Keluhan gagal dikirim.");
      }
    }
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
