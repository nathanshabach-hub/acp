<?php
$pdfMode = $pdfMode ?? false;
$values = $formValues ?? [];
$field = static function (string $name, string $label, bool $required = true) use ($values, $pdfMode): string {
	$value = $values[$name] ?? '';
	if ($pdfMode) {
		return h($value);
	}
	return '<input type="text" name="fields[' . h($name) . ']" class="pf-input" value="' . h($value)
		. '" aria-label="' . h($label) . '" maxlength="255"' . ($required ? ' required' : '') . '>';
};
$checkbox = static function (string $name, string $label) use ($values, $pdfMode): string {
	$checked = ($values[$name] ?? '') === '1';
	if ($pdfMode) {
		return $checked ? '&#9745;' : '&#9744;';
	}
	return '<input type="checkbox" name="fields[' . h($name) . ']" class="pf-checkbox" value="1"'
		. ' aria-label="' . h($label) . '" required' . ($checked ? ' checked' : '') . '>';
};
$pdfTableAttributes = $pdfMode ? ' width="100%" border="1" cellpadding="4"' : '';
?>
<?php if ($pdfMode): ?>
<style>
h1 { font-size: 15pt; text-align: center; }
p { font-size: 9pt; }
.pf-note { text-align: center; }
.pf-box-title { font-weight: bold; }
.pf-small { font-size: 8pt; }
th { font-weight: bold; background-color: #f5f5f5; }
</style>
<?php else: ?>
<style>
.pf-print-page {
	background: #fff;
	color: #222;
	font-size: 14px;
	line-height: 1.35;
	margin: 0 auto;
	max-width: 980px;
	padding: 12px;
}

.pf-toolbar {
	display: flex;
	justify-content: flex-end;
	margin-bottom: 10px;
}

.pf-toolbar .btn {
	border-radius: 8px;
	font-weight: 600;
}

.pf-title {
	border: 2px solid #2f2f2f;
	border-radius: 20px;
	color: #222 !important;
	font-size: 24px;
	font-weight: 800;
	margin: 0 0 8px;
	padding: 8px 12px;
	text-align: center;
	text-transform: uppercase;
}

.pf-note {
	font-size: 16px;
	margin: 4px 0 10px;
	text-align: center;
}

.pf-table {
	border: 1px solid #333;
	border-collapse: collapse;
	margin-bottom: 10px;
	width: 100%;
}

.pf-table td,
.pf-table th {
	border: 1px solid #333;
	padding: 6px 8px;
	vertical-align: top;
}

.pf-table th {
	background: #f5f5f5;
	font-weight: 700;
}

.pf-small {
	font-size: 12px;
}

.pf-input,
.pf-textarea {
	background: #fff;
	border: 0;
	border-bottom: 1px solid #555;
	border-radius: 0;
	box-shadow: none;
	padding: 2px 4px;
	width: 100%;
}

.pf-checkbox {
	display: block;
	width: 18px;
	height: 18px;
	margin: 0 auto;
	cursor: pointer;
}

.pf-textarea {
	border: 1px solid #777;
	min-height: 64px;
	resize: vertical;
}

.pf-box-title {
	color: #c12323;
	font-size: 12px;
	font-weight: 700;
	margin: 0 0 2px;
}

@media print {
	@page { margin: 10mm; }
	.pf-toolbar { display: none; }
}
</style>

<div class="pf-print-page">
	<?php echo $this->Flash->render(); ?>
	<?php echo $this->Form->create(null, ['id' => 'hssp-permission-form', 'url' => ['action' => 'permissionsformhssp']]); ?>
	<?php echo $this->Form->hidden('registration_id', ['value' => $conventionRegD->id]); ?>
	<?php echo $this->Form->hidden('roster_revision', ['value' => $rosterRevision]); ?>
<?php endif; ?>

	<h1 class="pf-title">Permission For Participation Form - HSSP Students</h1>
	<p class="pf-note">This form is required for all HSSP students. Registered students attending this convention are listed below.</p>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<td width="20%"><strong>HSSP:</strong></td>
			<td width="80%"><?php echo h($schoolName); ?></td>
		</tr>
		<tr>
			<th colspan="2">Students attending</th>
		</tr>
		<?php foreach ($hsspStudents as $student): ?>
		<tr><td colspan="2" class="pf-student-name"><?php echo h($student['name']); ?></td></tr>
		<?php endforeach; ?>
		<?php if (!$hsspStudents): ?>
		<tr><td colspan="2">No students are registered for this convention. Register the attending students before submitting.</td></tr>
		<?php endif; ?>
	</table>

	<p class="pf-box-title">Please tick each box to acknowledge the statements below</p>
	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<td width="10%" align="center"><?php echo $checkbox('ack_permission', 'Permission and consent'); ?></td>
			<td width="90%">As the parent/guardian and legal representative of the above named student, I give my consent and permission for my child to attend and participate in the events of the <?php echo h($conventionName); ?> (year <?php echo h($seasonYear); ?>).</td>
		</tr>
		<tr>
			<td align="center"><?php echo $checkbox('ack_privilege', 'Participation privilege'); ?></td>
			<td>I understand that participation is a privilege and not a right and may be revoked for cause at any time at the discretion of Student Convention officials.</td>
		</tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr><td>Participants acknowledge that photographs and video footage may be used for promotional or social media purposes.</td></tr>
		<tr><td>Students under protection orders must be identified to convention staff upon check-in.</td></tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr><td width="10%" align="center"><?php echo $checkbox('ack_risks', 'Risk acknowledgement'); ?></td><td width="90%">Participants understand and agree to assume all risks which may be encountered with participation in the convention and related activities.</td></tr>
		<tr><td align="center"><?php echo $checkbox('ack_transport', 'Transportation'); ?></td><td>Transportation to and from the convention and to off-site events during competition week.</td></tr>
		<tr><td align="center"><?php echo $checkbox('ack_activities', 'Activities'); ?></td><td>Participation in activities including social, emotional, mental and physical interactions.</td></tr>
		<tr><td align="center"><?php echo $checkbox('ack_responsibility', 'Sponsor responsibility'); ?></td><td>Direct responsibility of the child to their nominated sponsor and related interactions.</td></tr>
		<tr><td align="center"><?php echo $checkbox('ack_release', 'Liability release'); ?></td><td>I release Southern Cross Educational Enterprises Ltd. from liability for injury that may result from voluntary participation.</td></tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<th width="30%">Special Medical Notes:</th>
			<td width="70%"><?php if ($pdfMode): ?><?php echo nl2br(h($values['notes'] ?? '')); ?><?php else: ?><textarea name="fields[notes]" class="pf-textarea" maxlength="4000" aria-label="Special Medical Notes"><?php echo h($values['notes'] ?? ''); ?></textarea><?php endif; ?></td>
		</tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<th width="30%">Parent/Guardian Signatures:</th>
			<td width="70%"><?php echo $field('signature', 'Parent/Guardian Signatures'); ?></td>
		</tr>
		<tr>
			<th>Address (optional):</th>
			<td><?php echo $field('address', 'Address (optional)', false); ?></td>
		</tr>
		<tr>
			<th>Phone (optional):</th>
			<td><?php echo $field('phone', 'Phone (optional)', false); ?></td>
		</tr>
		<tr>
			<th>Date:</th>
			<td><?php echo $field('date', 'Date'); ?></td>
		</tr>
	</table>
	<p class="pf-small">By submitting this form, I confirm that I am authorised to give the parent/guardian permissions above for the listed students, and that my ticked boxes and typed name acknowledge these statements.</p>
	<?php if (!$pdfMode): ?>
	<div class="pf-toolbar">
		<button type="submit" class="btn btn-primary"<?php echo !$hsspStudents ? ' disabled' : ''; ?>><i class="fa fa-paper-plane" aria-hidden="true"></i> Submit Permission Form</button>
	</div>
	<?php echo $this->Form->end(); ?>
</div>
<?php endif; ?>
