const apiUrl = (window.APP_CONFIG && window.APP_CONFIG.apiUrl) || 'http://localhost:8000/api.php';

const state = {
    transactions: [],
    kategori: [],
    budgetBulanan: 0,
    editId: null,
};

const KUNCI_TOKEN = 'keuangan_token';

/** Token sesi login; null berarti belum masuk. */
let token = localStorage.getItem(KUNCI_TOKEN);

let chart = null;

class ApiError extends Error {
    constructor(message, status) {
        super(message);
        this.status = status;
    }
}

/** fetch() dengan token sesi. Respons 401 untuk sesi yang sedang aktif mengembalikan ke halaman login. */
async function kirim(url, options = {}) {
    const tokenDipakai = token;
    const headers = {};
    if (options.body) {
        headers['Content-Type'] = 'application/json';
    }
    if (tokenDipakai) {
        headers.Authorization = `Bearer ${tokenDipakai}`;
    }

    let response;
    try {
        response = await fetch(url, { ...options, headers });
    } catch (error) {
        throw new ApiError('Tidak bisa terhubung ke server. Periksa koneksi internet lalu coba lagi.', 0);
    }

    // Pengguna sudah logout/ganti akun selagi request berjalan: jangan tampilkan data akun sebelumnya.
    if (tokenDipakai !== token) {
        throw new ApiError('Sesi sudah berganti.', 401);
    }
    if (response.status === 401 && tokenDipakai) {
        akhiriSesi('Sesi Anda sudah habis. Silakan masuk lagi.');
        throw new ApiError('Sesi sudah habis.', 401);
    }

    return response;
}

async function request(url, options = {}) {
    const response = await kirim(url, options);

    let result = null;
    try {
        result = await response.json();
    } catch (error) {
        // Body bukan JSON (mis. halaman error HTML dari Vercel saat timeout/502).
    }

    if (!result || typeof result !== 'object') {
        throw new ApiError(`Server memberi respons yang tidak terduga (HTTP ${response.status}). Coba lagi beberapa saat lagi.`, response.status);
    }

    if ('penyimpanan_sementara' in result) {
        document.getElementById('bannerSementara').hidden = !result.penyimpanan_sementara;
    }

    if (!response.ok || !result.success) {
        const ref = result.ref ? ` (kode referensi: ${result.ref})` : '';
        throw new ApiError((result.message || 'Permintaan ke backend gagal.') + ref, response.status);
    }

    return result;
}

/** Error 401 tidak perlu alert: halaman login sudah tampil beserta pesannya. */
function tampilkanError(error, awalan = '') {
    console.error(error);
    if (error.status !== 401) {
        alert(awalan + error.message);
    }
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

    // Transaksi yang sedang diedit hilang (dihapus di tab lain / data demo direset):
    // jangan biarkan form tetap di mode edit untuk transaksi yang sudah tidak ada.
    if (state.editId !== null && !state.transactions.some(trx => trx.id === state.editId)) {
        resetForm();
    }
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
        if (!dataPernahDimuat && error.status !== 401) {
            // Tanpa ini tabel dan grafik tetap kosong putih saat backend tidak bisa dihubungi.
            document.getElementById('tableBody').innerHTML =
                '<tr><td colspan="6" class="muted">Data gagal dimuat dari server. Muat ulang halaman untuk mencoba lagi.</td></tr>';
            renderChart([]);
            renderBudget();
        }
        tampilkanError(error, 'Gagal mengambil data dari backend. ');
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

/** Nilai filter Riwayat Transaksi. Nama kunci sama dengan parameter export CSV di backend. */
function getFilter() {
    return {
        cari: document.getElementById('filterCari').value.trim(),
        jenis: document.getElementById('filterJenis').value,
        kategori: document.getElementById('filterKategori').value,
        dari: document.getElementById('filterDari').value,
        sampai: document.getElementById('filterSampai').value,
    };
}

function filterAktif(filter = getFilter()) {
    return Object.values(filter).some(nilai => nilai !== '');
}

function rentangTerbalik(filter = getFilter()) {
    return filter.dari !== '' && filter.sampai !== '' && filter.dari > filter.sampai;
}

function getFilteredTransactions() {
    const { cari, jenis, kategori, dari, sampai } = getFilter();
    const kataKunci = cari.toLocaleLowerCase('id-ID');

    return state.transactions
        .filter(item => !kataKunci || String(item.keterangan || '').toLocaleLowerCase('id-ID').includes(kataKunci))
        .filter(item => !jenis || item.jenis === jenis)
        .filter(item => !dari || item.tanggal >= dari)
        .filter(item => !sampai || item.tanggal <= sampai)
        .filter(item => !kategori || (item.kategori || 'Lain-lain') === kategori)
        .sort((a, b) => b.tanggal.localeCompare(a.tanggal) || b.id - a.id);
}

function renderFiltered() {
    // Batasi pilihan tanggal agar "Sampai" tidak bisa dipilih lebih awal dari "Dari".
    const { dari, sampai } = getFilter();
    document.getElementById('filterSampai').min = dari;
    document.getElementById('filterDari').max = sampai;

    const data = getFilteredTransactions();
    renderTable(data);
    renderChart(data);
    renderInfoFilter(data);
}

function renderInfoFilter(data) {
    const info = document.getElementById('infoFilter');
    const total = state.transactions.length;

    if (rentangTerbalik()) {
        info.textContent = 'Tanggal "Dari" lebih besar dari "Sampai". Perbaiki rentang tanggal filter.';
        info.classList.add('peringatan');
        return;
    }
    info.classList.remove('peringatan');
    info.textContent = total > 0 && filterAktif() ? `Menampilkan ${data.length} dari ${total} transaksi.` : '';
}

function renderTable(data) {
    const tbody = document.getElementById('tableBody');
    tbody.innerHTML = '';

    if (data.length === 0) {
        let pesan = 'Tidak ada transaksi yang cocok dengan filter.';
        if (state.transactions.length === 0) {
            pesan = 'Belum ada transaksi. Tambahkan transaksi pertama Anda lewat form di atas.';
        } else if (rentangTerbalik()) {
            pesan = 'Rentang tanggal tidak valid: "Dari tanggal" lebih besar dari "Sampai tanggal".';
        }
        tbody.innerHTML = `<tr><td colspan="6" class="muted">${escapeHtml(pesan)}</td></tr>`;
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
    canvas.hidden = false;
    if (grafik.kosong) {
        const adaPengeluaran = state.transactions.some(item => item.jenis === 'pengeluaran');
        kosongEl.innerHTML = adaPengeluaran && filterAktif()
            ? '<strong>Tidak ada pengeluaran</strong><span>pada filter yang dipilih</span>'
            : '<strong>Belum ada pengeluaran</strong><span>Rp 0</span>';
    }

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
        if (error.status === 404) {
            await fetchTransactions();
        }
        tampilkanError(error);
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
            if (isEdit && error.status === 404) {
                // Transaksi sudah tidak ada (dihapus/data demo direset): keluar dari mode edit.
                resetForm();
                await fetchTransactions();
                alert('Transaksi yang diedit sudah tidak ada. Data telah dimuat ulang.');
                return;
            }
            tampilkanError(error);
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
            tampilkanError(error);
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

document.getElementById('formTransaksi').addEventListener('keydown', event => {
    if (event.key === 'Escape' && state.editId !== null) {
        resetForm();
    }
});

['filterDari', 'filterSampai', 'filterKategori', 'filterJenis'].forEach(id => {
    document.getElementById(id).addEventListener('change', renderFiltered);
});
document.getElementById('filterCari').addEventListener('input', renderFiltered);

function kosongkanFilter() {
    ['filterCari', 'filterJenis', 'filterDari', 'filterSampai', 'filterKategori'].forEach(id => {
        document.getElementById(id).value = '';
    });
}

document.getElementById('btnResetFilter').addEventListener('click', () => {
    kosongkanFilter();
    renderFiltered();
});

/**
 * Export CSV mengikuti filter yang sedang aktif. File dibuat backend (escape kutip, koma,
 * baris baru, dan pencegahan formula injection), lalu diunduh lewat Blob.
 */
async function exportCsv() {
    const filter = getFilter();
    if (rentangTerbalik(filter)) {
        alert('Rentang tanggal filter tidak valid. Perbaiki dulu sebelum export.');
        return;
    }
    if (getFilteredTransactions().length === 0) {
        alert('Tidak ada transaksi untuk diekspor.');
        return;
    }

    const params = new URLSearchParams({ action: 'export' });
    Object.entries(filter).forEach(([kunci, nilai]) => {
        if (nilai !== '') {
            params.set(kunci, nilai);
        }
    });

    await denganTombol(document.getElementById('btnExportCsv'), async () => {
        try {
            const response = await kirim(`${apiUrl}?${params}`);
            if (!response.ok) {
                const result = await response.json().catch(() => null);
                throw new ApiError((result && result.message) || `Export gagal (HTTP ${response.status}).`, response.status);
            }

            // blob(), bukan text(): text() membuang BOM UTF-8 yang dibutuhkan Excel.
            const blob = await response.blob();
            const cocok = /filename="([^"]+)"/.exec(response.headers.get('Content-Disposition') || '');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = cocok ? cocok[1] : `riwayat-transaksi-${tanggalLokal()}.csv`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        } catch (error) {
            tampilkanError(error);
        }
    });
}

document.getElementById('btnExportCsv').addEventListener('click', exportCsv);

// ---------------------------------------------------------------- Akun: daftar, masuk, keluar

let modeDaftar = false;

/** Menampilkan salah satu dari: 'memuat', 'auth' (login/daftar), atau 'app'. */
function tampilkanView(nama) {
    document.getElementById('memuat').hidden = nama !== 'memuat';
    document.getElementById('viewAuth').hidden = nama !== 'auth';
    document.getElementById('viewApp').hidden = nama !== 'app';
    document.getElementById('userBox').hidden = nama !== 'app';
}

function tampilkanPesanAuth(pesan) {
    const el = document.getElementById('authPesan');
    el.textContent = pesan;
    el.hidden = pesan === '';
}

function aturModeAuth(daftar) {
    modeDaftar = daftar;
    const aksi = daftar ? 'Daftar' : 'Masuk';
    document.getElementById('authJudul').textContent = daftar ? 'Daftar Akun' : 'Masuk';
    document.getElementById('btnAuth').textContent = aksi;
    document.getElementById('authTanya').textContent = daftar ? 'Sudah punya akun?' : 'Belum punya akun?';
    document.getElementById('btnGantiAuth').textContent = daftar ? 'Masuk' : 'Daftar';
    document.getElementById('authUlangiBox').hidden = !daftar;
    document.getElementById('authUlangi').required = daftar;
    document.getElementById('authPetunjuk').hidden = !daftar;
    document.getElementById('authPassword').autocomplete = daftar ? 'new-password' : 'current-password';
    document.getElementById('authPassword').value = '';
    document.getElementById('authUlangi').value = '';
    tampilkanPesanAuth('');
}

async function masukKeAplikasi(user) {
    document.getElementById('userNama').textContent = user.username;
    tampilkanView('app');
    await fetchTransactions();
}

/** Membuang token dan semua data akun dari halaman, lalu menampilkan form login. */
function akhiriSesi(pesan = '') {
    // Tab lain mungkin sudah masuk dengan akun berbeda; token miliknya jangan ikut dihapus.
    if (localStorage.getItem(KUNCI_TOKEN) === token) {
        localStorage.removeItem(KUNCI_TOKEN);
    }
    token = null;
    dataPernahDimuat = false;

    resetForm();
    kosongkanFilter();
    document.getElementById('bulanBudget').value = '';
    document.getElementById('userNama').textContent = '';
    applyResult({ kategori: state.kategori });

    aturModeAuth(false);
    tampilkanPesanAuth(pesan);
    tampilkanView('auth');
}

async function submitAuth(event) {
    event.preventDefault();

    const username = document.getElementById('authUsername').value.trim();
    const password = document.getElementById('authPassword').value;
    const daftar = modeDaftar;

    tampilkanPesanAuth('');
    if (daftar && password !== document.getElementById('authUlangi').value) {
        tampilkanPesanAuth('Kedua password tidak sama.');
        document.getElementById('authUlangi').focus();
        return;
    }

    await denganTombol(document.getElementById('btnAuth'), async () => {
        // Token lama (server sempat tidak terjangkau) tidak boleh ikut terkirim saat masuk.
        token = null;
        try {
            const result = await request(`${apiUrl}?action=${daftar ? 'register' : 'login'}`, {
                method: 'POST',
                body: JSON.stringify({ username, password }),
            });

            token = result.token;
            localStorage.setItem(KUNCI_TOKEN, token);
            aturModeAuth(false);
            document.getElementById('authUsername').value = '';
            await masukKeAplikasi(result.user);
        } catch (error) {
            console.error(error);
            const akunMungkinTerhapus = !daftar && error.status === 401
                && !document.getElementById('bannerSementara').hidden;
            tampilkanPesanAuth(error.message
                + (akunMungkinTerhapus ? ' Pada mode demo akun bisa terhapus; jika begitu, silakan daftar lagi.' : ''));
        }
    });
}

async function logout() {
    await denganTombol(document.getElementById('btnLogout'), async () => {
        try {
            await request(`${apiUrl}?action=logout`, { method: 'POST' });
        } catch (error) {
            if (error.status !== 401) {
                // Token di server masih berlaku: jangan mengaku sudah keluar.
                tampilkanError(error, 'Logout gagal. ');
                return;
            }
        }
        akhiriSesi();
    });
}

document.getElementById('formAuth').addEventListener('submit', submitAuth);
document.getElementById('btnGantiAuth').addEventListener('click', () => aturModeAuth(!modeDaftar));
document.getElementById('btnLogout').addEventListener('click', logout);

async function mulai() {
    const tokenAwal = token;
    tampilkanView(token ? 'memuat' : 'auth');
    try {
        // Tanpa token jawabannya 401, tetapi tetap memberi tahu apakah server memakai mode demo.
        const { user } = await request(`${apiUrl}?action=me`);
        await masukKeAplikasi(user);
    } catch (error) {
        // Pengguna bisa saja sudah masuk lewat form selagi request ini berjalan.
        if (error.status !== 401 && token === tokenAwal) {
            console.error(error);
            // Token tidak dibuang: setelah server bisa dihubungi, muat ulang halaman langsung masuk lagi.
            tampilkanView('auth');
            tampilkanPesanAuth(`${error.message} Muat ulang halaman untuk mencoba lagi.`);
        }
    }
}

document.getElementById('tanggal').value = tanggalLokal();
mulai();
