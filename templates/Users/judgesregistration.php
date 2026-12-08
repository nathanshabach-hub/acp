<?php
$this->assign('publicEntrance', 'register');
$hasConventions = !empty($conventionDD);
?>
<section class="entrance-page entrance-registration" aria-labelledby="entrance-heading">
    <div class="entrance-width entrance-grid">
        <?= $this->element('Homes/public_entrance_intro', ['entrancePage' => 'register']) ?>
        <div class="entrance-card">
            <h1 id="entrance-heading">Judge registration</h1>
            <p class="entrance-description">Create an account and choose the convention you’d like to judge.</p>
            <?= $this->Flash->render() ?>
            <?= $this->Form->create($users, ['id' => 'judgesreg_frm', 'type' => 'file']) ?>

            <div class="entrance-field">
                <label for="convention_id">Convention</label>
                <?= $this->Form->select('convention_id', $conventionDD, [
                    'id' => 'convention_id', 'empty' => 'Select a convention', 'class' => 'form-select required',
                ]) ?>
                <?php if (!$hasConventions) { ?>
                    <p class="entrance-hint">Judge registration is currently closed for all conventions.</p>
                <?php } ?>
            </div>

            <fieldset class="entrance-form-section">
                <legend>Account details</legend>
                <div class="entrance-field-pair">
                    <div class="entrance-field">
                        <label for="judge-first-name">First name</label>
                        <?= $this->Form->input('Users.first_name', [
                            'id' => 'judge-first-name', 'label' => false, 'type' => 'text',
                            'autocomplete' => 'given-name', 'div' => false, 'class' => 'form-control required',
                        ]) ?>
                    </div>
                    <div class="entrance-field">
                        <label for="judge-last-name">Surname</label>
                        <?= $this->Form->input('Users.last_name', [
                            'id' => 'judge-last-name', 'label' => false, 'type' => 'text',
                            'autocomplete' => 'family-name', 'div' => false, 'class' => 'form-control required',
                        ]) ?>
                    </div>
                </div>
                <div class="entrance-field">
                    <label for="judge-email">Email address</label>
                    <?= $this->Form->input('Users.email_address', [
                        'id' => 'judge-email', 'label' => false, 'type' => 'email',
                        'autocomplete' => 'email', 'div' => false, 'class' => 'form-control required email',
                    ]) ?>
                </div>
                <div class="entrance-field-pair">
                    <div class="entrance-field">
                        <label for="password">Password</label>
                        <?= $this->Form->input('Users.password', [
                            'id' => 'password', 'type' => 'password', 'label' => false, 'div' => false,
                            'autocomplete' => 'new-password', 'class' => 'form-control required', 'minlength' => 6,
                            'aria-describedby' => 'judge-password-hint', 'value' => '',
                        ]) ?>
                    </div>
                    <div class="entrance-field">
                        <label for="confirm_password">Confirm password</label>
                        <?= $this->Form->input('Users.confirm_password', [
                            'id' => 'confirm_password', 'type' => 'password', 'label' => false, 'div' => false,
                            'autocomplete' => 'new-password', 'class' => 'form-control required', 'value' => '',
                        ]) ?>
                    </div>
                </div>
                <p class="entrance-hint" id="judge-password-hint">Use at least 6 characters.</p>
            </fieldset>

            <fieldset class="entrance-form-section">
                <legend>Judging experience</legend>
                <div class="entrance-field">
                    <label for="judge-convention-experience">Previous convention experience</label>
                    <?= $this->Form->input('Users.previous_convention_experience', [
                        'id' => 'judge-convention-experience', 'label' => false, 'type' => 'textarea',
                        'div' => false, 'class' => 'form-control required', 'rows' => 2,
                    ]) ?>
                </div>
                <div class="entrance-field">
                    <label for="judge-other-experience">Other relevant experience</label>
                    <?= $this->Form->input('Users.non_convention_experience', [
                        'id' => 'judge-other-experience', 'label' => false, 'type' => 'textarea',
                        'div' => false, 'class' => 'form-control required', 'rows' => 2,
                    ]) ?>
                </div>
            </fieldset>

            <button type="submit" class="entrance-button"<?= $hasConventions ? '' : ' disabled' ?>>Create judge account <span aria-hidden="true">→</span></button>
            <?= $this->Form->end() ?>

            <div class="entrance-card-footer">
                Already have an account? <?= $this->Html->link('Sign in', ['action' => 'login']) ?>
            </div>
        </div>
    </div>
</section>

<script>
$(function () {
    $('#judgesreg_frm').validate({
        rules: {
            'Users[confirm_password]': { equalTo: '#password' }
        }
    });
});
</script>
