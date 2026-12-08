<?php $this->assign('publicEntrance', 'conventions'); ?>
<section class="entrance-page entrance-home" aria-labelledby="entrance-heading">
    <div class="entrance-width entrance-grid">
        <?= $this->element('Homes/public_entrance_intro', ['entrancePage' => 'conventions']) ?>
        <div class="entrance-card">
            <p class="entrance-kicker">Convention access</p>
            <h2>Choose your convention</h2>
            <p class="entrance-description">Select your event to register or sign in with an existing account.</p>
            <?= $this->Flash->render() ?>

            <?= $this->Form->create(null, ['id' => 'home_conventions', 'type' => 'file']); ?>
            <?= $this->Form->hidden('hidd_season_id', ['id' => 'hidd_season_id', 'value' => $season_id]) ?>
            <div class="entrance-field">
                <label for="convention_id">Convention</label>
                <?= $this->Form->select('Events.convention_id', $conventionDD, [
                    'id' => 'convention_id',
                    'class' => 'form-select',
                    'empty' => 'Select a convention',
                ]); ?>
            </div>
            <p id="convention-status" class="entrance-hint" role="status"><?= empty($conventionDD) ? 'No conventions are available at the moment.' : '' ?></p>
            <div id="reg_login_buttons_box" class="entrance-convention-actions" hidden></div>
            <?= $this->Form->end() ?>

            <div class="entrance-card-footer">
                Volunteering as a judge?
                <?= $this->Html->link('Register as a judge', ['controller' => 'Users', 'action' => 'judgesregistration']) ?>
            </div>
        </div>
    </div>
</section>

<script>
$(function () {
    const form = $('#home_conventions');
    const select = form.find('#convention_id');
    const actions = form.find('#reg_login_buttons_box');
    const status = form.find('#convention-status');
    const endpoint = <?= json_encode($this->Url->build(['controller' => 'Homes', 'action' => 'chooseconvention']), JSON_HEX_TAG) ?>;
    let request;

    form.on('submit', function (event) {
        event.preventDefault();
    });
    select.on('change', function () {
        if (request) {
            request.abort();
        }
        actions.prop('hidden', true).empty();
        if (!select.val()) {
            status.text('');
            return;
        }

        const seasonId = form.find('#hidd_season_id').val();
        status.text('Loading convention options…');
        request = $.post(endpoint + '/' + encodeURIComponent(select.val()) + '/' + encodeURIComponent(seasonId))
            .done(function (result) {
                status.text('');
                actions.html(result).prop('hidden', false);
            })
            .fail(function (_, state) {
                if (state !== 'abort') {
                    status.text('Convention options could not be loaded. Please choose the convention again.');
                }
            });
    });
});
</script>
