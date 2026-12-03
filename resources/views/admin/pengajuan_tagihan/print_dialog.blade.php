@push('scripts')
<div class="modal fade" id="tagihanPrintDialog" tabindex="-1" aria-labelledby="tagihanPrintTitle" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="tagihanPrintTitle">Cetak Pengajuan Tagihan</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
            <p>Pilih format cetak:</p>
            <button id="tagihanPrintPdf" type="button" class="btn btn-primary">PDF</button>
            <button id="tagihanPrintJpg" type="button" class="btn btn-success">JPG</button>
            <div id="tagihanPrintStatus" class="mt-3" role="status" aria-live="polite"></div>
            <div id="tagihanPrintDownloads" class="mt-2"></div>
        </div>
    </div></div>
</div>
<script type="module">
const jpgButton = document.getElementById('tagihanPrintJpg');

const status = document.getElementById('tagihanPrintStatus');
const downloads = document.getElementById('tagihanPrintDownloads');
let filename = 'pengajuan-tagihan';
let busy = false;
let objectUrls = [];
let pdfLibrary;

$('#tagihanPrintDialog').on('show.bs.modal', function (event) {
    status.textContent = '';
    downloads.replaceChildren();
    objectUrls.forEach(url => URL.revokeObjectURL(url));
    objectUrls = [];
}).on('hide.bs.modal', function (event) {
    if (busy) event.preventDefault();
});

jpgButton.addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    jpgButton.disabled = true;
    status.textContent = 'Menyiapkan JPG...';
    downloads.replaceChildren();
    objectUrls.forEach(url => URL.revokeObjectURL(url));
    objectUrls = [];
    let documentPdf;
    try {
        pdfLibrary ??= import(@json(asset('vendor/pdfjs/pdf.min.mjs')));
        const pdfjs = await pdfLibrary;
        pdfjs.GlobalWorkerOptions.workerSrc = @json(asset('vendor/pdfjs/pdf.worker.min.mjs'));
        const form = window.buildTagihanPrintForm();
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
        if (!response.ok || !response.headers.get('content-type')?.includes('application/pdf')) {
            throw new Error('PDF tidak dapat dimuat. Muat ulang halaman dan coba lagi.');
        }
        documentPdf = await pdfjs.getDocument({ data: await response.arrayBuffer(), isEvalSupported: false }).promise;
        for (let number = 1; number <= documentPdf.numPages; number++) {
            status.textContent = `Membuat JPG halaman ${number} dari ${documentPdf.numPages}...`;
            const page = await documentPdf.getPage(number);
            const viewport = page.getViewport({ scale: 2 });
            const canvas = document.createElement('canvas');
            canvas.width = Math.ceil(viewport.width);
            canvas.height = Math.ceil(viewport.height);
            await page.render({ canvasContext: canvas.getContext('2d'), viewport, background: '#ffffff' }).promise;
            const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.98));
            if (!blob) throw new Error('Gagal membuat gambar JPG. Silakan coba lagi.');
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            objectUrls.push(link.href);
            link.download = filename + (documentPdf.numPages > 1 ? `-halaman-${number}` : '') + '.jpg';
            link.className = 'btn btn-outline-success btn-sm mr-2 mb-2';
            link.textContent = `Unduh JPG${documentPdf.numPages > 1 ? ` halaman ${number}` : ''}`;
            downloads.appendChild(link);
            if (documentPdf.numPages === 1) link.click();
            canvas.width = canvas.height = 0;
            page.cleanup();
        }
        status.textContent = documentPdf.numPages > 1
            ? 'JPG siap. Klik tombol unduh untuk setiap halaman.'
            : 'JPG siap. Jika unduhan belum dimulai, klik tombol unduh.';
    } catch (error) {
        console.error('Gagal mencetak JPG:', error);
        status.textContent = 'Gagal membuat JPG. Silakan coba lagi atau pilih PDF.';
    } finally {
        if (documentPdf) await documentPdf.destroy();
        busy = false;
        jpgButton.disabled = false;
    }
});
</script>
@endpush

