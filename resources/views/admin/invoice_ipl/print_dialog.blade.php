@push('scripts')
<div class="modal fade" id="iplPrintDialog" tabindex="-1" aria-labelledby="iplPrintTitle" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="iplPrintTitle">Cetak Invoice IPL</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
            <p>Pilih format cetak:</p>
            <a id="iplPrintPdf" class="btn btn-primary" target="_blank" rel="noopener">PDF</a>
            <button id="iplPrintJpg" type="button" class="btn btn-success">JPG</button>
            <div id="iplPrintStatus" class="mt-3" role="status" aria-live="polite"></div>
            <div id="iplPrintDownloads" class="mt-2"></div>
        </div>
    </div></div>
</div>
<script type="module">
const jpgButton = document.getElementById('iplPrintJpg');
const pdfLink = document.getElementById('iplPrintPdf');
const status = document.getElementById('iplPrintStatus');
const downloads = document.getElementById('iplPrintDownloads');
let filename;
let busy = false;
let objectUrls = [];
let pdfLibrary;
const pdfModuleUrl = @json(request()->getBaseUrl() . '/vendor/pdfjs/pdf.min.mjs');
const pdfWorkerUrl = @json(request()->getBaseUrl() . '/vendor/pdfjs/pdf.worker.min.mjs');

$('#iplPrintDialog').on('show.bs.modal', function (event) {
    const button = event.relatedTarget;
    pdfLink.href = button.dataset.pdfUrl;
    filename = button.dataset.filename;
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
    status.textContent = 'Menyiapkan JPG…';
    downloads.replaceChildren();
    objectUrls.forEach(url => URL.revokeObjectURL(url));
    objectUrls = [];
    let documentPdf;
    let stage = 'library';
    try {
        pdfLibrary ??= import(pdfModuleUrl).catch(error => {
            pdfLibrary = undefined;
            throw error;
        });
        const pdfjs = await pdfLibrary;
        pdfjs.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;
        stage = 'pdf';
        const response = await fetch(pdfLink.href, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } });
        if (!response.ok || !response.headers.get('content-type')?.includes('application/pdf')) {
            throw new Error('PDF tidak dapat dimuat. Muat ulang halaman dan coba lagi.');
        }
        stage = 'worker';
        documentPdf = await pdfjs.getDocument({ data: await response.arrayBuffer(), isEvalSupported: false }).promise;
        stage = 'render';
        for (let number = 1; number <= documentPdf.numPages; number++) {
            status.textContent = `Membuat JPG halaman ${number} dari ${documentPdf.numPages}…`;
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
        console.error('Gagal mencetak JPG:', { stage, pdfModuleUrl, pdfWorkerUrl, error });
        const messages = {
            library: 'Komponen cetak JPG gagal dimuat. Periksa file PDF.js dan pengaturan JavaScript (.mjs) di hosting.',
            pdf: 'PDF tidak dapat dimuat. Muat ulang halaman dan pastikan cetak PDF dapat dibuka.',
            worker: 'Pemroses JPG gagal dimuat. Periksa file PDF.js worker dan pengaturan JavaScript (.mjs) di hosting.',
            render: 'Gagal membuat gambar JPG. Coba browser terbaru atau pilih PDF.'
        };
        status.textContent = messages[stage];
    } finally {
        try {
            if (documentPdf) await documentPdf.destroy();
        } finally {
            busy = false;
            jpgButton.disabled = false;
        }
    }
});
</script>
@endpush
