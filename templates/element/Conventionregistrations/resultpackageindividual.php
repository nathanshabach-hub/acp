<style>
.student-result-accordion {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.student-result-item {
    border: 1px solid #dce4ef;
    border-radius: 8px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
}
.student-result-summary {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    cursor: pointer;
    background: #f8fafc;
    font-weight: 600;
    color: #1f2937;
    list-style: none;
}
.student-result-summary::-webkit-details-marker {
    display: none;
}
.student-result-summary:focus {
    outline: 2px solid #7c93b2;
    outline-offset: 2px;
}
.student-result-meta {
    display: block;
    font-size: 12px;
    color: #5b6673;
    font-weight: 500;
    margin-top: 2px;
}
.student-result-badge {
    background: #e3eefb;
    color: #21528f;
    border-radius: 999px;
    padding: 4px 8px;
    font-size: 12px;
    white-space: nowrap;
}
.student-result-body {
    padding: 12px 14px 14px;
    border-top: 1px solid #eef2f7;
}
.student-result-table {
    margin-bottom: 0;
}
.student-result-table thead > tr > th {
    background: #f4f7fb;
}
.student-result-table td {
    vertical-align: top;
}
.student-result-table .student_cp {
    display: inline-block;
    margin-top: 4px;
    color: #b45309;
    font-size: 12px;
}
</style>

<?php if (!empty($studentReports)) { ?>

    <div class="panel-body">

        <?php echo $this->Form->create(null, ['id' => 'actionFrom', 'method' => 'Post']); ?>
        <section id="no-more-tables" class="lstng-section">

            <div class="tbl-resp-listing">
                    <div class="student-result-accordion">
                        <?php foreach ($studentReports as $cntrP => $report) {
                            $student = $report['student'];
                            $studentRows = $report['rows'];
                            $stName = trim($student->first_name . ' ' . $student->middle_name . ' ' . $student->last_name);
                            $studentPlacingsCount = count($studentRows);
                            $showPrintHeader = !empty($show_header_each_page);
                        ?>
                            <?php if ($showPrintHeader && $cntrP > 0) { ?>
                                <div class="teachers-top-heading">
                                    <span><h1 style="color:#000;"><?php echo $userDetails->first_name; ?></h1></span>
                                    <br />
                                    <span>Result Package Individual - <?php echo $conventionRegD->Conventions['name']; ?> <?php echo $conventionRegD->season_year; ?></span>
                                </div>
                            <?php } ?>

                            <details class="student-result-item" <?php echo $showPrintHeader || $cntrP === 0 ? 'open' : ''; ?>>
                                <summary class="student-result-summary">
                                    <span>
                                        <strong><?php echo h($stName); ?></strong>
                                        <span class="student-result-meta">Birth Year: <?php echo h($student->birth_year); ?> | Gender: <?php echo h($student->gender); ?></span>
                                    </span>
                                    <span class="student-result-badge"><?php echo $studentPlacingsCount; ?> placings</span>
                                </summary>
                                <div class="student-result-body">
                                    <?php if ($studentPlacingsCount > 0) { ?>
                                        <table class="table table-bordered table-condensed student-result-table">
                                            <thead>
                                                <tr>
                                                    <th width="25%">Place</th>
                                                    <th width="25%">Points</th>
                                                    <th width="35%">Event</th>
                                                    <th width="15%">Print</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($studentRows as $row) { ?>
                                                    <tr>
                                                        <td data-title="Place"><?php echo h($row['place']); ?></td>
                                                        <td data-title="Points"><?php echo h($row['points']); ?></td>
                                                        <td data-title="Event"><?php echo h($row['event_name']); ?> (<?php echo h($row['event_id_number']); ?>)<?php if ($row['commandPerformance']) { ?><br><span class="student_cp">This event was nominated for a Command Performance.</span><?php } ?></td>
                                                        <td data-title="Print">
                                                            <?php if (!empty($row['slug'])) { ?>
                                                                <?php echo $this->Html->link('<i class="fa fa-print"></i>', ['controller' => 'conventionregistrations', 'action' => 'participationcertificatepdf', $row['slug']], ['escape' => false, 'class' => '', 'target' => '_blank', 'title' => 'Print Participation Certificate']); ?>
                                                            <?php } else { ?>
                                                                &nbsp;
                                                            <?php } ?>
                                                        </td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    <?php } else { ?>
                                        <div class="text-muted">No placements found for this student.</div>
                                    <?php } ?>
                                </div>
                            </details>

                            <?php } ?>
                    </div>
            </div>
        </section>

        <?php echo $this->Form->end(); ?>
    </div>

<?php } else { ?>
    <div id="listingJS" style="display: none;" class="alert alert-success alert-block fade in"></div>
    <div class="admin_no_record">No student event found.</div>
<?php } ?>
