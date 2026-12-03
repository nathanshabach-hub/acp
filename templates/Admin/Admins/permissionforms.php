<?php
$canDelete = (int)$this->getRequest()->getSession()->read('admin_id') > 0
    && strtolower((string)$this->getRequest()->getSession()->read('admin_username')) !== 'squad';
?>
<style>
.permission-inbox .box { border-radius: 8px; overflow: hidden; }
.permission-inbox .box-header { padding: 20px; }
.permission-inbox .box-title { display: block; font-size: 19px; line-height: 1.4; }
.permission-inbox .inbox-description { margin: 6px 0 0; color: #64748b; }
.permission-inbox .box-body { padding: 0 20px 20px; }
.permission-inbox .table-responsive { border: 0; }
.permission-inbox .permission-table { width: 100%; min-width: 0; table-layout: fixed; margin: 0; }
.permission-inbox .permission-table > thead > tr > th {
    padding: 12px 16px;
    background: #f3f6f9;
    color: #475569;
    border-bottom: 1px solid #dce3eb;
    font-size: 12px;
}
.permission-inbox .school-column { width: 23%; }
.permission-inbox .submitted-column { width: 15%; }
.permission-inbox .permission-table > tbody > tr > td {
    padding: 20px 16px;
    vertical-align: top;
    border-top: 1px solid #e5eaf0;
    overflow-wrap: anywhere;
}
.permission-inbox .permission-school { color: #243447; font-size: 15px; }
.permission-inbox .permission-date { color: #64748b; }
.permission-inbox .permission-form-files {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    margin: 0;
    padding: 0;
}
.permission-inbox .permission-file {
    flex: 1 1 225px;
    min-width: 0;
    max-width: 360px;
    padding: 16px;
    border: 1px solid #dce3eb;
    border-radius: 8px;
    background: #fff;
}
.permission-inbox .permission-file-heading { display: flex; align-items: flex-start; gap: 10px; }
.permission-inbox .permission-file-heading > .fa { color: #64748b; font-size: 24px; padding-top: 2px; }
.permission-inbox .permission-file-name { display: block; color: #243447; font-size: 14px; }
.permission-inbox .permission-file-date { display: block; margin-top: 4px; color: #64748b; font-size: 12px; }
.permission-inbox .permission-file-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
.permission-inbox .permission-file-actions .btn { padding: 7px 12px; border-radius: 5px; }
.permission-inbox .permission-file-actions .permission-file-delete { color: #b42318; background: #fff; border-color: #e6c6c3; }
.permission-inbox .permission-file-actions .permission-file-delete:hover,
.permission-inbox .permission-file-actions .permission-file-delete:focus { background: #fff1f0; border-color: #b42318; }
.permission-inbox .permission-empty { padding: 40px 20px; text-align: center; color: #64748b; background: #f8fafc; border-radius: 6px; }
.permission-inbox .permission-empty > .fa { display: block; margin-bottom: 12px; font-size: 32px; }
@media (max-width: 767px) {
    .permission-inbox .box-header { padding: 16px; }
    .permission-inbox .box-body { padding: 0 16px 16px; }
    .permission-inbox .permission-table,
    .permission-inbox .permission-table tbody,
    .permission-inbox .permission-table tr,
    .permission-inbox .permission-table td { display: block; width: 100%; }
    .permission-inbox .permission-table thead { display: none; }
    .permission-inbox .permission-table > tbody > tr { padding: 16px 0; border-top: 1px solid #dce3eb; }
    .permission-inbox .permission-table > tbody > tr > td { padding: 6px 0; border: 0; white-space: normal; }
    .permission-inbox .permission-date::before { content: attr(data-label) ": "; }
    .permission-inbox .permission-file { max-width: none; }
}
</style>
<div class="content-wrapper permission-inbox">
    <section class="content-header">
        <h1>Permission Form Submissions</h1>
        <ol class="breadcrumb">
            <li><a href="<?php echo HTTP_PATH; ?>/admin/admins/dashboard"><i class="fa fa-dashboard"></i> Home</a></li>
            <li class="active">Permission Forms</li>
        </ol>
    </section>

    <section class="content">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h3 class="box-title">
                    <?php echo h($convSD->Conventions['name'] ?? 'Selected convention'); ?>
                    — <?php echo h($convSD->season_year ?? ''); ?>
                </h3>
                <p class="inbox-description">Review submitted forms and preview or download the saved PDFs.</p>
            </div>
            <div class="box-body">
                <?php echo $this->Flash->render(); ?>
                <?php if (empty($permissionFormSchools)): ?>
                    <div class="permission-empty">
                        <i class="fa fa-folder-open-o" aria-hidden="true"></i>
                        No permission forms have been submitted for this convention season.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table permission-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="school-column">School</th>
                                    <th scope="col" class="submitted-column">Submitted</th>
                                    <th scope="col">File</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($permissionFormSchools as $school): ?>
                                    <tr>
                                        <td><strong class="permission-school"><?php echo h($school['school_name']); ?></strong></td>
                                        <td class="permission-date" data-label="Submitted"><?php echo h(date('j M Y', strtotime((string)$school['submitted_at']))); ?></td>
                                        <td>
                                            <ul class="list-unstyled permission-form-files">
                                                <?php foreach ($school['submissions'] as $submission): ?>
                                                <li class="permission-file">
                                                    <div class="permission-file-heading">
                                                        <i class="fa fa-file-pdf-o" aria-hidden="true"></i>
                                                        <div>
                                                            <strong class="permission-file-name"><?php echo h($submission['form_label']); ?></strong>
                                                            <span class="permission-file-date"><?php echo h(date('j M Y, g:i a', strtotime((string)$submission['submitted_at']))); ?></span>
                                                        </div>
                                                    </div>
                                                    <div class="permission-file-actions">
                                                    <?php echo $this->Html->link(
                                                        '<i class="fa fa-eye" aria-hidden="true"></i> Preview',
                                                        ['controller' => 'admins', 'action' => 'downloadpermissionform', $submission['id'], '?' => ['preview' => '1']],
                                                        [
                                                            'escapeTitle' => false,
                                                            'class' => 'btn btn-primary btn-sm js-permission-preview',
                                                            'aria-label' => 'Preview ' . $submission['form_label'],
                                                            'title' => $submission['original_name'] . ' — ' . date('j M Y, g:i a', strtotime((string)$submission['submitted_at'])),
                                                            'data-title' => $school['school_name'] . ' — ' . $submission['form_label'],
                                                            'data-download' => $this->Url->build(['controller' => 'admins', 'action' => 'downloadpermissionform', $submission['id']]),
                                                        ]
                                                    ); ?>
                                                    <?php if ($canDelete): ?>
                                                        <?php echo $this->Form->postLink(
                                                            '<i class="fa fa-trash-o" aria-hidden="true"></i> Delete',
                                                            ['controller' => 'admins', 'action' => 'deletepermissionform', $submission['id']],
                                                            [
                                                                'escapeTitle' => false,
                                                                'class' => 'btn btn-default btn-sm permission-file-delete',
                                                                'aria-label' => 'Delete ' . $submission['form_label'],
                                                                'confirm' => 'Permanently delete ' . $submission['form_label'] . ' for ' . $school['school_name']
                                                                    . '? This also removes the school\'s saved copy and cannot be undone.',
                                                            ]
                                                        ); ?>
                                                    <?php endif; ?>
                                                    </div>
                                                </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php echo $this->element('permission_form_preview'); ?>
                <?php endif; ?>
            </div>
        </div>
    </section>
</div>
