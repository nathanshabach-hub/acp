<header class="entrance-header">
    <div class="entrance-width entrance-header-inner">
        <a class="entrance-brand" href="<?= h($this->Url->build('/')) ?>">
            <?= $this->Html->image('front/main-logo-120px.png', ['alt' => '', 'width' => 56]) ?>
            <span>Student Convention<small>Accelerate Educational Ministries</small></span>
        </a>
        <nav class="entrance-navigation" aria-label="Main navigation">
            <?= $this->Html->link('Conventions', '/', $entrancePage === 'conventions' ? ['aria-current' => 'page'] : []) ?>
            <?= $this->Html->link('Judge registration', ['controller' => 'Users', 'action' => 'judgesregistration'], $entrancePage === 'register' ? ['aria-current' => 'page'] : []) ?>
            <?= $this->Html->link('Guidelines', 'https://convention.accelerateministries.com.au/guidelines/') ?>
            <?= $this->Html->link('Sign in', ['controller' => 'Users', 'action' => 'login'], [
                'class' => 'entrance-nav-signin',
            ] + ($entrancePage === 'login' ? ['aria-current' => 'page'] : [])) ?>
        </nav>
    </div>
</header>
