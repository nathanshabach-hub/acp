<script type="text/javascript">
$(document).ready(function () {
	$("#addstudent").validate();
});
</script>
<?php
$localCurrText = '<small><b>(Amount shown in local currency to Convention region)</b></small>';
?>
<div class="container-fluid p-0 cr-paymentsummary-page">
	<div class="row">
		<?php echo $this->element('user_left_menu'); ?>
		<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 cr-paymentsummary-main">
		
		<div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
		
			<h2 class="mt-3 cr-paymentsummary-title">Payment Summary</h2>
			<p class="cr-paymentsummary-subtitle">Review payments received by your school and the charges to be invoiced.</p>
			  
			<!-- dashboard-section-3 start-->
			<div class="dashboard-form cr-paymentsummary-card">
				<!--<h2 class="form-title">Payment Summary</h2>-->
				<?php echo $this->Form->create($users, ['id'=>'addstudent', 'type' => 'file', 'class' =>' ']); ?>
                    <input type="hidden" name="billable_teacher_ids" value="<?= h(implode(',', $billableTeacherIds)) ?>">
					<div class="cr-pay-summary-grid">
						<h3 class="cr-pay-section-title">School payment tracking</h3>
						<div class="cr-pay-two-col">
							<div class="form-group cr-pay-row">
								<strong>Supervisors paid to school</strong>
								<span class="cr-pay-value"><?php echo $teachersPaidToSchool; ?> of <?php echo $totalTeachersReg; ?></span>
							</div>
							<div class="form-group cr-pay-row">
								<strong>Supervisors awaiting payment to school</strong>
								<span class="cr-pay-value"><?php echo $totalTeachersReg - $teachersPaidToSchool; ?></span>
							</div>
						</div>
						<div class="cr-pay-section-divider" aria-hidden="true"></div>
						<h3 class="cr-pay-section-title">Invoice breakdown</h3>
						<div class="cr-pay-currency-note"><?php echo $localCurrText; ?></div>
						<div class="cr-pay-two-col">
							<div class="cr-pay-col">
								<h3 class="cr-pay-section-title">Student charges</h3>
								<div class="form-group cr-pay-row">
									<strong>Price structure</strong>
									<span class="cr-pay-value"><?php echo h($priceStructureCR[$CRDetails->price_structure]); ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Students registered</strong>
									<span class="cr-pay-value"><?php echo $totalStudentsReg; ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Students in existing convention transactions</strong>
									<span class="cr-pay-value"><?php echo $alreadyPaidStudents; ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Students to invoice</strong>
									<span class="cr-pay-value"><?php echo $pendingPaymentStudents; ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Price per student</strong>
									<span class="cr-pay-value"><?php echo number_format($pricePerStudent,2); ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Student subtotal (<?php echo $pendingPaymentStudents; ?> &times; <?php echo number_format($pricePerStudent,2); ?>)</strong>
									<span class="cr-pay-value"><?php echo number_format($subTotalPaymentStudents,2); ?></span>
								</div>
								<?php
								if($totalStudentsApplicableDiscount>0)
								{
								?>
								<div class="cr-pay-section-divider" aria-hidden="true"></div>
								<div class="form-group cr-pay-row">
									<strong>Students eligible for discount</strong>
									<span class="cr-pay-value"><?php echo $totalStudentsApplicableDiscount; ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Discount per student</strong>
									<span class="cr-pay-value"><?php echo number_format($perStudentDiscountAmount,2); ?>%</span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Total discount</strong>
									<span class="cr-pay-value"><?php echo number_format($totalDiscountAmount,2); ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Student total after discounts</strong>
									<span class="cr-pay-value"><?php echo number_format($netPayableAmountStudent,2); ?></span>
								</div>
								<?php
								}
								?>
							</div>
							<div class="cr-pay-col">
								<h3 class="cr-pay-section-title">Supervisor charges</h3>
								<div class="form-group cr-pay-row">
									<strong>Supervisors to invoice</strong>
									<span class="cr-pay-value"><?php echo $pendingPaymentTeachers; ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Price per supervisor</strong>
									<span class="cr-pay-value"><?php echo number_format($pricePerTeacher,2); ?></span>
								</div>
								<div class="form-group cr-pay-row">
									<strong>Supervisor total (<?php echo $pendingPaymentTeachers; ?> &times; <?php echo number_format($pricePerTeacher,2); ?>)</strong>
									<span class="cr-pay-value"><?php echo number_format($pendingPaymentTeachers * $pricePerTeacher,2); ?></span>
								</div>
								<p class="small">Only supervisors paid to the school and not already included in a non-cancelled convention transaction are invoiced.</p>
							</div>
						</div>
						<div class="cr-pay-section-divider" aria-hidden="true"></div>
					<div class="form-group cr-pay-row cr-pay-total-row">
						<strong>Total to invoice</strong>
						<span class="cr-pay-value"><?php echo number_format($payableAmount,2); ?></span>
					</div>
					</div>
					
					
					
					<?php
					if($pendingPaymentStudents>0 || $pendingPaymentTeachers>0)
					{
					?>
					<div class="form-group form-btns cr-pay-actions">
						<button id="btn_online_payment" type="submit" class="btn btn-success cr-pay-btn cr-pay-btn-online" hidden>Proceed to online payment</button>
						<button id="btn_invoice" type="submit" class="btn btn-info cr-pay-btn cr-pay-btn-invoice">Request invoice from SCEE</button>
						<?php echo $this->Html->link('Cancel', ['controller'=>'conventionregistrations', 'action' => 'students'], ['class'=>'btn btn-secondary cr-pay-btn cr-pay-btn-cancel']); ?>
						<input type="hidden" name="hidd_pay_type" id="hidd_pay_type" value="" />
					</div>
					<?php
					}
					else
					{
					?>
					<div class="form-group form-btns cr-pay-note-wrap">
						<div class="clear cr-pay-good">No students or supervisors are currently eligible for invoicing.</div>
					</div>
					<div class="form-group form-btns cr-pay-actions">
						<?php echo $this->Html->link('Back to students list', ['controller'=>'conventionregistrations', 'action' => 'students'], ['class'=>'btn btn-secondary cr-pay-btn cr-pay-btn-cancel']); ?>
					</div>
					<?php
					}
					?>
				<?php echo $this->Form->end(); ?>
			</div>
			<!-- dashboard-section-3 end-->
			
		</main>
	</div>
</div>

<script type="text/javascript">
	$(document).ready(function () { //alert('ddddd');
		$('#btn_online_payment').click(function(){
			$('#hidd_pay_type').val('online');  
		});
		$('#btn_invoice').click(function(){
			$('#hidd_pay_type').val('invoice');  
		});
		
	});
</script>