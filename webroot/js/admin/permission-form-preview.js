(function () {
    'use strict';

    const assets = new URL(document.currentScript.dataset.pdfBase, location.href);
    const modal = document.getElementById('permission-form-preview');
    const pages = document.getElementById('permission-form-preview-pages');
    const status = document.getElementById('permission-form-preview-status');
    let library;
    let loadingTask;
    let revision = 0;

    function clearPreview() {
        revision++;
        pages.replaceChildren();
        status.hidden = true;
        if (loadingTask) {
            const previous = loadingTask;
            loadingTask = null;
            previous.destroy().catch(function (error) {
                console.error('Unable to close the permission form PDF preview.', error);
            });
        }
    }

    async function openPreview(link) {
        clearPreview();
        const current = revision;
        document.getElementById('permission-form-preview-title').textContent = link.dataset.title;
        document.getElementById('permission-form-preview-download').href = link.dataset.download;
        status.setAttribute('role', 'status');
        status.textContent = 'Loading PDF...';
        status.hidden = false;
        modal.showModal();

        try {
            library ??= import(new URL('pdf.min.js', assets).href);
            const pdfjs = await library;
            if (current !== revision) {
                return;
            }
            pdfjs.GlobalWorkerOptions.workerSrc = new URL('pdf.worker.min.js', assets).href;
            loadingTask = pdfjs.getDocument({
                url: link.href,
                cMapUrl: new URL('cmaps/', assets).href,
                cMapPacked: true,
                standardFontDataUrl: new URL('standard_fonts/', assets).href,
                wasmUrl: new URL('wasm/', assets).href,
                isEvalSupported: false,
            });
            const pdf = await loadingTask.promise;
            for (let number = 1; number <= pdf.numPages; number++) {
                const page = await pdf.getPage(number);
                if (current !== revision) {
                    return;
                }
                const original = page.getViewport({ scale: 1 });
                const width = Math.max(1, Math.min(pages.clientWidth - 24, original.width * 1.5));
                const viewport = page.getViewport({ scale: width / original.width });
                const density = Math.min(window.devicePixelRatio || 1, 2);
                const canvas = document.createElement('canvas');
                canvas.width = Math.ceil(viewport.width * density);
                canvas.height = Math.ceil(viewport.height * density);
                canvas.style.width = viewport.width + 'px';
                canvas.setAttribute('role', 'img');
                canvas.setAttribute('aria-label', 'Page ' + number + ' of ' + pdf.numPages);
                await page.render({
                    canvasContext: canvas.getContext('2d'),
                    viewport: viewport,
                    transform: density === 1 ? null : [density, 0, 0, density, 0, 0],
                }).promise;
                const text = await page.getTextContent();
                if (current !== revision) {
                    return;
                }
                const transcript = document.createElement('p');
                transcript.className = 'sr-only';
                transcript.textContent = text.items.map(function (item) { return item.str || ''; }).join(' ');
                pages.append(canvas, transcript);
                page.cleanup();
            }
            status.textContent = pdf.numPages + (pdf.numPages === 1 ? ' page' : ' pages');
        } catch (error) {
            if (current !== revision) {
                return;
            }
            console.error('Unable to preview the permission form PDF.', error);
            status.setAttribute('role', 'alert');
            status.textContent = 'The PDF preview could not be loaded. Please reload the page or use Download PDF.';
        }
    }

    document.querySelectorAll('.js-permission-preview').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            openPreview(link);
        });
    });
    modal.addEventListener('close', function () {
        if (!modal.open) {
            clearPreview();
        }
    });
}());
