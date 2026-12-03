<?php
$admin = $admin ?? false;
$controller = $admin ? 'conventionregistrations' : 'heartevents';
echo $this->Html->link('<i class="fa fa-cloud-download"></i>', [
    'controller' => $controller,
    'action' => $admin ? 'downloadheartdocument' : 'download',
    $record->slug,
], ['escape' => false, 'title' => 'Download document']);
if ($admin || $userDetails->user_type === 'School') {
    $url = ['controller' => $controller, 'action' => 'removedocument', $record->slug];
    if ($admin) {
        $url[] = $registrationSlug ?? null;
    }
    echo $this->Form->postLink('<i class="fa fa-trash-o"></i>', $url, [
        'escape' => false,
        'title' => 'Remove',
        'confirm' => 'Are you sure you want to remove this document?',
        'block' => true,
    ]);
}
?>
