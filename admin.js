const $ = (s) => document.querySelector(s);
const nav = [
  ["dashboard", "⌂", "Dashboard"],
  ["penghuni", "♙", "Data Penghuni"],
  ["kamar", "▤", "Data Kamar"],
  ["pembayaran", "▣", "Pembayaran"],
  ["reservasi", "▦", "Reservasi"],
  ["keluhan", "⚒", "Perbaikan & Keluhan"],
  ["pengumuman", "♧", "Pengumuman"],
  ["pesan", "✉", "Pesan Kontak"],
  ["laporan", "▥", "Laporan & Analitik"],
  ["akun", "🔐", "Akun & Password"],
];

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

$("#pageTitle").textContent = "Dashboard Admin";
$("#portalNav").innerHTML = nav
  .map(
    (x, i) =>
      `<a class="${i === 0 ? "active" : ""}" href="#admin-${x[0]}"><span>${x[1]}</span>${x[2]}</a>`,
  )
  .join("");

let residents = [];
let rooms = [];
let bills = [];
let installmentApplications = [];
let reservations = [];
const pendingReservationActions = new Set();
let repairs = [];
const pendingRepairActions = new Set();
let ann = [];
let contactMessages = [];
let passwordResetEnabled = false;
let passwordResetRequests = [];
const pendingContactMessageActions = new Set();
let selectedGrade = "A";
let selectedResidentStatus = "Aktif";

let selectedPaymentMonth = ""; // "" = Semua Bulan, "01".."12"
let selectedPaymentYear = String(new Date().getFullYear());

const MONTH_NAMES_ID = [
  "Januari",
  "Februari",
  "Maret",
  "April",
  "Mei",
  "Juni",
  "Juli",
  "Agustus",
  "September",
  "Oktober",
  "November",
  "Desember",
];

const parseBillYearMonth = (bill) => {
  const candidates = [
    bill.period,
    bill.due,
    bill.confirmed_at,
    bill.reported_at,
  ].filter(Boolean);
  for (const raw of candidates) {
    const str = String(raw).trim();
    const isoMatch = str.match(/\b(20\d{2})-(0[1-9]|1[0-2])(?:-\d{2})?\b/);
    if (isoMatch) {
      return { year: isoMatch[1], month: isoMatch[2] };
    }
    const lower = str.toLowerCase();
    const monthIdx = MONTH_NAMES_ID.findIndex((m) =>
      lower.includes(m.toLowerCase()),
    );
    const yearMatch = str.match(/\b(20\d{2})\b/);
    if (monthIdx !== -1 && yearMatch) {
      return {
        year: yearMatch[1],
        month: String(monthIdx + 1).padStart(2, "0"),
      };
    }
  }
  return null;
};

const getAvailablePaymentYears = () => {
  const years = new Set([String(new Date().getFullYear())]);
  bills.forEach((b) => {
    const ym = parseBillYearMonth(b);
    if (ym?.year) years.add(ym.year);
  });
  return [...years].sort((a, b) => Number(b) - Number(a));
};

const dueDateValue = (b) => {
  if (!b.due) return null;
  const d = new Date(b.due);
  if (!Number.isNaN(d.getTime())) return d;
  const m = String(b.due).match(/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/);
  if (!m) return null;
  const months = {
    Jan: 0,
    Feb: 1,
    Mar: 2,
    Apr: 3,
    Mei: 4,
    Jun: 5,
    Jul: 6,
    Agu: 7,
    Sep: 8,
    Okt: 9,
    Nov: 10,
    Des: 11,
  };
  return new Date(Number(m[3]), months[m[2].slice(0, 3)] ?? 0, Number(m[1]));
};

const dueInfo = (b) => {
  const d = dueDateValue(b);
  if (!d) return "Periksa tanggal";
  const days = Math.ceil(
    (new Date(d.getFullYear(), d.getMonth(), d.getDate()) -
      new Date(
        new Date().getFullYear(),
        new Date().getMonth(),
        new Date().getDate(),
      )) /
      86400000,
  );
  return days < 0
    ? `Terlambat ${Math.abs(days)} hari`
    : days === 0
      ? "Jatuh tempo hari ini"
      : days <= 7
        ? `Jatuh tempo ${days} hari lagi`
        : "Belum dekat";
};

const btn = (label, act, cls = "") =>
  `<button class="portal-btn ${escapeHtml(cls)}" data-act="${escapeHtml(act)}">${escapeHtml(label)}</button>`;
const table = (heads, rows) =>
  `<div class="portal-table-wrap"><table class="portal-table"><thead><tr>${heads.map((h) => `<th>${escapeHtml(h)}</th>`).join("")}</tr></thead><tbody>${rows || `<tr><td colspan="${heads.length}">Belum ada data.</td></tr>`}</tbody></table></div>`;
const block = (id, title, body) =>
  `<section class="portal-section" id="admin-${escapeHtml(id)}"><div class="portal-section-heading"><div><small>KOSAN'S · ADMINISTRATOR</small><h2>${escapeHtml(title)}</h2></div><span class="section-heading-mark" aria-hidden="true">⌂</span></div><div class="portal-section-body">${body}</div></section>`;

function activateAdminSection(id) {
  const item = nav.find((entry) => `admin-${entry[0]}` === id);
  const target = document.getElementById(id);
  if (!item || !target) return false;

  document.querySelectorAll("#portalNav a").forEach((link) => {
    const active = link.hash === `#${id}`;
    link.classList.toggle("active", active);
    if (active) link.setAttribute("aria-current", "page");
    else link.removeAttribute("aria-current");
  });
  $("#pageTitle").textContent = item[2];
  return true;
}

function syncAdminLocationHash(scrollToTarget = false) {
  const id = window.location.hash.slice(1);
  if (!id) return activateAdminSection("admin-dashboard");

  const target = document.getElementById(id);
  if (!target) return false;
  activateAdminSection(id);
  if (scrollToTarget) {
    window.requestAnimationFrame(() => {
      document.getElementById(id)?.scrollIntoView({ block: "start" });
    });
  }
  return true;
}

window.addEventListener("hashchange", () => syncAdminLocationHash(true));

let adminDashboardRendered = false;
let adminSectionObserver = null;

async function loadAdminData() {
  try {
    const res = await fetch("api/admin.php?action=init", {
      credentials: "same-origin",
      cache: "no-store",
    });
    let data;
    try {
      data = await res.json();
    } catch {
      data = null;
    }

    if (res.status === 401) {
      throw new Error(
        "Sesi admin tidak valid atau telah berakhir. Silakan masuk kembali.",
      );
    }
    if (res.status === 403) {
      throw new Error(
        data?.message || "Akses ditolak. Endpoint ini hanya untuk admin.",
      );
    }
    if (!res.ok) {
      throw new Error(data?.message || "Data dashboard gagal dimuat.");
    }
    if (
      !data ||
      data.success !== true ||
      ![
        "rooms",
        "residents",
        "bills",
        "installment_applications",
        "reservations",
        "repairs",
        "announcements",
        "contact_messages",
        "password_reset_requests",
      ].every((key) => Array.isArray(data[key]))
    ) {
      throw new Error("Respons data dashboard tidak lengkap atau tidak valid.");
    }

    rooms = data.rooms;
    residents = data.residents;
    bills = data.bills;
    installmentApplications = data.installment_applications;
    reservations = data.reservations;
    repairs = data.repairs;
    ann = data.announcements;
    contactMessages = data.contact_messages;
    passwordResetEnabled = data.password_reset_enabled === true;
    passwordResetRequests = data.password_reset_requests;
    renderAdminDashboard();
  } catch (err) {
    console.error("Gagal mengambil data admin:", err);
    const message =
      err instanceof Error ? err.message : "Gagal memuat data dashboard.";
    if (!adminDashboardRendered) {
      const content = $("#portalContent");
      if (content) {
        content.innerHTML = `<section class="portal-card" role="alert"><h2>Dashboard admin belum dapat dimuat</h2><p>${escapeHtml(message)}</p><a class="portal-btn secondary" href="masuk.html">Kembali ke halaman masuk</a></section>`;
      }
      document.querySelectorAll("#portalNav a").forEach((link) => {
        link.classList.remove("active");
        link.removeAttribute("aria-current");
      });
    }
    toast(message);
  }
}

function renderAdminDashboard() {
  const occupied = () => rooms.filter((r) => r.status === "Terisi").length;
  const available = () => rooms.filter((r) => r.status === "Kosong").length;
  const totalRooms = rooms.length || 50;

  const dashboard = `<div class="portal-hero portal-hero-photo"><div><p>SISTEM MANAJEMEN KOSAN'S</p><h2>Selamat datang, Admin!</h2><p>Pantau seluruh operasional kos khusus pria dari satu dashboard terintegrasi.</p></div></div>
    <div class="portal-stats"><article><small>Total kamar</small><b>${totalRooms}</b><span>20 A · 15 B · 15 C</span></article><article><small>Kamar terisi</small><b>${occupied()}</b><span>Dari ${totalRooms} kamar</span></article><article><small>Kamar tersedia</small><b>${available()}</b><span>Siap dihuni</span></article><article><small>Penghuni terdaftar</small><b>${residents.length}</b><span>Penghuni aktif</span></article></div>
    <div class="portal-dashboard-grid"><article class="portal-info-tile"><small>Tagihan belum lunas</small><b>${bills.filter((x) => x.status !== "Lunas").length}</b><span>Pembayaran perlu dipantau</span></article><article class="portal-info-tile"><small>Reservasi menunggu</small><b>${reservations.filter((x) => x.status === "Menunggu").length}</b><span>Perlu persetujuan admin</span></article><article class="portal-info-tile"><small>Laporan perbaikan terbuka</small><b>${repairs.filter((x) => x.status !== "Selesai").length}</b><span>Perlu tindak lanjut</span></article><article class="portal-info-tile"><small>Invoice perlu diingatkan</small><b>${bills.filter((b) => b.status !== "Lunas" && dueInfo(b) !== "Belum dekat").length}</b><span>Jatuh tempo / terlambat</span></article></div>
    <div class="portal-card"><h3>Komposisi dan Harga Kamar</h3><div class="portal-facilities"><span>Kelas A · 20 kamar · Rp1.200.000</span><span>Kelas B · 15 kamar · Rp1.000.000</span><span>Kelas C · 15 kamar · Rp800.000</span></div></div>`;

  const sections = [];
  const resetRequestRows = (requests, canProcess) =>
    requests
      .map((request) => {
        const identity =
          [request.email, request.username, request.phone]
            .filter(Boolean)
            .map(escapeHtml)
            .join("<br>") || "-";
        const actions = canProcess
          ? `${btn("Setujui & Buat Password Sementara", "approvePasswordReset:" + request.id)} ${btn("Tolak", "rejectPasswordReset:" + request.id, "danger")}`
          : "-";
        const processedBy = request.processed_by_admin_name
          ? `${escapeHtml(request.processed_by_admin_name)}${request.processed_by_admin ? ` · ${escapeHtml(request.processed_by_admin)}` : ""}`
          : "-";
        const tempState = request.used_at
          ? "Sudah digunakan"
          : request.expires_at
            ? `Berlaku hingga ${escapeHtml(request.expires_at)}`
            : "-";
        return `<tr><td>${escapeHtml(request.id)}</td><td>${escapeHtml(request.resident_name)}<br><small>${escapeHtml(request.id_customer)}</small></td><td>${identity}</td><td>${escapeHtml(request.requested_at)}</td><td><span class="status-pill">${escapeHtml(request.status)}</span><br><small>${tempState}</small></td><td>${processedBy}</td><td>${escapeHtml(request.decided_at || "-")}</td><td>${actions}</td></tr>`;
      })
      .join("");
  const pendingResetRequests = passwordResetRequests.filter(
    (request) => request.status === "pending",
  );
  const processedResetRequests = passwordResetRequests.filter(
    (request) => request.status !== "pending",
  );
  const passwordResetMarkup = passwordResetEnabled
    ? `<h3>Permintaan Reset Password · Menunggu</h3>${table(["ID", "Penghuni", "Email / Username / Telepon", "Diajukan", "Status", "Diproses oleh", "Keputusan", "Aksi"], resetRequestRows(pendingResetRequests, true))}<h3>Riwayat Reset Password</h3>${table(["ID", "Penghuni", "Email / Username / Telepon", "Diajukan", "Status / Password Sementara", "Diproses oleh", "Keputusan", "Aksi"], resetRequestRows(processedResetRequests, false))}`
    : '<p class="portal-muted" role="status">Pengelolaan permintaan reset akan aktif setelah migrasi password-reset diterapkan.</p>';

  sections.push(block("dashboard", "Dashboard Utama", dashboard));

  sections.push(
    block(
      "penghuni",
      "Data Penghuni",
      `<div class="room-grade-tabs resident-status-tabs" role="group" aria-label="Filter penghuni berdasarkan status"><button type="button" class="resident-status-tab ${selectedResidentStatus === "Aktif" ? "active" : ""}" data-resident-status="Aktif" aria-pressed="${selectedResidentStatus === "Aktif"}">Penghuni Aktif<small>${residents.filter((r) => r.status === "Aktif").length} penghuni</small></button><button type="button" class="resident-status-tab ${selectedResidentStatus === "Nonaktif" ? "active" : ""}" data-resident-status="Nonaktif" aria-pressed="${selectedResidentStatus === "Nonaktif"}">Penghuni Nonaktif<small>${residents.filter((r) => r.status === "Nonaktif").length} penghuni</small></button></div><div class="portal-toolbar"><input id="residentSearch" placeholder="Cari nama, username, kamar...">${btn("+ Tambah Penghuni", "addResident")}</div>${table(["ID", "Nama", "Username", "Kamar", "Kontak", "Dokumen", "Status", "Aksi"], residents.map((r, i) => `<tr data-resident-status="${escapeHtml(r.status)}"${r.status === selectedResidentStatus ? "" : " hidden"}><td>${escapeHtml(r.id)}</td><td>${escapeHtml(r.name)}</td><td>${escapeHtml(r.username || "-")}</td><td>${escapeHtml(r.room)}</td><td>${escapeHtml(r.phone || "-")}</td><td>${r.foto_ktp || r.file_perjanjian ? `<span class="status-pill">Tersimpan</span>` : "Belum ada"}</td><td>${escapeHtml(r.status)}</td><td>${btn("Edit", "editResident:" + r.id, "secondary")} ${btn("Lihat Dokumen", "viewDocs:" + i, "secondary")} ${r.status === "Aktif" ? btn("Nonaktifkan", "delResident:" + r.id, "danger") : "Nonaktif"}</td></tr>`).join(""))}`,
    ),
  );

  sections.push(
    block(
      "kamar",
      "Inventaris Kamar",
      `<div class="room-grade-tabs"><button type="button" class="room-grade-tab ${selectedGrade === "A" ? "active" : ""}" data-grade="A">Grade A <small>20 kamar</small></button><button type="button" class="room-grade-tab ${selectedGrade === "B" ? "active" : ""}" data-grade="B">Grade B <small>15 kamar</small></button><button type="button" class="room-grade-tab ${selectedGrade === "C" ? "active" : ""}" data-grade="C">Grade C <small>15 kamar</small></button></div><div class="portal-toolbar"><select id="statusFilter"><option value="">Semua Status</option><option value="Terisi">Terisi</option><option value="Kosong">Kosong</option><option value="Diperbaiki">Diperbaiki</option><option value="Tidak Dapat Ditempati">Tidak Dapat Ditempati</option></select><strong id="gradeSummary">Grade ${selectedGrade}</strong></div>${table(["Nomor", "Harga / Bulan", "Status", "Penghuni", "Aksi"], "")}`,
    ),
  );

  const dueAlerts = bills.filter(
    (b) =>
      !["Lunas", "Ditolak"].includes(b.status) && dueInfo(b) !== "Belum dekat",
  );
  const invoiceRows = bills
    .map((bill, index) => ({ bill, index }))
    .filter(
      ({ bill }) =>
        Number(bill.has_installments) !== 1 &&
        (bill.invoice_id || bill.status === "Lunas"),
    )
    .map(({ bill: b, index }) => {
      const invoiceLinks =
        b.invoice_status === "Berhasil" &&
        b.invoice_file_available &&
        b.invoice_id
          ? `<div class="invoice-actions"><a class="portal-btn secondary invoice-action" aria-label="Buka invoice PDF" target="_blank" rel="noopener" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M2.5 10s2.7-5 7.5-5 7.5 5 7.5 5-2.7 5-7.5 5-7.5-5-7.5-5Z"/><circle cx="10" cy="10" r="2.2"/></svg><span>Buka PDF</span></a><a class="portal-btn secondary invoice-action" aria-label="Unduh invoice PDF" href="api/invoice.php?id=${encodeURIComponent(b.invoice_id)}&download=1"><svg aria-hidden="true" focusable="false" viewBox="0 0 20 20"><path d="M10 2.5v9m0 0 3.5-3.5M10 11.5 6.5 8M3 13v3.5h14V13"/></svg><span>Unduh PDF</span></a></div>`
          : `<span class="portal-muted">${b.invoice_status === "Berhasil" ? "PDF hilang atau rusak" : escapeHtml(b.invoice_status || "Belum tersedia")}</span>`;
      const snapshotStatus = b.invoice_snapshot_status
        ? `<span class="portal-muted">${escapeHtml(b.invoice_snapshot_status)}</span>`
        : '<span class="portal-muted">Belum tersedia</span>';
      const correctionAction =
        b.invoice_snapshot_status === "Tidak lengkap"
          ? `${snapshotStatus}<br>${btn("Koreksi Snapshot", "correctSnapshot:" + index, "secondary")}`
          : snapshotStatus;
      return `<tr><td>${escapeHtml(b.name)}</td><td>${escapeHtml(b.room)}</td><td>${escapeHtml(b.display_id || "-")}</td><td>${escapeHtml(b.invoice_number || "-")}</td><td>${escapeHtml(b.period || "-")}</td><td>${money(b.amount)}</td><td>${escapeHtml(b.method || "-")}</td><td>${escapeHtml(b.confirmed_at || "-")}</td><td>${invoiceLinks}</td><td>${correctionAction}</td></tr>`;
    })
    .join("");
  const installmentRows = installmentApplications
    .map((application, index) => {
      const details = Array.isArray(application.details)
        ? application.details
        : [];
      const schedule = Array.isArray(application.schedule)
        ? application.schedule
        : [];
      const approvals = Array.isArray(application.approvals)
        ? application.approvals
        : [];
      const statusVariants = {
        "Menunggu admin": "pending",
        "Menunggu penghuni": "pending",
        Aktif: "active",
        Ditolak: "rejected",
        Selesai: "complete",
      };
      const statusVariant = statusVariants[application.status] || "neutral";
      const scheduleByNumber = new Map(
        schedule.map((item) => [String(item.nomor_cicilan), item]),
      );
      const summaryItem = (label, value, className = "") =>
        value !== null && value !== undefined && value !== ""
          ? `<div class="installment-summary-item ${className}"><small>${escapeHtml(label)}</small><strong>${escapeHtml(value)}</strong></div>`
          : "";
      const scheduleRows = details
        .map((item) => {
          const activeItem = scheduleByNumber.get(String(item.nomor_cicilan));
          const paymentStatus = activeItem
            ? activeItem.payment_status || "Belum dibayar"
            : "Belum aktif";
          const paymentCode =
            activeItem?.payment_code || activeItem?.payment_id;
          const paymentLink = paymentCode
            ? `<strong>${escapeHtml(paymentCode)}</strong>`
            : '<span class="portal-muted">Belum dibuat</span>';
          const letterLink = activeItem
            ? activeItem.surat_status === "Berhasil" && activeItem.id_surat
              ? `<a class="portal-btn secondary installment-letter-link" target="_blank" rel="noopener" href="api/installment_letter.php?id=${encodeURIComponent(activeItem.id_surat)}">${escapeHtml(activeItem.nomor_surat || "Buka surat")}</a>`
              : `<small class="portal-muted">Surat ${escapeHtml(activeItem.surat_status || "belum tersedia")}</small>`
            : "";
          return `<tr><td>${escapeHtml(item.nomor_cicilan)}</td><td>${money(item.nominal)}</td><td>${escapeHtml(item.jatuh_tempo)}</td><td><span class="installment-payment-badge">${escapeHtml(paymentStatus)}</span></td><td><div class="installment-payment-reference">${paymentLink}${letterLink}</div></td></tr>`;
        })
        .join("");
      const approvalByParty = new Map(
        approvals.map((item) => [item.pihak, item]),
      );
      const approvalBadge = (party, label) => {
        const approval = approvalByParty.get(party);
        const decision = approval?.keputusan;
        const decisionLabel =
          decision === "setuju"
            ? "Disetujui"
            : decision === "tolak"
              ? "Ditolak"
              : "Menunggu";
        const decisionClass =
          decision === "setuju"
            ? "approved"
            : decision === "tolak"
              ? "rejected"
              : "pending";
        return `<div class="installment-approval-item"><span>${label}</span><span class="installment-status-badge ${decisionClass}">${decisionLabel}</span>${approval?.catatan ? `<small>${escapeHtml(approval.catatan)}</small>` : ""}</div>`;
      };
      const actionButtons =
        application.status === "Menunggu admin"
          ? `${btn("Setujui", "approveInstallment:" + index)} ${btn("Ubah Usulan", "reviseInstallment:" + index, "secondary")} ${btn("Tolak", "rejectInstallment:" + index, "danger")}`
          : application.status === "Aktif" &&
              schedule.some((item) => item.surat_status !== "Berhasil")
            ? btn(
                "Coba Terbitkan Surat",
                "retryInstallmentLetters:" + index,
                "secondary",
              )
            : "";
      const room = application.no_kamar
        ? `<span class="installment-room">Kamar ${escapeHtml(application.no_kamar)}</span>`
        : "";
      const submittedBy =
        application.dibuat_oleh === "admin"
          ? "Admin"
          : application.dibuat_oleh === "penghuni"
            ? "Penghuni"
            : "";
      const revision = application.nomor_revisi
        ? `<span class="installment-revision">Usulan revisi ${escapeHtml(application.nomor_revisi)}${submittedBy ? ` · diajukan ${submittedBy}` : ""}</span>`
        : "";
      const proposalSection = `<section class="installment-card-section"><div class="installment-section-heading"><h5>Rincian usulan</h5>${revision}</div>${scheduleRows ? `<div class="installment-schedule-wrap"><table class="portal-table installment-schedule-table"><thead><tr><th>Nomor cicilan</th><th>Nominal</th><th>Jatuh tempo</th><th>Status pembayaran</th><th>ID tagihan cicilan</th></tr></thead><tbody>${scheduleRows}</tbody></table></div>` : '<p class="portal-muted installment-empty-note">Rincian jadwal belum tersedia.</p>'}</section>`;
      const actionSection = actionButtons
        ? `<div class="installment-admin-actions"><small>Aksi admin</small><div>${actionButtons}</div></div>`
        : "";
      return `<article class="portal-card installment-application-card" id="installment-application-${escapeHtml(application.id_pengajuan)}"><header class="installment-card-header"><div class="installment-card-identity"><small>Pengajuan ${escapeHtml(application.id_pengajuan)}</small><h4>${escapeHtml(application.nama_penghuni)}</h4>${room}</div><span class="installment-status-badge ${statusVariant}">${escapeHtml(application.status)}</span></header><div class="installment-summary">${summaryItem("Tagihan induk", application.kode_tagihan)}${summaryItem("Periode", application.periode)}${summaryItem("Total nominal", money(application.nominal_induk), "total")}</div>${proposalSection}<section class="installment-card-section"><div class="installment-section-heading"><h5>Persetujuan</h5></div><div class="installment-approval-grid">${approvalBadge("penghuni", "Penghuni")}${approvalBadge("admin", "Admin")}</div></section>${actionSection}</article>`;
    })
    .join("");

  const availableYears = getAvailablePaymentYears();
  if (!availableYears.includes(selectedPaymentYear)) {
    selectedPaymentYear = availableYears[0] || String(new Date().getFullYear());
  }

  const paymentFilterBar = `
    <div class="portal-card payment-filter-card">
      <div class="payment-filter-controls">
        <label>Bulan:
          <select id="paymentMonthFilter">
            <option value="">Semua Bulan</option>
            ${MONTH_NAMES_ID.map((name, idx) => {
              const mm = String(idx + 1).padStart(2, "0");
              return `<option value="${mm}" ${selectedPaymentMonth === mm ? "selected" : ""}>${name}</option>`;
            }).join("")}
          </select>
        </label>
        <label>Tahun:
          <select id="paymentYearFilter">
            ${availableYears.map((yr) => `<option value="${escapeHtml(yr)}" ${selectedPaymentYear === yr ? "selected" : ""}>${escapeHtml(yr)}</option>`).join("")}
          </select>
        </label>
      </div>
      <div class="payment-filter-summary" id="paymentPeriodSummary"></div>
    </div>
  `;

  const monthlyGridCard = `
    <div class="portal-card monthly-summary-card">
      <div class="monthly-summary-head">
        <h3 id="monthlyGridTitle">Hasil Setiap Bulan — Tahun ${escapeHtml(selectedPaymentYear)}</h3>
        <span class="portal-muted">Klik bulan untuk memfilter tabel pembayaran</span>
      </div>
      <div class="monthly-grid" id="monthlyPaymentGrid"></div>
    </div>
  `;

  sections.push(
    block(
      "pembayaran",
      "Pembayaran & Invoice",
      `<div class="portal-stats"><article><small>Total tagihan</small><b>${bills.length}</b><span>Seluruh tagihan tercatat</span></article><article><small>Menunggu verifikasi</small><b>${bills.filter((b) => ["Menunggu", "Menunggu verifikasi admin"].includes(b.status)).length}</b><span>Perlu diperiksa</span></article><article><small>Sudah lunas</small><b>${bills.filter((b) => b.status === "Lunas").length}</b><span>Pembayaran terverifikasi</span></article><article><small>Ditolak</small><b>${bills.filter((b) => b.status === "Ditolak").length}</b><span>Alasan tersedia</span></article></div><div class="portal-card"><h3>Pengingat Tagihan untuk Admin</h3><p class="portal-muted">Tagihan belum lunas yang jatuh tempo dalam 7 hari atau sudah terlambat akan muncul di sini.</p>${dueAlerts.length ? dueAlerts.map((b) => `<div class="portal-ann"><b>${escapeHtml(b.name)} · ${escapeHtml(b.room)}</b><p>${money(b.amount)} · Jatuh tempo ${escapeHtml(b.due)}</p><span class="status-pill">${escapeHtml(dueInfo(b))}</span></div>`).join("") : '<p class="portal-muted">Tidak ada tagihan yang perlu segera ditindaklanjuti.</p>'}</div><div class="portal-toolbar">${btn("+ Buat Invoice / Tagihan", "addBill")} ${btn("Ekspor CSV", "exportBills", "secondary")}</div>${paymentFilterBar}${monthlyGridCard}<div class="portal-table-wrap"><table class="portal-table"><thead><tr>${["Penghuni", "Kamar", "ID Tagihan", "Periode", "Nominal", "Metode", "Dilaporkan", "Dikonfirmasi", "Status / Catatan", "Status Invoice", "Aksi"].map((h) => `<th>${escapeHtml(h)}</th>`).join("")}</tr></thead><tbody id="paymentTableBody"></tbody></table></div><div class="portal-card"><h3>Riwayat Invoice</h3><div class="portal-toolbar"><input id="invoiceSearch" placeholder="Cari nama penghuni, ID tagihan, atau invoice..."></div>${table(["Penghuni", "Kamar", "ID Tagihan", "Nomor Invoice", "Periode", "Nominal", "Metode", "Tanggal Konfirmasi", "PDF", "Snapshot"], invoiceRows)}</div><div class="portal-card"><h3>Pengajuan Cicilan Tagihan</h3>${installmentRows || '<p class="portal-muted">Belum ada pengajuan cicilan.</p>'}</div>`,
    ),
  );

  sections.push(
    block(
      "reservasi",
      "Reservasi",
      table(
        ["Penghuni", "Jenis", "Tanggal", "Keterangan", "Status", "Aksi"],
        reservations
          .map((r) => {
            const reviewActions =
              r.status === "Menunggu"
                ? `${btn("Setujui", "approve:" + r.id)} ${btn("Tolak", "reject:" + r.id, "secondary")}`
                : "";
            return `<tr>
                  <td>${escapeHtml(r.name || "Penghuni")}</td>
                  <td>${escapeHtml(r.type)}</td>
                  <td>${escapeHtml(r.date)}</td>
                  <td>${escapeHtml(r.duration || r.note || "-")}</td>
                  <td><span class="status-pill">${escapeHtml(r.status)}</span></td>
                  <td>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                      ${reviewActions}
                      ${btn("Hapus", "delReservation:" + r.id, "danger")}
                    </div>
                  </td>
                </tr>`;
          })
          .join(""),
      ),
    ),
  );

  sections.push(
    block(
      "keluhan",
      "Perbaikan & Keluhan",
      table(
        ["Pelapor", "Kamar", "Lokasi", "Deskripsi", "Status", "Aksi"],
        repairs
          .map((r) => {
            const statusAction =
              r.status === "Belum ditangani"
                ? btn("Proses", "repairProcess:" + r.id, "secondary")
                : r.status === "Diproses"
                  ? btn("Selesaikan", "repairDone:" + r.id)
                  : "";
            return `<tr>
              <td><b>${escapeHtml(r.name || "Penghuni")}</b><br><small class="portal-muted">${escapeHtml(r.date || "")}</small></td>
              <td>${escapeHtml(r.room || "-")}</td>
              <td>${escapeHtml(r.area)}</td>
              <td style="white-space:pre-wrap;min-width:180px">${escapeHtml(r.desc || "")}</td>
              <td><span class="status-pill">${escapeHtml(r.status)}</span></td>
              <td>
                <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                  ${statusAction}
                  ${btn("Hapus", "delRepair:" + r.id, "danger")}
                </div>
              </td>
            </tr>`;
          })
          .join(""),
      ),
    ),
  );

  sections.push(
    block(
      "pengumuman",
      "Pengumuman",
      `${btn("Buat Pengumuman", "addAnnouncement")}<div class="portal-ann-list">${ann.map((a) => `<article class="portal-ann"><small>${escapeHtml(a.date)}</small><h3>${escapeHtml(a.title)}</h3><p>${escapeHtml(a.body)}</p>${btn("Hapus", "delAnn:" + a.id, "danger")}</article>`).join("") || "<p>Belum ada pengumuman.</p>"}</div>`,
    ),
  );

  sections.push(
    block(
      "pesan",
      "Pesan dari Kontak Website",
      `${table(
        [
          "Tanggal",
          "Nama",
          "Email",
          "Nomor Kontak",
          "Subjek",
          "Pesan",
          "Status",
          "Aksi",
        ],
        contactMessages
          .map((m) => {
            const statusLabel =
              m.status === "Baru"
                ? "Belum Dibaca"
                : m.status === "Dibaca"
                  ? "Sudah Dibaca"
                  : m.status || "Status tidak diketahui";
            const readAction =
              m.status === "Baru"
                ? btn("Tandai Dibaca", "readMessage:" + m.id, "secondary")
                : "";
            return `<tr><td>${escapeHtml(m.date || "-")}</td><td>${escapeHtml(m.name || "-")}</td><td>${escapeHtml(m.email || "-")}</td><td>${escapeHtml(m.phone || "-")}</td><td>${escapeHtml(m.subject || "-")}</td><td style="white-space:pre-wrap;min-width:180px">${escapeHtml(m.message || "")}</td><td><span class="status-pill">${escapeHtml(statusLabel)}</span></td><td>${readAction} ${btn("Hapus", "deleteMessage:" + m.id, "danger")}</td></tr>`;
          })
          .join(""),
      )}`,
    ),
  );

  sections.push(
    block(
      "laporan",
      "Laporan & Analitik",
      '<div id="analyticsReportRoot"></div>',
    ),
  );

  sections.push(
    block(
      "akun",
      "Akun & Password Penghuni",
      `<p class="portal-muted">Username awal menggunakan nomor WhatsApp penghuni. Password awal otomatis menggunakan nomor kamar; reset manual tetap tersedia untuk admin.</p>${passwordResetMarkup}<form id="accountForm" class="portal-form"><label>Pilih penghuni<select name="resident" required>${residents.map((r) => `<option value="${escapeHtml(r.id)}">${escapeHtml(r.name)} · Kamar ${escapeHtml(r.room)}</option>`).join("")}</select></label><label>Password baru<input type="password" name="password" minlength="6" maxlength="72" required placeholder="Minimal 6 karakter"></label><label>Konfirmasi password<input type="password" name="confirm" minlength="6" maxlength="72" required placeholder="Ulangi password"></label><button class="portal-btn">Perbarui Password Akun</button></form><h3>Daftar Akun Penghuni</h3>${table(["Nama", "Username Login", "Kamar", "Aksi"], residents.map((r) => `<tr><td>${escapeHtml(r.name)}</td><td><b>${escapeHtml(r.username || r.phone || r.name)}</b></td><td>${escapeHtml(r.room)}</td><td>${btn("Reset Password", "resetAccount:" + r.id)}</td></tr>`).join(""))}`,
    ),
  );

  $("#portalContent").innerHTML = sections.join("");
  bindDynamicEvents();
  renderRoomRows();
  renderPaymentSection();
  adminDashboardRendered = true;
  syncAdminLocationHash(Boolean(window.location.hash));
  window.dispatchEvent(new Event("admin-dashboard-rendered"));
}

function renderPaymentSection() {
  const yearBills = bills.filter((b) => {
    const ym = parseBillYearMonth(b);
    return ym && ym.year === selectedPaymentYear;
  });

  const gridEl = $("#monthlyPaymentGrid");
  if (gridEl) {
    gridEl.innerHTML = MONTH_NAMES_ID.map((monthName, idx) => {
      const mm = String(idx + 1).padStart(2, "0");
      const monthBills = yearBills.filter(
        (b) => parseBillYearMonth(b)?.month === mm,
      );
      const validBills = monthBills.filter(
        (b) =>
          b.status !== "Ditolak" &&
          !(
            b.id_pembayaran_induk === null &&
            (Number(b.has_installments) === 1 || b.installment_status)
          ),
      );

      const totalNominal = validBills.reduce(
        (sum, b) => sum + Number(b.amount || 0),
        0,
      );
      const paidNominal = validBills
        .filter((b) => b.status === "Lunas")
        .reduce((sum, b) => sum + Number(b.amount || 0), 0);
      const isSelected = selectedPaymentMonth === mm;

      return `<button type="button" class="month-stat-card ${isSelected ? "active" : ""}" data-month="${mm}" aria-pressed="${isSelected}">
        <div class="month-stat-top">
          <span class="month-stat-name">${escapeHtml(monthName)}</span>
          <span class="month-stat-count">${validBills.length} inv</span>
        </div>
        <strong class="month-stat-total">${money(totalNominal)}</strong>
        <small class="month-stat-paid">Lunas: ${money(paidNominal)}</small>
      </button>`;
    }).join("");
  }

  const titleEl = $("#monthlyGridTitle");
  if (titleEl) {
    titleEl.textContent = `Hasil Setiap Bulan — Tahun ${selectedPaymentYear}`;
  }

  const filteredBills = bills.filter((b) => {
    const ym = parseBillYearMonth(b);
    if (!ym) return false;
    if (selectedPaymentYear && ym.year !== selectedPaymentYear) return false;
    if (selectedPaymentMonth && ym.month !== selectedPaymentMonth) return false;
    return true;
  });

  const summaryEl = $("#paymentPeriodSummary");
  if (summaryEl) {
    const labelBulan = selectedPaymentMonth
      ? MONTH_NAMES_ID[Number(selectedPaymentMonth) - 1]
      : "Semua Bulan";
    const validFiltered = filteredBills.filter(
      (b) =>
        b.status !== "Ditolak" &&
        !(
          b.id_pembayaran_induk === null &&
          (Number(b.has_installments) === 1 || b.installment_status)
        ),
    );
    const totalFiltered = validFiltered.reduce(
      (sum, b) => sum + Number(b.amount || 0),
      0,
    );
    const totalPaidFiltered = validFiltered
      .filter((b) => b.status === "Lunas")
      .reduce((sum, b) => sum + Number(b.amount || 0), 0);
    summaryEl.textContent = `Periode: ${labelBulan} ${selectedPaymentYear} · ${validFiltered.length} invoice (${money(totalFiltered)}, Lunas: ${money(totalPaidFiltered)})`;
  }

  const tbody = $("#paymentTableBody");
  if (tbody) {
    if (!filteredBills.length) {
      tbody.innerHTML = `<tr><td colspan="11">Tidak ada data pembayaran pada periode ini.</td></tr>`;
      return;
    }
    tbody.innerHTML = filteredBills
      .map((b) => {
        const i = bills.indexOf(b);
        const awaitingReview = [
          "Menunggu",
          "Menunggu verifikasi admin",
        ].includes(b.status);
        const action =
          b.id_pembayaran_induk === null &&
          (Number(b.has_installments) === 1 || b.installment_status)
            ? "-"
            : awaitingReview
              ? `${btn("Konfirmasi Lunas", "confirmPayment:" + i)} ${btn("Tolak", "rejectPayment:" + i, "danger")}`
              : b.status === "Lunas" &&
                  b.invoice_id &&
                  (b.invoice_status !== "Berhasil" || !b.invoice_file_available)
                ? btn(
                    b.invoice_status === "Berhasil"
                      ? "Pulihkan PDF"
                      : b.invoice_status === "Gagal"
                        ? "Coba Terbitkan Ulang"
                        : "Terbitkan Invoice",
                    "retryInvoice:" + i,
                    "secondary",
                  )
                : "-";
        const note =
          b.status === "Ditolak" && b.note
            ? `<br><small class="portal-muted">${escapeHtml(b.note)}</small>`
            : "";
        const installmentSummary =
          b.id_pembayaran_induk === null && b.installment_application_id
            ? `<br><small class="portal-muted">Pengajuan cicilan: ${escapeHtml(b.installment_status || "Status tidak tersedia")} · <a href="#installment-application-${escapeHtml(b.installment_application_id)}">Lihat ${escapeHtml(b.installment_application_id)}</a></small>`
            : "";
        const period =
          b.id_pembayaran_induk !== null
            ? `${b.period || "-"} · Cicilan ${b.nomor_cicilan}`
            : b.period || "-";
        return `<tr><td>${escapeHtml(b.name)}</td><td>${escapeHtml(b.room)}</td><td>${escapeHtml(b.display_id || "-")}</td><td>${escapeHtml(period)}</td><td>${money(b.amount)}</td><td>${escapeHtml(b.method || "-")}</td><td>${escapeHtml(b.reported_at || "-")}</td><td>${escapeHtml(b.confirmed_at || "-")}</td><td><span class="status-pill">${escapeHtml(b.status)}</span>${note}${installmentSummary}</td><td>${escapeHtml(b.invoice_status || "-")}</td><td>${action}</td></tr>`;
      })
      .join("");
  }
}

function renderRoomRows() {
  const statusVal = $("#statusFilter")?.value || "";
  const rows = rooms.filter(
    (r) => r.grade === selectedGrade && (!statusVal || r.status === statusVal),
  );
  const tbody = document.querySelector("#admin-kamar tbody");
  if (tbody) {
    tbody.innerHTML = rows.length
      ? rows
          .map(
            (r) => `<tr>
                  <td><b>${escapeHtml(r.no)}</b></td>
                  <td>${money(r.price)}</td>
                  <td><span class="status-pill">${escapeHtml(r.status)}</span></td>
                  <td>${escapeHtml(r.resident)}</td>
                <td>
                  ${
                    r.status === "Terisi"
                      ? '<small class="portal-muted">Sedang ditempati</small>'
                      : `<select class="room-status-select" data-id="${escapeHtml(r.id_kamar)}" style="padding:6px 10px;border-radius:8px;border:1px solid #d5d7d0;background:#fff;cursor:pointer;">
                          <option value="Kosong" ${r.status === "Kosong" ? "selected" : ""}>Kosong (Tersedia)</option>
                          <option value="Diperbaiki" ${r.status === "Diperbaiki" ? "selected" : ""}>Diperbaiki</option>
                          <option value="Tidak Dapat Ditempati" ${r.status === "Tidak Dapat Ditempati" ? "selected" : ""}>Tidak Dapat Ditempati</option>
                        </select>`
                  }
                </td>
              </tr>`,
          )
          .join("")
      : '<tr><td colspan="5">Belum ada kamar pada filter ini.</td></tr>';
  }
  const summary = $("#gradeSummary");
  if (summary)
    summary.textContent = `Grade ${selectedGrade} · ${rooms.filter((r) => r.grade === selectedGrade).length} kamar`;
  document
    .querySelectorAll(".room-grade-tab")
    .forEach((b) =>
      b.classList.toggle("active", b.dataset.grade === selectedGrade),
    );
}

function bindDynamicEvents() {
  const applyResidentFilters = () => {
    const query = ($("#residentSearch")?.value || "").trim().toLowerCase();
    document
      .querySelectorAll("#admin-penghuni tbody tr[data-resident-status]")
      .forEach((tr) => {
        tr.hidden =
          tr.dataset.residentStatus !== selectedResidentStatus ||
          !tr.innerText.toLowerCase().includes(query);
      });
  };

  $("#residentSearch")?.addEventListener("input", () => {
    applyResidentFilters();
  });

  document.querySelectorAll(".resident-status-tab").forEach((button) => {
    button.addEventListener("click", () => {
      const status = button.dataset.residentStatus;
      if (status !== "Aktif" && status !== "Nonaktif") return;

      selectedResidentStatus = status;
      document.querySelectorAll(".resident-status-tab").forEach((tab) => {
        const selected = tab === button;
        tab.classList.toggle("active", selected);
        tab.setAttribute("aria-pressed", String(selected));
      });
      applyResidentFilters();
    });
  });

  $("#paymentMonthFilter")?.addEventListener("change", (e) => {
    selectedPaymentMonth = e.target.value;
    renderPaymentSection();
  });

  $("#paymentYearFilter")?.addEventListener("change", (e) => {
    selectedPaymentYear = e.target.value;
    renderPaymentSection();
  });

  $("#monthlyPaymentGrid")?.addEventListener("click", (e) => {
    const card = e.target.closest(".month-stat-card");
    if (!card) return;
    const clickedMonth = card.dataset.month || "";
    selectedPaymentMonth =
      selectedPaymentMonth === clickedMonth ? "" : clickedMonth;
    const monthSelect = $("#paymentMonthFilter");
    if (monthSelect) monthSelect.value = selectedPaymentMonth;
    renderPaymentSection();
  });

  $("#invoiceSearch")?.addEventListener("input", (e) => {
    document
      .querySelectorAll("#admin-pembayaran .portal-card:last-child tbody tr")
      .forEach((tr) => {
        tr.hidden = !tr.innerText
          .toLowerCase()
          .includes(e.target.value.toLowerCase());
      });
  });

  document.querySelectorAll(".room-grade-tab").forEach((b) => {
    b.addEventListener("click", () => {
      selectedGrade = b.dataset.grade;
      renderRoomRows();
    });
  });

  $("#statusFilter")?.addEventListener("change", renderRoomRows);

  document
    .querySelector("#admin-kamar tbody")
    ?.addEventListener("change", async (e) => {
      const sel = e.target.closest(".room-status-select");
      if (!sel) return;
      const id_kamar = sel.dataset.id;
      const status = sel.value;
      try {
        const out = await postJSON("api/admin.php?action=update_room_status", {
          id_kamar,
          status,
        });
        toast(out.message || "Status kamar diperbarui.");
        await loadAdminData();
      } catch (error) {
        console.error("Gagal mengubah status kamar:", error);
        toast(
          error instanceof Error
            ? error.message
            : "Gagal mengubah status kamar.",
        );
      }
    });

  $("#accountForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    let d = Object.fromEntries(new FormData(e.target));
    if (d.password !== d.confirm) {
      toast("Konfirmasi password tidak sama.");
      return;
    }
    try {
      const out = await postJSON("api/admin.php?action=reset_password", {
        residentId: d.resident,
        password: d.password,
      });
      toast(out.message || "Password akun berhasil diperbarui di database.");
      e.target.reset();
    } catch (error) {
      console.error("Gagal memperbarui password:", error);
      toast(
        error instanceof Error ? error.message : "Gagal memperbarui password.",
      );
    }
  });

  const links = [...document.querySelectorAll("#portalNav a")];
  const targets = nav.map((x) => document.getElementById("admin-" + x[0]));
  links.forEach((link) => {
    link.onclick = () => activateAdminSection(link.hash.slice(1));
  });
  adminSectionObserver?.disconnect();
  adminSectionObserver = new IntersectionObserver(
    (entries) => {
      const visible = entries
        .filter((en) => en.isIntersecting)
        .sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
      if (visible) activateAdminSection(visible.target.id);
    },
    { rootMargin: "-18% 0px -65% 0px", threshold: [0, 0.1, 0.25, 0.5] },
  );
  targets.forEach((target) => target && adminSectionObserver.observe(target));
}

async function readAdminResponse(response) {
  let data;
  try {
    data = await response.json();
  } catch {
    data = null;
  }

  if (response.status === 401) {
    throw new Error("Sesi admin berakhir. Silakan masuk kembali.");
  }
  if (response.status === 403) {
    const error = new Error(
      data && typeof data.message === "string"
        ? data.message
        : "Akses ditolak. Endpoint ini hanya untuk admin.",
    );
    error.status = response.status;
    throw error;
  }
  if (!response.ok || !data || data.success !== true) {
    const error = new Error(
      data && typeof data.message === "string"
        ? data.message
        : "Permintaan admin gagal diproses.",
    );
    error.status = response.status;
    error.code = data?.code;
    throw error;
  }

  return data;
}

async function sendAdminRequest(url, options) {
  let response;
  try {
    response = await fetch(url, {
      ...options,
      credentials: "same-origin",
      cache: "no-store",
    });
  } catch {
    throw new Error(
      "Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.",
    );
  }

  return readAdminResponse(response);
}

async function postJSON(url, payload) {
  return sendAdminRequest(url, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });
}

async function postFormData(url, formData) {
  return sendAdminRequest(url, {
    method: "POST",
    body: formData,
  });
}

function modal(title, fields, callback) {
  let wrap = document.createElement("div");
  wrap.className = "portal-modal";
  wrap.innerHTML = `<div class="portal-modal-box"><h2>${escapeHtml(title)}</h2><form class="portal-form">${fields}<div class="portal-modal-actions"><button class="portal-btn">Simpan</button><button type="button" class="portal-btn secondary" data-close>Batal</button></div></form></div>`;
  document.body.append(wrap);
  wrap.querySelector("[data-close]").onclick = () => wrap.remove();
  wrap.querySelector("form").onsubmit = async (e) => {
    e.preventDefault();
    try {
      const shouldClose = await callback(e.target);
      if (shouldClose !== false) wrap.remove();
    } catch (error) {
      console.error("Aksi pada dialog admin gagal:", error);
      toast(
        error instanceof Error ? error.message : "Permintaan gagal diproses.",
      );
    }
  };
  return wrap;
}

function showTemporaryPasswordOnce(password, expiresInHours) {
  let temporaryPassword = String(password || "");
  const wrap = document.createElement("div");
  wrap.className = "portal-modal";
  wrap.innerHTML = `<div class="portal-modal-box" role="dialog" aria-modal="true" aria-labelledby="temporaryPasswordTitle"><h2 id="temporaryPasswordTitle">Password Sementara Diterbitkan</h2><p>Salin dan sampaikan password ini kepada penghuni melalui kanal pribadi. Password hanya dapat digunakan sekali dan berlaku ${escapeHtml(expiresInHours)} jam. Nilai ini tidak akan ditampilkan kembali setelah dialog ditutup.</p><label>Password sementara<input data-temporary-password type="text" readonly autocomplete="off"></label><div class="portal-modal-actions"><button type="button" class="portal-btn" data-copy-password>Salin Password</button><button type="button" class="portal-btn secondary" data-close-password>Tutup</button></div></div>`;
  document.body.append(wrap);

  const input = wrap.querySelector("[data-temporary-password]");
  input.value = temporaryPassword;
  const close = () => {
    temporaryPassword = "";
    input.value = "";
    wrap.remove();
  };
  wrap.querySelector("[data-close-password]").addEventListener("click", close);
  wrap
    .querySelector("[data-copy-password]")
    .addEventListener("click", async () => {
      try {
        await navigator.clipboard.writeText(temporaryPassword);
        toast("Password sementara disalin. Tutup dialog setelah disampaikan.");
      } catch {
        input.focus();
        input.select();
        toast(
          "Clipboard tidak tersedia. Salin password yang dipilih secara manual.",
        );
      }
    });
  wrap.addEventListener("click", (event) => {
    if (event.target === wrap) close();
  });
  input.focus();
  input.select();
}

const pendingInstallmentKeys = new Map();
function newInstallmentIdempotencyKey() {
  if (!window.crypto || typeof window.crypto.getRandomValues !== "function") {
    throw new Error(
      "Browser tidak mendukung kunci permintaan aman. Perbarui browser lalu coba lagi.",
    );
  }
  const bytes = new Uint8Array(16);
  window.crypto.getRandomValues(bytes);
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = [...bytes]
    .map((value) => value.toString(16).padStart(2, "0"))
    .join("");
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function installmentIdempotencyKey(scope, payload) {
  const fingerprint = JSON.stringify(payload);
  const pending = pendingInstallmentKeys.get(scope);
  if (pending && pending.fingerprint === fingerprint) return pending.key;
  const key = newInstallmentIdempotencyKey();
  pendingInstallmentKeys.set(scope, { fingerprint, key });
  return key;
}

function clearInstallmentIdempotencyKey(scope) {
  pendingInstallmentKeys.delete(scope);
}

function bindInstallmentScheduleEditor(wrap, totalAmount, initial = []) {
  const countInput = wrap.querySelector("[name=installmentCount]");
  const rows = wrap.querySelector("[data-installment-rows]");
  if (!countInput || !rows) return;

  const render = () => {
    const count = Math.max(2, Math.min(24, Number(countInput.value) || 2));
    countInput.value = String(count);
    const base = Math.floor(totalAmount / count);
    rows.innerHTML = Array.from({ length: count }, (_, index) => {
      const current = initial.length === count ? initial[index] : null;
      const amount =
        current?.nominal ??
        current?.amount ??
        (index === count - 1 ? totalAmount - base * (count - 1) : base);
      return `<div class="portal-card" style="margin:10px 0;padding:12px;"><b>Cicilan ${index + 1}</b><label>Nominal (Rp)<input data-installment-amount type="number" min="1" step="1" value="${escapeHtml(amount)}" required></label><label>Tanggal pembayaran yang diusulkan<input data-installment-due type="date" value="${escapeHtml(current?.due || current?.jatuh_tempo || "")}" required></label></div>`;
    }).join("");
  };
  countInput.addEventListener("change", render);
  render();
}

function readInstallmentSchedule(wrap) {
  const amounts = [...wrap.querySelectorAll("[data-installment-amount]")];
  const dates = [...wrap.querySelectorAll("[data-installment-due]")];
  return amounts.map((input, index) => ({
    amount: input.value,
    due: dates[index]?.value || "",
  }));
}

document.addEventListener("click", async (e) => {
  let a = e.target.closest("[data-act]")?.dataset.act;
  if (!a) return;
  let [act, param] = a.split(":");

  try {
    if (act === "addResident") {
      const emptyRooms = rooms.filter((r) => r.status === "Kosong");
      modal(
        "Tambah Penghuni & Data Keamanan",
        `
        <label>Nama lengkap<input name="name" required placeholder="Masukkan nama lengkap penghuni"></label>
        <label>Email<input name="email" type="email" maxlength="50" required placeholder="nama@email.com"></label>
        <label>Nomor HP / WhatsApp<input name="phone" type="tel" required placeholder="08xxxxxxxxxx"></label>
        <label>Pilih kamar kosong<select name="room" required>${emptyRooms.map((r) => `<option value="${escapeHtml(r.id_kamar)}">${escapeHtml(r.no)} · Grade ${escapeHtml(r.grade)}</option>`).join("")}</select></label>
        <label>Username Akun (Login)<input name="username" required placeholder="Buat username untuk login penghuni"></label>
        <label>Password Akun<input name="password" type="password" minlength="6" maxlength="72" required placeholder="Minimal 6 karakter"></label>
        <label>Tanggal rencana keluar<input name="leaseEnd" type="date" required></label>
        <label>Foto KTP (JPG/PNG/PDF)<input name="ktp" type="file" accept="image/*,.pdf"></label>
        <label>Surat perjanjian sewa (PDF/JPG/PNG)<input name="agreement" type="file" accept="image/*,.pdf"></label>
        <p class="portal-muted">Penghuni akan masuk ke portal menggunakan Username dan Password yang Anda buat di atas.</p>
      `,
        async (form) => {
          const fd = new FormData(form);
          await postFormData("api/admin.php?action=add_resident", fd);
          toast("Penghuni & akun berhasil disimpan ke database!");
          await loadAdminData();
          return true;
        },
      );
    }

    if (act === "approvePasswordReset") {
      const request = passwordResetRequests.find(
        (item) => String(item.id) === param,
      );
      if (!request || request.status !== "pending") {
        toast("Permintaan reset tidak tersedia atau sudah diproses.");
        return;
      }
      if (
        !confirm(
          `Setujui permintaan reset password untuk ${request.resident_name}? Password sementara hanya akan ditampilkan satu kali.`,
        )
      ) {
        return;
      }

      const out = await postJSON(
        "api/admin.php?action=approve_password_reset",
        {
          requestId: param,
        },
      );
      if (
        typeof out.temporaryPassword !== "string" ||
        out.temporaryPassword.length === 0
      ) {
        throw new Error(
          "Password sementara tidak diterima. Periksa riwayat permintaan sebelum mencoba lagi.",
        );
      }
      showTemporaryPasswordOnce(out.temporaryPassword, out.expiresInHours);
      await loadAdminData();
    }

    if (act === "rejectPasswordReset") {
      const request = passwordResetRequests.find(
        (item) => String(item.id) === param,
      );
      if (!request || request.status !== "pending") {
        toast("Permintaan reset tidak tersedia atau sudah diproses.");
        return;
      }
      if (
        !confirm(
          `Tolak permintaan reset password dari ${request.resident_name}?`,
        )
      ) {
        return;
      }

      const out = await postJSON("api/admin.php?action=reject_password_reset", {
        requestId: param,
      });
      toast(out.message || "Permintaan reset password ditolak.");
      await loadAdminData();
    }

    if (act === "editResident") {
      const resident = residents.find((item) => String(item.id) === param);
      if (!resident) {
        toast("Data penghuni tidak ditemukan. Muat ulang dashboard.");
        return;
      }

      modal(
        "Edit Data Penghuni",
        `
        <label>Nama lengkap<input name="name" maxlength="50" value="${escapeHtml(resident.name)}" required></label>
        <label>Email<input name="email" type="email" maxlength="50" value="${escapeHtml(resident.email || "")}" required></label>
        <label>Nomor HP / WhatsApp<input name="phone" type="tel" maxlength="20" value="${escapeHtml(resident.phone || "")}"></label>
        <p class="portal-muted">Alamat belum dapat diedit karena belum tersedia sebagai kolom pada database.</p>
      `,
        async (form) => {
          const formData = new FormData(form);
          try {
            const out = await postJSON("api/admin.php?action=update_resident", {
              id: resident.id,
              name: formData.get("name"),
              email: formData.get("email"),
              phone: formData.get("phone"),
            });
            if (!out.success) {
              toast(out.message || "Gagal memperbarui data penghuni.");
              return false;
            }

            toast(out.message || "Data penghuni berhasil diperbarui.");
            await loadAdminData();
            return true;
          } catch (error) {
            console.error("Gagal memperbarui data penghuni:", error);
            toast(
              error instanceof Error
                ? error.message
                : "Gagal memperbarui data penghuni.",
            );
            return false;
          }
        },
      );
    }

    if (act === "delResident") {
      if (
        confirm(
          "Nonaktifkan akun penghuni? Riwayat sewa dan transaksi akan tetap disimpan.",
        )
      ) {
        const out = await postJSON("api/admin.php?action=del_resident", {
          id: param,
        });
        toast(
          out.message ||
            (out.success
              ? "Akun penghuni dinonaktifkan."
              : "Gagal menonaktifkan akun."),
        );
        await loadAdminData();
      }
    }

    if (act === "viewDocs") {
      const r = residents[Number(param)];
      if (!r) return;

      const renderPreview = (title, filePath) => {
        if (!filePath) {
          return `<div class="portal-card" style="margin-bottom:12px;">
            <b>${escapeHtml(title)}</b>
            <p class="portal-muted" style="margin-top:6px;">Belum ada dokumen yang diunggah.</p>
          </div>`;
        }
        const isPdf = /\.pdf$/i.test(filePath);
        const secureUrl = `api/document.php?file=${encodeURIComponent(filePath)}`;
        const previewEl = isPdf
          ? `<a href="${secureUrl}" class="portal-btn secondary" download>Unduh PDF</a>`
          : `<img src="${secureUrl}" alt="${escapeHtml(title)}" style="width:100%;max-height:320px;object-fit:contain;border:1px solid #d5d7d0;border-radius:8px;margin-top:8px;background:#f8f9f7;">`;

        return `<div class="portal-card" style="margin-bottom:12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <b>${title}</b>
            <a href="${secureUrl}" target="_blank" rel="noopener" class="portal-btn secondary" style="text-decoration:none;padding:6px 12px;font-size:13px;">Buka di Tab Baru ↗</a>
          </div>
          ${previewEl}
        </div>`;
      };

      let wrap = document.createElement("div");
      wrap.className = "portal-modal";
      wrap.innerHTML = `<div class="portal-modal-box" style="max-width:640px;width:92%;max-height:90vh;overflow-y:auto;">
        <h2>Dokumen Penghuni · ${escapeHtml(r.name)}</h2>
        <p class="portal-muted" style="margin-bottom:14px;">ID: ${escapeHtml(r.id)} · Kamar: ${escapeHtml(r.room || "-")} · Kontak: ${escapeHtml(r.phone || "-")}</p>
        ${renderPreview("Foto KTP / Identitas", r.foto_ktp)}
        ${renderPreview("Surat Perjanjian Sewa", r.file_perjanjian)}
        <div class="portal-modal-actions">
          <button type="button" class="portal-btn" data-close>Tutup</button>
        </div>
      </div>`;
      document.body.append(wrap);
      wrap.querySelector("[data-close]").onclick = () => wrap.remove();
      wrap.addEventListener("click", (ev) => {
        if (ev.target === wrap) wrap.remove();
      });
    }

    if (act === "confirmPayment") {
      const b = bills[Number(param)];
      if (!b) {
        toast("Data tagihan tidak ditemukan. Muat ulang dashboard.");
        return;
      }
      const methodOptions = `${b.method ? "" : '<option value="" selected disabled>Pilih metode yang diterima</option>'}${[
        "QRIS",
        "Offline",
      ]
        .map(
          (method) =>
            `<option value="${method}" ${b.method === method ? "selected" : ""}>${method}</option>`,
        )
        .join("")}`;
      modal(
        "Konfirmasi Pembayaran",
        `<p class="portal-muted">Pastikan pembayaran benar-benar telah diterima. Setelah dikonfirmasi Lunas, invoice PDF akan diterbitkan.</p><label>Metode yang diterima<select name="method" required>${methodOptions}</select></label>`,
        async (form) => {
          const method = new FormData(form).get("method");
          const result = await postJSON(
            "api/admin.php?action=confirm_payment",
            {
              id: b.id,
              method,
            },
          );
          toast(result.message || "Pembayaran dikonfirmasi.");
          await loadAdminData();
          return true;
        },
      );
    }

    if (act === "rejectPayment") {
      const b = bills[Number(param)];
      if (!b) {
        toast("Data tagihan tidak ditemukan. Muat ulang dashboard.");
        return;
      }
      modal(
        "Tolak Pembayaran",
        `<p class="portal-muted">${escapeHtml(b.name)} · ${escapeHtml(b.display_id || "-")} · ${money(b.amount)}</p><label>Alasan penolakan<textarea name="reason" maxlength="1000" required placeholder="Jelaskan alasan pembayaran ditolak"></textarea></label>`,
        async (form) => {
          const reason = new FormData(form).get("reason");
          const result = await postJSON("api/admin.php?action=reject_payment", {
            id: b.id,
            reason,
          });
          toast(result.message || "Pembayaran ditolak.");
          await loadAdminData();
          return true;
        },
      );
    }

    if (act === "retryInvoice") {
      const b = bills[Number(param)];
      if (!b) {
        toast("Data pembayaran tidak ditemukan. Muat ulang dashboard.");
        return;
      }

      const issueInvoice = async (method) => {
        const result = await postJSON("api/admin.php?action=retry_invoice", {
          id: b.id,
          ...(method ? { method } : {}),
        });
        toast(result.message || "Status penerbitan invoice diperbarui.");
        await loadAdminData();
      };

      if (b.method) {
        await issueInvoice(null);
      } else {
        modal(
          "Pilih Metode Pembayaran",
          `<p class="portal-muted">Metode pembayaran untuk transaksi lama ini belum tercatat. Pilih metode yang benar-benar diterima.</p><label>Metode pembayaran<select name="method" required><option value="" selected disabled>Pilih metode</option><option value="QRIS">QRIS</option><option value="Offline">Offline</option></select></label>`,
          async (form) => {
            await issueInvoice(new FormData(form).get("method"));
            return true;
          },
        );
      }
    }

    if (act === "correctSnapshot") {
      const b = bills[Number(param)];
      if (!b || !b.invoice_id) {
        toast("Data invoice tidak ditemukan. Muat ulang dashboard.");
        return;
      }

      modal(
        "Koreksi Snapshot Invoice",
        `<p class="portal-muted">Koreksi akan dicatat sebagai revisi append-only. Isi hanya nilai yang didukung bukti; snapshot asli dan riwayat pembayaran tidak diubah.</p><label>Nilai koreksi (JSON)<textarea name="changes" required rows="5" placeholder='{"tanggal_bayar":"YYYY-MM-DD HH:MM:SS"}'></textarea></label><label>Alasan koreksi<textarea name="reason" required maxlength="2000"></textarea></label><label>Sumber bukti<textarea name="evidence" required maxlength="1000" placeholder="Nomor dokumen atau lokasi bukti yang dapat diaudit"></textarea></label>`,
        async (form) => {
          let changes;
          try {
            changes = JSON.parse(new FormData(form).get("changes"));
          } catch (error) {
            toast("Format nilai koreksi harus JSON yang valid.");
            return false;
          }
          if (
            !changes ||
            typeof changes !== "object" ||
            Array.isArray(changes)
          ) {
            toast("Nilai koreksi harus berupa objek JSON.");
            return false;
          }
          const values = new FormData(form);
          const result = await postJSON(
            "api/admin.php?action=correct_invoice_snapshot",
            {
              id: b.invoice_id,
              changes,
              reason: values.get("reason"),
              evidence: values.get("evidence"),
            },
          );
          toast(result.message || "Koreksi snapshot dicatat.");
          await loadAdminData();
          return true;
        },
      );
    }

    if (
      [
        "approveInstallment",
        "rejectInstallment",
        "reviseInstallment",
        "retryInstallmentLetters",
      ].includes(act)
    ) {
      const application = installmentApplications[Number(param)];
      if (!application) {
        toast("Data pengajuan cicilan tidak ditemukan. Muat ulang dashboard.");
        return;
      }

      const submitDecision = async (action, extra = {}) => {
        const payload = {
          id_pengajuan: application.id_pengajuan,
          id_usulan: application.id_usulan,
          ...extra,
        };
        const scope = `${action}:${application.id_pengajuan}:${application.id_usulan}`;
        const result = await postJSON(`api/admin.php?action=${action}`, {
          ...payload,
          idempotencyKey: installmentIdempotencyKey(scope, payload),
        });
        clearInstallmentIdempotencyKey(scope);
        toast(result.message || "Keputusan cicilan berhasil disimpan.");
        await loadAdminData();
      };

      if (act === "approveInstallment") {
        if (
          confirm(
            `Setujui usulan cicilan ${application.id_pengajuan} tanpa perubahan?`,
          )
        ) {
          await submitDecision("approve_installment");
        }
        return;
      }

      if (act === "rejectInstallment") {
        modal(
          "Tolak Pengajuan Cicilan",
          `<p class="portal-muted">${escapeHtml(application.nama_penghuni)} · ${escapeHtml(application.id_pengajuan)}</p><label>Alasan penolakan<textarea name="reason" maxlength="1000" required></textarea></label>`,
          async (form) => {
            await submitDecision("reject_installment", {
              reason: new FormData(form).get("reason"),
            });
            return true;
          },
        );
        return;
      }

      if (act === "reviseInstallment") {
        const wrap = modal(
          "Ubah Usulan Cicilan",
          `<p class="portal-muted">Penghuni wajib menyetujui ulang seluruh rincian usulan baru.</p><label>Jumlah cicilan<input name="installmentCount" type="number" min="2" max="24" value="${escapeHtml(application.details.length)}" required></label><div data-installment-rows></div>`,
          async (form) => {
            const schedule = readInstallmentSchedule(form);
            await submitDecision("revise_installment", { schedule });
            return true;
          },
        );
        bindInstallmentScheduleEditor(
          wrap,
          Number(application.nominal_induk),
          application.details,
        );
        return;
      }

      if (act === "retryInstallmentLetters") {
        const payload = { id_pengajuan: application.id_pengajuan };
        const scope = `retry_letters:${application.id_pengajuan}`;
        const result = await postJSON(
          "api/admin.php?action=retry_installment_letters",
          {
            ...payload,
            idempotencyKey: installmentIdempotencyKey(scope, payload),
          },
        );
        clearInstallmentIdempotencyKey(scope);
        toast(result.message || "Status penerbitan surat diperbarui.");
        await loadAdminData();
        return;
      }
    }

    if (act === "addBill") {
      const eligibleResidents = residents.filter(
        (resident) =>
          resident.status === "Aktif" && resident.room && resident.room !== "-",
      );
      if (!eligibleResidents.length) {
        toast(
          "Belum ada penghuni aktif dengan kontrak sewa untuk dibuatkan tagihan.",
        );
        return;
      }

      const now = new Date();
      const period = new Intl.DateTimeFormat("id-ID", {
        month: "long",
        year: "numeric",
      }).format(now);
      const dueDate = new Date(
        now.getFullYear(),
        now.getMonth(),
        now.getDate() + 7,
      );
      const due = `${dueDate.getFullYear()}-${String(dueDate.getMonth() + 1).padStart(2, "0")}-${String(dueDate.getDate()).padStart(2, "0")}`;

      modal(
        "Buat Invoice / Tagihan",
        `
        <label>Penghuni<select name="residentId" required>${eligibleResidents.map((resident) => `<option value="${escapeHtml(resident.id)}">${escapeHtml(resident.name)} · Kamar ${escapeHtml(resident.room)}</option>`).join("")}</select></label>
        <label>Periode tagihan<input name="period" maxlength="50" value="${escapeHtml(period)}" required></label>
        <label>Total yang harus dibayar (Rp)<input name="amount" type="number" min="1" step="1" required placeholder="Contoh: 1200000"></label>
        <label>Tenggat waktu pembayaran<input name="due" type="date" value="${due}" required></label>
        <label>Catatan (opsional)<textarea name="note" maxlength="5000" placeholder="Contoh: biaya sewa bulan ini"></textarea></label>
      `,
        async (form) => {
          const data = Object.fromEntries(new FormData(form));
          await postJSON("api/admin.php?action=add_bill", data);
          toast("Invoice berhasil dibuat.");
          await loadAdminData();
          return true;
        },
      );
    }

    if (act === "approve" || act === "reject") {
      const reservation = reservations.find(
        (item) => String(item.id) === param,
      );
      if (!reservation || reservation.status !== "Menunggu") {
        toast(
          "Reservasi tidak lagi berstatus Menunggu. Memuat status terbaru.",
        );
        await loadAdminData();
        return;
      }
      if (pendingReservationActions.has(param)) return;

      pendingReservationActions.add(param);
      const row = e.target.closest("tr");
      const actionButtons = [
        ...(row?.querySelectorAll("button[data-act]") || []),
      ].filter((button) => {
        const buttonAction = button.dataset.act.split(":")[0];
        return buttonAction === "approve" || buttonAction === "reject";
      });
      actionButtons.forEach((button) => {
        button.disabled = true;
      });

      let updateSucceeded = false;
      let keepActionsDisabled = false;
      try {
        const result = await postJSON(
          "api/admin.php?action=update_reservation",
          {
            id: param,
            status: act === "approve" ? "Disetujui" : "Ditolak",
          },
        );
        updateSucceeded = true;
        await loadAdminData();
        if (row?.isConnected) {
          actionButtons.forEach((button) => {
            button.disabled = true;
          });
          toast(
            "Status tersimpan, tetapi tampilan gagal diperbarui. Muat ulang halaman.",
          );
        } else {
          toast(result.message || "Status reservasi diperbarui.");
        }
      } catch (error) {
        if (error?.status !== 409) throw error;

        await loadAdminData();
        keepActionsDisabled = Boolean(row?.isConnected);
        toast(
          keepActionsDisabled
            ? "Status reservasi berubah, tetapi data terbaru gagal dimuat. Muat ulang halaman."
            : error.message,
        );
      } finally {
        pendingReservationActions.delete(param);
        if (!updateSucceeded && !keepActionsDisabled) {
          actionButtons.forEach((button) => {
            button.disabled = false;
          });
        }
      }
    }

    if (act === "delReservation") {
      if (confirm("Hapus data reservasi ini dari database?")) {
        await postJSON("api/admin.php?action=del_reservation", { id: param });
        toast("Data reservasi berhasil dihapus.");
        await loadAdminData();
      }
    }

    if (act === "repairProcess" || act === "repairDone") {
      const expectedStatus =
        act === "repairProcess" ? "Belum ditangani" : "Diproses";
      const nextStatus = act === "repairProcess" ? "Diproses" : "Selesai";
      const repair = repairs.find((item) => String(item.id) === param);
      if (!repair || repair.status !== expectedStatus) {
        toast("Status keluhan sudah berubah. Memuat status terbaru.");
        await loadAdminData();
        return;
      }
      if (pendingRepairActions.has(param)) return;

      pendingRepairActions.add(param);
      const row = e.target.closest("tr");
      const actionButtons = [
        ...(row?.querySelectorAll("button[data-act]") || []),
      ].filter((button) => {
        const buttonAction = button.dataset.act.split(":")[0];
        return (
          buttonAction === "repairProcess" || buttonAction === "repairDone"
        );
      });
      actionButtons.forEach((button) => {
        button.disabled = true;
      });

      let updateSucceeded = false;
      let keepActionsDisabled = false;
      try {
        const result = await postJSON("api/admin.php?action=update_repair", {
          id: param,
          status: nextStatus,
        });
        updateSucceeded = true;
        await loadAdminData();
        if (row?.isConnected) {
          actionButtons.forEach((button) => {
            button.disabled = true;
          });
          toast(
            "Status tersimpan, tetapi tampilan gagal diperbarui. Muat ulang halaman.",
          );
        } else {
          toast(result.message || "Status keluhan diperbarui.");
        }
      } catch (error) {
        if (error?.status !== 409) throw error;

        await loadAdminData();
        keepActionsDisabled = Boolean(row?.isConnected);
        toast(
          keepActionsDisabled
            ? "Status keluhan berubah, tetapi data terbaru gagal dimuat. Muat ulang halaman."
            : error.message,
        );
      } finally {
        pendingRepairActions.delete(param);
        if (!updateSucceeded && !keepActionsDisabled) {
          actionButtons.forEach((button) => {
            button.disabled = false;
          });
        }
      }
    }

    if (act === "delRepair") {
      if (confirm("Hapus laporan perbaikan & keluhan ini dari database?")) {
        await postJSON("api/admin.php?action=del_repair", { id: param });
        toast("Laporan keluhan berhasil dihapus.");
        await loadAdminData();
      }
    }

    if (act === "addAnnouncement") {
      modal(
        "Buat Pengumuman",
        `
        <label>Judul<input name="title" required></label>
        <label>Tanggal<input name="date" type="date" required></label>
        <label>Isi<textarea name="body" required></textarea></label>
      `,
        async (form) => {
          const d = Object.fromEntries(new FormData(form));
          await postJSON("api/admin.php?action=add_ann", d);
          toast("Pengumuman diterbitkan.");
          await loadAdminData();
          return true;
        },
      );
    }

    if (act === "delAnn") {
      await postJSON("api/admin.php?action=del_ann", { id: param });
      toast("Pengumuman dihapus.");
      await loadAdminData();
    }

    if (act === "readMessage") {
      const message = contactMessages.find((item) => String(item.id) === param);
      if (!message || message.status !== "Baru") {
        toast(
          "Pesan sudah berubah status atau tidak ditemukan. Memuat data terbaru.",
        );
        await loadAdminData();
        return;
      }
      if (pendingContactMessageActions.has(param)) return;

      pendingContactMessageActions.add(param);
      const row = e.target.closest("tr");
      const readButtons = [
        ...(row?.querySelectorAll('button[data-act^="readMessage:"]') || []),
      ];
      readButtons.forEach((button) => {
        button.disabled = true;
      });

      let updateSucceeded = false;
      try {
        await postJSON("api/admin.php?action=read_msg", { id: param });
        updateSucceeded = true;
        await loadAdminData();
        if (row?.isConnected) {
          readButtons.forEach((button) => {
            button.disabled = true;
          });
          toast(
            "Pesan tersimpan, tetapi tampilan gagal diperbarui. Muat ulang halaman.",
          );
        } else {
          toast("Pesan ditandai Sudah Dibaca.");
        }
      } finally {
        pendingContactMessageActions.delete(param);
        if (!updateSucceeded) {
          readButtons.forEach((button) => {
            button.disabled = false;
          });
        }
      }
    }

    if (act === "deleteMessage") {
      if (confirm("Hapus pesan kontak ini?")) {
        await postJSON("api/admin.php?action=del_msg", { id: param });
        await loadAdminData();
      }
    }

    if (act === "resetAccount") {
      const resident = residents.find((r) => r.id === param);
      modal(
        "Reset Password · " + resident.name,
        `
        <label>Password baru<input type="password" name="password" minlength="6" maxlength="72" required placeholder="Minimal 6 karakter"></label>
        <label>Konfirmasi password<input type="password" name="confirm" minlength="6" maxlength="72" required placeholder="Ulangi password"></label>
      `,
        async (form) => {
          const d = Object.fromEntries(new FormData(form));
          if (d.password !== d.confirm) {
            toast("Konfirmasi password tidak sama.");
            return false;
          }
          const out = await postJSON("api/admin.php?action=reset_password", {
            residentId: param,
            password: d.password,
          });
          toast(out.message || "Password akun berhasil diperbarui.");
          return true;
        },
      );
    }

    if (act === "exportBills" || act === "exportAll") {
      let rows =
        act === "exportBills"
          ? bills.map((x) => [
              x.name,
              x.room,
              x.display_id || "-",
              x.period,
              x.amount,
              x.due,
              x.method,
              x.status,
              x.reported_at,
              x.confirmed_at,
              x.invoice_number || "-",
              x.invoice_status,
            ])
          : [
              ["Total kamar", rooms.length],
              ["Penghuni", residents.length],
              ["Tagihan", bills.length],
              ["Reservasi", reservations.length],
              ["Keluhan", repairs.length],
            ];
      let csv = rows.map((r) => r.join(",")).join("\n");
      let blob = new Blob([csv], { type: "text/csv" });
      let url = URL.createObjectURL(blob);
      let link = document.createElement("a");
      link.href = url;
      link.download = "laporan-kosans.csv";
      link.click();
      URL.revokeObjectURL(url);
    }
  } catch (error) {
    console.error("Gagal memproses aksi admin:", error);
    toast(
      error instanceof Error ? error.message : "Aksi admin gagal diproses.",
    );
  }
});

// Muat seluruh data dari MySQL saat halaman dibuka
loadAdminData();
