const $ = (s) => document.querySelector(s);
const nav = [
  ["beranda", "⌂", "Beranda"],
  ["kamar", "▤", "Kamar Saya"],
  ["pembayaran", "▣", "Pembayaran"],
  ["cicilan", "◷", "Pengajuan Cicilan"],
  ["reservasi", "▦", "Reservasi"],
  ["fasilitas", "⚒", "Fasilitas"],
  ["pengumuman", "♧", "Pengumuman"],
  ["akun", "🔐", "Akun & Password"],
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
    response = await fetch(url, { credentials: "same-origin", ...options });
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
    if (response.status === 403 && data?.code === "PASSWORD_CHANGE_REQUIRED") {
      const error = new Error(data.message || "Ganti password terlebih dahulu.");
      error.code = data.code;
      throw error;
    }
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
let installmentApplications = [];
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
    const passwordState = await requestPortal("api/portal.php?action=password_state");
    if (passwordState.must_change_password === true) {
      renderPasswordChangeRequired();
      return;
    }

    const data = await requestPortal("api/portal.php?action=init");
    if (
      !data.profile ||
      typeof data.profile.id_customer !== "string" ||
      !Array.isArray(data.bills) ||
      !Array.isArray(data.installment_applications) ||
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
    installmentApplications = data.installment_applications;
    reservations = data.reservations;
    repairs = data.repairs;
    ann = data.announcements;
    renderPortal();
  } catch (err) {
    if (err?.code === "PASSWORD_CHANGE_REQUIRED") {
      renderPasswordChangeRequired();
      return;
    }
    if (!authRedirectStarted) {
      console.error("Gagal memuat data portal:", err);
      toast(err instanceof Error ? err.message : "Gagal memuat data portal.");
    }
  }
}

function renderPasswordChangeRequired() {
  $("#pageTitle").textContent = "Ganti Password";
  $("#tenantName").textContent = "Penghuni";
  $("#portalNav").innerHTML =
    '<a class="active" href="#tenant-account" aria-current="page"><span>🔐</span>Akun & Password</a>';
  $("#portalContent").innerHTML = `
    <section class="portal-section" id="tenant-account">
      <div class="portal-section-heading"><div><small>KOSAN'S · KEAMANAN AKUN</small><h2>Ganti Password Wajib</h2></div><span class="section-heading-mark" aria-hidden="true">🔐</span></div>
      <div class="portal-section-body">
        <section class="portal-card"><p>Password sementara sudah digunakan untuk masuk. Buat password baru untuk melanjutkan ke portal.</p>
          <form id="requiredPasswordChangeForm" class="portal-form">
            <label>Password saat ini<input name="currentPassword" type="password" autocomplete="current-password" required></label>
            <label>Password baru<input name="newPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            <label>Konfirmasi password baru<input name="confirmPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            <p class="account-policy-note">Password baru harus berbeda dari password saat ini dan berisi minimal 8 karakter.</p>
            <button class="portal-btn">Simpan Password Baru</button>
          </form>
        </section>
      </div>
    </section>`;
  bindPasswordChangeForm($("#requiredPasswordChangeForm"));
}

function bindPasswordChangeForm(form) {
  if (!form) return;
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const values = Object.fromEntries(new FormData(form));
    if (values.newPassword !== values.confirmPassword) {
      toast("Konfirmasi password baru tidak sama.");
      return;
    }
    if (values.newPassword === values.currentPassword) {
      toast("Password baru harus berbeda dari password saat ini.");
      return;
    }

    const submitButton = form.querySelector('button[type="submit"], button:not([type])');
    if (submitButton) submitButton.disabled = true;
    try {
      const result = await postPortalAction("change_password", values);
      toast(result.message || "Password berhasil diperbarui.");
      if (result.relogin_required) {
        location.replace("masuk.html?logout=1");
        return;
      }
      form.reset();
      await loadPortalData();
    } catch (error) {
      if (!authRedirectStarted) {
        toast(error instanceof Error ? error.message : "Password gagal diperbarui.");
      }
    } finally {
      if (submitButton?.isConnected) submitButton.disabled = false;
    }
  });
}

function renderPortal() {
  const unpaidBill = bills.find((b) => b.status !== "Lunas") || bills[0];
  const unpaidBillStatus = unpaidBill?.id_pembayaran_induk === null && unpaidBill?.installment_status
    ? unpaidBill.installment_status
    : unpaidBill?.status;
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
      <article><small>Status pembayaran</small><b>${escapeHtml(unpaidBillStatus || "Belum ada tagihan")}</b><span>Periksa menu pembayaran</span></article>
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
        `${bills.length ? `<div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>ID Tagihan</th><th>Periode</th><th>Nominal</th><th>Metode</th><th>Jatuh Tempo</th><th>Dilaporkan</th><th>Dikonfirmasi</th><th>Status</th><th>Invoice / Surat Tagihan</th><th>Aksi</th></tr></thead><tbody>${bills.map((b, i) => {
          const invoice = b.invoice_status === "Berhasil" && b.invoice_file_available && b.invoice_id
            ? `<div class="invoice-actions"><a class="portal-btn secondary invoice-action" aria-label="Buka invoice PDF" target="_blank" rel="noopener" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M2.5 10s2.7-5 7.5-5 7.5 5 7.5 5-2.7 5-7.5 5-7.5-5-7.5-5Z"/><circle cx="10" cy="10" r="2.2"/></svg><span>Buka PDF</span></a><a class="portal-btn secondary invoice-action" aria-label="Unduh invoice PDF" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}&download=1"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M10 2.5v9m0 0 3.5-3.5M10 11.5 6.5 8M3 13v3.5h14V13"/></svg><span>Unduh PDF</span></a></div>`
            : b.status === "Lunas"
              ? `<span class="portal-muted">${b.invoice_status === "Berhasil" ? "PDF tidak tersedia; admin perlu memulihkannya" : `PDF ${escapeHtml(b.invoice_status || "belum tersedia")}`}</span>`
              : "-";
          const letter = b.installment_letter_status === "Berhasil" && b.installment_letter_id
            ? `<a class="portal-btn secondary" target="_blank" rel="noopener" href="api/installment_letter.php?id=${encodeURIComponent(b.installment_letter_id)}">${escapeHtml(b.installment_letter_number || "Surat Tagihan Cicilan")}</a>`
            : b.id_pembayaran_induk !== null
              ? `<span class="portal-muted">Surat ${escapeHtml(b.installment_letter_status || "belum tersedia")}</span>`
              : "";
          const statusNote = b.status === "Ditolak" && b.note
            ? `<br><small class="portal-muted">${escapeHtml(b.note)}</small>`
            : "";
          const isOpenParent = b.id_pembayaran_induk === null &&
            ["Menunggu admin", "Menunggu penghuni", "Aktif"].includes(b.installment_status);
          const visibleStatus = isOpenParent ? b.installment_status : b.status;
          const period = b.id_pembayaran_induk !== null
            ? `${b.period || "-"} · Cicilan ${b.nomor_cicilan}`
            : b.period || "-";
          const action = isOpenParent
            ? '<span class="portal-muted">Tagihan induk diproses melalui cicilan</span>'
            : b.id_pembayaran_induk !== null && b.status === "Ditolak" && b.installment_status === "Aktif" && Number(b.latest_installment_attempt) === 1
              ? `<button class="portal-btn" onclick="retryInstallmentPayment(${i})">Bayar Ulang Cicilan</button>`
              : b.status === "Menunggu" && b.id_pembayaran_induk !== null && b.installment_letter_status !== "Berhasil"
                ? '<span class="portal-muted">Menunggu Surat Tagihan Cicilan</span>'
                : b.status === "Menunggu"
                  ? `<button class="portal-btn" onclick="pay(${i})">Bayar / Pilih Metode</button>${b.id_pembayaran_induk === null && !b.invoice_id && Number(b.has_installments) !== 1 ? `<button class="portal-btn secondary" onclick="requestInstallment(${i})">Ajukan Cicilan</button>` : ""}`
            : b.status === "Menunggu verifikasi admin"
              ? '<span class="portal-muted">Menunggu verifikasi admin</span>'
              : "-";
          const documentLinks = [invoice, letter].filter(Boolean).join("<br>");
          return `<tr><td>${escapeHtml(b.display_id || "-")}</td><td>${escapeHtml(period)}</td><td>${money(b.amount)}</td><td>${escapeHtml(b.method || "-")}</td><td>${escapeHtml(b.due || "-")}</td><td>${escapeHtml(b.reported_at || "-")}</td><td>${escapeHtml(b.confirmed_at || "-")}</td><td><span class="status-pill">${escapeHtml(visibleStatus)}</span>${statusNote}</td><td>${b.invoice_number ? `<span class="invoice-display-id">${escapeHtml(b.invoice_number)}</span><br>` : ""}${documentLinks || "-"}</td><td>${action}</td></tr>`;
        }).join("")}</tbody></table></div>` : "Belum ada tagihan."}`,
      ),
    ),
  );

  const installmentCards = installmentApplications.map((application, index) => {
    const proposal = application.details.map((item) =>
      `<li>Cicilan ${escapeHtml(item.nomor_cicilan)} · ${money(item.nominal)} · jatuh tempo ${escapeHtml(item.jatuh_tempo)}</li>`,
    ).join("");
    const approvals = application.approvals.map((item) =>
      `<span class="portal-muted">${escapeHtml(item.pihak)}: ${escapeHtml(item.keputusan)}${item.catatan ? ` — ${escapeHtml(item.catatan)}` : ""}</span>`,
    ).join("<br>");
    const schedule = application.schedule.map((item) => {
      const letter = item.surat_status === "Berhasil" && item.id_surat
        ? `<a class="portal-btn secondary installment-active-letter" target="_blank" rel="noopener" href="api/installment_letter.php?id=${encodeURIComponent(item.id_surat)}">${escapeHtml(item.nomor_surat || "Surat tagihan")}</a>`
        : `<span class="portal-muted">Surat ${escapeHtml(item.surat_status || "belum tersedia")}</span>`;
      return `<li class="installment-active-row"><div class="installment-active-main"><div class="installment-active-identity"><strong>Cicilan ${escapeHtml(item.nomor_cicilan)}</strong><small>Jatuh tempo ${escapeHtml(item.jatuh_tempo || "-")}</small></div><strong class="installment-active-amount">${money(item.nominal)}</strong></div><div class="installment-active-status"><span class="installment-payment-badge">${escapeHtml(item.payment_status || "Belum dibayar")}</span></div><div class="installment-active-reference">${letter}</div></li>`;
    }).join("");
    const actions = application.status === "Menunggu penghuni"
      ? `<button class="portal-btn" onclick="respondInstallment(${index}, 'setuju')">Setujui Usulan</button> <button class="portal-btn secondary" onclick="respondInstallment(${index}, 'tolak')">Tolak Usulan</button>`
      : application.status === "Menunggu admin"
        ? '<span class="portal-muted">Menunggu keputusan admin</span>'
        : application.status === "Aktif"
          ? '<span class="portal-muted">Jadwal cicilan aktif</span>'
          : "";
    return `<article class="portal-card"><h4>${escapeHtml(application.id_pengajuan)} · Tagihan ${escapeHtml(application.kode_tagihan)}</h4><p class="portal-muted">Total induk ${money(application.nominal_induk)} · Periode ${escapeHtml(application.periode)} · Status ${escapeHtml(application.status)}</p><p>Usulan revisi ${escapeHtml(application.nomor_revisi || "-")}:</p><ul>${proposal}</ul>${approvals ? `<p>${approvals}</p>` : ""}${schedule ? `<section class="installment-active-block"><h4>Jadwal Aktif</h4><ul class="installment-active-schedule">${schedule}</ul></section>` : ""}<div class="portal-toolbar">${actions}</div></article>`;
  }).join("");
  sections.push(
    block(
      "cicilan",
      "Pengajuan Cicilan",
      `${installmentCards || '<p class="portal-muted">Belum ada pengajuan cicilan.</p>'}`,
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

  sections.push(
    block(
      "akun",
      "Akun & Password",
      panel(
        "Ganti Password",
        `<p class="portal-muted">Gunakan password saat ini untuk mengganti password akun Anda. Password baru minimal 8 karakter.</p>
          <form id="tenantPasswordChangeForm" class="portal-form">
            <label>Password saat ini<input name="currentPassword" type="password" autocomplete="current-password" required></label>
            <label>Password baru<input name="newPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            <label>Konfirmasi password baru<input name="confirmPassword" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
            <p class="account-policy-note">Password baru harus berbeda dari password saat ini.</p>
            <button class="portal-btn">Ubah Password</button>
          </form>`,
      ),
    ),
  );

  $("#portalContent").innerHTML = sections.join("");
  bindPortalEvents();
}

const pendingPortalInstallmentKeys = new Map();
function newPortalInstallmentIdempotencyKey() {
  if (!window.crypto || typeof window.crypto.getRandomValues !== "function") {
    throw new Error("Browser tidak mendukung kunci permintaan aman. Perbarui browser lalu coba lagi.");
  }
  const bytes = new Uint8Array(16);
  window.crypto.getRandomValues(bytes);
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes].map((value) => value.toString(16).padStart(2, "0")).join("");
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function portalInstallmentIdempotencyKey(scope, payload) {
  const fingerprint = JSON.stringify(payload);
  const pending = pendingPortalInstallmentKeys.get(scope);
  if (pending && pending.fingerprint === fingerprint) return pending.key;
  const key = newPortalInstallmentIdempotencyKey();
  pendingPortalInstallmentKeys.set(scope, { fingerprint, key });
  return key;
}

function clearPortalInstallmentIdempotencyKey(scope) {
  pendingPortalInstallmentKeys.delete(scope);
}

function portalInstallmentScheduleEditor(wrap, totalAmount) {
  const countInput = wrap.querySelector("[name=installmentCount]");
  const rows = wrap.querySelector("[data-installment-rows]");
  const render = () => {
    const count = Math.max(2, Math.min(24, Number(countInput.value) || 2));
    countInput.value = String(count);
    const base = Math.floor(totalAmount / count);
    rows.innerHTML = Array.from({ length: count }, (_, index) => {
      const amount = index === count - 1
        ? totalAmount - base * (count - 1)
        : base;
      return `<div class="portal-card" style="margin:10px 0;padding:12px;"><b>Cicilan ${index + 1}</b><label>Nominal (Rp)<input data-installment-amount type="number" min="1" step="1" value="${escapeHtml(amount)}" required></label><label>Tanggal pembayaran yang diusulkan<input data-installment-due type="date" required></label></div>`;
    }).join("");
  };
  countInput.addEventListener("change", render);
  render();
}

window.requestInstallment = (billIndex) => {
  const bill = bills[billIndex];
  if (
    !bill ||
    bill.status !== "Menunggu" ||
    bill.id_pembayaran_induk !== null ||
    bill.invoice_id ||
    Number(bill.has_installments) === 1 ||
    bill.installment_status
  ) {
    toast("Tagihan ini tidak memenuhi syarat pengajuan cicilan.");
    return;
  }
  if (Number(bill.amount) < 2) {
    toast("Nominal tagihan terlalu kecil untuk dibagi menjadi beberapa cicilan.");
    return;
  }

  const wrap = document.createElement("div");
  wrap.className = "portal-modal";
  const maxCount = Math.min(24, Number(bill.amount));
  wrap.innerHTML = `<div class="portal-modal-box"><h2>Ajukan Cicilan Tagihan</h2><p class="portal-muted">Total tagihan ${escapeHtml(bill.display_id || "-")} · ${money(bill.amount)}. Jumlah nominal semua cicilan harus sama dengan total ini. Tanggal harus berurutan dan tidak di masa lalu.</p><form class="portal-form"><label>Jumlah cicilan (2–${maxCount})<input name="installmentCount" type="number" min="2" max="${maxCount}" value="2" required></label><div data-installment-rows></div><div class="portal-modal-actions"><button type="submit" class="portal-btn">Kirim Pengajuan</button><button type="button" class="portal-btn secondary" data-close>Batal</button></div></form></div>`;
  document.body.append(wrap);
  const close = () => wrap.remove();
  wrap.querySelector("[data-close]").onclick = close;
  wrap.addEventListener("click", (event) => {
    if (event.target === wrap) close();
  });
  portalInstallmentScheduleEditor(wrap, Number(bill.amount));
  wrap.querySelector("form").addEventListener("submit", async (event) => {
    event.preventDefault();
    const amounts = [...wrap.querySelectorAll("[data-installment-amount]")];
    const dates = [...wrap.querySelectorAll("[data-installment-due]")];
    const schedule = amounts.map((input, index) => ({
      amount: input.value,
      due: dates[index]?.value || "",
    }));
    const button = wrap.querySelector("button[type=submit]");
    button.disabled = true;
    try {
      const payload = { id: bill.id, schedule };
      const scope = `request:${bill.id}`;
      const result = await postPortalAction("request_installment", {
        ...payload,
        idempotencyKey: portalInstallmentIdempotencyKey(scope, payload),
      });
      clearPortalInstallmentIdempotencyKey(scope);
      toast(result.message || "Pengajuan cicilan berhasil dikirim.");
      close();
      await loadPortalData();
    } catch (error) {
      button.disabled = false;
      if (!authRedirectStarted) {
        toast(error instanceof Error ? error.message : "Pengajuan cicilan gagal.");
      }
    }
  });
};

window.respondInstallment = async (index, decision) => {
  const application = installmentApplications[index];
  if (!application || !["setuju", "tolak"].includes(decision)) return;
  if (decision === "tolak" && !confirm("Tolak usulan revisi cicilan dari admin?")) return;
  if (decision === "setuju" && !confirm("Setujui seluruh nominal dan tanggal pada usulan cicilan ini?")) return;
  try {
    const payload = {
      id_pengajuan: application.id_pengajuan,
      id_usulan: application.id_usulan,
      decision,
    };
    const scope = `respond:${application.id_pengajuan}:${application.id_usulan}:${decision}`;
    const result = await postPortalAction("respond_installment", {
      ...payload,
      idempotencyKey: portalInstallmentIdempotencyKey(scope, payload),
    });
    clearPortalInstallmentIdempotencyKey(scope);
    toast(result.message || "Keputusan cicilan berhasil dicatat.");
    await loadPortalData();
  } catch (error) {
    if (!authRedirectStarted) {
      toast(error instanceof Error ? error.message : "Keputusan cicilan gagal.");
    }
  }
};

window.retryInstallmentPayment = async (billIndex) => {
  const bill = bills[billIndex];
  if (!bill || bill.status !== "Ditolak" || bill.id_pembayaran_induk === null) return;
  try {
    const payload = { id: bill.id };
    const scope = `retry_payment:${bill.id}`;
    const result = await postPortalAction("retry_installment_payment", {
      ...payload,
      idempotencyKey: portalInstallmentIdempotencyKey(scope, payload),
    });
    clearPortalInstallmentIdempotencyKey(scope);
    toast(result.message || "Pembayaran ulang siap dilakukan.");
    await loadPortalData();
  } catch (error) {
    if (!authRedirectStarted) {
      toast(error instanceof Error ? error.message : "Pembayaran ulang gagal.");
    }
  }
};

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
      const paymentPayload = { id: bill.id };
      if (bill.id_pembayaran_induk !== null) {
        const scope = `report_payment:${bill.id}`;
        paymentPayload.idempotencyKey = portalInstallmentIdempotencyKey(scope, paymentPayload);
        await postPortalAction("pay_bill", paymentPayload);
        clearPortalInstallmentIdempotencyKey(scope);
      } else {
        await postPortalAction("pay_bill", paymentPayload);
      }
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
  bindPasswordChangeForm($("#tenantPasswordChangeForm"));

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
