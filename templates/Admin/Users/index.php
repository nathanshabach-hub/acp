<?php echo $this->Html->script('ajax-pagging.js?v=20260908b'); ?>
<script type="text/javascript">
    $(document).on('click', '#pagingLinks a', function (e) {
        var href = $(this).attr('href');
        if (!href) {
            return false;
        }
        e.preventDefault();
        window.location.href = href;
        return false;
    });
</script>
<div class="content-wrapper admin-schools-page admin-list-page">
    <section class="content-header">
      <h1>
         <?php echo h($listTitle); ?>
      </h1>
      <ol class="breadcrumb">
          <li><?php echo $this->Html->link('<i class="fa fa-dashboard"></i> <span>Dashboard</span> ', array('controller'=>'admins', 'action'=>'dashboard'), array('escape'=>false));?></li>
          <li class="active"><?php echo h($listTitle); ?></li>
      </ol>
    </section>

    <section class="content">
        <div class="box box-info admin-data-box">
            <div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
            <div class="admin_search admin-users-search">
                <?php echo $this->Form->create(Null, ['id'=>'adminSearch']); ?>
                    <div class="form-group align_box dtpickr_inputs">
                       <span class="hints">Search by Customer Code, School Name or Email Address</span>
                       <span class="hint">
                           <?php echo $this->Form->input('Users.keyword', ['label'=>false, 'type'=>'text', 'value' => $keyword ?? '', 'div'=>false, 'class'=>'form-control', 'placeholder'=>'Customer Code, School Name or Email Address']); ?>
                       </span>
                      
                       <div class="admin_asearch">
                            <div class="ad_s ajshort"> <?php echo $this->Form->button('Search', ['class'=>'btn btn-info admin_ajax_search', 'type'=>'button']); ?></div>
                            <div class="ad_cancel"> <?php echo $this->Html->link('Clear Search', ['controller'=>'users', 'action'=>$listAction], ['escape'=>false, 'class'=>'btn btn-default canlcel_le']);?></div>
                       </div>
                    </div>
                <?php echo $this->Form->end(); ?>
                <div class="add_new_record">
				<?php echo $this->Html->link('<i class="fa fa-plus"></i> Add School/Homeschool', ['controller'=>'users', 'action'=>'add'], ['escape'=>false, 'class'=>'btn btn-default']);?>
				
				<?php echo $this->Html->link('<i class="fa fa-download"></i> Download CSV Format', ['controller'=>'users', 'action'=>'downloadcsvformat'], ['escape'=>false, 'class'=>'btn btn-default']);?>
				<?php echo $this->Html->link('<i class="fa fa-download"></i> Export All Schools CSV', ['controller'=>'users', 'action'=>'exportschoolscsv'], ['escape'=>false, 'class'=>'btn btn-default']);?>
				
				<?php echo $this->Html->link('<i class="fa fa-upload"></i> Import CSV', ['controller'=>'users', 'action'=>'csvimport'], ['escape'=>false, 'class'=>'btn btn-default']);?>
				
				</div>
				
				 
            </div>
            <div class="m_content admin-data-content" id="listID">
                <?php echo $this->element("Admin/Users/index"); ?>
            </div>
            
        </div>
    </section>
</div>
