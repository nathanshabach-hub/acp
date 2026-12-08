<?php $schoolKind = $userDetails?->school_kind; ?>
<div class="container-fluid p-0 cr-permforms-page">
	<div class="row">
		<?php echo $this->element('user_left_menu'); ?>
		<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 cr-permforms-main">

			<div class="ersu_message">
				<?php echo $this->Flash->render() ?>
			</div>

			<div class="cr-permforms-hero">
				<div>
					<span class="cr-permforms-kicker">Documentation</span>
					<h1 class="cr-permforms-title">Permission Forms</h1>
					<span class="cr-permforms-subtitle">Complete convention permission forms and keep a copy of your submitted documents.</span>
				</div>
			</div>

			<div class="cr-permforms-grid">
				<?php if ($schoolKind !== 'school'): ?>
				<div class="cr-permforms-card">
					<div class="cr-permforms-card-head">
						<h2>HSSP Students Form</h2>
					</div>
					<p>Review the registered students, complete the parent/guardian acknowledgements, and submit the HSSP permission form.</p>
					<div class="cr-permforms-actions">
						<?php echo $this->Html->link('<i class="fa fa-file-text"></i> Open Fillable Form', ['controller' => 'conventionregistrations', 'action' => 'permissionsformhssp'], ['escape' => false, 'class' => 'btn btn-outline-primary btn-sm js-permform-popup', 'data-title' => 'HSSP Students Form']); ?>
					</div>
				</div>
				<?php endif; ?>

				<?php if ($schoolKind !== 'hssp'): ?>
				<div class="cr-permforms-card">
					<div class="cr-permforms-card-head">
						<h2>Schools Form</h2>
					</div>
					<p>School-level participation permission form covering all attending students.</p>
					<div class="cr-permforms-actions">
						<?php echo $this->Html->link('<i class="fa fa-file-text"></i> Open Fillable Form', ['controller' => 'conventionregistrations', 'action' => 'permissionsformschools'], ['escape' => false, 'class' => 'btn btn-outline-primary btn-sm js-permform-popup', 'data-title' => 'Schools Form']); ?>
					</div>
				</div>
				<?php endif; ?>

				<div class="cr-permforms-card">
					<div class="cr-permforms-card-head">
						<h2>Adult Registration Form</h2>
					</div>
					<p>Complete and submit registration forms for registered supervisors and their assigned students.</p>
					<div class="cr-permforms-actions">
						<?php if ($adultAgreementBlock !== null): ?>
						<button type="button" class="btn btn-outline-primary btn-sm" disabled>Open Fillable Form</button>
						<p role="status"><?php echo h($adultAgreementBlock); ?></p>
						<?php else: ?>
						<?php echo $this->Html->link('<i class="fa fa-file-text"></i> Open Fillable Form', ['controller' => 'conventionregistrations', 'action' => 'permissionsformadult'], ['escape' => false, 'class' => 'btn btn-outline-primary btn-sm js-permform-popup', 'data-title' => 'Adult Registration Form']); ?>
						<?php endif; ?>
					</div>
				</div>
			</div>

			<section class="cr-permforms-submissions" aria-labelledby="cr-permforms-submissions-title">
				<h2 id="cr-permforms-submissions-title">Submitted copies</h2>
				<?php if (empty($permissionFormSubmissions)): ?>
				<p>No forms have been submitted for this registration yet.</p>
				<?php else: ?>
				<div class="table-responsive">
					<table class="table">
						<thead><tr><th>Form</th><th>Submitted</th><th>Copy</th></tr></thead>
						<tbody>
							<?php foreach ($permissionFormSubmissions as $submission): ?>
							<tr>
								<td><?php echo h($submission['form_label']); ?></td>
								<td><?php echo h(date('j M Y, g:i a', strtotime((string)$submission['submitted_at']))); ?></td>
								<td><?php echo $this->Html->link(
									'<i class="fa fa-eye" aria-hidden="true"></i> View submitted PDF',
									['action' => 'downloadpermissionform', $submission['id'], '?' => ['preview' => '1']],
									[
										'escapeTitle' => false,
										'class' => 'btn btn-outline-primary btn-sm js-permission-preview',
										'data-title' => $submission['form_label'] . ' — ' . date('j M Y', strtotime((string)$submission['submitted_at'])),
										'data-download' => $this->Url->build(['action' => 'downloadpermissionform', $submission['id']]),
									]
								); ?></td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php echo $this->element('permission_form_preview'); ?>
				<?php endif; ?>
			</section>

			<dialog id="cr-permform-dialog" aria-labelledby="cr-permform-dialog-title">
				<div class="cr-permform-dialog-header">
					<h2 id="cr-permform-dialog-title">Permission Form</h2>
					<form method="dialog"><button type="submit" class="btn btn-outline-secondary" aria-label="Close form">&times;</button></form>
				</div>
				<p id="cr-permform-dialog-status" role="status" hidden></p>
				<div id="cr-permform-dialog-body"></div>
			</dialog>
			<?php echo $this->Html->script('front/permission-form-dialog.js?v=20261203a', [
				'data-return-url' => $this->Url->build(['action' => 'permissionsforms']),
			]); ?>

		</main>
	</div>
</div>

<style>
.cr-permforms-page {
	background:
		radial-gradient(circle at 10% 0%, rgba(28, 36, 82, 0.08), transparent 30%),
		linear-gradient(180deg, #f5f8fc 0%, #eef3f8 100%);
}

.cr-permforms-main {
	padding-top: 14px;
	padding-bottom: 16px;
}

.cr-permforms-hero {
	background: linear-gradient(180deg, rgba(255, 255, 255, 0.98) 0%, rgba(247, 250, 255, 0.98) 100%);
	border: 1px solid #d8e3ef;
	border-radius: 18px;
	box-shadow: 0 12px 30px rgba(19, 53, 90, 0.08);
	margin: 8px 0 16px;
	padding: 18px;
}

.cr-permforms-kicker {
	color: #6d7f98;
	display: block;
	font-size: 12px;
	font-weight: 700;
	letter-spacing: 0.08em;
	margin: 0 0 6px;
	text-transform: uppercase;
}

.cr-permforms-title {
	color: #16355a;
	font-size: 32px;
	font-weight: 800;
	line-height: 1.15;
	margin: 0;
}

.cr-permforms-subtitle {
	color: #2f4f73;
	display: block;
	font-size: 14px;
	line-height: 1.5;
	margin: 8px 0 0;
	max-width: 760px;
}

.cr-permforms-grid {
	display: grid;
	gap: 14px;
	grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}

.cr-permforms-card {
	background: #fff;
	border: 1px solid #d8e3ef;
	border-radius: 16px;
	box-shadow: 0 10px 24px rgba(19, 53, 90, 0.07);
	padding: 16px;
}

.cr-permforms-submissions {
	background: #fff;
	border: 1px solid #d8e3ef;
	border-radius: 16px;
	margin-top: 16px;
	padding: 16px;
}

.cr-permforms-submissions h2 {
	color: #17355a;
	font-size: 18px;
}

#cr-permform-dialog {
	border: 0;
	border-radius: 12px;
	height: 90vh;
	max-width: 1100px;
	overflow: hidden;
	padding: 16px;
	width: calc(100% - 32px);
}

#cr-permform-dialog[open] { display: flex; flex-direction: column; gap: 12px; }
#cr-permform-dialog::backdrop { background: rgba(0, 0, 0, .6); }
.cr-permform-dialog-header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.cr-permform-dialog-header h2 { font-size: 20px; margin: 0; }
.cr-permform-dialog-header form, #cr-permform-dialog-status { margin: 0; }
#cr-permform-dialog-body { display: flex; flex: 1; min-height: 0; }
#cr-permform-dialog iframe { background: #fff; border: 1px solid #d8e3ef; flex: 1; min-width: 0; width: 100%; }

.cr-permforms-card-head h2 {
	color: #17355a;
	font-size: 18px;
	font-weight: 700;
	margin: 0 0 8px;
}

.cr-permforms-card p {
	color: #314f72;
	font-size: 13px;
	line-height: 1.5;
	margin: 0 0 12px;
}

.cr-permforms-submission-count {
	background: #f0f5ff;
	border: 1px solid #d7e4f7;
	border-radius: 999px;
	color: #1d4c82;
	display: inline-block;
	font-size: 11px;
	font-weight: 700;
	letter-spacing: 0.02em;
	margin: 0 0 12px;
	padding: 4px 10px;
}

.cr-permforms-submission-count.has-submission {
	background: #e9f9ef;
	border-color: #bfe6ce;
	color: #246b3a;
}

.cr-permforms-actions .btn {
	border-radius: 8px;
	font-weight: 600;
}

.cr-permforms-card .cr-permforms-actions p {
	margin-top: 10px;
}

.cr-permforms-actions .btn.btn-outline-primary {
	background: #eef5ff;
	border-color: #2f7fbc;
	color: #1b5785 !important;
	text-decoration: none;
}

.cr-permforms-actions .btn.btn-outline-primary:hover,
.cr-permforms-actions .btn.btn-outline-primary:focus {
	background: #2f7fbc;
	border-color: #2f7fbc;
	color: #ffffff !important;
}

.cr-permforms-submissions .js-permission-preview:is(:hover, :focus-visible, :active) {
	background: #1b5785;
	border-color: #1b5785;
	color: #fff !important;
}

@media (max-width: 991px) {
	.cr-permforms-title {
		font-size: 28px;
	}

	.cr-permforms-grid {
		grid-template-columns: 1fr;
	}

}

@media (max-width: 575px) {
	.cr-permforms-title {
		font-size: 24px;
	}

	.cr-permforms-hero,
	.cr-permforms-card {
		padding: 12px;
	}
}
</style>
