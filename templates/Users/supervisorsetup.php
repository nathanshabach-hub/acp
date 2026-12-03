<section class="py-5" style="background: linear-gradient(135deg, #1c2452 0%, #0f1633 60%, #1a3a5c 100%);">
    <div class="container">
        <div class="bg-white text-dark rounded-3 p-4 p-md-5 mx-auto" style="max-width:640px;">
            <h2 class="text-dark mb-3">Supervisor Password Setup</h2>
            <?= $this->Flash->render() ?>
            <p class="text-dark">Enter the Supervisor ID and single-use setup code your school gave you. The code expires after seven days.</p>
            <?= $this->Form->create(null) ?>
            <div class="form-group mb-3">
                <label for="supervisor-id">Supervisor ID</label>
                <input id="supervisor-id" name="Supervisor[login_id]" class="form-control" maxlength="22" required autocomplete="username" placeholder="SUP-123">
            </div>
            <div class="form-group mb-3">
                <label for="supervisor-setup-code">Single-use setup code</label>
                <input id="supervisor-setup-code" name="Supervisor[code]" class="form-control" maxlength="16" required autocomplete="off">
            </div>
            <div class="form-group mb-3">
                <label for="supervisor-password">New password</label>
                <input id="supervisor-password" name="Supervisor[password]" type="password" class="form-control" minlength="6" required autocomplete="new-password">
            </div>
            <div class="form-group mb-3">
                <label for="supervisor-confirmation">Confirm password</label>
                <input id="supervisor-confirmation" name="Supervisor[confirmation]" type="password" class="form-control" minlength="6" required autocomplete="new-password">
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-secondary">Save password</button>
                <?= $this->Html->link('Back to login', ['action' => 'login'], ['class' => 'btn btn-light text-dark']) ?>
            </div>
            <?= $this->Form->end() ?>
        </div>
    </div>
</section>
