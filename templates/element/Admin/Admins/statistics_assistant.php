<section class="content dashboard-assistant" aria-labelledby="statistics-heading">
    <div class="box box-primary">
        <div class="box-header with-border">
            <h2 class="box-title" id="statistics-heading"><i class="fa fa-comment-o" aria-hidden="true"></i> Ask your convention</h2>
        </div>
        <div class="box-body">
            <p>Type a question to build a read-only report for the selected season, including placements and school/event breakdowns.</p>
            <p class="text-muted">AI plans the report; your server calculates the answer. Only approved generic question words go to Groq, never convention records.
                Named-person searches, specific dates, money amounts and record changes are not supported. Unsupported requests will be explained, not guessed.</p>
            <?= $this->Form->create(null, ['id' => 'statistics-form', 'url' => ['controller' => 'Admins', 'action' => 'askstatistics']]) ?>
                <label for="statistics-question">Your question</label>
                <div class="input-group">
                    <input type="text" name="question" id="statistics-question" class="form-control"
                           maxlength="300" required placeholder="Ask a question, e.g. How many 1st places by school?" autocomplete="off">
                    <span class="input-group-btn"><button type="submit" class="btn btn-primary" id="statistics-submit">Ask AI</button></span>
                </div>
            <?= $this->Form->end() ?>
            <details>
                <summary>Example questions</summary>
                <div class="statistics-suggestions" aria-label="Example questions">
                <?php foreach (['How many 1st places?', 'Break down 2nd places by event', 'How many students per school?', 'Show pending payments by school', 'Show submissions without evaluations by event'] as $suggestion) { ?>
                    <button type="button" class="btn btn-default btn-sm"><?= h($suggestion) ?></button>
                <?php } ?>
                </div>
            </details>
            <p id="statistics-status" role="status" aria-live="polite"></p>
            <div id="statistics-answer" hidden></div>
        </div>
    </div>
</section>
<style>
.dashboard-assistant .box { margin-bottom: 0; }
.dashboard-assistant .statistics-suggestions { display: flex; flex-wrap: wrap; gap: 8px; margin: 14px 0; }
.dashboard-assistant details { margin-top: 12px; }
.dashboard-assistant summary { cursor: pointer; color: #355b80; }
.dashboard-assistant #statistics-status { margin: 10px 0 0; }
.dashboard-assistant #statistics-answer { margin-top: 16px; }
.dashboard-assistant #statistics-answer[hidden] { display: none; }
.dashboard-assistant #statistics-answer th { width: 75%; }
</style>
<script>
$(function () {
    var form = $('#statistics-form');
    var question = $('#statistics-question');
    var submit = $('#statistics-submit');
    var status = $('#statistics-status');
    var answer = $('#statistics-answer');
    var busy = false;
    $('.statistics-suggestions button').on('click', function () {
        if (busy) { return; }
        question.val($(this).text());
        form.trigger('submit');
    });
    form.on('submit', function (event) {
        event.preventDefault();
        if (busy || !question.val().trim()) { return; }
        busy = true;
        submit.prop('disabled', true).text('Thinking...');
        answer.prop('hidden', true).empty();
        status.removeClass('text-danger').text('Planning your report and querying the selected season...');
        $.ajax({
            url: form.attr('action'),
            method: 'POST',
            data: form.serialize(),
            dataType: 'json',
            timeout: 30000
        }).done(function (result) {
            if (!Array.isArray(result.metrics)) {
                status.addClass('text-danger').text('Invalid response. Reload the page and check that you are still signed in.');
                return;
            }
            if (String(result.seasonId) !== <?= json_encode((string)$sess_admin_header_season_id) ?>) {
                status.addClass('text-danger').text('The selected season has changed. Reload the dashboard before asking again.');
                return;
            }
            $('<h3>').text(result.season).appendTo(answer);
            var table = $('<table class="table table-striped"><caption>Statistics calculated locally</caption><tbody></tbody></table>');
            result.metrics.forEach(function (metric) {
                $('<tr>').append($('<th scope="row">').text(metric.label), $('<td>').text(metric.value)).appendTo(table.find('tbody'));
            });
            table.appendTo(answer);
            if (result.report) {
                var report = $('<table class="table table-bordered table-striped"><caption>Requested breakdown</caption><thead><tr></tr></thead><tbody></tbody></table>');
                result.report.columns.forEach(function (column) {
                    $('<th scope="col">').text(column).appendTo(report.find('thead tr'));
                });
                result.report.rows.forEach(function (values) {
                    var row = $('<tr>');
                    values.forEach(function (value) { $('<td>').text(value).appendTo(row); });
                    row.appendTo(report.find('tbody'));
                });
                if (!result.report.rows.length) {
                    $('<p>').text('No matching entries for this breakdown.').appendTo(answer);
                }
                $('<div class="table-responsive">').append(report).appendTo(answer);
            }
            result.notes.forEach(function (note) { $('<p class="text-muted">').text(note).appendTo(answer); });
            $('<a>').attr('href', result.reportUrl).text('Open related report').appendTo(answer);
            answer.prop('hidden', false);
            status.text('Updated ' + new Date(result.generatedAt).toLocaleString() + '. Database results, not AI estimates.');
        }).fail(function (xhr) {
            var message = xhr.responseJSON && xhr.responseJSON.error;
            status.addClass('text-danger').text(message || 'The request failed. Check your connection, reload the page and try again.');
        }).always(function () {
            busy = false;
            submit.prop('disabled', false).text('Ask AI');
        });
    });
});
</script>
