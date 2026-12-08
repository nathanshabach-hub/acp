<?php echo $this->Html->script('ajax-pagging.js'); ?>
<div class="content-wrapper admin-nametags-page admin-list-page">
    <section class="content-header">
      <h1>
       Name Tags - Sponsors
      </h1>
      <ol class="breadcrumb">
          <li><?php echo $this->Html->link('<i class="fa fa-dashboard"></i> <span>Dashboard</span> ', array('controller'=>'admins', 'action'=>'dashboard'), array('escape'=>false));?></li>
          <li class="active"> Sponsors Name Tags List </li>
      </ol>
    </section>

    <section class="content">
        <div class="box box-info admin-data-box">
            <div class="ersu_message"> <?php echo $this->Flash->render() ?></div>
            <div class="m_content admin-data-content" id="listID">
                <?php echo $this->element("Admin/Nametags/sponsors"); ?>
            </div>
            
        </div>
    </section>
</div>
