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
$queryParams = (array)$this->request->getQueryParams();
$currentSchoolSort = strtoupper((string)($queryParams['school_sort'] ?? ''));
$nextSchoolSort = ($currentSchoolSort === 'ASC') ? 'DESC' : 'ASC';
$schoolSortQuery = $queryParams;
$schoolSortQuery['school_sort'] = $nextSchoolSort;
$schoolSortQuery['page'] = 1;
unset($schoolSortQuery['sort'], $schoolSortQuery['direction']);
$this->Paginator->options(['url' => ['?' => array_merge($queryParams, ['keyword' => $keyword ?? ''])]]);
?>
<div class="admin_loader" id="loaderID"><?php echo $this->Html->image('loader_large_blue.gif'); ?></div>
<?php if (!$users->isEmpty()) { ?> 
    <div class="panel-body admin-data-panel">
        <div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
    <?php echo $this->Form->create(null, ['id' => 'actionFrom', "method" => "Post"]); ?>
        <section id="no-more-tables" class="lstng-section admin-data-section">
            <div class="topn admin-data-topn">
                <div class="topn_left">Students List</div>
                <div class="topn_right ajshort" id="pagingLinks" align="right">
                    <?php
                    echo $this->Paginator->counter(['model' => 'Users']);
                    echo $this->Paginator->prev('« Prev');
                    echo $this->Paginator->numbers() ?: '<li class="active"><span aria-current="page">1</span></li>';
                    echo $this->Paginator->next('Next »');
                    ?>
                </div>
            </div>   

            <div class="tbl-resp-listing admin-data-table-wrap">
                <table class="table table-bordered table-striped table-condensed cf admin-data-table">
                    <thead class="cf ajshort">
                        <tr>
                            <th style="width:5%">#</th>
                            <th class="sorting_paging"><?php echo $this->Html->link('School', ['controller' => 'users', 'action' => 'students', '?' => $schoolSortQuery]); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('first_name', 'First Name'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('middle_name', 'Middle Name'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('last_name', 'Last Name'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('birth_year', 'Birth Year'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('gender', 'Gender'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('created', 'Sign Up Date'); ?></th>
                            <th class="sorting_paging"><?php echo $this->Paginator->sort('status', 'Status'); ?></th>
                            <th class="action_dvv"><i class=" fa fa-gavel"></i> Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user) { ?>
                            <tr>
                                <td data-title=""><input type="checkbox" onclick="javascript:isAllSelect(this.form);" name="chkRecordId[]" value="<?php echo $user->id; ?>" /></td>
                                <td data-title="School"><?php echo $user->Schools['first_name'] ?? 'N/A'; ?></td>
                                <td data-title="First Name"><?php echo $user->first_name ?: 'N/A'; ?></td>
                                <td data-title="Middle Name"><?php echo $user->middle_name ?: 'N/A'; ?></td>
                                <td data-title="Last Name"><?php echo $user->last_name ?: 'N/A'; ?></td>
                                <td data-title="Birth Year"><?php echo $user->birth_year ?: 'N/A'; ?></td>
                                <td data-title="Gender"><?php echo $user->gender ?: 'N/A'; ?></td>
                                <td data-title="Sign Up Date"><?php echo $user->created->format('M d, Y'); ?></td>
                                <td data-title="Status">
                                    <?php
                                    if($user->status == 0) echo '<span class="judge-status-pill judge-status-inactive">Inactive</span>';
                                    else if($user->status == 1) echo '<span class="judge-status-pill judge-status-active">Active</span>';
                                    else if($user->status == 2) echo '<span class="judge-status-pill judge-status-archived">Archive</span>';
                                    ?>
                                </td>
                                <td data-title="Action">
                                    <div class="admin-data-actions">
                                    <?php if($user->status == 2) {
                                        echo $this->Html->link('<i class="fa fa-retweet"></i>', ['controller' => 'users', 'action' => 'restorestudent', $user->slug], [ 'escape' => false, 'title' => 'Restore', 'class' => 'btn btn-danger btn-xs action-list delete-list admin-data-action-btn', 'confirm' => 'Are you sure you want to restore this student?']);
                                    } else { ?>
                                        <div id="loderstatus<?php echo $user->id; ?>" class="right_action_lo"><?php echo $this->Html->image("loading.gif"); ?></div>
                                        <span class="right_acdc" id="status<?php echo $user->id; ?>">
                                            <?php if ($user->status == '1') {
                                                echo $this->Html->link('<button class="btn btn-success btn-xs"><i class="fa fa-check"></i></button>', ['controller' => 'users', 'action' => 'deactivatestudent', $user->slug], [ 'escape' => false, 'title' => 'Deactivate','class'=>'deactivate admin-data-action-btn']);
                                            } else {
                                                echo $this->Html->link('<button class="btn btn-danger btn-xs"><i class="fa fa-ban"></i></button>', ['controller' => 'users', 'action' => 'activatestudent', $user->slug], ['class' => "activate admin-data-action-btn", 'escape' => false, 'title' => 'Activate']);
                                            } ?>
                                        </span>
                                        <?php echo $this->Html->link('<i class="fa fa-pencil"></i>', ['controller' => 'users', 'action' => 'editstudent', $user->slug], [ 'escape' => false, 'title' => 'Edit', 'class' => 'btn btn-primary btn-xs admin-data-action-btn']);
                                        echo $this->Html->link('<i class="fa fa-trash-o"></i>', ['controller' => 'users', 'action' => 'archivestudent', $user->slug], [ 'escape' => false, 'title' => 'Archive', 'class' => 'btn btn-danger btn-xs action-list delete-list admin-data-action-btn', 'confirm' => 'Are you sure you want to archive this student?']); ?>
                                    <?php } ?>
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
            $arr = array("" => "Action for selected record", 'Activate' => "Activate", 'Deactivate' => "Deactivate");
            ?>
            <div class="list_sel"><?php echo $this->Form->input('action', ['options' => $arr, 'type' => 'select', 'label' => false, 'class' => "small form-control", 'id' => 'action']); ?></div>
            <button type="submit" class="small btn btn-success btn-cons btn-info" onclick="return ajaxActionFunction();" id="submit_action">OK</button>
        </div>
        <?php if (isset($keyword) && $keyword != '') {
            echo $this->Form->input('Users.keyword', ['label' => false, 'type' => 'hidden', 'value' => $keyword]);
        } ?>
    <?php echo $this->Form->end(); ?>
    </div>
<?php } else { ?>
    <div id="listingJS" style="display: none;" class="alert alert-success alert-block fade in"></div>
    <div class="admin_no_record">No record found.</div>
<?php } ?>