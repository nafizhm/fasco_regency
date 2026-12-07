<dialog id="build-due-date-dialog" class="build-dialog" aria-labelledby="build-due-date-title">
    <div class="build-dialog-header">
        <div><h2 id="build-due-date-title">Jatuh tempo pembangunan</h2><p id="build-due-date-unit"></p></div>
        <button type="button" class="build-close" id="build-due-date-close" aria-label="Tutup">&times;</button>
    </div>
    <div class="build-alert" id="build-due-date-error" role="alert" hidden></div>
    <form id="build-due-date-form">
        @csrf
        <label class="build-notes-label"><span>Tanggal jatuh tempo</span>
            <input type="date" name="construction_due_date" id="build-due-date-input">
        </label>
        <p class="build-photo-note">Kosongkan untuk menghapus jatuh tempo. Unit yang belum selesai akan ditandai merah mulai hari setelah jatuh tempo.</p>
        <div class="build-dialog-actions"><button type="button" class="build-button build-light" id="build-due-date-cancel">Batal</button><button type="submit" class="build-button build-primary">Simpan jatuh tempo</button></div>
    </form>
</dialog>
@push('scripts')
<script>
(() => {
    const dialog = document.getElementById('build-due-date-dialog');
    const form = document.getElementById('build-due-date-form');
    const input = document.getElementById('build-due-date-input');
    const error = document.getElementById('build-due-date-error');
    let url, busy = false;
    document.querySelectorAll('[data-build-due-date]').forEach(button => {
        button.addEventListener('click', () => {
            url = button.dataset.saveUrl;
            input.value = button.dataset.dueDate || '';
            document.getElementById('build-due-date-unit').textContent = 'Unit ' + button.dataset.unitLabel;
            error.hidden = true;
            dialog.showModal();
        });
    });
    ['build-due-date-close', 'build-due-date-cancel'].forEach(id => {
        document.getElementById(id).addEventListener('click', () => { if (!busy) dialog.close(); });
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('click', event => { if (busy) event.stopImmediatePropagation(); }, true);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy) return;
        busy = true;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        submit.textContent = 'Menyimpan...';
        error.hidden = true;
        try {
            const response = await fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': form.querySelector('[name="_token"]').value },
                body: JSON.stringify({ construction_due_date: input.value || null })
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join(' ') : (response.status === 419 ? 'Sesi berakhir. Muat ulang halaman.' : result.message || 'Gagal menyimpan jatuh tempo.'));
            location.reload();
        } catch (failure) {
            error.textContent = failure.message || 'Gagal menyimpan jatuh tempo. Periksa koneksi dan coba kembali.';
            error.hidden = false;
        } finally {
            busy = false;
            submit.disabled = false;
            submit.textContent = 'Simpan jatuh tempo';
        }
    });
})();
</script>
@endpush
