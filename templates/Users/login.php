<?php
$this->assign('publicEntrance', 'login');
$accountType = (string)$this->request->getData('Users.user_type', '');
$isStudent = $accountType === 'Student';
$isSupervisor = $accountType === 'Teacher_Parent';
$identityLabel = $isSupervisor ? 'Email or Supervisor ID' : 'Email address';
?>
<section class="entrance-page entrance-login" aria-labelledby="entrance-heading">
    <div class="entrance-width entrance-grid">
        <?= $this->element('Homes/public_entrance_intro', ['entrancePage' => 'login']) ?>
        <div class="entrance-card">
            <h1 id="entrance-heading">Sign in</h1>
            <p class="entrance-description">Choose your account type to continue.</p>
            <?= $this->Flash->render() ?>
            <?= $this->Form->create(null, ['id' => 'login_frm', 'type' => 'file']) ?>

            <div class="entrance-field">
                <label for="user_type">Account type</label>
                <?= $this->Form->select('Users.user_type', $loginUserTypes ?? [], [
                    'id' => 'user_type', 'class' => 'form-select required', 'empty' => 'Select account type',
                ]) ?>
            </div>

            <div class="entrance-field js-standard-fields"<?= $isStudent ? ' hidden' : '' ?>>
                <label id="login-identity-label" for="users-email-address"><?= h($identityLabel) ?></label>
                <?= $this->Form->input('Users.email_address', [
                    'id' => 'users-email-address', 'label' => false, 'type' => 'text',
                    'autocomplete' => 'username', 'div' => false,
                    'class' => 'form-control required' . ($isSupervisor ? '' : ' email'),
                ]) ?>
            </div>

            <div class="entrance-field js-student-fields"<?= $isStudent ? '' : ' hidden' ?>>
                <label for="student_code">Student ID</label>
                <?= $this->Form->input('Users.student_code', [
                    'id' => 'student_code', 'label' => false, 'type' => 'text', 'autocomplete' => 'username',
                    'div' => false, 'class' => 'form-control required', 'maxlength' => 6,
                ]) ?>
            </div>

            <div class="entrance-field">
                <div class="entrance-field-heading">
                    <label for="users-password">Password</label>
                    <span class="js-standard-fields"<?= $isStudent ? ' hidden' : '' ?>>
                        <?= $this->Html->link('Forgot password?', ['action' => 'forgotpassword']) ?>
                    </span>
                </div>
                <div class="entrance-password">
                    <?= $this->Form->input('Users.password', [
                        'id' => 'users-password', 'type' => 'password', 'label' => false, 'div' => false,
                        'class' => 'form-control required', 'autocomplete' => 'current-password', 'value' => '',
                    ]) ?>
                    <button type="button" class="entrance-password-toggle" aria-controls="users-password" hidden>Show</button>
                </div>
            </div>

            <div class="entrance-assistance js-student-fields"<?= $isStudent ? '' : ' hidden' ?>>
                <?= $this->Html->link('Set up your student password', ['action' => 'studentsetup']) ?> with a single-use code from your school. If you have forgotten your password, ask your school for a new code.
            </div>

            <div class="entrance-assistance js-supervisor-fields"<?= $isSupervisor ? '' : ' hidden' ?>>
                <?= $this->Html->link('Set up or reset your supervisor password', ['action' => 'supervisorsetup']) ?> with a setup code from your school.
            </div>

            <button type="submit" class="entrance-button">Sign in <span aria-hidden="true">→</span></button>
            <?= $this->Form->end() ?>

            <div class="entrance-card-footer">
                New judge? <?= $this->Html->link('Create a judge account', ['action' => 'judgesregistration']) ?>
            </div>
        </div>
    </div>
</section>

<script>
$(function () {
    const form = $('#login_frm');
    const role = form.find('#user_type');
    const identity = form.find('#users-email-address');
    const studentCode = form.find('#student_code');
    const password = form.find('#users-password');
    const toggle = form.find('.entrance-password-toggle');
    form.validate();

    function updateFields() {
        const isStudent = role.val() === 'Student';
        const isSupervisor = role.val() === 'Teacher_Parent';
        form.find('.js-student-fields').prop('hidden', !isStudent);
        form.find('.js-standard-fields').prop('hidden', isStudent);
        form.find('.js-supervisor-fields').prop('hidden', !isSupervisor);
        form.find('#login-identity-label').text(isSupervisor ? 'Email or Supervisor ID' : 'Email address');
        identity.prop('disabled', isStudent).toggleClass('email', !isSupervisor);
        studentCode.prop('disabled', !isStudent);
    }

    role.on('change', updateFields);
    updateFields();
    toggle.prop('hidden', false).on('click', function () {
        const isVisible = password.attr('type') === 'text';
        password.attr('type', isVisible ? 'password' : 'text');
        toggle.text(isVisible ? 'Show' : 'Hide');
    });
});
</script>
