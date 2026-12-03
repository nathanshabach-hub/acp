<?php
use Cake\ORM\TableRegistry;
$this->Transactionteachers = TableRegistry::getTableLocator()->get('Transactionteachers');
?>
<div class="admin_loader" id="loaderID"><?php echo $this->Html->image('loader_large_blue.gif');?></div>
<?php if (!$conventionregistrationteachers->isEmpty()) { ?> 
    <div class="panel-body">
        
        <?php echo $this->Form->create(null, ['id' => 'actionFrom', 'url' => ['action' => 'savesupervisorpayments'], 'method' => 'post']); ?>
        <section id="no-more-tables" class="lstng-section">
            <div class="topn">
                <!--<div class="topn_left">Ads List</div>-->
                <div class="topn_right ajshort" id="pagingLinks" align="right">
                    <?php
                        $pagingParams = $this->Paginator->params();
                        if (!empty($pagingParams)) {
                            $this->Paginator->options(array('update' => '#listID', 'url' => ['controller'=>'conventionregistrations', 'action'=>'teachers', $separator]));
                            echo $this->Paginator->counter('{{page}} of {{pages}} &nbsp;');
                            echo $this->Paginator->prev('« Prev');
                            echo $this->Paginator->numbers();
                            echo $this->Paginator->next('Next »');
                        }
                    ?>
                </div>
            </div>   

            <div class="tbl-resp-listing">
                <table class="table table-bordered table-striped table-condensed cf">
                    <thead class="cf ajshort">
                        <tr>
                            <th class="sorting_paging">Convention</th>
                            <th class="sorting_paging">Season Year</th>
                            <th class="sorting_paging">Supervisor</th>
                            <th class="sorting_paging">Payment Status</th>
                            <th class="sorting_paging">Registration Date</th>
                            <th class="action_dvv"><i class=" fa fa-gavel"></i> Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        foreach ($conventionregistrationteachers as $datarecord)
                        {
                            // to check if payment has been done for this supervisor or not
                            $condTeacherPayment = array();
                            $condTeacherPayment[] = "(Transactionteachers.conventionregistration_id = '".$datarecord->conventionregistration_id."')";
                            $condTeacherPayment[] = "(Transactionteachers.conventionregistrationteacher_id = '".$datarecord->id."')";
                            $condTeacherPayment[] = "(Transactionteachers.teacher_id = '".$datarecord->teacher_id."')";
                            
                            $checkTeacherPaymentStatus = $this->Transactionteachers->find()->where($condTeacherPayment)->first();                        
                        ?>
                            <tr>
                                <td data-title="Convention"><?php echo $datarecord->Conventions['name']; ?></td>
                                <td data-title="Season Year"><?php echo $datarecord->season_year; ?></td>
                                <td data-title="Supervisor"><?php echo $datarecord->Teachers['first_name'].' '.$datarecord->Teachers['middle_name'].' '.$datarecord->Teachers['last_name']; ?></td>
                                
                                <td class="supervisor-payment-cell" data-title="Payment Status">
                                    <div class="convention-payment-status"><strong>
                                    <?php
                                    if ($checkTeacherPaymentStatus) {
                                        if ($checkTeacherPaymentStatus->status == 0) {
                                            echo 'Failed';
                                        } elseif ($checkTeacherPaymentStatus->status == 1) {
                                            echo 'Confirmed';
                                        } elseif ($checkTeacherPaymentStatus->status == 2) {
                                            echo 'Pending';
                                        } elseif ($checkTeacherPaymentStatus->status == 3) {
                                            echo 'Invoiced';
                                        }
                                    } else {
                                        echo 'Not yet paid';
                                    }
                                    ?>
                                    </strong></div>
                                    <div class="school-payment-check">
                                        <input type="hidden" name="displayed_supervisors[]" value="<?= (int)$datarecord->id ?>">
                                        <?php if (in_array((int)$datarecord->id, $schoolPaidSupervisorIds, true)): ?>
                                            <input type="hidden" name="original_paid_to_school[]" value="<?= (int)$datarecord->id ?>">
                                        <?php endif; ?>
                                        <input type="checkbox" class="form-check-input" id="school-paid-<?= (int)$datarecord->id ?>"
                                            name="paid_to_school[]" value="<?= (int)$datarecord->id ?>"
                                            <?= in_array((int)$datarecord->id, $schoolPaidSupervisorIds, true) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="school-paid-<?= (int)$datarecord->id ?>">
                                            Paid to school <span class="visually-hidden">by <?= h(trim($datarecord->Teachers['first_name'] . ' ' . $datarecord->Teachers['last_name'])) ?></span>
                                        </label>
                                    </div>
                                </td>

                                <td data-title="Created">
                                    <?php
                                    $createdDisplay = 'N/A';

                                    if (!empty($datarecord->created) && $datarecord->created !== '0000-00-00 00:00:00') {
                                        if (is_object($datarecord->created) && method_exists($datarecord->created, 'format')) {
                                            $createdDisplay = $datarecord->created->format('M d, Y');
                                        } else {
                                            $createdTs = strtotime((string)$datarecord->created);
                                            if ($createdTs !== false && $createdTs > 0) {
                                                $createdDisplay = date('M d, Y', $createdTs);
                                            }
                                        }
                                    }

                                    echo $createdDisplay;
                                    ?>
                                </td>

                                <td data-title="Action">
                                    <?php
                                    echo $this->Html->link(
                                        '<i class="fa fa-trash-o"></i>',
                                        ['controller' => 'conventionregistrations', 'action' => 'removeteacher', $datarecord->slug],
                                        ['escape' => false, 'title' => 'Remove', 'class' => '', 'confirm' => 'Are you sure you want to remove this supervisor from this convention registration ?']
                                    );
                                    ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>
        <button type="submit" class="btn btn-primary mt-3">Save school payment status</button>
        <?php echo $this->Form->end(); ?>
    
    </div>
<?php } else { ?>
    <div id="listingJS" style="display: none;" class="alert alert-success alert-block fade in"></div>
    <div class="admin_no_record">No teacher found.</div>
<?php } ?>