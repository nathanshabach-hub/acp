(function () {
    'use strict';

    const returnUrl = document.currentScript.dataset.returnUrl;
    const modal = document.getElementById('cr-permform-dialog');
    const body = document.getElementById('cr-permform-dialog-body');
    const status = document.getElementById('cr-permform-dialog-status');
    const close = modal.querySelector('[aria-label="Close form"]');
    let submitting = false;

    async function submitForm(event) {
        event.preventDefault();
        if (submitting) {
            return;
        }
        const form = event.target;
        const frame = body.querySelector('iframe');
        const buttons = Array.from(form.ownerDocument.querySelectorAll('button[type="submit"], input[type="submit"]'))
            .map(function (button) { return { element: button, disabled: button.disabled }; });
        const data = new FormData(form);
        submitting = true;
        close.disabled = true;
        buttons.forEach(function (button) { button.element.disabled = true; });
        status.setAttribute('role', 'status');
        status.textContent = 'Submitting form...';
        status.hidden = false;
        let returning = false;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                redirect: 'manual',
            });
            if (response.type === 'opaqueredirect') {
                returning = true;
                window.location.assign(returnUrl);
                return;
            }
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) {
                throw new Error('Permission form submission failed with status ' + response.status + '.');
            }
            const html = await response.text();
            frame.hidden = true;
            frame.srcdoc = html;
        } catch (error) {
            console.error('Unable to submit the permission form.', error);
            status.setAttribute('role', 'alert');
            status.textContent = 'We could not confirm submission. Your entries are unchanged. Reload this page and check Submitted copies before trying again.';
        } finally {
            if (!returning) {
                submitting = false;
                close.disabled = false;
                buttons.forEach(function (button) { button.element.disabled = button.disabled; });
            }
        }
    }

    document.querySelectorAll('.js-permform-popup').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            const frame = document.createElement('iframe');
            frame.title = link.dataset.title;
            frame.hidden = true;
            frame.addEventListener('load', function () {
                const content = frame.contentDocument;
                if (!content) {
                    status.setAttribute('role', 'alert');
                    status.textContent = 'The form could not be loaded. Please close it and reload the page.';
                    return;
                }
                status.hidden = true;
                content.querySelectorAll('#school-permission-form, #adult-registration-forms, #hssp-permission-form')
                    .forEach(function (form) { form.addEventListener('submit', submitForm); });
                frame.hidden = false;
            });
            document.getElementById('cr-permform-dialog-title').textContent = link.dataset.title;
            status.setAttribute('role', 'status');
            status.textContent = 'Loading form...';
            status.hidden = false;
            body.replaceChildren(frame);
            frame.src = link.href;
            modal.showModal();
        });
    });
    modal.addEventListener('cancel', function (event) {
        if (submitting) {
            event.preventDefault();
        }
    });
    modal.addEventListener('close', function () {
        if (!modal.open) {
            body.replaceChildren();
        }
    });
}());
