<?php
$pdfMode = $pdfMode ?? false;
$values = $formValues ?? [];
$field = static function (string $name, string $default, string $label, string $class = 'pf-input') use ($values, $pdfMode): string {
	$value = $values[$name] ?? $default;
	if ($pdfMode) {
		return h($value);
	}
	return '<input type="text" name="fields[' . h($name) . ']" class="' . h($class)
		. '" value="' . h($value) . '" aria-label="' . h($label) . '" maxlength="255" required>';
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

.pf-inline-input {
	display: inline-block;
	min-width: 120px;
	text-align: center;
	width: 24%;
}

.pf-textarea {
	border: 1px solid #777;
	min-height: 64px;
	resize: vertical;
}

.pf-checkbox {
	display: block;
	width: 18px;
	height: 18px;
	margin: 0 auto;
	cursor: pointer;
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
<?php endif; ?>
	<?php if (!$pdfMode): ?>
	<?php echo $this->Flash->render(); ?>
	<div class="pf-toolbar">
		<button type="submit" form="school-permission-form" class="btn btn-primary"><i class="fa fa-paper-plane"></i> Submit Permission Form</button>
	</div>
	<?php echo $this->Form->create(null, ['id' => 'school-permission-form', 'url' => ['action' => 'permissionsformschools']]); ?>
	<?php echo $this->Form->hidden('registration_id', ['value' => $conventionRegD->id]); ?>
	<?php endif; ?>
	<?php
	$convName = '';
	if (!empty($conventionRegD->Conventions['name'])) {
		$convName = $conventionRegD->Conventions['name'];
	} elseif (!empty($conventionRegD->Conventions['convention_name'])) {
		$convName = $conventionRegD->Conventions['convention_name'];
	}

	$schoolName = '';
	if (!empty($userDetails->school_name)) {
		$schoolName = $userDetails->school_name;
	} elseif (!empty($userDetails->first_name) || !empty($userDetails->last_name)) {
		$schoolName = trim(($userDetails->first_name ?? '') . ' ' . ($userDetails->last_name ?? ''));
	}

	$seasonYear = !empty($conventionRegD->season_year) ? $conventionRegD->season_year : date('Y');
	$phoneValue = !empty($userDetails->phone_no) ? $userDetails->phone_no : (!empty($userDetails->mobile_no) ? $userDetails->mobile_no : ($userDetails->phone ?? ''));
	$signatory = $schoolName;
	$positionValue = 'Admin';
	?>

	<h1 class="pf-title">Permission For Participation Form - Schools</h1>
	<p class="pf-note">Schools using the A.C.E. program should keep a signed participation form for each participating student.</p>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<td width="<?php echo $pdfMode ? '24%' : '140'; ?>"><strong>School Name:</strong></td>
			<td<?php echo $pdfMode ? ' width="76%"' : ''; ?>><?php echo $field('school_name', $schoolName, 'School Name'); ?></td>
		</tr>
	</table>

	<p class="pf-box-title">Please tick each box to acknowledge the statements below</p>
	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<td width="<?php echo $pdfMode ? '10%' : '64'; ?>"><?php echo $checkbox('ack_permission', 'Permission and consent'); ?></td>
			<td<?php echo $pdfMode ? ' width="90%"' : ''; ?>>All attending students from the above school have parent/guardian permission and consent to attend and participate in convention events of the <?php echo $field('convention_name', $convName, 'Convention', 'pf-input pf-inline-input'); ?> (year <?php echo $field('season_year', (string)$seasonYear, 'Year', 'pf-input pf-inline-input'); ?>).</td>
		</tr>
		<tr>
			<td><?php echo $checkbox('ack_privilege', 'Participation privilege'); ?></td>
			<td>Participation in convention activities is a privilege and not a right and may be revoked at any time for cause.</td>
		</tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr><td>Participants acknowledge photographs and video footage may be used for promotional and social media purposes.</td></tr>
		<tr><td>Students under protection orders must be identified to SCEE staff upon check-in at convention.</td></tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr><td width="<?php echo $pdfMode ? '10%' : '64'; ?>"><?php echo $checkbox('ack_risks', 'Risk acknowledgement'); ?></td><td<?php echo $pdfMode ? ' width="90%"' : ''; ?>>Participants from the above school agree to assume all risks associated with convention participation.</td></tr>
		<tr><td><?php echo $checkbox('ack_activities', 'Activities'); ?></td><td>Activities prior to, during, and after convention week.</td></tr>
		<tr><td><?php echo $checkbox('ack_transport', 'Transportation'); ?></td><td>Transportation to and from the convention and to off-site events.</td></tr>
		<tr><td><?php echo $checkbox('ack_competitions', 'Competitions'); ?></td><td>Participation in competitions and activities, including physical interactions.</td></tr>
		<tr><td><?php echo $checkbox('ack_responsibility', 'Sponsor responsibility'); ?></td><td>Direct responsibility of participating students to their nominated sponsor.</td></tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr><td>The school releases Southern Cross Educational Enterprises Ltd. from liability for injury resulting from voluntary participation.</td></tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<th width="<?php echo $pdfMode ? '30%' : '220'; ?>">Special Student Notes:</th>
			<td<?php echo $pdfMode ? ' width="70%"' : ''; ?>><?php if ($pdfMode): ?><?php echo nl2br(h($values['notes'] ?? '')); ?><?php else: ?><textarea name="fields[notes]" class="pf-textarea" maxlength="4000" aria-label="Special Student Notes"><?php echo h($values['notes'] ?? ''); ?></textarea><?php endif; ?></td>
		</tr>
	</table>

	<table class="pf-table"<?php echo $pdfTableAttributes; ?>>
		<tr>
			<th width="<?php echo $pdfMode ? '24%' : '220'; ?>">First Aid Officer:</th>
			<td<?php echo $pdfMode ? ' width="26%"' : ''; ?>><?php echo $field('first_aid_officer', $signatory, 'First Aid Officer'); ?></td>
			<th width="<?php echo $pdfMode ? '24%' : '200'; ?>">Training Updated:</th>
			<td<?php echo $pdfMode ? ' width="26%"' : ''; ?>><?php echo $field('training_updated', date('d/m/Y'), 'Training Updated'); ?></td>
		</tr>
		<tr>
			<th>School Signatories:</th>
			<td colspan="3"><?php echo $field('signatories', '', 'School Signatories'); ?></td>
		</tr>
		<tr>
			<th>Position:</th>
			<td colspan="3"><?php echo $field('position', $positionValue, 'Position'); ?></td>
		</tr>
		<tr>
			<th>Phone:</th>
			<td><?php echo $field('phone', $phoneValue, 'Phone'); ?></td>
			<th>Date:</th>
			<td><?php echo $field('date', date('d/m/Y'), 'Date'); ?></td>
		</tr>
	</table>
	<p class="pf-small">By submitting this form, I confirm that I am authorised to act for the school and that my ticked boxes and typed name acknowledge the statements above.</p>
	<?php if (!$pdfMode): ?>
	<?php echo $this->Form->end(); ?>
	<?php endif; ?>
<?php if (!$pdfMode): ?>
</div>
<?php endif; ?>
