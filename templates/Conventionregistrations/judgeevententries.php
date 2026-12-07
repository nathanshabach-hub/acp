<?php echo $this->Html->script('ajax-pagging.js'); ?>
<style>
.jee-page { padding-top: 14px; padding-bottom: 18px; }
.jee-header {
    align-items: center;
    background: linear-gradient(135deg, #f7fbff 0%, #edf4ff 100%);
    border: 1px solid #dce8f8;
    border-radius: 14px;
    box-shadow: 0 8px 20px rgba(30,70,120,0.08);
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    justify-content: space-between;
    margin-bottom: 14px;
    padding: 14px 18px;
}
.jee-header-title {
    color: #18314f;
    font-size: 20px;
    font-weight: 700;
    margin: 0;
}
.jee-header-sub {
    color: #4a6380;
    font-size: 13px;
    margin-top: 3px;
}
.jee-card {
    background: #fff;
    border: 1px solid #dfe6ef;
    border-radius: 14px;
    box-shadow: 0 10px 24px rgba(16,42,67,0.08);
    overflow: hidden;
    padding: 0;
    width: 100%;
}
.jee-card .dataTables_wrapper { padding: 12px 14px 0; }
.jee-card .dataTables_filter input,
.jee-card .dataTables_length select {
    border: 1px solid #c9d8e8;
    border-radius: 8px;
    height: 34px;
    padding: 5px 10px;
}
.jee-card table.dataTable thead th {
    background: #eef4fb;
    color: #26415f;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.04em;
    padding: 10px 8px;
    text-transform: uppercase;
    white-space: nowrap;
}
.jee-card table.dataTable tbody td {
    border-color: #e6edf7;
    font-size: 13px;
    padding: 10px 8px;
    vertical-align: middle;
}
.jee-card table.dataTable tbody tr:nth-child(even) { background: #fbfdff; }
.jee-card table.dataTable tbody tr:hover { background: #f0f7ff; }
.jee-action-group { display: flex; flex-wrap: wrap; gap: 5px; align-items: center; }
.jee-action-group a.btn-outline-secondary {
    background: transparent !important;
    color: #6c757d !important;
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    width: auto !important;
    border: 1px solid #6c757d !important;
}
.jee-action-group a.btn-primary {
    color: #fff !important;
}
.jee-action-group a.btn-primary i {
    color: #fff !important;
}
.jee-action-group a.jee-dna-btn {
    background: transparent !important;
    color: #6c757d !important;
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    width: auto !important;
}
.jee-score-badge {
    background: #eaf4e8;
    border: 1px solid #b8dcb4;
    border-radius: 999px;
    color: #236620;
    font-size: 12px;
    font-weight: 700;
    padding: 3px 9px;
    white-space: nowrap;
}
.jee-judged-chip {
    background: #e8f3ff;
    border: 1px solid #b8d8f8;
    border-radius: 999px;
    color: #1a5294;
    font-size: 11px;
    padding: 2px 8px;
    white-space: nowrap;
}
.live-draw { margin-bottom: 18px; padding: 18px; }
.live-tools { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
.live-tools label { align-items: center; display: inline-flex; gap: 8px; margin: 0; }
.live-tools input { width: 120px; }
.live-viewport { background: #f5f9fa; border: 1px solid #d9e8e7; border-radius: 10px; max-height: 76vh; overflow: auto; }
.live-stage { margin: 0 auto; position: relative; }
.live-canvas { position: absolute; left: 0; top: 0; transform-origin: top left; }
.live-connectors { left: 0; pointer-events: none; position: absolute; top: 0; }
.live-connectors path { fill: none; stroke: #25a396; stroke-width: 2; }
.live-round-heading { color: #41656c; font-size: 13px; font-weight: 700; position: absolute; text-align: center; top: 14px; width: 250px; }
.live-match { background: #fff; border: 1px solid #b8d5d2; border-radius: 8px; box-shadow: 0 2px 6px rgba(20, 72, 68, .07); box-sizing: border-box; height: 178px; padding: 8px 10px; position: absolute; width: 250px; }
.live-match-final { border: 2px solid #148477; }
.live-match-heading { display: flex; font-size: 13px; justify-content: space-between; line-height: 18px; }
.live-match-heading span { color: #61797d; font-size: 11px; }
.live-match-time { color: #52677d; font-size: 11px; line-height: 17px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.live-player { border-top: 1px solid #edf1f5; font-size: 13px; height: 24px; line-height: 24px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.live-match form { margin-top: 5px; }
.user-portal .live-match .form-select { font-size: 12px; height: 28px; line-height: 18px; padding: 2px 28px 2px 6px; width: 100%; }
.live-match-note { color: #52677d; display: block; font-size: 11px; margin-top: 7px; }
.live-result-actions { display: flex; gap: 6px; margin-top: 5px; }
.live-result-actions .btn { font-size: 12px; line-height: 16px; padding: 4px 8px; }
.jee-entry-tools > summary { cursor: pointer; font-weight: 600; padding: 14px 18px; }
.jee-entry-tools > p { margin: 0 18px 12px; }
html[data-portal-theme="dark"] .user-portal :is(.jee-header, .jee-card) { background: #1b2c38; border-color: var(--portal-line); box-shadow: none; color: var(--portal-ink); }
html[data-portal-theme="dark"] .user-portal .jee-header-title { color: var(--portal-ink); }
html[data-portal-theme="dark"] .user-portal :is(.jee-header-sub, .live-draw .text-muted) { color: var(--portal-muted) !important; }
html[data-portal-theme="dark"] .user-portal .live-viewport { background: #111e28; border-color: var(--portal-line); }
html[data-portal-theme="dark"] .user-portal .live-match { background: #223642; border-color: #526a7c; box-shadow: none; color: var(--portal-ink); }
html[data-portal-theme="dark"] .user-portal .live-match-final { border-color: #72d6c6; }
html[data-portal-theme="dark"] .user-portal :is(.live-round-heading, .live-match-heading span, .live-match-time, .live-match-note) { color: var(--portal-muted); }
html[data-portal-theme="dark"] .user-portal .live-player { border-color: var(--portal-line); }
html[data-portal-theme="dark"] .user-portal .live-connectors path { stroke: #72d6c6; }
html[data-portal-theme="dark"] .user-portal .live-match .form-select { background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23e0e9ef' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3e%3c/svg%3e"); }
html[data-portal-theme="dark"] .user-portal .jee-card table.dataTable thead th { background: #293e4c; border-color: var(--portal-line); color: var(--portal-ink); }
html[data-portal-theme="dark"] .user-portal .jee-card table.dataTable tbody td { border-color: var(--portal-line); }
html[data-portal-theme="dark"] .user-portal .jee-card table.dataTable tbody tr:nth-child(even) { background: #1b2c38; }
html[data-portal-theme="dark"] .user-portal .jee-card table.dataTable tbody tr:hover { background: #29434e; }
</style>
<div class="container-fluid p-0">
	<div class="row">
		<?php echo $this->element('user_left_menu'); ?>
		<main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 jee-page">

			<div class="ersu_message">
				<?php echo $this->Flash->render() ?>
			</div>

			<div class="jee-header">
				<div>
					<div class="jee-header-title">Event Entries :: <?php echo $eventD->event_name; ?> (<?php echo $eventD->event_id_number; ?>)</div>
					<div class="jee-header-sub">Select an entry below to submit your judge evaluation.</div>
				</div>
				<?php echo $this->Html->link('&laquo; Back', ['controller' => 'conventionregistrations', 'action' => 'judgeevents',$convBackBtn->slug], ['escape' => false, 'class' => 'btn btn-primary']); ?>
			</div>

			<?php if ((string)$eventD->event_kind_id === 'Elimination') { ?>
				<section class="jee-card live-draw">
					<h2 class="h5">Live match draw</h2>
					<p class="text-muted">Select the winner after each match. Clear later results first if you need to change an earlier winner.</p>
					<?php if ($liveBracketError !== null) { ?>
						<div class="alert alert-warning">Results are unavailable because the draw needs administrator review: <?php echo h($liveBracketError); ?></div>
					<?php } elseif (!$liveMatches) { ?>
						<p>No knockout schedule is available for this event yet.</p>
					<?php } else { ?>
						<div class="live-tools">
							<label for="live-zoom">Zoom <input id="live-zoom" type="range" min="30" max="100" step="10" value="100"> <output id="live-zoom-value">100%</output></label>
							<button type="button" class="btn btn-outline-secondary btn-sm" data-live-move="left">Left side</button>
							<button type="button" class="btn btn-outline-secondary btn-sm" data-live-move="final">Final</button>
							<?php if ($liveLayout['third_id'] !== null) { ?>
								<button type="button" class="btn btn-outline-secondary btn-sm" data-live-move="third">Third place</button>
							<?php } ?>
							<button type="button" class="btn btn-outline-secondary btn-sm" data-live-move="right">Right side</button>
							<small class="text-muted">Scroll to explore the draw. Lines show which matches feed into the next match.</small>
							<small id="live-view-warning" role="status" hidden>Bracket zoom and position cannot be remembered in this browser.</small>
						</div>
						<div class="live-viewport" tabindex="0" aria-label="Tournament bracket; scroll to see all matches">
							<div class="live-stage" style="width: <?php echo h($liveLayout['width']); ?>px; height: <?php echo h($liveLayout['height']); ?>px;">
								<div class="live-canvas" style="width: <?php echo h($liveLayout['width']); ?>px; height: <?php echo h($liveLayout['height']); ?>px;">
									<svg class="live-connectors" width="<?php echo h($liveLayout['width']); ?>" height="<?php echo h($liveLayout['height']); ?>" aria-hidden="true">
										<?php foreach ($liveLayout['edges'] as $edge) { ?>
											<path data-from="<?php echo h($edge['from']); ?>" data-to="<?php echo h($edge['to']); ?>" d="<?php echo h($edge['path']); ?>"></path>
										<?php } ?>
									</svg>
									<?php for ($round = 1; $round < $liveLayout['rounds']; $round++) {
										$leftX = $liveLayout['left'] + ($round - 1) * $liveLayout['column_step'];
										$rightX = $liveLayout['left'] + (2 * ($liveLayout['rounds'] - 1) - ($round - 1)) * $liveLayout['column_step'];
									?>
										<div class="live-round-heading" style="left: <?php echo h($leftX); ?>px;">Round <?php echo h($round); ?></div>
										<div class="live-round-heading" style="left: <?php echo h($rightX); ?>px;">Round <?php echo h($round); ?></div>
									<?php } ?>
									<div class="live-round-heading" style="left: <?php echo h($liveLayout['nodes'][$liveLayout['final_id']]['x']); ?>px;">Final</div>
									<?php foreach ($liveLayout['nodes'] as $matchId => $position) {
										echo $this->element('Conventionregistrations/live_match_card', [
											'matchId' => $matchId, 'match' => $liveMatches[$matchId], 'position' => $position,
											'isFinal' => $matchId === $liveLayout['final_id'], 'isThird' => false,
											'liveLabels' => $liveLabels, 'liveResults' => $liveResults, 'liveRooms' => $liveRooms,
											'isEventJudgingClosed' => $isEventJudgingClosed, 'conv_reg_slug' => $conv_reg_slug, 'eventD' => $eventD,
										]);
									} ?>
									<?php if ($liveLayout['third_id'] !== null) {
										$thirdId = $liveLayout['third_id'];
										echo $this->element('Conventionregistrations/live_match_card', [
											'matchId' => $thirdId, 'match' => $liveMatches[$thirdId], 'position' => $liveLayout['third_position'],
											'isFinal' => false, 'isThird' => true, 'liveLabels' => $liveLabels,
											'liveResults' => $liveResults, 'liveRooms' => $liveRooms,
											'isEventJudgingClosed' => $isEventJudgingClosed, 'conv_reg_slug' => $conv_reg_slug, 'eventD' => $eventD,
										]);
									} ?>
								</div>
							</div>
						</div>
						<script>
						(function () {
							const viewport = document.querySelector('.live-viewport');
							const stage = viewport.querySelector('.live-stage');
							const canvas = viewport.querySelector('.live-canvas');
							const zoom = document.getElementById('live-zoom');
							const output = document.getElementById('live-zoom-value');
							const width = <?php echo (int)$liveLayout['width']; ?>;
							const height = <?php echo (int)$liveLayout['height']; ?>;
							const finalX = <?php echo (float)$liveLayout['nodes'][$liveLayout['final_id']]['x']; ?>;
							const finalY = <?php echo (float)$liveLayout['nodes'][$liveLayout['final_id']]['y']; ?>;
							const thirdY = <?php echo json_encode($liveLayout['third_position']['y'] ?? null); ?>;
							const stateKey = 'acp.live-bracket.view:' + window.location.pathname;
							const warning = document.getElementById('live-view-warning');
							let savedView = null;
							function showStorageWarning(error) {
								warning.hidden = false;
								console.warn('Unable to remember bracket view.', error);
							}
							try {
								const state = sessionStorage.getItem(stateKey);
								if (state !== null) {
									const parsed = JSON.parse(state);
									if (!parsed || !Number.isInteger(parsed.zoom) || parsed.zoom < 30 || parsed.zoom > 100 || parsed.zoom % 10 !== 0 ||
										![parsed.left, parsed.top, parsed.pageTop].every(value => Number.isFinite(value) && value >= 0)) {
										throw new Error('Invalid saved bracket view.');
									}
									savedView = parsed;
								}
							} catch (error) {
								showStorageWarning(error);
							}
							function setZoom() {
								const scale = Number(zoom.value) / 100;
								canvas.style.transform = 'scale(' + scale + ')';
								stage.style.width = (width * scale) + 'px';
								stage.style.height = (height * scale) + 'px';
								output.value = zoom.value + '%';
							}
							zoom.addEventListener('input', setZoom);
							document.querySelectorAll('[data-live-move]').forEach(function (button) {
								button.addEventListener('click', function () {
									const scale = Number(zoom.value) / 100;
									if (button.dataset.liveMove === 'final' || button.dataset.liveMove === 'third') {
										const targetY = button.dataset.liveMove === 'third' ? thirdY : finalY;
										viewport.scrollLeft = (finalX + 125) * scale - viewport.clientWidth / 2;
										viewport.scrollTop = (targetY + 89) * scale - viewport.clientHeight / 2;
									} else {
										viewport.scrollLeft = button.dataset.liveMove === 'left' ? 0 : viewport.scrollWidth;
									}
								});
							});
							document.querySelectorAll('.live-result-form').forEach(function (form) {
								form.addEventListener('submit', function () {
									try {
										sessionStorage.setItem(stateKey, JSON.stringify({
											zoom: Number(zoom.value),
											left: viewport.scrollLeft,
											top: viewport.scrollTop,
											pageTop: window.scrollY
										}));
									} catch (error) {
										showStorageWarning(error);
									}
								});
							});
							zoom.value = savedView ? savedView.zoom : Math.max(30, Math.min(100, Math.floor(viewport.clientWidth / width * 10) * 10));
							setZoom();
							if (savedView) {
								function restoreView() {
									viewport.scrollLeft = savedView.left;
									viewport.scrollTop = savedView.top;
									window.scrollTo(0, savedView.pageTop);
								}
								if (document.readyState === 'loading') {
									document.addEventListener('DOMContentLoaded', restoreView, {once: true});
								} else {
									restoreView();
								}
							} else {
								viewport.scrollTop = (finalY + 89) * (Number(zoom.value) / 100) - viewport.clientHeight / 2;
							}
						}());
						</script>
					<?php } ?>
				</section>
			<?php } ?>

			<?php if ((string)$eventD->event_kind_id === 'Elimination') { ?>
			<details class="jee-card jee-entry-tools">
				<summary>Entries and judging tools</summary>
				<p>Saving the final or third-place playoff submits the bracket placements as judge evaluations.</p>
			<?php } else { ?>
			<div class="jee-card">
			<?php } ?>
				<div class="m_content" id="listID">
					<?php echo $this->element("Conventionregistrations/judgeevententries"); ?>
				</div>
			<?php if ((string)$eventD->event_kind_id === 'Elimination') { ?>
			</details>
			<script>
			document.querySelector('.jee-entry-tools').addEventListener('toggle', function () {
				if (this.open && $.fn.dataTable.isDataTable('#group_events_table')) {
					$('#group_events_table').DataTable().columns.adjust();
				}
			});
			</script>
			<?php } else { ?>
			</div>
			<?php } ?>

		</main>
	</div>
</div>