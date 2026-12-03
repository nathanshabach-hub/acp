<?php
$pdfMode = $pdfMode ?? false;
$readOnly = $readOnly ?? false;
$values = $formValues ?? [];
$formRows = $adultForms ?? [];
$field = static function (int $id, string $key, string $default, string $label, bool $required = false, string $class = 'pf-input') use ($values, $pdfMode, $readOnly): string {
	$row = isset($values[$id]) && is_array($values[$id]) ? $values[$id] : [];
	$value = $row[$key] ?? $default;
	$value = is_string($value) ? $value : '';
	if ($pdfMode || $readOnly) {
		return h($value);
	}
	return '<input type="text" name="adults[' . $id . '][' . h($key) . ']" class="' . h($class)
		. '" value="' . h($value) . '" aria-label="' . h($label) . '" maxlength="255"'
		. ($required ? ' required' : '') . '>';
};
$checkbox = static function (int $id, string $key, string $label, bool $default = false) use ($values, $pdfMode, $readOnly): string {
	$row = isset($values[$id]) && is_array($values[$id]) ? $values[$id] : [];
	$checked = isset($values[$id]) ? ($row[$key] ?? '') === '1' : $default;
	if ($pdfMode || $readOnly) {
		return $checked ? '&#9745;' : '&#9744;';
	}
	return '<input type="checkbox" name="adults[' . $id . '][' . h($key) . ']" value="1" aria-label="'
		. h($label) . '"' . ($checked ? ' checked' : '') . '>';
};
$fixedCheck = static function (bool $checked) use ($pdfMode): string {
	if ($pdfMode) {
		return $checked ? '&#9745;' : '&#9744;';
	}
	return '<input type="checkbox" disabled' . ($checked ? ' checked' : '') . '>';
};
$tableAttributes = $pdfMode ? ' width="100%" border="1" cellpadding="4"' : '';
?>
<?php if ($pdfMode): ?>
<style>
h1 { font-size: 15pt; text-align: center; }
p { font-size: 9pt; }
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

.pf-sub {
	font-size: 13px;
	font-style: italic;
	margin: 0 0 8px;
	text-align: right;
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

.pf-checkline {
	margin: 8px 0;
}

.pf-rule {
	border-top: 1px dashed #777;
	margin: 10px 0;
}

.pf-input {
	background: #fff;
	border: 0;
	border-bottom: 1px solid #555;
	border-radius: 0;
	box-shadow: none;
	padding: 2px 4px;
	width: 100%;
}

.pf-checkline input[type="checkbox"] {
	margin-right: 8px;
	vertical-align: middle;
}

.pf-inline-input {
	display: inline-block;
	width: 90px;
}

.pf-supervisor-line {
	font-size: 13px;
	font-weight: 700;
	margin: 4px 0 10px;
	text-align: left;
}

.pf-form-break {
	border-top: 2px dashed #aaa;
	margin: 18px 0;
}

@media print {
	@page { margin: 10mm; }
	.pf-toolbar { display: none; }
	.pf-form-break {
		border-top: 0;
		margin: 0;
		page-break-before: always;
	}
}
</style>

<div class="pf-print-page">
	<?php echo $this->Flash->render(); ?>
	<?php if ($readOnly): ?>
	<p role="status">Read-only admin view. You can submit these forms, but only school/HSSP accounts can edit their details.</p>
	<?php endif; ?>
	<?php if ($formRows): ?>
	<?php echo $this->Form->create(null, ['id' => 'adult-registration-forms', 'url' => ['action' => 'permissionsformadult']]); ?>
	<?php echo $this->Form->hidden('registration_id', ['value' => $conventionRegD->id]); ?>
	<?php echo $this->Form->hidden('roster_revision', ['value' => $rosterRevision]); ?>
	<?php endif; ?>
<?php endif; ?>

	<?php if (!$formRows): ?>
		<p>No supervisors are registered for this convention.</p>
	<?php endif; ?>
	<?php foreach ($formRows as $formIndex => $formRow): ?>
		<?php
		$id = $formRow['id'];
		$assignedStudents = $formRow['students'];
		$isMale = in_array($formRow['gender'], ['M', 'MALE'], true);
		$isFemale = in_array($formRow['gender'], ['F', 'FEMALE'], true);
		$studentRowCount = max(6, count($assignedStudents));
		?>

		<?php if ($formIndex > 0): ?>
			<?php if ($pdfMode): ?><br pagebreak="true"><?php else: ?><div class="pf-form-break"></div><?php endif; ?>
		<?php endif; ?>

		<?php if (!$pdfMode): ?><div><?php endif; ?>
			<h1 class="pf-title">Adult Registration Form</h1>
			<p class="pf-sub">(Please tick the appropriate boxes)</p>
			<p class="pf-supervisor-line">Supervisor <?php echo (int)($formIndex + 1); ?> of <?php echo (int)count($formRows); ?></p>

			<table class="pf-table"<?php echo $tableAttributes; ?>>
				<tr>
					<th width="<?php echo $pdfMode ? '18%' : '140'; ?>">Name:</th>
					<td<?php echo $pdfMode ? ' width="42%"' : ''; ?>><?php echo h($formRow['name']); ?></td>
					<th width="<?php echo $pdfMode ? '18%' : '120'; ?>"><label><?php echo $checkbox($id, 'over_21', 'Over 21'); ?> Over 21</label></th>
					<th width="<?php echo $pdfMode ? '22%' : '120'; ?>"><label><?php echo $fixedCheck($isMale); ?> Male</label> <label><?php echo $fixedCheck($isFemale); ?> Female</label></th>
				</tr>
				<tr>
					<th>School/HSSP:</th>
					<td><?php echo h($schoolName); ?></td>
					<th>Cust. Code:</th>
					<td><?php echo h($customerCode); ?></td>
				</tr>
				<tr>
					<th>Mobile Phone:</th>
					<td colspan="3"><?php echo $field($id, 'phone', $formRow['phone'], 'Mobile Phone'); ?></td>
				</tr>
			</table>

			<p><strong>Your experience with the A.C.E. program:</strong></p>
			<table class="pf-table"<?php echo $tableAttributes; ?>>
				<tr>
					<th width="<?php echo $pdfMode ? '24%' : '180'; ?>">Length of Time:</th>
					<td<?php echo $pdfMode ? ' width="76%"' : ''; ?>>Years: <?php echo $field($id, 'years', '', 'Years of experience', false, 'pf-input pf-inline-input'); ?> Months: <?php echo $field($id, 'months', '', 'Months of experience', false, 'pf-input pf-inline-input'); ?></td>
				</tr>
				<tr>
					<th>Position Held:</th>
					<td>
						<?php foreach (['pastor', 'principal', 'parent', 'monitor', 'coach', 'supervisor'] as $position): ?>
						<label><?php echo $checkbox($id, $position, ucfirst($position), $position === 'supervisor'); ?> <?php echo h(ucfirst($position)); ?></label>
						<?php endforeach; ?>
						Other: <?php echo $field($id, 'other_position', '', 'Other position'); ?>
					</td>
				</tr>
			</table>

			<p class="pf-checkline"><label><?php echo $fixedCheck(!empty($assignedStudents)); ?> I am sponsoring students.</label></p>
			<p class="pf-checkline"><label><?php echo $checkbox($id, 'first_aid', 'First Aid Officer'); ?> I am the First Aid Officer for the school/HSSP.</label></p>
			<p class="pf-checkline"><label><?php echo $checkbox($id, 'volunteer', 'Volunteering to judge'); ?> I am volunteering to judge and sponsor my students while judging (if applicable).</label></p>
			<p class="pf-checkline"><label><?php echo $checkbox($id, 'scripture', 'Scripture Award application'); ?> I have submitted an Application for Scripture Award.</label></p>

			<div class="pf-rule"></div>
			<p><strong>Please list the full names of the student(s) from your school/family for whom you are responsible:</strong></p>
			<table class="pf-table"<?php echo $tableAttributes; ?>>
				<tr>
					<th width="<?php echo $pdfMode ? '15%' : '80'; ?>">M/F</th>
					<th<?php echo $pdfMode ? ' width="70%"' : ''; ?>>Full Name</th>
					<th width="<?php echo $pdfMode ? '15%' : '90'; ?>">Age</th>
				</tr>
				<?php for ($rowIndex = 0; $rowIndex < $studentRowCount; $rowIndex++): ?>
					<?php
					$student = isset($assignedStudents[$rowIndex]) ? $assignedStudents[$rowIndex] : null;
					$studentName = '';
					$studentGenderShort = '';
					$studentAge = '';

					if (!empty($student)) {
						$studentName = $student['name'];
						$studentGenderRaw = $student['gender'];
						if (in_array($studentGenderRaw, ['F', 'FEMALE'], true)) {
							$studentGenderShort = 'F';
						} elseif (in_array($studentGenderRaw, ['M', 'MALE'], true)) {
							$studentGenderShort = 'M';
						}

						$studentAge = $student['age'];
					}
					?>
					<tr>
						<td><?php echo h($studentGenderShort); ?></td>
						<td><?php echo h($studentName); ?>&nbsp;</td>
						<td><?php echo h($studentAge); ?></td>
					</tr>
				<?php endfor; ?>
			</table>

			<table class="pf-table"<?php echo $tableAttributes; ?>>
				<tr>
					<th width="<?php echo $pdfMode ? '18%' : '160'; ?>">Typed signature:</th>
					<td<?php echo $pdfMode ? ' width="42%"' : ''; ?>><?php echo $field($id, 'signature', $formRow['name'], 'Typed signature', true); ?></td>
					<th width="<?php echo $pdfMode ? '14%' : '80'; ?>">Date:</th>
					<td width="<?php echo $pdfMode ? '26%' : '180'; ?>"><?php echo $field($id, 'date', date('d/m/Y'), 'Date', true); ?></td>
				</tr>
			</table>
		<?php if (!$pdfMode): ?></div><?php endif; ?>
	<?php endforeach; ?>
	<?php if (!$pdfMode && $formRows): ?>
	<p><label><input type="checkbox" name="authorised_submit" value="1" required <?php echo $this->getRequest()->getData('authorised_submit') === '1' ? 'checked' : ''; ?>> I confirm that I am authorised to submit these completed forms for the listed adults.</label></p>
	<div class="pf-toolbar">
		<button type="submit" form="adult-registration-forms" class="btn btn-primary"><i class="fa fa-paper-plane"></i> Submit Adult Registration Forms</button>
	</div>
	<?php echo $this->Form->end(); ?>
	<?php elseif ($pdfMode): ?>
	<p>Submitted by the school/HSSP, confirming authorisation to submit these completed forms for the listed adults.</p>
	<?php endif; ?>
<?php if (!$pdfMode): ?>
</div>
<?php endif; ?>
