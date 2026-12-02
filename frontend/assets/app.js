const apiUrl = (window.APP_CONFIG && window.APP_CONFIG.apiUrl) || 'http://localhost:8000/api.php';

const state = {
    transactions: [],
    kategori: [],
    budgetBulanan: 0,
    editId: null,
};

let chart = null;

class ApiError extends Error {
    constructor(message, status) {
        super(message);
        this.status = status;
    }
}

async function request(url, options = {}) {
    // Content-Type JSON hanya untuk request ber-body. Pada GET header ini memicu
    // preflight CORS yang tidak perlu (satu round-trip tambahan ke backend).
    const headers = options.body ? { 'Content-Type': 'application/json' } : {};

    let response;
    try {
        response = await fetch(url, { ...options, headers });
    } catch (error) {
        throw new ApiError('Tidak bisa terhubung ke server. Periksa koneksi internet lalu coba lagi.', 0);
    }

    let result = null;
    try {
        result = await response.json();
    } catch (error) {
        // Body bukan JSON (mis. halaman error HTML dari Vercel saat timeout/502).
    }

    if (!result || typeof result !== 'object') {
        throw new ApiError(`Server memberi respons yang tidak terduga (HTTP ${response.status}). Coba lagi beberapa saat lagi.`, response.status);
    }

    if (!response.ok || !result.success) {
        const ref = result.ref ? ` (kode referensi: ${result.ref})` : '';
        throw new ApiError((result.message || 'Permintaan ke backend gagal.') + ref, response.status);
    }

    return result;
}

/** Tanggal lokal perangkat (bukan UTC) dalam format YYYY-MM-DD. */
function tanggalLokal(date = new Date()) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

/** Selama request berjalan tombol dinonaktifkan agar klik ganda tidak mengirim dua kali. */
async function denganTombol(button, aksi) {
    if (button.disabled) {
        return;
    }
    button.disabled = true;
    try {
        await aksi();
    } finally {
        button.disabled = false;
    }
}

function applyResult(result) {
    state.transactions = Array.isArray(result.data) ? result.data : [];
    state.kategori = Array.isArray(result.kategori) ? result.kategori : [];
    state.budgetBulanan = Number(result.budget_bulanan) || 0;

    renderKategoriOptions();
    document.getElementById('bannerSementara').hidden = !result.penyimpanan_sementara;
    renderSummary(result.summary || {});
    renderFiltered();
    renderBudget();
}

let dataPernahDimuat = false;

async function fetchTransactions() {
    try {
        applyResult(await request(apiUrl));
        dataPernahDimuat = true;
    } catch (error) {
        console.error(error);
        if (!dataPernahDimuat) {
            // Tanpa ini tabel dan grafik tetap kosong putih saat backend tidak bisa dihubungi.
            document.getElementById('tableBody').innerHTML =
                '<tr><td colspan="6" class="muted">Data gagal dimuat dari server. Muat ulang halaman untuk mencoba lagi.</td></tr>';
            renderChart([]);
            renderBudget();
        }
        alert(`Gagal mengambil data dari backend. ${error.message}`);
    }
}

function renderKategoriOptions() {
    const formSelect = document.getElementById('kategori');
    const filterSelect = document.getElementById('filterKategori');

    if (formSelect.options.length > 0) {
        return;
    }

    state.kategori.forEach(nama => {
        formSelect.add(new Option(nama, nama));
        filterSelect.add(new Option(nama, nama));
    });
}

function renderSummary(summary) {
    document.getElementById('saldoAwal').textContent = formatRupiah(summary.saldo_awal);
    document.getElementById('totalPemasukan').textContent = formatRupiah(summary.total_pemasukan);
    document.getElementById('totalPengeluaran').textContent = formatRupiah(summary.total_pengeluaran);
    document.getElementById('saldoAkhir').textContent = formatRupiah(summary.saldo_akhir);
}

function getFilteredTransactions() {
    const dari = document.getElementById('filterDari').value;
    const sampai = document.getElementById('filterSampai').value;
    const kategori = document.getElementById('filterKategori').value;

    return state.transactions
        .filter(item => !dari || item.tanggal >= dari)
        .filter(item => !sampai || item.tanggal <= sampai)
        .filter(item => !kategori || item.kategori === kategori)
        .sort((a, b) => b.tanggal.localeCompare(a.tanggal) || b.id - a.id);
}

function renderFiltered() {
    const data = getFilteredTransactions();
    renderTable(data);
    renderChart(data);
}

function renderTable(data) {
    const tbody = document.getElementById('tableBody');
    tbody.innerHTML = '';

    if (data.length === 0) {
        const pesan = state.transactions.length === 0
            ? 'Belum ada transaksi. Tambahkan transaksi pertama Anda lewat form di atas.'
            : 'Tidak ada transaksi yang cocok.';
        tbody.innerHTML = `<tr><td colspan="6" class="muted">${pesan}</td></tr>`;
        return;
    }

    data.forEach(item => {
        const tr = document.createElement('tr');
        const jenisClass = item.jenis === 'pemasukan' ? 'pemasukan-text' : 'pengeluaran-text';

        tr.innerHTML = `
            <td>${escapeHtml(item.tanggal)}</td>
            <td class="${jenisClass}">${escapeHtml(item.jenis)}</td>
            <td><span class="badge">${escapeHtml(item.kategori || 'Lain-lain')}</span></td>
            <td>${escapeHtml(item.keterangan)}</td>
            <td>${formatRupiah(item.nominal)}</td>
            <td class="aksi">
                <button type="button" class="btn-small btn-edit" data-id="${Number(item.id)}">Edit</button>
                <button type="button" class="btn-small btn-hapus" data-id="${Number(item.id)}">Hapus</button>
            </td>
        `;

        tbody.appendChild(tr);
    });
}

const WARNA_KATEGORI = ['#2563eb', '#dc2626', '#f59e0b', '#16a34a', '#9333ea', '#6b7280'];
const WARNA_KOSONG = '#e5e7eb';

/** Data grafik: proporsi pengeluaran per kategori, atau satu lingkaran abu-abu bila kosong. */
function dataGrafik(data) {
    const totals = {};

    data
        .filter(item => item.jenis === 'pengeluaran')
        .forEach(item => {
            const kategori = item.kategori || 'Lain-lain';
            totals[kategori] = (totals[kategori] || 0) + (Number(item.nominal) || 0);
        });

    const labels = Object.keys(totals).filter(nama => totals[nama] > 0);

    if (labels.length === 0) {
        return {
            kosong: true,
            labels: ['Belum ada pengeluaran'],
            dataset: { data: [1], backgroundColor: [WARNA_KOSONG], hoverBackgroundColor: [WARNA_KOSONG], borderWidth: 0 },
        };
    }

    return {
        kosong: false,
        labels,
        dataset: {
            data: labels.map(nama => totals[nama]),
            backgroundColor: labels.map(nama => {
                const index = state.kategori.indexOf(nama);
                return index >= 0 ? WARNA_KATEGORI[index % WARNA_KATEGORI.length] : WARNA_KATEGORI[5];
            }),
            borderWidth: 2,
        },
    };
}

function renderChart(data) {
    const kosongEl = document.getElementById('chartKosong');
    const canvas = document.getElementById('chartPengeluaran');

    if (typeof Chart === 'undefined') {
        // Chart.js dari CDN gagal dimuat (diblokir/offline): beri tahu, jangan kanvas kosong.
        kosongEl.innerHTML = '<strong>Grafik tidak dapat dimuat</strong><span>Periksa koneksi lalu muat ulang halaman.</span>';
        kosongEl.hidden = false;
        canvas.hidden = true;
        return;
    }

    const grafik = dataGrafik(data);
    kosongEl.hidden = !grafik.kosong;

    // Saat kosong legenda & tooltip dimatikan agar pesan tepat di tengah lingkaran abu-abu.
    const plugins = {
        legend: { display: !grafik.kosong, position: 'bottom' },
        tooltip: {
            enabled: !grafik.kosong,
            callbacks: {
                label: context => `${context.label}: ${formatRupiah(context.parsed)}`,
            },
        },
    };

    if (chart) {
        chart.data.labels = grafik.labels;
        chart.data.datasets[0] = grafik.dataset;
        chart.options.plugins.legend = plugins.legend;
        chart.options.plugins.tooltip = plugins.tooltip;
        chart.update();
        return;
    }

    chart = new Chart(canvas, {
        type: 'doughnut',
        data: { labels: grafik.labels, datasets: [grafik.dataset] },
        options: {
            maintainAspectRatio: false,
            cutout: '68%',
            plugins,
        },
    });
}

function renderBudget() {
    const bulanInput = document.getElementById('bulanBudget');
    const budgetInput = document.getElementById('budgetBulanan');

    if (!bulanInput.value) {
        bulanInput.value = tanggalLokal().slice(0, 7);
    }
    if (document.activeElement !== budgetInput) {
        budgetInput.value = state.budgetBulanan;
    }

    const bulan = bulanInput.value;
    const terpakai = state.transactions
        .filter(item => item.jenis === 'pengeluaran' && item.tanggal.startsWith(bulan))
        .reduce((total, item) => total + Number(item.nominal), 0);

    const budget = state.budgetBulanan;
    const persen = budget > 0 ? Math.round((terpakai / budget) * 100) : 0;
    const bar = document.getElementById('budgetBar');
    const info = document.getElementById('budgetInfo');

    bar.style.width = `${Math.min(persen, 100)}%`;
    bar.className = 'progress-bar';
    if (persen >= 100) {
        bar.classList.add('danger');
    } else if (persen >= 80) {
        bar.classList.add('warning');
    }

    if (budget <= 0) {
        info.textContent = 'Batas anggaran belum ditetapkan.';
        return;
    }

    const sisa = budget - terpakai;
    info.textContent = sisa >= 0
        ? `Terpakai ${formatRupiah(terpakai)} dari ${formatRupiah(budget)} (${persen}%). Sisa ${formatRupiah(sisa)}.`
        : `Melebihi batas! Terpakai ${formatRupiah(terpakai)} dari ${formatRupiah(budget)} (${persen}%), lebih ${formatRupiah(-sisa)}.`;
}

function formatRupiah(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
    }).format(Number(value) || 0);
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function startEdit(id) {
    const item = state.transactions.find(trx => trx.id === id);
    if (!item) {
        return;
    }

    state.editId = id;
    document.getElementById('tanggal').value = item.tanggal;
    document.getElementById('jenis').value = item.jenis;
    document.getElementById('kategori').value = item.kategori || 'Lain-lain';
    document.getElementById('nominal').value = item.nominal;
    document.getElementById('keterangan').value = item.keterangan;

    document.getElementById('formTitle').textContent = 'Edit Transaksi';
    document.getElementById('btnSimpan').textContent = 'Perbarui Transaksi';
    document.getElementById('btnBatal').hidden = false;
    document.getElementById('formTransaksi').scrollIntoView({ behavior: 'smooth' });
}

function resetForm() {
    state.editId = null;
    document.getElementById('formTransaksi').reset();
    document.getElementById('tanggal').value = tanggalLokal();
    document.getElementById('formTitle').textContent = 'Tambah Transaksi';
    document.getElementById('btnSimpan').textContent = 'Simpan Transaksi';
    document.getElementById('btnBatal').hidden = true;
}

async function deleteTransaction(id) {
    if (!confirm('Yakin ingin menghapus transaksi ini?')) {
        return;
    }

    try {
        applyResult(await request(`${apiUrl}?id=${id}`, { method: 'DELETE' }));
        if (state.editId === id) {
            resetForm();
        }
    } catch (error) {
        console.error(error);
        if (error.status === 404) {
            await fetchTransactions();
        }
        alert(error.message);
    }
}

async function submitTransaction(event) {
    event.preventDefault();

    const payload = Object.fromEntries(new FormData(event.target).entries());

    // Input number bisa bernilai "025000" atau "1e3" (lolos validasi browser) yang ditolak
    // server; kirim sebagai angka agar yang tersimpan sesuai yang dimaksud pengguna.
    payload.nominal = Number(payload.nominal);
    if (!Number.isSafeInteger(payload.nominal) || payload.nominal < 1) {
        alert('Nominal harus bilangan bulat lebih dari 0.');
        document.getElementById('nominal').focus();
        return;
    }

    // Atribut required masih menerima keterangan berisi spasi saja.
    payload.keterangan = String(payload.keterangan || '').trim();
    if (payload.keterangan === '') {
        alert('Keterangan tidak boleh kosong.');
        document.getElementById('keterangan').focus();
        return;
    }

    const isEdit = state.editId !== null;
    const url = isEdit ? `${apiUrl}?id=${state.editId}` : apiUrl;

    await denganTombol(document.getElementById('btnSimpan'), async () => {
        try {
            const result = await request(url, {
                method: isEdit ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });

            applyResult(result);
            resetForm();
            alert(result.message);
        } catch (error) {
            console.error(error);
            if (isEdit && error.status === 404) {
                // Transaksi sudah tidak ada (dihapus/data demo direset): keluar dari mode edit.
                resetForm();
                await fetchTransactions();
                alert('Transaksi yang diedit sudah tidak ada. Data telah dimuat ulang.');
                return;
            }
            alert(error.message);
        }
    });
}

async function submitBudget(event) {
    event.preventDefault();

    const budget = Number(document.getElementById('budgetBulanan').value);
    if (!Number.isSafeInteger(budget) || budget < 0) {
        alert('Batas anggaran harus bilangan bulat 0 atau lebih.');
        return;
    }

    await denganTombol(document.getElementById('btnSimpanBudget'), async () => {
        try {
            const result = await request(`${apiUrl}?action=budget`, {
                method: 'POST',
                body: JSON.stringify({ budget_bulanan: budget }),
            });

            document.getElementById('budgetBulanan').blur();
            applyResult(result);
        } catch (error) {
            console.error(error);
            alert(error.message);
        }
    });
}

document.getElementById('formTransaksi').addEventListener('submit', submitTransaction);
document.getElementById('formBudget').addEventListener('submit', submitBudget);
document.getElementById('btnBatal').addEventListener('click', resetForm);
document.getElementById('bulanBudget').addEventListener('change', renderBudget);

document.getElementById('tableBody').addEventListener('click', event => {
    const id = Number(event.target.dataset.id);

    if (event.target.classList.contains('btn-edit')) {
        startEdit(id);
    } else if (event.target.classList.contains('btn-hapus')) {
        deleteTransaction(id);
    }
});

['filterDari', 'filterSampai', 'filterKategori'].forEach(id => {
    document.getElementById(id).addEventListener('change', renderFiltered);
});

document.getElementById('btnResetFilter').addEventListener('click', () => {
    document.getElementById('filterDari').value = '';
    document.getElementById('filterSampai').value = '';
    document.getElementById('filterKategori').value = '';
    renderFiltered();
});

document.getElementById('tanggal').value = tanggalLokal();
fetchTransactions();
