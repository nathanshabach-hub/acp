<article class="live-match<?php echo $isFinal ? ' live-match-final' : ''; ?>"
	style="left: <?php echo h($position['x']); ?>px; top: <?php echo h($position['y']); ?>px;"
	data-match-id="<?php echo h($matchId); ?>" aria-label="<?php echo h(($isThird ? 'Third-place playoff' : ($isFinal ? 'Final' : 'Round '.$match['round'])).', match '.$match['row']['match_number']); ?>">
	<div class="live-match-heading">
		<strong><?php echo $isThird ? 'Third-place playoff' : ($isFinal ? 'Final' : 'Match '.h($match['row']['match_number'])); ?></strong>
		<?php if ($isFinal || $isThird) { ?><span>Match <?php echo h($match['row']['match_number']); ?></span><?php } ?>
	</div>
	<div class="live-match-time" title="<?php echo h(($match['row']['day'] ?: 'Day TBD').' | '.($liveRooms[(int)($match['row']['room_id'] ?? 0)] ?? 'Location TBD')); ?>">
		<?php echo h($match['row']['day'] ?: 'Day TBD'); ?>
		<?php if (!empty($match['row']['start_time'])) { echo ' '.h(date('g:i A', strtotime((string)$match['row']['start_time']))); } ?>
		<?php echo ' | '.h($liveRooms[(int)($match['row']['room_id'] ?? 0)] ?? 'Location TBD'); ?>
	</div>
	<?php foreach ($match['sides'] as $side) {
		$label = $side ? ($liveLabels[$side['key']] ?? 'Unknown participant') : ($match['bye'] ? 'Bye' : 'Awaiting result');
	?>
		<div class="live-player" title="<?php echo h($label); ?>"><?php echo h($label); ?></div>
	<?php } ?>
	<?php if ($match['bye']) { ?>
		<small class="live-match-note">Advances automatically</small>
	<?php } elseif ($isEventJudgingClosed) { ?>
		<small class="live-match-note">Judging is closed.</small>
	<?php } elseif (!$match['sides'][0] || !$match['sides'][1]) { ?>
		<small class="live-match-note"><?php echo $isThird ? 'Waiting for semifinal results.' : 'Waiting for both participants.'; ?></small>
	<?php } else { ?>
		<?php echo $this->Form->create(null, ['class' => 'live-result-form', 'url' => ['action' => 'savelivematch', $conv_reg_slug, $eventD->slug]]); ?>
		<?php echo $this->Form->hidden('match_id', ['value' => $matchId]); ?>
		<?php echo $this->Form->hidden('expected_result', ['value' => $liveResults[$matchId] ?? '']); ?>
		<?php
		$options = [];
		foreach ($match['sides'] as $side) {
			$options[$side['key']] = $liveLabels[$side['key']] ?? 'Unknown participant';
		}
		echo $this->Form->select('winner', $options, [
			'empty' => 'Select winner',
			'value' => $liveResults[$matchId] ?? '',
			'class' => 'form-select form-select-sm',
			'aria-label' => 'Winner for match '.$match['row']['match_number'],
		]);
		?>
		<div class="live-result-actions">
			<button type="submit" name="result_action" value="save" class="btn btn-primary btn-sm">Save winner</button>
			<?php if (isset($liveResults[$matchId])) { ?>
				<button type="submit" name="result_action" value="clear" class="btn btn-outline-secondary btn-sm">Clear result</button>
			<?php } ?>
		</div>
		<?php echo $this->Form->end(); ?>
	<?php } ?>
</article>
