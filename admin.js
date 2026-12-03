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
let reservations = [];
let repairs = [];
let ann = [];
let contactMessages = [];
let selectedGrade = "A";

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
  `<button class="portal-btn ${cls}" data-act="${act}">${label}</button>`;
const table = (heads, rows) =>
  `<div class="portal-table-wrap"><table class="portal-table"><thead><tr>${heads.map((h) => `<th>${h}</th>`).join("")}</tr></thead><tbody>${rows || `<tr><td colspan="${heads.length}">Belum ada data.</td></tr>`}</tbody></table></div>`;
const block = (id, title, body) =>
  `<section class="portal-section" id="admin-${id}"><div class="portal-section-heading"><div><small>KOSAN'S · ADMINISTRATOR</small><h2>${title}</h2></div><span class="section-heading-mark" aria-hidden="true">⌂</span></div><div class="portal-section-body">${body}</div></section>`;

async function loadAdminData() {
  try {
    const res = await fetch("api/admin.php?action=init");
    const data = await res.json();
    rooms = data.rooms || [];
    residents = data.residents || [];
    bills = data.bills || [];
    reservations = data.reservations || [];
    repairs = data.repairs || [];
    ann = data.announcements || [];
    contactMessages = data.contact_messages || [];
    renderAdminDashboard();
  } catch (err) {
    console.error("Gagal mengambil data admin:", err);
    toast("Gagal memuat data dari database.");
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
  sections.push(block("dashboard", "Dashboard Utama", dashboard));

  sections.push(
    block(
      "penghuni",
      "Data Penghuni",
      `<div class="portal-toolbar"><input id="residentSearch" placeholder="Cari nama, username, kamar...">${btn("+ Tambah Penghuni", "addResident")}</div>${table(["ID", "Nama", "Username", "Kamar", "Kontak", "Dokumen", "Status", "Aksi"], residents.map((r, i) => `<tr><td>${r.id}</td><td>${r.name}</td><td>${r.username || "-"}</td><td>${r.room}</td><td>${r.phone || "-"}</td><td>${r.foto_ktp || r.file_perjanjian ? `<span class="status-pill">Tersimpan</span>` : "Belum ada"}</td><td>${r.status}</td><td>${btn("Lihat Dokumen", "viewDocs:" + i, "secondary")} ${btn("Hapus", "delResident:" + r.id, "danger")}</td></tr>`).join(""))}`,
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
    (b) => b.status !== "Lunas" && dueInfo(b) !== "Belum dekat",
  );
  sections.push(
    block(
      "pembayaran",
      "Pembayaran & Invoice",
      `<div class="portal-stats"><article><small>Total invoice</small><b>${bills.length}</b><span>Seluruh tagihan tercatat</span></article><article><small>Belum lunas</small><b>${bills.filter((b) => b.status !== "Lunas").length}</b><span>Perlu dipantau</span></article><article><small>Sudah lunas</small><b>${bills.filter((b) => b.status === "Lunas").length}</b><span>Pembayaran terverifikasi</span></article><article><small>Jatuh tempo / terlambat</small><b>${dueAlerts.length}</b><span>Pengingat untuk admin</span></article></div><div class="portal-card"><h3>Pengingat Tagihan untuk Admin</h3><p class="portal-muted">Invoice yang belum lunas dan jatuh tempo dalam 7 hari atau sudah terlambat akan muncul di sini.</p>${dueAlerts.length ? dueAlerts.map((b) => `<div class="portal-ann"><b>${b.name} · ${b.room}</b><p>${money(b.amount)} · Jatuh tempo ${b.due}</p><span class="status-pill">${dueInfo(b)}</span></div>`).join("") : '<p class="portal-muted">Tidak ada tagihan yang perlu segera ditindaklanjuti.</p>'}</div><div class="portal-toolbar">${btn("+ Buat Invoice / Tagihan", "addBill")} ${btn("Ekspor CSV", "exportBills", "secondary")}</div>${table(["Penghuni", "Kamar", "Periode", "Nominal", "Jatuh Tempo", "Pengingat", "Status", "Aksi"], bills.map((b, i) => `<tr><td>${b.name}</td><td>${b.room}</td><td>${b.period || "-"}</td><td>${money(b.amount)}</td><td>${b.due}</td><td>${dueInfo(b)}</td><td><span class="status-pill">${b.status}</span></td><td>${btn("Ubah Status", "billStatus:" + i)}</td></tr>`).join(""))}`,
    ),
  );

  sections.push(
    block(
      "reservasi",
      "Reservasi",
      table(
        ["Penghuni", "Jenis", "Tanggal", "Keterangan", "Status", "Aksi"],
        reservations
          .map(
            (r) =>
              `<tr>
                  <td>${r.name || "Penghuni"}</td>
                  <td>${r.type}</td>
                  <td>${r.date}</td>
                  <td>${r.duration || r.note || "-"}</td>
                  <td><span class="status-pill">${r.status}</span></td>
                  <td>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
                      ${btn("Setujui", "approve:" + r.id)}
                      ${btn("Tolak", "reject:" + r.id, "secondary")}
                      ${btn("Hapus", "delReservation:" + r.id, "danger")}
                    </div>
                  </td>
                </tr>`,
          )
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
          .map(
            (r) => `<tr>
        <td><b>${r.name || "Penghuni"}</b><br><small class="portal-muted">${r.date || ""}</small></td>
        <td>${r.room || "-"}</td>
        <td>${r.area}</td>
        <td style="white-space:pre-wrap;min-width:180px">${String(r.desc || "").replace(/</g, "&lt;")}</td>
        <td><span class="status-pill">${r.status}</span></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
            ${btn("Diproses", "repairProcess:" + r.id, "secondary")}
            ${btn("Selesai", "repairDone:" + r.id)}
            ${btn("Hapus", "delRepair:" + r.id, "danger")}
          </div>
        </td>
      </tr>`,
          )
          .join(""),
      ),
    ),
  );

  sections.push(
    block(
      "pengumuman",
      "Pengumuman",
      `${btn("Buat Pengumuman", "addAnnouncement")}<div class="portal-ann-list">${ann.map((a) => `<article class="portal-ann"><small>${a.date}</small><h3>${a.title}</h3><p>${a.body}</p>${btn("Hapus", "delAnn:" + a.id, "danger")}</article>`).join("") || "<p>Belum ada pengumuman.</p>"}</div>`,
    ),
  );

  sections.push(
    block(
      "pesan",
      "Pesan dari Kontak Website",
      `${table(["Tanggal", "Nama", "Email", "Nomor Kontak", "Subjek", "Pesan", "Status", "Aksi"], contactMessages.map((m) => `<tr><td>${m.date || "-"}</td><td>${m.name || "-"}</td><td>${m.email || "-"}</td><td>${m.phone || "-"}</td><td>${m.subject || "-"}</td><td style="white-space:pre-wrap;min-width:180px">${String(m.message || "").replace(/</g, "&lt;")}</td><td><span class="status-pill">${m.status || "Baru"}</span></td><td>${btn("Tandai dibaca", "readMessage:" + m.id, "secondary")} ${btn("Hapus", "deleteMessage:" + m.id, "danger")}</td></tr>`).join(""))}`,
    ),
  );

  let paid = bills
    .filter((b) => b.status === "Lunas")
    .reduce((s, b) => s + Number(b.amount), 0);
  sections.push(
    block(
      "laporan",
      "Laporan & Analitik",
      `<div class="portal-stats"><article><small>Total kamar</small><b>${totalRooms}</b></article><article><small>Penghuni aktif</small><b>${residents.length}</b></article><article><small>Pendapatan lunas</small><b>${money(paid)}</b></article><article><small>Permintaan terbuka</small><b>${reservations.filter((r) => r.status === "Menunggu").length + repairs.filter((r) => r.status !== "Selesai").length}</b></article></div>${btn("Unduh Laporan CSV", "exportAll")}`,
    ),
  );

  sections.push(
    block(
      "akun",
      "Akun & Password Penghuni",
      `<p class="portal-muted">Username awal menggunakan nomor WhatsApp penghuni. Password awal otomatis menggunakan nomor kamar; admin dapat mengatur ulang password di sini.</p><form id="accountForm" class="portal-form"><label>Pilih penghuni<select name="resident" required>${residents.map((r) => `<option value="${r.id}">${r.name} · Kamar ${r.room}</option>`).join("")}</select></label><label>Password baru<input type="password" name="password" minlength="6" required placeholder="Minimal 6 karakter"></label><label>Konfirmasi password<input type="password" name="confirm" minlength="6" required placeholder="Ulangi password"></label><button class="portal-btn">Perbarui Password Akun</button></form><h3>Daftar Akun Penghuni</h3>${table(["Nama", "Username Login", "Kamar", "Aksi"], residents.map((r) => `<tr><td>${r.name}</td><td><b>${r.username || r.phone || r.name}</b></td><td>${r.room}</td><td>${btn("Reset Password", "resetAccount:" + r.id)}</td></tr>`).join(""))}`,
    ),
  );

  $("#portalContent").innerHTML = sections.join("");
  bindDynamicEvents();
  renderRoomRows();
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
                <td><b>${r.no}</b></td>
                <td>${money(r.price)}</td>
                <td><span class="status-pill">${r.status}</span></td>
                <td>${r.resident}</td>
                <td>
                  ${
                    r.status === "Terisi"
                      ? '<small class="portal-muted">Sedang ditempati</small>'
                      : `<select class="room-status-select" data-id="${r.id_kamar}" style="padding:6px 10px;border-radius:8px;border:1px solid #d5d7d0;background:#fff;cursor:pointer;">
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
  $("#residentSearch")?.addEventListener("input", (e) => {
    document.querySelectorAll("#admin-penghuni tbody tr").forEach((tr) => {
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
      const out = await postJSON("api/admin.php?action=update_room_status", {
        id_kamar,
        status,
      });
      if (out.success) {
        toast(out.message || "Status kamar diperbarui.");
        loadAdminData();
      } else {
        toast(out.message || "Gagal mengubah status kamar.");
        loadAdminData();
      }
    });

  $("#accountForm")?.addEventListener("submit", async (e) => {
    e.preventDefault();
    let d = Object.fromEntries(new FormData(e.target));
    if (d.password !== d.confirm) {
      toast("Konfirmasi password tidak sama.");
      return;
    }
    const out = await postJSON("api/admin.php?action=reset_password", {
      residentId: d.resident,
      password: d.password,
    });
    if (out.success) {
      toast(out.message || "Password akun berhasil diperbarui di database.");
      e.target.reset();
    } else {
      toast(out.message || "Gagal memperbarui password.");
    }
  });

  const links = [...document.querySelectorAll("#portalNav a")];
  const targets = nav.map((x) => document.getElementById("admin-" + x[0]));
  function activateSection(id) {
    links.forEach((a) => {
      const active = a.hash === "#" + id;
      a.classList.toggle("active", active);
    });
    const item = nav.find((x) => "#admin-" + x[0] === "#" + id);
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

async function postJSON(url, payload) {
  const res = await fetch(url, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(payload),
  });
  return res.json();
}

function modal(title, fields, callback) {
  let wrap = document.createElement("div");
  wrap.className = "portal-modal";
  wrap.innerHTML = `<div class="portal-modal-box"><h2>${title}</h2><form class="portal-form">${fields}<div class="portal-modal-actions"><button class="portal-btn">Simpan</button><button type="button" class="portal-btn secondary" data-close>Batal</button></div></form></div>`;
  document.body.append(wrap);
  wrap.querySelector("[data-close]").onclick = () => wrap.remove();
  wrap.querySelector("form").onsubmit = async (e) => {
    e.preventDefault();
    await callback(e.target);
    wrap.remove();
  };
}

document.addEventListener("click", async (e) => {
  let a = e.target.closest("[data-act]")?.dataset.act;
  if (!a) return;
  let [act, param] = a.split(":");

  if (act === "addResident") {
    const emptyRooms = rooms.filter((r) => r.status === "Kosong");
    modal(
      "Tambah Penghuni & Data Keamanan",
      `
        <label>Nama lengkap<input name="name" required placeholder="Masukkan nama lengkap penghuni"></label>
        <label>Nomor HP / WhatsApp<input name="phone" type="tel" required placeholder="08xxxxxxxxxx"></label>
        <label>Pilih kamar kosong<select name="room" required>${emptyRooms.map((r) => `<option value="${r.no}">${r.no} · Grade ${r.grade}</option>`).join("")}</select></label>
        <label>Username Akun (Login)<input name="username" required placeholder="Buat username untuk login penghuni"></label>
        <label>Password Akun<input name="password" type="password" minlength="6" required placeholder="Minimal 6 karakter"></label>
        <label>Foto KTP (JPG/PNG/PDF)<input name="ktp" type="file" accept="image/*,.pdf"></label>
        <label>Surat perjanjian sewa (PDF/JPG/PNG)<input name="agreement" type="file" accept="image/*,.pdf"></label>
        <p class="portal-muted">Penghuni akan masuk ke portal menggunakan Username dan Password yang Anda buat di atas.</p>
      `,
      async (form) => {
        const fd = new FormData(form);
        const res = await fetch("api/admin.php?action=add_resident", {
          method: "POST",
          body: fd,
        });
        const out = await res.json();
        if (out.success) {
          toast("Penghuni & akun berhasil disimpan ke database!");
          loadAdminData();
        } else {
          toast(out.message || "Gagal menambah penghuni.");
        }
      },
    );
  }

  if (act === "viewDocs") {
    const r = residents[Number(param)];
    if (!r) return;

    const renderPreview = (title, filePath) => {
      if (!filePath) {
        return `<div class="portal-card" style="margin-bottom:12px;">
            <b>${title}</b>
            <p class="portal-muted" style="margin-top:6px;">Belum ada dokumen yang diunggah.</p>
          </div>`;
      }
      const isPdf = /\.pdf$/i.test(filePath);
      const previewEl = isPdf
        ? `<iframe src="${filePath}" style="width:100%;height:320px;border:1px solid #d5d7d0;border-radius:8px;margin-top:8px;"></iframe>`
        : `<img src="${filePath}" alt="${title}" style="width:100%;max-height:320px;object-fit:contain;border:1px solid #d5d7d0;border-radius:8px;margin-top:8px;background:#f8f9f7;">`;

      return `<div class="portal-card" style="margin-bottom:12px;">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
            <b>${title}</b>
            <a href="${filePath}" target="_blank" rel="noopener" class="portal-btn secondary" style="text-decoration:none;padding:6px 12px;font-size:13px;">Buka di Tab Baru ↗</a>
          </div>
          ${previewEl}
        </div>`;
    };

    let wrap = document.createElement("div");
    wrap.className = "portal-modal";
    wrap.innerHTML = `<div class="portal-modal-box" style="max-width:640px;width:92%;max-height:90vh;overflow-y:auto;">
        <h2>Dokumen Penghuni · ${r.name}</h2>
        <p class="portal-muted" style="margin-bottom:14px;">ID: ${r.id} · Kamar: ${r.room || "-"} · Kontak: ${r.phone || "-"}</p>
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

  if (act === "billStatus") {
    const b = bills[Number(param)];
    await postJSON("api/admin.php?action=toggle_bill", {
      id: b.id,
      currentStatus: b.status,
    });
    toast("Status pembayaran diperbarui.");
    loadAdminData();
  }

  if (act === "approve" || act === "reject") {
    await postJSON("api/admin.php?action=update_reservation", {
      id: param,
      status: act === "approve" ? "Disetujui" : "Ditolak",
    });
    toast("Status reservasi diperbarui.");
    loadAdminData();
  }
  if (act === "approve" || act === "reject") {
    await postJSON("api/admin.php?action=update_reservation", {
      id: param,
      status: act === "approve" ? "Disetujui" : "Ditolak",
    });
    toast("Status reservasi diperbarui.");
    loadAdminData();
  }

  if (act === "delReservation") {
    if (confirm("Hapus data reservasi ini dari database?")) {
      await postJSON("api/admin.php?action=del_reservation", { id: param });
      toast("Data reservasi berhasil dihapus.");
      loadAdminData();
    }
  }

  if (act === "repairProcess" || act === "repairDone") {
    await postJSON("api/admin.php?action=update_repair", {
      id: param,
      status: act === "repairDone" ? "Selesai" : "Diproses",
    });
    toast("Status keluhan diperbarui.");
    loadAdminData();
  }

  if (act === "delRepair") {
    if (confirm("Hapus laporan perbaikan & keluhan ini dari database?")) {
      await postJSON("api/admin.php?action=del_repair", { id: param });
      toast("Laporan keluhan berhasil dihapus.");
      loadAdminData();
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
        loadAdminData();
      },
    );
  }

  if (act === "delAnn") {
    await postJSON("api/admin.php?action=del_ann", { id: param });
    toast("Pengumuman dihapus.");
    loadAdminData();
  }

  if (act === "readMessage") {
    await postJSON("api/admin.php?action=read_msg", { id: param });
    loadAdminData();
  }

  if (act === "deleteMessage") {
    if (confirm("Hapus pesan kontak ini?")) {
      await postJSON("api/admin.php?action=del_msg", { id: param });
      loadAdminData();
    }
  }

  if (act === "resetAccount") {
    const resident = residents.find((r) => r.id === param);
    modal(
      "Reset Password · " + resident.name,
      `
        <label>Password baru<input type="password" name="password" minlength="6" required placeholder="Minimal 6 karakter"></label>
        <label>Konfirmasi password<input type="password" name="confirm" minlength="6" required placeholder="Ulangi password"></label>
      `,
      async (form) => {
        const d = Object.fromEntries(new FormData(form));
        if (d.password !== d.confirm) {
          toast("Konfirmasi password tidak sama.");
          return;
        }
        const out = await postJSON("api/admin.php?action=reset_password", {
          residentId: param,
          password: d.password,
        });
        if (out.success) {
          toast(out.message || "Password akun berhasil diperbarui.");
        } else {
          toast(out.message || "Gagal memperbarui password.");
        }
      },
    );
  }

  if (act === "exportBills" || act === "exportAll") {
    let rows =
      act === "exportBills"
        ? bills.map((x) => [x.name, x.room, x.amount, x.due, x.status])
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
});

// Muat seluruh data dari MySQL saat halaman dibuka
loadAdminData();
