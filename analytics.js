(() => {
  const state = {
    period: "7d",
    type: "all",
    query: "",
    data: null,
    request: 0,
  };

  const periodLabels = {
    "7d": "7 Hari",
    "1m": "1 Bulan",
    "1y": "1 Tahun",
    all: "Semua",
  };

  const escapeHtml = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (character) => {
      const entities = {
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#39;",
      };
      return entities[character];
    });

  const formatMoney = (value) =>
    `Rp${new Intl.NumberFormat("id-ID", { maximumFractionDigits: 0 }).format(
      Number(value) || 0,
    )}`;

  const formatDate = (value) => {
    if (!value) return "—";
    const [year, month, day] = value.split("-").map(Number);
    return new Intl.DateTimeFormat("id-ID", {
      day: "2-digit",
      month: "short",
      year: "numeric",
      timeZone: "UTC",
    }).format(new Date(Date.UTC(year, month - 1, day)));
  };

  const csvCell = (value) => {
    const text = String(value ?? "");
    const safeText = /^[\t\r ]*[=+\-@]/.test(text) ? `'${text}` : text;
    return `"${safeText.replace(/"/g, '""')}"`;
  };

  function shell() {
    return `
      <div class="analytics-report">
        <section class="analytics-period-panel">
          <div>
            <h3>Rentang Waktu</h3>
            <p id="analyticsRange" class="analytics-muted">Memuat periode laporan…</p>
          </div>
          <label class="analytics-period-control">
            <span>Periode</span>
            <select id="analyticsPeriod" aria-label="Pilih rentang waktu laporan">
              <option value="7d">7 Hari</option>
              <option value="1m">1 Bulan</option>
              <option value="1y">1 Tahun</option>
              <option value="all">Semua</option>
            </select>
          </label>
        </section>

        <p id="analyticsError" class="analytics-error" role="alert" hidden></p>
        <p id="analyticsMissingDateNote" class="analytics-warning" hidden></p>

        <section class="analytics-panel">
          <div class="analytics-panel-heading">
            <div>
              <h3>Grafik Keuangan</h3>
              <p class="analytics-muted">Pemasukan dan pengeluaran berdasarkan tanggal transaksi.</p>
            </div>
            <div class="analytics-legend" aria-label="Keterangan grafik">
              <span><i class="analytics-legend-income"></i>Pemasukan</span>
              <span><i class="analytics-legend-expense"></i>Pengeluaran</span>
            </div>
          </div>
          <div id="analyticsChart" class="analytics-chart" aria-live="polite">
            <p class="analytics-empty">Memuat grafik…</p>
          </div>
        </section>

        <section class="analytics-summary-grid" aria-label="Ringkasan keuangan">
          <article class="analytics-summary-card analytics-income-card">
            <span>Total Pemasukan</span>
            <strong id="analyticsIncomeTotal">—</strong>
            <small>Pembayaran yang sudah diverifikasi admin</small>
          </article>
          <article class="analytics-summary-card analytics-expense-card">
            <span>Total Pengeluaran</span>
            <strong id="analyticsExpenseTotal">—</strong>
            <small>Pengeluaran aktif pada periode terpilih</small>
          </article>
          <article class="analytics-summary-card analytics-profit-card">
            <span>Laba Operasional</span>
            <strong id="analyticsProfitTotal">—</strong>
            <small>Pemasukan dikurangi pengeluaran</small>
          </article>
          <article class="analytics-summary-card analytics-arrears-card">
            <span>Tunggakan Saat Ini</span>
            <strong id="analyticsArrearsTotal">—</strong>
            <small>Saldo kewajiban saat ini, tidak dibatasi periode</small>
          </article>
        </section>

        <section class="analytics-panel analytics-transactions-panel">
          <div class="analytics-panel-heading">
            <div>
              <h3>Data dan Rincian Transaksi</h3>
              <p id="analyticsTransactionCount" class="analytics-muted">Mengikuti periode terpilih.</p>
            </div>
            <button type="button" class="btn btn-secondary analytics-export" id="analyticsExport">
              Unduh CSV
            </button>
          </div>
          <div class="analytics-table-tools">
            <label>
              <span>Jenis</span>
              <select id="analyticsType">
                <option value="all">Semua</option>
                <option value="Pemasukan">Pemasukan</option>
                <option value="Pengeluaran">Pengeluaran</option>
              </select>
            </label>
            <label class="analytics-search">
              <span>Cari transaksi</span>
              <input id="analyticsSearch" type="search" placeholder="Keterangan, penghuni, kamar…">
            </label>
          </div>
          <div class="analytics-table-scroll">
            <table class="analytics-table">
              <thead>
                <tr>
                  <th>Tanggal</th>
                  <th>Jenis transaksi</th>
                  <th>Keterangan</th>
                  <th>Kamar / penghuni</th>
                  <th>Nominal</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody id="analyticsTransactions">
                <tr><td colspan="6" class="analytics-empty">Memuat transaksi…</td></tr>
              </tbody>
            </table>
          </div>
        </section>
      </div>
    `;
  }

  function renderChart(container, series, transactionCount) {
    if (!series.length) {
      container.innerHTML =
        '<p class="analytics-empty">Belum ada transaksi pada riwayat yang tersedia.</p>';
      return;
    }

    const width = 900;
    const height = 300;
    const padding = { top: 18, right: 18, bottom: 56, left: 80 };
    const chartWidth = width - padding.left - padding.right;
    const chartHeight = height - padding.top - padding.bottom;
    const maxValue = Math.max(
      1,
      ...series.flatMap((item) => [Number(item.income), Number(item.expense)]),
    );
    const step = chartWidth / series.length;
    const barWidth = Math.max(3, Math.min(20, step * 0.3));
    const gridLines = 4;
    let svg = `<svg class="analytics-chart-svg" viewBox="0 0 ${width} ${height}" role="img" aria-label="Grafik pemasukan dan pengeluaran">`;

    for (let index = 0; index <= gridLines; index += 1) {
      const y = padding.top + (chartHeight / gridLines) * index;
      const value = Math.round(maxValue - (maxValue / gridLines) * index);
      svg += `<line x1="${padding.left}" y1="${y}" x2="${width - padding.right}" y2="${y}" class="analytics-grid-line"></line>`;
      svg += `<text x="${padding.left - 10}" y="${y + 4}" text-anchor="end" class="analytics-axis-label">${escapeHtml(
        formatCompact(value),
      )}</text>`;
    }

    series.forEach((item, index) => {
      const center = padding.left + step * (index + 0.5);
      const incomeHeight = (Number(item.income) / maxValue) * chartHeight;
      const expenseHeight = (Number(item.expense) / maxValue) * chartHeight;
      const label = String(item.label);
      svg += `<rect x="${center - barWidth - 2}" y="${padding.top + chartHeight - incomeHeight}" width="${barWidth}" height="${incomeHeight}" rx="3" class="analytics-bar-income"><title>${escapeHtml(
        label,
      )} · Pemasukan: ${escapeHtml(formatMoney(item.income))}</title></rect>`;
      svg += `<rect x="${center + 2}" y="${padding.top + chartHeight - expenseHeight}" width="${barWidth}" height="${expenseHeight}" rx="3" class="analytics-bar-expense"><title>${escapeHtml(
        label,
      )} · Pengeluaran: ${escapeHtml(formatMoney(item.expense))}</title></rect>`;
      if (series.length <= 15 || index % Math.ceil(series.length / 15) === 0) {
        svg += `<text x="${center}" y="${height - 20}" text-anchor="middle" class="analytics-axis-label">${escapeHtml(
          label,
        )}</text>`;
      }
    });

    svg += "</svg>";
    const emptyMessage =
      Number(transactionCount) === 0
        ? '<p class="analytics-empty">Belum ada transaksi pada periode ini; pemasukan dan pengeluaran bernilai Rp0.</p>'
        : "";
    container.innerHTML = emptyMessage + svg;
  }

  function formatCompact(value) {
    return new Intl.NumberFormat("id-ID", {
      notation: "compact",
      maximumFractionDigits: 1,
    }).format(Number(value) || 0);
  }

  function visibleTransactions() {
    if (!state.data) return [];
    const search = state.query.trim().toLocaleLowerCase("id-ID");
    return state.data.transactions.filter((transaction) => {
      if (state.type !== "all" && transaction.type !== state.type) return false;
      if (!search) return true;
      return [
        transaction.reference,
        transaction.type,
        transaction.description,
        transaction.person,
        transaction.room,
        transaction.status,
      ]
        .join(" ")
        .toLocaleLowerCase("id-ID")
        .includes(search);
    });
  }

  function renderTransactions(root) {
    const rows = visibleTransactions();
    const body = root.querySelector("#analyticsTransactions");
    const count = root.querySelector("#analyticsTransactionCount");
    const countText = `${rows.length} transaksi ditampilkan dari ${state.data.transactions.length} transaksi pada periode ${periodLabels[state.period]}.`;
    count.textContent = countText;

    if (!rows.length) {
      const emptyMessage =
        state.data.summary.transaction_count === 0
          ? "Belum ada transaksi pada periode ini."
          : "Tidak ada transaksi yang cocok dengan pilihan ini.";
      body.innerHTML =
        `<tr><td colspan="6" class="analytics-empty">${emptyMessage}</td></tr>`;
      return;
    }

    body.innerHTML = rows
      .map((transaction) => {
        const party = [transaction.room ? `Kamar ${transaction.room}` : "", transaction.person]
          .filter(Boolean)
          .join(" · ");
        const amountClass =
          transaction.type === "Pemasukan"
            ? "analytics-amount-income"
            : "analytics-amount-expense";
        return `
          <tr>
            <td data-label="Tanggal">${escapeHtml(formatDate(transaction.date))}</td>
            <td data-label="Jenis transaksi"><span class="analytics-type-pill ${amountClass}">${escapeHtml(
              transaction.type,
            )}</span></td>
            <td data-label="Keterangan">
              <strong>${escapeHtml(transaction.description)}</strong>
              <small class="analytics-reference">${escapeHtml(transaction.reference)}</small>
            </td>
            <td data-label="Kamar / penghuni">${escapeHtml(party || "—")}</td>
            <td data-label="Nominal" class="${amountClass}">${escapeHtml(
              formatMoney(transaction.amount),
            )}</td>
            <td data-label="Status">${escapeHtml(transaction.status)}</td>
          </tr>
        `;
      })
      .join("");
  }

  function renderData(root) {
    const data = state.data;
    const summary = data.summary;
    const range =
      data.start_date && data.end_date
        ? `${formatDate(data.start_date)} – ${formatDate(data.end_date)}`
        : "Seluruh riwayat transaksi";
    root.querySelector("#analyticsRange").textContent =
      `${periodLabels[state.period]} · ${range} · zona waktu Asia/Jakarta`;
    root.querySelector("#analyticsIncomeTotal").textContent = formatMoney(summary.income);
    root.querySelector("#analyticsExpenseTotal").textContent = formatMoney(summary.expense);
    root.querySelector("#analyticsProfitTotal").textContent = formatMoney(summary.profit);
    root.querySelector("#analyticsArrearsTotal").textContent = formatMoney(
      summary.arrears_current,
    );

    const warningParts = [];
    if (summary.unverified_lunas_count > 0) {
      warningParts.push(
        `Catatan seluruh riwayat: ${summary.unverified_lunas_count} pembayaran berstatus Lunas tanpa bukti konfirmasi admin tidak diakui sebagai pemasukan; kewajiban terkait tetap dihitung sesuai tagihan atau jadwal cicilan yang belum terverifikasi.`,
      );
    }
    if (summary.undated_verified_income_count > 0) {
      warningParts.push(
        `Catatan seluruh riwayat: ${summary.undated_verified_income_count} pembayaran terverifikasi senilai ${formatMoney(
          summary.undated_verified_income_amount,
        )} tidak dimasukkan ke laporan periode karena tanggal transaksi tidak tersedia. Tanggal input atau konfirmasi tidak digunakan sebagai pengganti.`,
      );
    }
    const missingDateNote = root.querySelector("#analyticsMissingDateNote");
    missingDateNote.textContent = warningParts.join(" ");
    missingDateNote.hidden = warningParts.length === 0;

    renderChart(root.querySelector("#analyticsChart"), data.series, summary.transaction_count);
    renderTransactions(root);
  }

  async function loadReport(root) {
    const request = ++state.request;
    const error = root.querySelector("#analyticsError");
    error.hidden = true;
    error.textContent = "";
    root.querySelector("#analyticsRange").textContent = "Memuat periode laporan…";
    root.querySelector("#analyticsMissingDateNote").hidden = true;
    root.querySelector("#analyticsMissingDateNote").textContent = "";
    root.querySelector("#analyticsTransactionCount").textContent = "Memuat transaksi…";
    root.querySelector("#analyticsChart").innerHTML =
      '<p class="analytics-empty">Memuat laporan…</p>';
    root.querySelector("#analyticsTransactions").innerHTML =
      '<tr><td colspan="6" class="analytics-empty">Memuat transaksi…</td></tr>';

    try {
      const response = await fetch(
        `api/analytics.php?period=${encodeURIComponent(state.period)}`,
        {
          method: "GET",
          credentials: "same-origin",
          cache: "no-store",
          headers: { Accept: "application/json" },
        },
      );
      const payload = await response.json();
      if (!response.ok || payload.success !== true) {
        const reference = payload.reference ? ` Referensi: ${payload.reference}.` : "";
        throw new Error(
          `${payload.message || `Laporan gagal dimuat (HTTP ${response.status}).`}${reference}`,
        );
      }
      if (request !== state.request || !root.isConnected) return;
      state.data = payload;
      renderData(root);
    } catch (exception) {
      if (request !== state.request || !root.isConnected) return;
      state.data = null;
      error.textContent = exception.message || "Laporan tidak dapat dimuat.";
      error.hidden = false;
      root.querySelector("#analyticsChart").innerHTML =
        '<p class="analytics-empty">Grafik belum tersedia.</p>';
      root.querySelector("#analyticsTransactions").innerHTML =
        '<tr><td colspan="6" class="analytics-empty">Data transaksi belum tersedia.</td></tr>';
      root.querySelector("#analyticsTransactionCount").textContent =
        "Jumlah transaksi tidak dapat dimuat.";
      root.querySelector("#analyticsIncomeTotal").textContent = "—";
      root.querySelector("#analyticsExpenseTotal").textContent = "—";
      root.querySelector("#analyticsProfitTotal").textContent = "—";
      root.querySelector("#analyticsArrearsTotal").textContent = "—";
    }
  }

  function exportTransactions() {
    const rows = visibleTransactions();
    if (!rows.length) return;
    const headings = [
      "Tanggal",
      "Jenis transaksi",
      "Keterangan",
      "Kamar",
      "Penghuni",
      "Nominal",
      "Status",
      "Referensi",
    ];
    const lines = [
      headings.map(csvCell).join(","),
      ...rows.map((transaction) =>
        [
          transaction.date,
          transaction.type,
          transaction.description,
          transaction.room,
          transaction.person,
          transaction.amount,
          transaction.status,
          transaction.reference,
        ]
          .map(csvCell)
          .join(","),
      ),
    ];
    const blob = new Blob(["\uFEFF", lines.join("\r\n")], {
      type: "text/csv;charset=utf-8",
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `laporan-kosans-${state.period}.csv`;
    link.click();
    URL.revokeObjectURL(url);
  }

  function mount() {
    const root = document.querySelector("#analyticsReportRoot");
    if (!root) return;

    root.innerHTML = shell();
    const period = root.querySelector("#analyticsPeriod");
    period.value = state.period;
    period.addEventListener("change", () => {
      state.period = period.value;
      state.data = null;
      loadReport(root);
    });
    const type = root.querySelector("#analyticsType");
    type.value = state.type;
    type.addEventListener("change", () => {
      state.type = type.value;
      if (state.data) renderTransactions(root);
    });
    const search = root.querySelector("#analyticsSearch");
    search.value = state.query;
    search.addEventListener("input", () => {
      state.query = search.value;
      if (state.data) renderTransactions(root);
    });
    root.querySelector("#analyticsExport").addEventListener("click", exportTransactions);
    loadReport(root);
  }

  window.addEventListener("admin-dashboard-rendered", mount);
  mount();
})();
