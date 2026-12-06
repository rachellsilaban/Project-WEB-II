
document.addEventListener('click', function (event) {
    const target = event.target.closest('[data-confirm]');

    if (target && !confirm(target.getAttribute('data-confirm'))) {
        event.preventDefault();
    }
});

function formatRupiah(value) {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0
    }).format(Number(value) || 0);
}

// Mengisi gaji dan tunjangan berdasarkan jabatan
function updateJobFields(select) {
    const option = select.selectedOptions[0];
    const form = select.closest('form');

    if (!form || !option) return;

    const salary = form.querySelector('[data-job-salary]');
    const allowance = form.querySelector('[data-job-allowance]');

    if (salary) salary.value = option.dataset.salary || 0;
    if (allowance) allowance.value = option.dataset.allowance || 0;
}

// Mengisi seluruh rincian penggajian
function updatePayrollFields(select) {
    const option = select.selectedOptions[0];
    const form = select.closest('form');

    if (!form || !option || !option.value) return;

    const data = option.dataset;

    // Informasi karyawan
    const employeeFields = {
        nama: data.nama,
        jabatan: data.jabatan,
        gajiPokok: data.gajiPokok,
        tunjanganJabatan: data.tunjanganJabatan,
        tunjanganMakan: data.tunjanganMakan,
        tunjanganTransportasi: data.tunjanganTransportasi,
        tunjanganKeluarga: data.tunjanganKeluarga,
        tunjanganAnak: data.tunjanganAnak,
        bonusKehadiran: data.bonusKehadiran,
        bonusLembur: data.bonusLembur,
        potonganTerlambat: data.potonganTerlambat,
        potonganTidakHadir: data.potonganTidakHadir,
        bpjsKesehatan: data.bpjsKesehatan,
        bpjsTk: data.bpjsTk
    };

    Object.entries(employeeFields).forEach(([key, value]) => {
        const input = form.querySelector(`[data-payroll-field="${key}"]`);

        if (input) {
            input.value = formatRupiah(value || 0);
        }
    });

    // Mengisi kolom BPJS yang digunakan saat menyimpan
    const bpjsKes = form.querySelector('[data-bpjs-kesehatan]');
    const bpjsTk = form.querySelector('[data-bpjs-tk]');

    if (bpjsKes) {
        bpjsKes.value = Math.round(Number(data.bpjsKesehatan) || 0);
    }

    if (bpjsTk) {
        bpjsTk.value = Math.round(Number(data.bpjsTk) || 0);
    }
}

// Menjalankan otomatis saat pilihan berubah
document.addEventListener('change', function (event) {
    if (event.target.matches('[data-job-select]')) {
        updateJobFields(event.target);
    }

    if (event.target.matches('[data-payroll-employee]')) {
        updatePayrollFields(event.target);
    }
});

// Menjalankan otomatis saat halaman pertama kali dibuka
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-job-select]').forEach(updateJobFields);

    document.querySelectorAll('[data-payroll-employee]').forEach(updatePayrollFields);
});
