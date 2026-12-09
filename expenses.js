const expenseState = {
  data: null,
  page: 1,
  filters: { q: "", category: "", from: "", to: "", status: "Aktif" },
  editing: null,
  request: 0,
};

const expenseEscape = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (char) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;",
  })[char]);
const expenseMoney = (value) => "Rp" + Number(value || 0).toLocaleString("id-ID");
const expenseToast = (message) => {
  const toast = document.querySelector("#portalToast");
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add("show");
  setTimeout(() => toast.classList.remove("show"), 2800);
};

function expenseEnsureNavigation() {
  const navigation = document.querySelector("#portalNav");
  if (!navigation || navigation.querySelector('[href="#admin-pengeluaran"]')) return;
  const link = document.createElement("a");
  link.href = "#admin-pengeluaran";
  link.innerHTML = "<span>↘</span>Pencatatan Pengeluaran";
  const paymentLink = navigation.querySelector('[href="#admin-pembayaran"]');
  const reservationLink = navigation.querySelector('[href="#admin-reservasi"]');
  if (paymentLink) paymentLink.insertAdjacentElement("afterend", link);
  else if (reservationLink) reservationLink.insertAdjacentElement("beforebegin", link);
  else navigation.append(link);
}

function expenseEnsureSection() {
  const content = document.querySelector("#portalContent");
  if (!content) return null;
  let section = content.querySelector("#admin-pengeluaran");
  if (!section) {
    content.insertAdjacentHTML("beforeend", `
      <section class="portal-section" id="admin-pengeluaran">
        <div class="portal-section-heading">
          <div><small>KOSAN'S · ADMINISTRATOR</small><h2>Pencatatan Pengeluaran</h2></div>
          <span class="section-heading-mark" aria-hidden="true">↘</span>
        </div>
        <div class="portal-section-body"><div class="expense-module" id="expenseModule"></div></div>
      </section>`);
    section = content.querySelector("#admin-pengeluaran");
  }
  const paymentSection = content.querySelector("#admin-pembayaran");
  const reservationSection = content.querySelector("#admin-reservasi");
  if (paymentSection && section.previousElementSibling !== paymentSection) {
    paymentSection.insertAdjacentElement("afterend", section);
  } else if (
    !paymentSection &&
    reservationSection &&
    section.nextElementSibling !== reservationSection
  ) {
    reservationSection.insertAdjacentElement("beforebegin", section);
  }
  return section;
}

async function expenseReadResponse(response) {
  let data;
  try {
    data = await response.json();
  } catch {
    data = null;
  }
  if (response.status === 401) throw new Error("Sesi admin berakhir. Silakan masuk kembali.");
  if (response.status === 403) throw new Error("Akses ditolak. Modul ini hanya untuk admin.");
  if (!response.ok || !data || data.success !== true) {
    throw new Error(data?.message || "Permintaan pengeluaran gagal diproses.");
  }
  return data;
}

async function expenseFetch(url, options) {
  let response;
  try {
    response = await fetch(url, options);
  } catch {
    throw new Error("Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.");
  }
  return expenseReadResponse(response);
}

function expenseFilterQuery() {
  const params = new URLSearchParams({ action: "init", page: String(expenseState.page) });
  Object.entries(expenseState.filters).forEach(([key, value]) => {
    if (value) params.set(key, value);
  });
  return params.toString();
}

async function expenseLoadData() {
  const section = expenseEnsureSection();
  const module = section?.querySelector("#expenseModule");
  if (!module) return;
  const request = ++expenseState.request;
  module.innerHTML = '<div class="portal-card expense-empty">Memuat data pengeluaran…</div>';
  try {
    const data = await expenseFetch(`api/expenses.php?${expenseFilterQuery()}`);
    if (request !== expenseState.request) return;
    expenseState.data = data;
    expenseRender(data);
  } catch (error) {
    if (request !== expenseState.request) return;
    module.innerHTML = `<div class="portal-card expense-error">${expenseEscape(error.message)}</div>`;
  }
}

function expenseCategoryOptions(selected = "") {
  return (expenseState.data?.categories || []).map((category) =>
    `<option value="${expenseEscape(category.id_kategori)}" ${String(category.id_kategori) === String(selected) ? "selected" : ""}>${expenseEscape(category.nama)}</option>`,
  ).join("");
}

function expenseRoomOptions(selected = "") {
  return `<option value="">Tidak terkait kamar tertentu</option>${(expenseState.data?.rooms || []).map((room) =>
    `<option value="${expenseEscape(room.id_kamar)}" ${String(room.id_kamar) === String(selected) ? "selected" : ""}>${expenseEscape(room.no_kamar)} · ${expenseEscape(room.status)}</option>`,
  ).join("")}`;
}

function expenseFormMarkup() {
  return `
    <article class="portal-card expense-form-card">
      <div class="expense-card-heading"><div><small>TRANSAKSI BARU</small><h3 id="expenseFormTitle">${expenseState.editing ? "Edit Pengeluaran" : "Tambah Pengeluaran"}</h3></div><span class="expense-form-hint">Kolom bertanda * wajib diisi</span></div>
      <form class="portal-form expense-form" id="expenseForm">
        <label>Tanggal transaksi *<input name="date" type="date" required></label>
        <label>Kategori *<select name="category" required><option value="">Pilih kategori</option>${expenseCategoryOptions(expenseState.editing?.id_kategori)}</select></label>
        <label>Judul pengeluaran *<input name="title" maxlength="150" required placeholder="Contoh: Perbaikan pompa air"></label>
        <label>Nominal (Rupiah) *<input name="amount" type="number" min="1" max="999999999999999" step="1" inputmode="numeric" required placeholder="Contoh: 250000"></label>
        <label>Metode pembayaran *<select name="method" required><option value="">Pilih metode</option><option>Tunai</option><option>Transfer bank</option><option>QRIS</option><option>Lainnya</option></select></label>
        <label>Lokasi/kamar (opsional)<select name="room">${expenseRoomOptions(expenseState.editing?.id_kamar)}</select></label>
        <label class="expense-wide">Deskripsi/detail<textarea name="description" maxlength="5000" placeholder="Detail pengeluaran, barang, atau pekerjaan"></textarea></label>
        <label>Bukti transaksi (JPG, PNG, PDF; maks. 5 MB)<input name="evidence" type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"><small class="portal-muted" id="expenseEvidenceHint">${expenseState.editing?.bukti_nama ? `Bukti aktif: ${expenseEscape(expenseState.editing.bukti_nama)}. Unggah file baru untuk menggantinya; bukti lama tetap tersimpan.` : "Opsional. File disimpan privat dan hanya dapat dibuka admin."}</small></label>
        <label>Catatan tambahan<textarea name="note" maxlength="1000" placeholder="Catatan opsional"></textarea></label>
        <div class="expense-form-actions"><button class="portal-btn" type="submit">${expenseState.editing ? "Simpan Perubahan" : "Simpan Pengeluaran"}</button>${expenseState.editing ? '<button class="portal-btn secondary" type="button" data-expense-reset>Batal Edit</button>' : ""}</div>
      </form>
    </article>`;
}

function expenseSummaryMarkup(summary) {
  return `
    <div class="portal-stats expense-stats">
      <article><small>Total pengeluaran aktif</small><b>${expenseMoney(summary.total_pengeluaran)}</b><span>Sesuai filter yang dipilih</span></article>
      <article><small>Jumlah transaksi aktif</small><b>${Number(summary.jumlah_transaksi || 0).toLocaleString("id-ID")}</b><span>Transaksi yang tidak dibatalkan</span></article>
    </div>
    <div class="expense-summary-grid">
      <article class="portal-card"><h3>Pengeluaran berdasarkan kategori</h3>${summary.kategori.length ? `<div class="expense-category-list">${summary.kategori.map((item) => `<div><span>${expenseEscape(item.kategori)}<small>${Number(item.jumlah_transaksi).toLocaleString("id-ID")} transaksi</small></span><b>${expenseMoney(item.total_pengeluaran)}</b></div>`).join("")}</div>` : '<p class="portal-muted">Belum ada pengeluaran aktif pada filter ini.</p>'}</article>
      <article class="portal-card"><h3>Pengeluaran terbaru</h3>${summary.terbaru.length ? `<div class="expense-recent-list">${summary.terbaru.map((item) => `<div><span><b>${expenseEscape(item.judul)}</b><small>${expenseEscape(item.tanggal_transaksi)} · ${expenseEscape(item.kategori)}${item.lokasi ? ` · Kamar ${expenseEscape(item.lokasi)}` : ""}</small></span><strong>${expenseMoney(item.nominal)}</strong></div>`).join("")}</div>` : '<p class="portal-muted">Belum ada pengeluaran terbaru.</p>'}</article>
    </div>`;
}

function expenseTableMarkup(data) {
  const rows = data.items.map((item) => `
    <tr>
      <td>${expenseEscape(item.tanggal_transaksi)}</td>
      <td><b>${expenseEscape(item.judul)}</b><small class="expense-subline">ID #${expenseEscape(item.id_pengeluaran)}</small></td>
      <td>${expenseEscape(item.kategori)}</td>
      <td><b>${expenseMoney(item.nominal)}</b></td>
      <td>${expenseEscape(item.metode_pembayaran)}</td>
      <td>${item.lokasi ? `Kamar ${expenseEscape(item.lokasi)}` : "—"}</td>
      <td>${item.bukti_id ? `<a class="expense-evidence-link" href="api/expense_evidence.php?id=${encodeURIComponent(item.bukti_id)}" target="_blank" rel="noopener">${expenseEscape(item.bukti_nama || "Buka bukti")}</a>` : "Belum ada"}</td>
      <td>${expenseEscape(item.admin_pencatat)}<small class="expense-subline">${expenseEscape(item.dibuat_pada)}</small></td>
      <td><span class="expense-status ${item.status === "Dibatalkan" ? "cancelled" : ""}">${expenseEscape(item.status)}</span></td>
      <td class="expense-row-actions"><button class="portal-btn secondary" type="button" data-expense-detail="${expenseEscape(item.id_pengeluaran)}">Detail</button>${item.status === "Aktif" ? `<button class="portal-btn secondary" type="button" data-expense-edit="${expenseEscape(item.id_pengeluaran)}">Edit</button><button class="portal-btn danger" type="button" data-expense-cancel="${expenseEscape(item.id_pengeluaran)}">Batalkan</button>` : ""}</td>
    </tr>`).join("");
  const pagination = data.pagination;
  return `
    <article class="portal-card expense-history-card">
      <div class="expense-card-heading"><div><small>RIWAYAT TRANSAKSI</small><h3>Riwayat Pengeluaran</h3></div><span class="portal-muted">${Number(pagination.total_rows).toLocaleString("id-ID")} transaksi</span></div>
      <div class="portal-toolbar expense-filters">
        <input id="expenseSearch" type="search" maxlength="100" placeholder="Cari judul, kategori, kamar, ID..." value="${expenseEscape(expenseState.filters.q)}">
        <select id="expenseCategoryFilter"><option value="">Semua kategori</option>${expenseCategoryOptions(expenseState.filters.category)}</select>
        <select id="expenseStatusFilter"><option value="Aktif" ${expenseState.filters.status === "Aktif" ? "selected" : ""}>Aktif</option><option value="Dibatalkan" ${expenseState.filters.status === "Dibatalkan" ? "selected" : ""}>Dibatalkan</option><option value="Semua" ${expenseState.filters.status === "Semua" ? "selected" : ""}>Semua status</option></select>
        <label>Dari<input id="expenseFrom" type="date" value="${expenseEscape(expenseState.filters.from)}"></label>
        <label>Sampai<input id="expenseTo" type="date" value="${expenseEscape(expenseState.filters.to)}"></label>
        <button class="portal-btn secondary" type="button" data-expense-filter>Filter</button>
        <button class="portal-btn secondary" type="button" data-expense-clear>Reset</button>
      </div>
      <div class="portal-table-wrap expense-table-wrap"><table class="portal-table expense-table"><thead><tr><th>Tanggal</th><th>Pengeluaran</th><th>Kategori</th><th>Nominal</th><th>Metode</th><th>Lokasi/kamar</th><th>Bukti</th><th>Admin pencatat · waktu</th><th>Status</th><th>Aksi</th></tr></thead><tbody>${rows || '<tr><td colspan="10" class="expense-empty-cell">Belum ada data pengeluaran.</td></tr>'}</tbody></table></div>
      <div class="expense-pagination"><button class="portal-btn secondary" type="button" data-expense-page="${Math.max(1, pagination.page - 1)}" ${pagination.page <= 1 ? "disabled" : ""}>Sebelumnya</button><span>Halaman ${pagination.page} dari ${pagination.total_pages}</span><button class="portal-btn secondary" type="button" data-expense-page="${Math.min(pagination.total_pages, pagination.page + 1)}" ${pagination.page >= pagination.total_pages ? "disabled" : ""}>Berikutnya</button></div>
    </article>`;
}

function expenseRender(data) {
  const module = expenseEnsureSection()?.querySelector("#expenseModule");
  if (!module) return;
  module.innerHTML = `${expenseSummaryMarkup(data.summary)}${expenseFormMarkup()}${expenseTableMarkup(data)}`;
  expenseBindModuleEvents(module);
  if (expenseState.editing) expensePopulateForm(expenseState.editing);
  else expenseSetDefaultDate(module.querySelector('[name="date"]'));
}

function expenseSetDefaultDate(input) {
  if (!input || input.value) return;
  const today = new Date();
  today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
  input.value = today.toISOString().slice(0, 10);
}

function expenseBindModuleEvents(module) {
  module.querySelector("#expenseForm")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const formData = new FormData(form);
      const action = expenseState.editing ? "update" : "create";
      if (expenseState.editing) formData.set("id", expenseState.editing.id_pengeluaran);
      const result = await expenseFetch(`api/expenses.php?action=${action}`, { method: "POST", body: formData });
      expenseState.editing = null;
      expenseState.page = 1;
      expenseToast(result.message || "Pengeluaran berhasil disimpan.");
      await expenseLoadData();
    } catch (error) {
      expenseToast(error.message);
    } finally {
      submit.disabled = false;
    }
  });
  module.querySelector("[data-expense-reset]")?.addEventListener("click", () => {
    expenseState.editing = null;
    expenseRender(expenseState.data);
  });
  module.querySelector("[data-expense-filter]")?.addEventListener("click", () => {
    expenseState.filters = {
      q: module.querySelector("#expenseSearch").value.trim(),
      category: module.querySelector("#expenseCategoryFilter").value,
      from: module.querySelector("#expenseFrom").value,
      to: module.querySelector("#expenseTo").value,
      status: module.querySelector("#expenseStatusFilter").value,
    };
    expenseState.page = 1;
    expenseLoadData();
  });
  module.querySelector("#expenseSearch")?.addEventListener("keydown", (event) => {
    if (event.key === "Enter") module.querySelector("[data-expense-filter]").click();
  });
  module.querySelector("[data-expense-clear]")?.addEventListener("click", () => {
    expenseState.filters = { q: "", category: "", from: "", to: "", status: "Aktif" };
    expenseState.page = 1;
    expenseLoadData();
  });
  module.querySelectorAll("[data-expense-page]").forEach((button) => {
    button.addEventListener("click", () => {
      expenseState.page = Number(button.dataset.expensePage);
      expenseLoadData();
    });
  });
  module.querySelectorAll("[data-expense-detail]").forEach((button) => {
    button.addEventListener("click", () => expenseOpenDetail(button.dataset.expenseDetail));
  });
  module.querySelectorAll("[data-expense-edit]").forEach((button) => {
    button.addEventListener("click", () => expenseStartEdit(button.dataset.expenseEdit));
  });
  module.querySelectorAll("[data-expense-cancel]").forEach((button) => {
    button.addEventListener("click", () => expenseOpenCancel(button.dataset.expenseCancel));
  });
}

function expensePopulateForm(expense) {
  const form = document.querySelector("#expenseForm");
  if (!form) return;
  form.elements.date.value = expense.tanggal_transaksi || "";
  form.elements.category.value = expense.id_kategori || "";
  form.elements.title.value = expense.judul || "";
  form.elements.amount.value = expense.nominal || "";
  form.elements.method.value = expense.metode_pembayaran || "";
  form.elements.room.value = expense.id_kamar || "";
  form.elements.description.value = expense.deskripsi || "";
  form.elements.note.value = expense.catatan || "";
  document.querySelector("#expenseFormTitle").textContent = `Edit Pengeluaran #${expense.id_pengeluaran}`;
  form.querySelector('[type="submit"]').textContent = "Simpan Perubahan";
  form.scrollIntoView({ behavior: "smooth", block: "start" });
}

async function expenseStartEdit(id) {
  try {
    const data = await expenseFetch(`api/expenses.php?action=detail&id=${encodeURIComponent(id)}`);
    if (data.expense.status !== "Aktif") throw new Error("Pengeluaran yang sudah dibatalkan tidak dapat diedit.");
    const activeEvidence = data.evidence.find((item) => Number(item.bukti_aktif) === 1);
    expenseState.editing = {
      ...data.expense,
      bukti_nama: activeEvidence?.nama_asli || "",
    };
    expenseRender(expenseState.data);
  } catch (error) {
    expenseToast(error.message);
  }
}

function expenseOpenModal(title, content, onSubmit) {
  const overlay = document.createElement("div");
  overlay.className = "portal-modal expense-modal";
  overlay.innerHTML = `<div class="portal-modal-box expense-modal-box"><div class="expense-modal-heading"><h2>${expenseEscape(title)}</h2><button class="portal-btn secondary" type="button" data-expense-close aria-label="Tutup">Tutup</button></div>${content}</div>`;
  document.body.append(overlay);
  overlay.querySelector("[data-expense-close]").addEventListener("click", () => overlay.remove());
  overlay.addEventListener("click", (event) => {
    if (event.target === overlay) overlay.remove();
  });
  if (onSubmit) {
    overlay.querySelector("form")?.addEventListener("submit", async (event) => {
      event.preventDefault();
      const button = event.currentTarget.querySelector('[type="submit"]');
      button.disabled = true;
      try {
        const shouldClose = await onSubmit(new FormData(event.currentTarget));
        if (shouldClose !== false) overlay.remove();
      } catch (error) {
        expenseToast(error.message);
      } finally {
        button.disabled = false;
      }
    });
  }
  return overlay;
}

function expenseOpenCancel(id) {
  expenseOpenModal(
    `Batalkan Pengeluaran #${id}`,
    `<p class="portal-muted">Pembatalan tidak menghapus riwayat. Catat alasan pembatalan untuk jejak audit.</p><form class="portal-form"><label>Alasan pembatalan *<textarea name="reason" maxlength="1000" required></textarea></label><div class="portal-modal-actions"><button class="portal-btn danger" type="submit">Konfirmasi Pembatalan</button></div></form>`,
    async (formData) => {
      const result = await expenseFetch("api/expenses.php?action=cancel", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id, reason: formData.get("reason") }),
      });
      expenseToast(result.message || "Pengeluaran dibatalkan.");
      await expenseLoadData();
      return true;
    },
  );
}

function expenseAuditSummary(entry) {
  if (entry.aksi === "Dibuat") return "Data pengeluaran dicatat.";
  if (entry.aksi === "Dibatalkan") {
    return `Alasan: ${expenseEscape(entry.data_sesudah?.alasan_pembatalan || "Tidak tersedia")}`;
  }
  const labels = {
    tanggal_transaksi: "Tanggal",
    kategori: "Kategori",
    judul: "Judul",
    deskripsi: "Deskripsi",
    nominal: "Nominal",
    metode_pembayaran: "Metode",
    nomor_kamar: "Lokasi/kamar",
    catatan: "Catatan",
    bukti_aktif: "Bukti",
  };
  const changes = Object.entries(labels).filter(([key]) =>
    String(entry.data_sebelum?.[key] ?? "") !== String(entry.data_sesudah?.[key] ?? ""),
  );
  return changes.length
    ? changes.map(([key, label]) => `${label}: ${expenseEscape(entry.data_sebelum?.[key] ?? "—")} → ${expenseEscape(entry.data_sesudah?.[key] ?? "—")}`).join("<br>")
    : "Informasi transaksi diperbarui.";
}

async function expenseOpenDetail(id) {
  try {
    const data = await expenseFetch(`api/expenses.php?action=detail&id=${encodeURIComponent(id)}`);
    const item = data.expense;
    const evidence = data.evidence.map((file) => `
      <div class="expense-proof-item">
        ${file.mime_type.startsWith("image/") ? `<img src="api/expense_evidence.php?id=${encodeURIComponent(file.id_bukti)}" alt="${expenseEscape(file.nama_asli)}">` : ""}
        <div><b>${expenseEscape(file.nama_asli)}</b><small>${file.bukti_aktif ? "Bukti aktif" : "Bukti sebelumnya"} · ${expenseEscape(file.diunggah_pada)} · ${expenseEscape(file.diunggah_oleh)}</small></div>
        <a class="portal-btn secondary" href="api/expense_evidence.php?id=${encodeURIComponent(file.id_bukti)}" target="_blank" rel="noopener">Buka bukti</a>
      </div>`).join("") || '<p class="portal-muted">Tidak ada bukti transaksi.</p>';
    const audit = data.audit.map((entry) => `
      <article class="expense-audit-entry"><b>${expenseEscape(entry.aksi)}</b><small>${expenseEscape(entry.dicatat_pada)} · ${expenseEscape(entry.admin)}</small><p>${expenseAuditSummary(entry)}</p></article>`).join("");
    const reason = item.status === "Dibatalkan"
      ? `<div class="expense-detail-alert"><b>Dibatalkan oleh ${expenseEscape(item.admin_pembatal || "admin")}</b><span>${expenseEscape(item.dibatalkan_pada || "")}</span><p>${expenseEscape(item.alasan_pembatalan || "")}</p></div>`
      : "";
    expenseOpenModal(`Detail Pengeluaran #${item.id_pengeluaran}`, `
      ${reason}
      <dl class="expense-detail-grid">
        <div><dt>Tanggal transaksi</dt><dd>${expenseEscape(item.tanggal_transaksi)}</dd></div>
        <div><dt>Kategori</dt><dd>${expenseEscape(item.kategori)}</dd></div>
        <div><dt>Judul</dt><dd>${expenseEscape(item.judul)}</dd></div>
        <div><dt>Nominal</dt><dd><b>${expenseMoney(item.nominal)}</b></dd></div>
        <div><dt>Metode pembayaran</dt><dd>${expenseEscape(item.metode_pembayaran)}</dd></div>
        <div><dt>Lokasi/kamar</dt><dd>${expenseEscape(item.lokasi || "Tidak terkait")}</dd></div>
        <div><dt>Admin pencatat</dt><dd>${expenseEscape(item.admin_pencatat)}</dd></div>
        <div><dt>Waktu pencatatan</dt><dd>${expenseEscape(item.dibuat_pada)}</dd></div>
        <div><dt>Terakhir diperbarui</dt><dd>${expenseEscape(item.diperbarui_pada)}${item.admin_pengubah ? ` · ${expenseEscape(item.admin_pengubah)}` : ""}</dd></div>
        <div class="expense-detail-wide"><dt>Deskripsi</dt><dd>${expenseEscape(item.deskripsi || "—")}</dd></div>
        <div class="expense-detail-wide"><dt>Catatan tambahan</dt><dd>${expenseEscape(item.catatan || "—")}</dd></div>
      </dl>
      <h3>Bukti transaksi</h3><div class="expense-proof-list">${evidence}</div>
      <h3>Riwayat perubahan</h3><div class="expense-audit-list">${audit || '<p class="portal-muted">Belum ada riwayat.</p>'}</div>
    `);
  } catch (error) {
    expenseToast(error.message);
  }
}

function expenseSetActiveNavigation() {
  const isActive = window.location.hash === "#admin-pengeluaran";
  const link = document.querySelector('#portalNav a[href="#admin-pengeluaran"]');
  if (link) link.classList.toggle("active", isActive);
  if (isActive) {
    const title = document.querySelector("#pageTitle");
    if (title) title.textContent = "Pencatatan Pengeluaran";
  }
}

function expenseOnDashboardRendered() {
  expenseEnsureNavigation();
  expenseEnsureSection();
  expenseSetActiveNavigation();
  if (window.location.hash === "#admin-pengeluaran") expenseLoadData();
}

window.addEventListener("admin-dashboard-rendered", expenseOnDashboardRendered);
window.addEventListener("hashchange", () => {
  expenseSetActiveNavigation();
  if (window.location.hash === "#admin-pengeluaran") {
    expenseEnsureSection();
    expenseLoadData();
  }
});
expenseEnsureNavigation();
expenseEnsureSection();
expenseSetActiveNavigation();
if (window.location.hash === "#admin-pengeluaran") expenseLoadData();
