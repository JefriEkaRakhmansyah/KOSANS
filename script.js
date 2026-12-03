const toast = document.getElementById("toast");
function showToast(message) {
  if (!toast) return;
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(window.toastTimer);
  window.toastTimer = setTimeout(() => toast.classList.remove("show"), 2800);
}

const toggle = document.getElementById("menuToggle"),
  nav = document.getElementById("mainNav");
if (toggle && nav)
  toggle.addEventListener("click", () => nav.classList.toggle("open"));
document
  .querySelectorAll(".main-nav a")
  .forEach((a) =>
    a.addEventListener("click", () => nav?.classList.remove("open")),
  );
document
  .querySelectorAll("[data-detail]")
  .forEach((b) =>
    b.addEventListener("click", () =>
      showToast(
        "Detail " + b.dataset.detail + " akan tersedia pada proses pemesanan.",
      ),
    ),
  );
document.querySelectorAll("form[data-demo]").forEach((form) =>
  form.addEventListener("submit", (e) => {
    e.preventDefault();
    showToast(form.dataset.demo);
    form.reset();
  }),
);

// Kontak WhatsApp admin KOSAN'S (nomor diatur melalui contact-config.js).
function getAdminWhatsApp() {
  return (window.KOSANS_CONTACT?.adminWhatsApp || "").replace(/\D/g, "");
}
function openAdminWhatsApp(message) {
  const number = getAdminWhatsApp();
  if (!number) {
    showToast(
      "Nomor WhatsApp admin belum diatur. Isi contact-config.js terlebih dahulu.",
    );
    return false;
  }
  window.open(
    `https://wa.me/${number}?text=${encodeURIComponent(message || "Halo Admin KOSAN'S, saya ingin bertanya.")}`,
    "_blank",
    "noopener",
  );
  return true;
}
document.querySelectorAll("[data-wa-admin]").forEach((link) =>
  link.addEventListener("click", (e) => {
    e.preventDefault();
    openAdminWhatsApp(link.dataset.waMessage);
  }),
);

const contactWhatsAppForm = document.getElementById("contactWhatsAppForm");
if (contactWhatsAppForm) {
  contactWhatsAppForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    const d = new FormData(contactWhatsAppForm);
    const entry = {
      name: String(d.get("name") || "").trim(),
      email: String(d.get("email") || "").trim(),
      phone: String(d.get("phone") || "").trim(),
      subject: String(d.get("subject") || "Pertanyaan umum"),
      message: String(d.get("message") || "").trim(),
    };

    try {
      const res = await fetch("api/kontak.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(entry),
      });
      if (!res.ok) throw new Error("Gagal menyimpan ke database");
    } catch (err) {
      console.error("Error simpan pesan kontak:", err);
      showToast("Gagal menyimpan pesan ke database.");
      return;
    }

    const waText = [
      `Halo Admin KOSAN'S, saya ingin menghubungi KOSAN'S.`,
      `Nama: ${entry.name}`,
      `Email: ${entry.email}`,
      `Nomor kontak: ${entry.phone}`,
      `Subjek: ${entry.subject}`,
      `Pesan: ${entry.message}`,
    ].join("\n");
    const waOpened = openAdminWhatsApp(waText);
    contactWhatsAppForm.reset();
    if (waOpened)
      showToast("Pesan tersimpan di Dashboard Admin dan WhatsApp dibuka.");
    else showToast("Pesan tersimpan di inbox Dashboard Admin.");
  });
}

const modal = document.getElementById("actionModal");
const modalTitle = document.getElementById("modalTitle");
const modalContent = document.getElementById("modalContent");
function openModal(title, html) {
  if (!modal) return;
  modalTitle.textContent = title;
  modalContent.innerHTML = html;
  modal.classList.add("open");
  document.body.style.overflow = "hidden";
}
function closeModal() {
  if (!modal) return;
  modal.classList.remove("open");
  document.body.style.overflow = "";
}
if (modal) {
  document.getElementById("closeModal").addEventListener("click", closeModal);
  modal.addEventListener("click", (e) => {
    if (e.target === modal) closeModal();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") closeModal();
  });
}

function showPaymentMethods() {
  openModal(
    "Pilih Metode Pembayaran",
    `
    <button class="method-option" data-payment="va"><span class="method-icon">▣</span><span><strong>Virtual Account</strong><small>Pembayaran melalui transfer bank (BCA, BNI, BRI, Mandiri, dan lainnya).</small></span></button>
    <button class="method-option" data-payment="cash"><span class="method-icon">▤</span><span><strong>Cash</strong><small>Pembayaran tunai langsung kepada admin kos.</small></span></button>
    <p class="modal-note">Pilih salah satu metode untuk melihat instruksi pembayaran. Transaksi pada prototype ini masih berupa simulasi.</p>`,
  );
  modalContent.querySelectorAll("[data-payment]").forEach((btn) =>
    btn.addEventListener("click", () => {
      if (btn.dataset.payment === "va") {
        openModal(
          "Instruksi Virtual Account",
          `<div class="payment-detail"><div>Metode: <strong>Virtual Account</strong></div><div>Bank: <strong>BCA (contoh)</strong></div><div>Nomor VA: <strong id="vaNumber">123 4567 8901 2345</strong></div><div>Total pembayaran: <strong>Rp1.200.000</strong></div><div>Batas pembayaran: <strong>5 Desember 2026, 23.59</strong></div></div><div class="tenant-action-row"><button class="btn btn-primary" id="copyVA">Salin Nomor VA</button><button class="btn btn-outline" id="backMethods">Kembali</button></div><p class="modal-note">Nomor VA di atas hanya contoh tampilan. Nomor pembayaran resmi harus dibuat oleh payment gateway/backend.</p>`,
        );
        document.getElementById("copyVA").addEventListener("click", () => {
          navigator.clipboard
            ?.writeText("123456789012345")
            .then(() => showToast("Nomor VA disalin"))
            .catch(() => showToast("Nomor VA: 123456789012345"));
        });
        document
          .getElementById("backMethods")
          .addEventListener("click", showPaymentMethods);
      } else {
        openModal(
          "Instruksi Pembayaran Cash",
          `<div class="payment-detail"><div>Metode: <strong>Cash / Tunai</strong></div><div>Total pembayaran: <strong>Rp1.200.000</strong></div><div>Tempat pembayaran: <strong>Admin / pengelola kos</strong></div><div>Status: <strong>Menunggu pembayaran</strong></div></div><p class="modal-note">Silakan temui admin kos dan lakukan pembayaran tunai. Minta bukti pembayaran setelah transaksi selesai. Status tagihan akan diperbarui oleh admin.</p><div class="tenant-action-row"><button class="btn btn-primary" id="cashConfirm">Saya Mengerti</button><button class="btn btn-outline" id="backMethods">Kembali</button></div>`,
        );
        document.getElementById("cashConfirm").addEventListener("click", () => {
          closeModal();
          showToast("Silakan lakukan pembayaran kepada admin kos.");
        });
        document
          .getElementById("backMethods")
          .addEventListener("click", showPaymentMethods);
      }
    }),
  );
}
document
  .getElementById("payNow")
  ?.addEventListener("click", showPaymentMethods);

const forms = {
  reservation: [
    "Ajukan Reservasi",
    `<form class="modal-form" data-message="Pengajuan reservasi berhasil disiapkan."><label>Tanggal mulai<input type="date" required></label><label>Durasi / keperluan<input required placeholder="Contoh: perpanjangan sewa 1 bulan"></label><label>Catatan<textarea placeholder="Tambahkan keterangan"></textarea></label><button class="btn btn-primary" type="submit">Kirim Pengajuan</button></form>`,
  ],
  repair: [
    "Ajukan Perbaikan",
    `<form class="modal-form" data-message="Laporan perbaikan berhasil disiapkan."><label>Area / fasilitas<select required><option value="">Pilih area</option><option>Kamar</option><option>Kamar mandi</option><option>Dapur bersama</option><option>Area umum</option></select></label><label>Deskripsi kerusakan<textarea required placeholder="Jelaskan kendala yang dialami"></textarea></label><button class="btn btn-primary" type="submit">Kirim Laporan</button></form>`,
  ],
  feedback: [
    "Kirim Masukan",
    `<form class="modal-form" data-message="Masukan berhasil disiapkan."><label>Topik<select><option>Saran</option><option>Keluhan</option><option>Apresiasi</option></select></label><label>Pesan<textarea required placeholder="Tuliskan masukanmu"></textarea></label><button class="btn btn-primary" type="submit">Kirim Masukan</button></form>`,
  ],
  profile: [
    "Ubah Profil",
    `<form class="modal-form" data-message="Perubahan profil disimpan sementara di prototype."><label>Nama lengkap<input required value="Nama Penghuni"></label><label>Email<input type="email" required value="penghuni@email.com"></label><label>Nomor kontak<input type="tel" required placeholder="08xxxxxxxxxx"></label><button class="btn btn-primary" type="submit">Simpan Perubahan</button></form>`,
  ],
  password: [
    "Ubah Password",
    `<form class="modal-form" data-message="Permintaan ubah password disiapkan. Hubungkan ke backend untuk mengubah kredensial."><label>Password saat ini<input type="password" required></label><label>Password baru<input type="password" minlength="8" required></label><label>Konfirmasi password baru<input type="password" minlength="8" required></label><button class="btn btn-primary" type="submit">Ubah Password</button></form>`,
  ],
  room: [
    "Detail Kamar",
    `<div class="payment-detail"><div>Nomor kamar: <strong>A-101</strong></div><div>Grade: <strong>A – Premium</strong></div><div>Lantai: <strong>1</strong></div><div>Harga sewa: <strong>Rp1.200.000 / bulan</strong></div><div>Status: <strong>Ditempati</strong></div><hr><strong>Fasilitas kamar</strong><br>Kasur dan bantal premium, lemari pakaian, meja belajar, AC, kamar mandi dalam, water heater, jendela dan ventilasi.</div>`,
  ],
  history: [
    "Riwayat Pembayaran",
    `<table class="tenant-table"><thead><tr><th>Periode</th><th>Nominal</th><th>Status</th></tr></thead><tbody><tr><td>Nov 2026</td><td>Rp1.200.000</td><td><span class="status-pill">Lunas</span></td></tr><tr><td>Des 2026</td><td>Rp1.200.000</td><td><span class="status-pill">Menunggu</span></td></tr></tbody></table><p class="modal-note">Riwayat ini merupakan data contoh.</p>`,
  ],
  announcements: [
    "Semua Pengumuman",
    `<div class="announcement"><b>Jadwal Pembersihan Area Umum</b><small>26 Nov 2026</small></div><div class="announcement"><b>Pemadaman Listrik Sementara</b><small>24 Nov 2026</small></div><div class="announcement"><b>Survei Kepuasan Penghuni</b><small>20 Nov 2026</small></div>`,
  ],
  facilities: [
    "Fasilitas Kos",
    `<div class="payment-detail"><strong>Fasilitas bersama</strong><br>Wi-Fi, laundry, dapur bersama, ruang santai, area parkir, CCTV, dan akses pintu.<br><br><strong>Jam penggunaan</strong><br>Ikuti aturan dan jam operasional yang ditetapkan pengelola kos.</div>`,
  ],
};
document.querySelectorAll("[data-open-modal]").forEach((btn) =>
  btn.addEventListener("click", () => {
    const item = forms[btn.dataset.openModal];
    if (item) openModal(item[0], item[1]);
  }),
);
document.addEventListener("submit", (e) => {
  const form = e.target.closest(".modal-form");
  if (!form) return;
  e.preventDefault();
  const message = form.dataset.message;
  closeModal();
  showToast(message);
});
document.querySelectorAll(".tenant-nav a").forEach((link) =>
  link.addEventListener("click", () => {
    document
      .querySelectorAll(".tenant-nav a")
      .forEach((a) => a.classList.remove("active"));
    link.classList.add("active");
  }),
);
