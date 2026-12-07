<div class="col-lg-3 col-xs-6">
    <div class="small-box bg-purple">
        <div class="inner">
            <h3>&mdash;</h3>
            <p>Live Schedule</p>
        </div>
        <div class="icon">
            <i class="fa fa-calendar" aria-hidden="true"></i>
        </div>
        <?= $this->Html->link(
            'Open <i class="fa fa-arrow-circle-right" aria-hidden="true"></i>',
            ['controller' => 'Admins', 'action' => 'liveschedule'],
            ['escape' => false, 'aria-label' => 'Open Live Schedule', 'class' => 'small-box-footer']
        ) ?>
    </div>
</div>
