<?php echo $this->Html->script('ajax-pagging.js?v=20260908b'); ?>
<div class="content-wrapper admin-students-page admin-list-page">
    <section class="content-header">
      <h1>
         Manage Students
      </h1>
      <ol class="breadcrumb">
          <li><?php echo $this->Html->link('<i class="fa fa-dashboard"></i> <span>Dashboard</span> ', array('controller'=>'admins', 'action'=>'dashboard'), array('escape'=>false));?></li>
          <li class="active"> Students List </li>
      </ol>
    </section>

    <section class="content">
        <div class="box box-info admin-data-box">
            <div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
            <div class="admin_search admin-users-search">
                <?php echo $this->Form->create(Null, ['id'=>'adminSearch']); ?>
                    <div class="form-group align_box dtpickr_inputs">
                       <span class="hints">Search by First Name, Middle Name, Last Name or Email Address</span>
                       <span class="hint">
                           <?php echo $this->Form->input('Users.keyword', ['label'=>false, 'type'=>'text',  'div'=>false, 'class'=>'form-control', 'placeholder'=>'Type search criteria....']); ?>
                       </span>
                      
                       <div class="admin_asearch">
                            <div class="ad_s ajshort"> <?php echo $this->Form->button('Search', ['class'=>'btn btn-info admin_ajax_search', 'type'=>'button']); ?></div>
                            <div class="ad_cancel"> <?php echo $this->Html->link('Clear Search', ['controller'=>'users', 'action'=>'students'], ['escape'=>false, 'class'=>'btn btn-default canlcel_le']);?></div>
                       </div>
                    </div>
                <?php echo $this->Form->end(); ?>
                <div class="add_new_record"><?php //echo $this->Html->link('<i class="fa fa-plus"></i> Add Student', ['controller'=>'users', 'action'=>'addstudent'], ['escape'=>false, 'class'=>'btn btn-default']);?></div>
            </div>
            <div class="m_content admin-data-content" id="listID">
                <?php echo $this->element("Admin/Users/students"); ?>
            </div>
            
        </div>
    </section>
</div>
