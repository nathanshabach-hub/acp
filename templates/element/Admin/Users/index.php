<?php echo $this->Html->script('facebox.js'); ?>
<?php echo $this->Html->css('facebox.css'); ?>
<script type="text/javascript">
    $(document).ready(function ($) {
        $('.close_image').hide();
        $('a[rel*=facebox]').facebox({
            loadingImage: '<?php echo HTTP_IMAGE ?>/loading.gif',
            closeImage: '<?php echo HTTP_IMAGE ?>/close.png'
        })
    })            
</script>
<?php
use Cake\ORM\TableRegistry;
$this->Categories = TableRegistry::getTableLocator()->get('Categories');
if (isset($keyword) && $keyword !== '') {
    $this->Paginator->options(['url' => ['?' => array_merge($this->request->getQueryParams(), ['keyword' => $keyword])]]);
}
?>
<div class="admin_loader" id="loaderID"><?php echo $this->Html->image('loader_large_blue.gif'); ?></div>
<?php if (!$users->isEmpty()) { ?> 
    <div class="panel-body admin-data-panel">
        <div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
    <?php echo $this->Form->create(null, ['id' => 'classificationForm', 'url' => ['controller' => 'users', 'action' => 'saveaccounttypes'], 'method' => 'post']); ?>
        <?php echo $this->Form->hidden('return_action', ['value' => $listAction]); ?>
        <?php echo $this->Form->hidden('keyword', ['value' => $keyword ?? '']); ?>
    <?php echo $this->Form->end(); ?>
    <?php echo $this->Form->create(null, ['id' => 'actionFrom', "method" => "Post"]); ?>
        <section id="no-more-tables" class="lstng-section admin-data-section">
            <div class="topn admin-data-topn">
                <div class="topn_left"><?php echo h($listTitle); ?></div>
                <div class="topn_right ajshort" id="pagingLinks" align="right">
                    <?php
                    echo $this->Paginator->counter(['model' => 'Users']);
                    echo $this->Paginator->prev('« Prev');
                    echo $this->Paginator->numbers();
                    echo $this->Paginator->next('Next »');
                    ?>
                </div>
            </div>   

            <p>Change account types below, then save before moving to another page.</p>
            <p><button type="submit" form="classificationForm" class="btn btn-primary">Save Account Types</button></p>
            <div class="tbl-resp-listing admin-data-table-wrap" style="overflow-x: auto;">
                <table class="table table-bordered table-striped table-condensed cf admin-data-table">
                    <thead class="cf ajshort">
                        <tr>
                            <th style="width:5%">#</th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('id', '#ID'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('customer_code', 'Customer Code'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('first_name', 'School/HSSP Name'); ?></th>
                            <th>Account Type</th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('middle_name', 'Main Contact Person'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('email_address', 'Email'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('phone', 'Telephone 1'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('created', 'Sign Up Date'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('activation_status', 'Verified'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('status', 'Status'); ?></th>
                            <th class="sorting_paging">Submitted</th>
                            <th class="action_dvv"><i class=" fa fa-gavel"></i> Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user) { ?>
                            <tr>
                                <td data-title=""><input type="checkbox" onclick="javascript:isAllSelect(this.form);" name="chkRecordId[]" value="<?php echo $user->id; ?>" /></td>
                                <td data-title="ID"><?php echo $user->id; ?></td>
                                <td data-title="Customer Code"><?php echo $user->customer_code; ?></td>
                                <td data-title="School/HSSP Name"><?php echo $user->first_name; ?></td>
                                <td data-title="Account Type">
                                    <?php if (in_array($user->school_kind, [null, 'school', 'hssp'], true)) { ?>
                                        <input type="hidden" form="classificationForm" name="original[<?php echo (int)$user->id; ?>]" value="<?php echo h($user->school_kind ?? ''); ?>">
                                        <select form="classificationForm" name="types[<?php echo (int)$user->id; ?>]" class="form-control" style="min-width: 150px;" aria-label="Account type for <?php echo h($user->first_name); ?>">
                                            <option value=""<?php echo $user->school_kind === null ? ' selected' : ''; ?>>Unclassified</option>
                                            <option value="school"<?php echo $user->school_kind === 'school' ? ' selected' : ''; ?>>School</option>
                                            <option value="hssp"<?php echo $user->school_kind === 'hssp' ? ' selected' : ''; ?>>HSSP</option>
                                        </select>
                                    <?php } else { ?>Unknown<?php } ?>
                                </td>
                                <td data-title="Main Contact Person"><?php echo $user->middle_name ? $user->middle_name : 'N/A'; ?></td>
                                <td data-title="Email Address"><?php echo $user->email_address; ?></td>
                                <td data-title="Telephone 1"><?php echo $user->phone; ?></td>
                                
                                <td data-title="Created"><?php echo $user->created->format('M d, Y'); ?></td>
                                <td data-title="Verified">
                                    <?php
                                    if($user->status != 2)
                                    {
                                        if($user->activation_status)  echo '<span class="judge-status-pill judge-status-active">Verified</span>'; else  echo '<span class="judge-status-pill judge-status-inactive">Not verified</span>';
                                    }
                                    ?>
                                </td>
                                
                                <td data-title="Status">
                                    <?php
                                    if($user->status == 0) 
                                        echo '<span class="judge-status-pill judge-status-inactive">Inactive</span>'; 
                                    else if($user->status == 1)
                                        echo '<span class="judge-status-pill judge-status-active">Active</span>';
                                    else if($user->status == 2)
                                        echo '<span class="judge-status-pill judge-status-archived">Archive</span>';
                                    ?>
                                </td>

                                <td data-title="Submitted">
                                    <?php
                                    $submitted = 0;
                                    $total = 0;
                                    if (!empty($submittedStatsBySchoolId[(int)$user->id])) {
                                        $submitted = (int)$submittedStatsBySchoolId[(int)$user->id]['submitted'];
                                        $total = (int)$submittedStatsBySchoolId[(int)$user->id]['total'];
                                    }
                                    echo $submitted . '/' . $total;
                                    ?>
                                </td>
                                
                                <td data-title="Action">
                                    <div class="admin-data-actions">
                                    <?php
                                    if($user->status == 2)
                                    {
                                        echo $this->Html->link('<i class="fa fa-retweet"></i>', ['controller' => 'users', 'action' => 'restoreuser', $user->slug, $listAction], [ 'escape' => false, 'title' => 'Restore', 'class' => 'btn btn-danger btn-xs action-list delete-list admin-data-action-btn', 'confirm' => 'Are you sure you want to restore this school?']);
                                    }
                                    else
                                    {
                                    if ($user->activation_status) {
                                        echo $this->Html->link('<i class="fa fa-unlock"></i>', ['controller' => 'users', 'action' => 'unverifyaccount', $user->slug, $listAction], ['escape' => false, 'title' => 'Mark as unverified', 'class' => 'btn btn-warning btn-xs admin-data-action-btn', 'confirm' => 'Mark this account as unverified?']);
                                    } else {
                                        echo $this->Html->link('<i class="fa fa-check-circle"></i>', ['controller' => 'users', 'action' => 'verifyaccount', $user->slug, $listAction], ['escape' => false, 'title' => 'Mark as verified', 'class' => 'btn btn-success btn-xs admin-data-action-btn', 'confirm' => 'Mark this account as verified?']);
                                    }
                                    ?>
                                    <div id="loderstatus<?php echo $user->id; ?>" class="right_action_lo"><?php echo $this->Html->image("loading.gif"); ?></div>
                                    <span class="right_acdc" id="status<?php echo $user->id; ?>">
                                        <?php
                                        if ($user->status == '1') {
                                            echo $this->Html->link('<button class="btn btn-success btn-xs"><i class="fa fa-check"></i></button>', ['controller' => 'users', 'action' => 'deactivateuser', $user->slug], [ 'escape' => false, 'title' => 'Deactivate','class'=>'deactivate admin-data-action-btn']);
                                        } else {
                                            echo $this->Html->link('<button class="btn btn-danger btn-xs"><i class="fa fa-ban"></i></button>', ['controller' => 'users', 'action' => 'activateuser', $user->slug], ['class' => "activate admin-data-action-btn", 'escape' => false, 'title' => 'Activate']);
                                        }
                                        ?>
                                    </span>

                                    <?php
                                    echo $this->Html->link('<i class="fa fa-pencil"></i>', ['controller' => 'users', 'action' => 'edit', $user->slug], [ 'escape' => false, 'title' => 'Edit', 'class' => 'btn btn-primary btn-xs admin-data-action-btn']);
                                    if (!empty($canSuperAdminImpersonate) && (int)$user->status !== 2) {
                                        echo $this->Html->link('<i class="fa fa-sign-in"></i>', ['controller' => 'users', 'action' => 'loginasuser', $user->id], [
                                            'escape' => false,
                                            'title' => 'Login As',
                                            'class' => 'btn btn-default btn-xs admin-data-action-btn',
                                            'confirm' => 'Login as this school account now?',
                                            'target' => '_blank',
                                            'rel' => 'noopener noreferrer'
                                        ]);
                                    }
                                    
                                    echo $this->Html->link('<i class="fa fa-trash-o"></i>', ['controller' => 'users', 'action' => 'archiveuser', $user->slug, $listAction], [ 'escape' => false, 'title' => 'Archive', 'class' => 'btn btn-danger btn-xs action-list delete-list admin-data-action-btn', 'confirm' => 'Are you sure you want to archive this school?']);
                                    ?>
                                    <?php
                                    }
                                    ?>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="search_frm">
            <button type="button" name="chkRecordId" onclick="checkAll(true);"  class="btn btn-info">Select All</button>
            <button type="button" name="chkRecordId" onclick="checkAll(false);" class="btn btn-info">Unselect All</button>
            <?php
            $arr = array(
                "" => "Action for selected record",
                'Activate' => "Activate",
                'Deactivate' => "Deactivate",
            );
            ?>
            <div class="list_sel"><?php echo $this->Form->input('action', ['options' => $arr, 'type' => 'select', 'label' => false, 'class' => "small form-control", 'id' => 'action']); ?></div>
            <button type="submit" class="small btn btn-success btn-cons btn-info" onclick="return ajaxActionFunction();" id="submit_action">OK</button>
        </div>
        <?php
        if (isset($keyword) && $keyword != '') {
            echo $this->Form->input('Users.keyword', ['label' => false, 'type' => 'hidden', 'value' => $keyword]);
        }
        ?>
    <?php echo $this->Form->end(); ?>
    </div>
<?php } else { ?>
    <div id="listingJS" style="display: none;" class="alert alert-success alert-block fade in"></div>
    <div class="admin_no_record">No record found.</div>
<?php } ?>