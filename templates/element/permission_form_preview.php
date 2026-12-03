<dialog id="permission-form-preview" aria-labelledby="permission-form-preview-title">
    <div class="permission-form-preview-header">
        <h3 id="permission-form-preview-title">Permission Form Preview</h3>
        <form method="dialog"><button type="submit" class="btn btn-default" aria-label="Close preview">&times;</button></form>
    </div>
    <p id="permission-form-preview-status" role="status" hidden></p>
    <div id="permission-form-preview-pages" role="region" aria-label="PDF pages" tabindex="0"></div>
    <div class="permission-form-preview-footer">
        <a class="btn btn-primary" id="permission-form-preview-download"><i class="fa fa-download" aria-hidden="true"></i> Download PDF</a>
    </div>
</dialog>
<style>
#permission-form-preview { border: 0; border-radius: 6px; padding: 16px; width: calc(100% - 32px); max-width: 1100px; height: 90vh; overflow: hidden; }
#permission-form-preview[open] { display: flex; flex-direction: column; gap: 12px; }
#permission-form-preview::backdrop { background: rgba(0, 0, 0, .6); }
.permission-form-preview-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.permission-form-preview-header h3 { margin: 0; font-size: 18px; }
.permission-form-preview-header form { margin: 0; }
#permission-form-preview-status { margin: 0; }
#permission-form-preview-pages { flex: 1; min-height: 0; overflow: auto; padding: 12px; background: #e4e6eb; }
#permission-form-preview-pages canvas { display: block; max-width: 100%; height: auto; margin: 0 auto 12px; background: #fff; box-shadow: 0 1px 5px rgba(0, 0, 0, .2); }
.permission-form-preview-footer { text-align: right; }
.permission-form-preview-footer .btn { color: #fff !important; }
</style>
<?php echo $this->Html->script('admin/permission-form-preview.js', [
    'data-pdf-base' => $this->Url->build('/js/pdfjs/'),
]); ?>
