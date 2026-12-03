<?php
$name = trim($supervisor->first_name . ' ' . $supervisor->last_name);
$loginId = 'SUP-' . $supervisor->id;
$hasPassword = !empty($supervisor->password);
?>
<div class="container-fluid p-0">
    <div class="row">
        <?= $this->element('user_left_menu') ?>
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
            <div class="dashboard-form">
                <h2 class="mb-3">Supervisor Portal Access</h2>
                <?= $this->Flash->render() ?>
                <dl class="row g-3 border rounded-3 p-3 mb-4 bg-light">
                    <div class="col-md-4">
                        <dt>Supervisor</dt>
                        <dd><?= h($name) ?></dd>
                    </div>
                    <div class="col-md-4">
                        <dt>Supervisor ID</dt>
                        <dd class="font-monospace"><?= h($loginId) ?></dd>
                    </div>
                    <div class="col-md-4">
                        <dt>Portal status</dt>
                        <dd><?= $hasPassword ? 'Password created' : 'Password setup needed' ?></dd>
                    </div>
                </dl>
                <?php if (!empty($code)): ?>
                    <div class="alert alert-info mb-4" role="status">
                        <h3 class="mb-3">Give these details privately to <?= h($name) ?></h3>
                        <p>Supervisor ID <strong class="font-monospace"><?= h($loginId) ?></strong></p>
                        <p>Single-use setup code <strong class="font-monospace"><?= h($code) ?></strong></p>
                        <p class="mb-0">Copy the code now. It is shown once and expires in seven days.</p>
                    </div>
                <?php endif; ?>
                <?php if ($eligible): ?>
                    <h3><?= $hasPassword ? 'Reset password access' : 'Create the supervisor’s first password' ?></h3>
                    <p>The supervisor enters their ID and code on the <?= $this->Html->link('Supervisor Password Setup', ['action' => 'supervisorsetup']) ?> page and chooses a password. They then select <strong>Supervisor</strong> on the login page.</p>
                    <p>A new code cancels any previous code. <?= $hasPassword ? 'Their current password works until they use the new code.' : 'Using the code activates their account.' ?></p>
                    <?= $this->Form->create(null) ?>
                    <div class="form-check mb-3">
                        <input id="confirm-supervisor-code" class="form-check-input" type="checkbox" name="confirm_issue" value="1" required>
                        <label class="form-check-label" for="confirm-supervisor-code">I will give this code privately to <?= h($name) ?>.</label>
                    </div>
                    <button class="btn btn-primary" type="submit"><?= empty($code) ? 'Issue setup code' : 'Issue a replacement code' ?></button>
                    <?= $this->Form->end() ?>
                <?php else: ?>
                    <div class="alert alert-warning">This supervisor is currently ineligible for a setup code.</div>
                <?php endif; ?>
                <div class="border-top mt-4 pt-3">
                    <?= $this->Html->link('Back to Supervisors List', ['action' => 'teachers'], ['class' => 'btn btn-secondary']) ?>
                </div>
            </div>
        </main>
    </div>
</div>
