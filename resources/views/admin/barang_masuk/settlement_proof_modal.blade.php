<div class="modal fade" id="settlementProofModal" tabindex="-1" aria-labelledby="settlementProofTitle" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form id="settlementProofForm" enctype="multipart/form-data">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="settlementProofTitle">Upload Bukti Pelunasan</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div id="settlementProofMessage" class="alert d-none" role="alert"></div>
                <div class="form-group">
                    <label for="settlement_proof_file">Bukti transaksi pelunasan</label>
                    <input type="file" class="form-control-file" id="settlement_proof_file" name="bukti_pelunasan" accept=".jpg,.jpeg,.png,.pdf" required>
                    <small class="form-text text-muted">JPG, JPEG, PNG, atau PDF, maksimal 2 MB per file. Setiap upload menambahkan bukti baru.</small>
                </div>
                <hr>
                <h6>Bukti pelunasan tersimpan</h6>
                <div id="settlementProofList" aria-live="polite"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                <button type="submit" class="btn btn-success" id="settlementProofSubmit">Upload Bukti</button>
            </div>
        </form>
    </div></div>
</div>

@push('scripts')
<script>
$(function () {
    const modal = $('#settlementProofModal');
    const form = $('#settlementProofForm');
    const submit = $('#settlementProofSubmit');
    const message = $('#settlementProofMessage');
    const list = $('#settlementProofList');
    let uploadUrl = '';
    let infoUrl = '';
    let busy = false;
    let infoRequest;

    function showMessage(text, type) {
        message.removeClass('d-none alert-danger alert-success').addClass('alert-' + type).text(text);
    }

    function loadProofs() {
        if (infoRequest) infoRequest.abort();
        list.text('Memuat bukti...');
        infoRequest = $.ajax({ url: infoUrl, dataType: 'json', timeout: 30000 })
            .done(function (response) {
                list.empty();
                const proofs = response.data.bukti_pelunasan || [];
                if (!proofs.length) list.text('Belum ada bukti pelunasan tambahan.');
                proofs.forEach(function (proof) {
                    $('<a>', { href: proof.url, target: '_blank', rel: 'noopener', class: 'd-block mb-2' })
                        .text(proof.name).appendTo(list);
                });
            }).fail(function (xhr, status) {
                if (status !== 'abort') list.text('Daftar bukti gagal dimuat. Tutup dan buka kembali form ini.');
            });
    }

    $(document).on('click', '.btn-upload-settlement-proof', function () {
        if (busy) return;
        uploadUrl = $(this).attr('data-upload-url');
        infoUrl = $(this).attr('data-info-url');
        form[0].reset();
        message.addClass('d-none').text('');
        modal.modal('show');
        loadProofs();
    });

    modal.on('hide.bs.modal', function (event) {
        if (busy) event.preventDefault();
    }).on('hidden.bs.modal', function () {
        if (infoRequest) infoRequest.abort();
    });

    form.on('submit', function (event) {
        event.preventDefault();
        if (busy || !uploadUrl) return;
        const file = $('#settlement_proof_file')[0].files[0];
        if (!file) return showMessage('Pilih bukti pelunasan terlebih dahulu.', 'danger');
        if (file.size > 2 * 1024 * 1024) return showMessage('Ukuran bukti pelunasan maksimal 2 MB.', 'danger');
        const payload = new FormData(this);
        busy = true;
        submit.prop('disabled', true).text('Mengupload...');
        message.addClass('d-none');
        $.ajax({
            url: uploadUrl, method: 'POST', data: payload,
            contentType: false, processData: false, dataType: 'json', timeout: 60000
        }).done(function (response) {
            form[0].reset();
            showMessage(response.message, 'success');
            loadProofs();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors;
            const text = errors ? Object.values(errors).flat().join(' ') :
                (xhr.status === 419 ? 'Sesi berakhir. Muat ulang halaman dan login kembali.' :
                'Upload belum dapat dikonfirmasi. Periksa daftar bukti sebelum mencoba kembali.');
            showMessage(text, 'danger');
            loadProofs();
        }).always(function () {
            busy = false;
            submit.prop('disabled', false).text('Upload Bukti');
        });
    });
});
</script>
@endpush
