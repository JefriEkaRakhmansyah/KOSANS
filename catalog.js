const roomTypes = {
  A: {
    name: "Grade A · Premium",
    tag: "PREMIUM",
    price: 1200000,
    desc: "Pilihan kamar dengan fasilitas paling lengkap untuk kenyamanan dan privasi sehari-hari.",
    size: "3,5 × 4 m",
    area: "14 m²",
    bed: "120 × 200 cm",
    wardrobe: "100 × 55 × 200 cm",
    desk: "100 × 50 cm",
    bath: "Kamar mandi dalam",
    air: "AC",
    facilities: [
      "AC",
      "Kamar mandi dalam",
      "Kasur 120 × 200 cm",
      "Bantal dan guling",
      "Lemari pakaian 2 pintu",
      "Meja belajar dan kursi",
      "Jendela dan ventilasi",
      "Cermin",
      "Rak serbaguna",
      "Akses stop kontak",
    ],
    photos: [
      "https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1616594039964-ae9021a400a0?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1617104678098-de229db51175?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1631049307264-da0ec9d70304?auto=format&fit=crop&w=1400&q=90",
    ],
  },
  B: {
    name: "Grade B · Standar",
    tag: "STANDAR",
    price: 1000000,
    desc: "Kamar fungsional dengan perlengkapan utama untuk aktivitas istirahat dan belajar.",
    size: "3 × 3,5 m",
    area: "10,5 m²",
    bed: "100 × 200 cm",
    wardrobe: "80 × 50 × 180 cm",
    desk: "90 × 45 cm",
    bath: "Kamar mandi dalam",
    air: "AC",
    facilities: [
      "AC",
      "Kamar mandi dalam",
      "Kasur 100 × 200 cm",
      "Bantal dan guling",
      "Lemari pakaian 2 pintu",
      "Meja belajar dan kursi",
      "Jendela dan ventilasi",
      "Stop kontak",
    ],
    photos: [
      "https://images.unsplash.com/photo-1616594039964-ae9021a400a0?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1617104678098-de229db51175?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1631049307264-da0ec9d70304?auto=format&fit=crop&w=1400&q=90",
    ],
  },
  C: {
    name: "Grade C · Ekonomis",
    tag: "EKONOMIS",
    price: 800000,
    desc: "Pilihan ekonomis dengan perlengkapan dasar yang tetap menunjang kebutuhan harian.",
    size: "2,8 × 3 m",
    area: "8,4 m²",
    bed: "100 × 200 cm",
    wardrobe: "80 × 45 × 170 cm",
    desk: "80 × 40 cm",
    bath: "Kamar mandi bersama",
    air: "Kipas angin",
    facilities: [
      "Kipas angin",
      "Kasur 100 × 200 cm",
      "Bantal dan guling",
      "Lemari pakaian",
      "Meja kecil",
      "Jendela dan ventilasi",
      "Stop kontak",
    ],
    photos: [
      "https://images.unsplash.com/photo-1618221195710-dd6b41faaea6?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1617104678098-de229db51175?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1631049307264-da0ec9d70304?auto=format&fit=crop&w=1400&q=90",
      "https://images.unsplash.com/photo-1616486338812-3dadae4b4ace?auto=format&fit=crop&w=1400&q=90",
    ],
  },
};

const money = (n) => "Rp" + Number(n).toLocaleString("id-ID");
let cachedAvailability = { A: 20, B: 15, C: 15 };

async function fetchRoomsFromAPI() {
  try {
    const response = await fetch("api/kamar.php");
    if (!response.ok) throw new Error("Gagal mengambil data dari API");
    const rooms = await response.json();

    // Sinkronkan harga & ketersediaan kamar dari database MySQL
    ["A", "B", "C"].forEach((g) => {
      const list = rooms.filter((r) => r.grade === g);
      if (list.length > 0) {
        roomTypes[g].price = Number(list[0].price);
        cachedAvailability[g] = list.filter(
          (r) => r.status === "Kosong",
        ).length;
      }
    });
  } catch (err) {
    console.error("Error memuat data kamar:", err);
  }
}

async function renderCatalog() {
  await fetchRoomsFromAPI();
  const avail = cachedAvailability;
  const root = document.getElementById("roomCatalog");

  root.innerHTML = Object.entries(roomTypes)
    .map(
      ([g, r]) => `
    <article class="card room-card catalog-room-card">
      <div class="catalog-card-image" style="background-image:url('${r.photos[0]}')">
        <span class="tag">${r.tag}</span>
        <span class="photo-count">${r.photos.length} FOTO</span>
      </div>
      <div class="card-body">
        <div class="catalog-room-title">
          <div><p class="eyebrow">KELAS ${g}</p><h3>${r.name.split(" · ")[1]}</h3></div>
          <span class="availability-pill ${avail[g] ? "" : "sold-out"}">${avail[g]} kamar kosong</span>
        </div>
        <p>${r.desc}</p>
        <div class="catalog-mini-spec"><span>⌂ ${r.area}</span><span>▣ ${r.bed}</span><span>♧ ${r.bath}</span></div>
        <ul>${r.facilities
          .slice(0, 3)
          .map((x) => `<li>${x}</li>`)
          .join(
            "",
          )}<li>+ ${Math.max(0, r.facilities.length - 3)} fasilitas lainnya</li></ul>
        <div class="card-bottom">
          <span class="price">${money(r.price)} <small>/ bulan</small></span>
          <button class="btn btn-primary" data-room-detail="${g}">Lihat Detail</button>
        </div>
      </div>
    </article>
  `,
    )
    .join("");

  root
    .querySelectorAll("[data-room-detail]")
    .forEach((b) =>
      b.addEventListener("click", () => openRoomDetail(b.dataset.roomDetail)),
    );
}

let activeRoom = "A",
  activePhoto = 0;

function openRoomDetail(grade) {
  activeRoom = grade;
  activePhoto = 0;
  const r = roomTypes[grade];
  const avail = cachedAvailability[grade] ?? 0;
  const overlay = document.getElementById("roomDetail");

  document.getElementById("detailGrade").textContent =
    `KELAS ${grade} · ${r.tag}`;
  document.getElementById("detailTitle").textContent = r.name;
  document.getElementById("detailDescription").textContent = r.desc;
  document.getElementById("detailPrice").textContent =
    `${money(r.price)} / bulan`;
  document.getElementById("detailAvailability").textContent =
    `${avail} kamar kosong`;
  document.getElementById("detailSpecs").innerHTML = [
    ["Luas kamar", r.size],
    ["Luas area", r.area],
    ["Ukuran kasur", r.bed],
    ["Ukuran lemari", r.wardrobe],
    ["Ukuran meja", r.desk],
    ["Kamar mandi", r.bath],
    ["Pendingin", r.air],
  ]
    .map((x) => `<div><small>${x[0]}</small><b>${x[1]}</b></div>`)
    .join("");

  document.getElementById("detailFacilities").innerHTML = r.facilities
    .map((x) => `<span>✓ ${x}</span>`)
    .join("");
  renderGallery();
  overlay.classList.add("open");
  overlay.setAttribute("aria-hidden", "false");
  document.body.style.overflow = "hidden";
}

function renderGallery() {
  const photos = roomTypes[activeRoom].photos;
  document.getElementById("detailMainImage").src = photos[activePhoto];
  document.getElementById("detailMainImage").alt =
    `Foto ${roomTypes[activeRoom].name} ${activePhoto + 1}`;
  document.getElementById("galleryCount").textContent =
    `${activePhoto + 1} / ${photos.length}`;
  document.getElementById("detailThumbnails").innerHTML = photos
    .map(
      (p, i) => `
    <button class="detail-thumb ${i === activePhoto ? "selected" : ""}" data-photo="${i}" aria-label="Lihat foto ${i + 1}">
      <img src="${p}" alt="Thumbnail ${i + 1}">
    </button>
  `,
    )
    .join("");

  document.querySelectorAll("[data-photo]").forEach((b) =>
    b.addEventListener("click", () => {
      activePhoto = Number(b.dataset.photo);
      renderGallery();
    }),
  );
}

function moveGallery(dir) {
  const count = roomTypes[activeRoom].photos.length;
  activePhoto = (activePhoto + dir + count) % count;
  renderGallery();
}

function closeRoomDetail() {
  const o = document.getElementById("roomDetail");
  o.classList.remove("open");
  o.setAttribute("aria-hidden", "true");
  document.body.style.overflow = "";
}

document
  .getElementById("detailClose")
  .addEventListener("click", closeRoomDetail);
document
  .getElementById("galleryPrev")
  .addEventListener("click", () => moveGallery(-1));
document
  .getElementById("galleryNext")
  .addEventListener("click", () => moveGallery(1));
document.getElementById("roomDetail").addEventListener("click", (e) => {
  if (e.target.id === "roomDetail") closeRoomDetail();
});
document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") closeRoomDetail();
  if (
    document.getElementById("roomDetail").classList.contains("open") &&
    e.key === "ArrowRight"
  )
    moveGallery(1);
  if (
    document.getElementById("roomDetail").classList.contains("open") &&
    e.key === "ArrowLeft"
  )
    moveGallery(-1);
});

renderCatalog();
