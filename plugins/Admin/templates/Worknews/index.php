<?php
declare(strict_types=1);

$toOptions = fn(array $workshops) => json_encode(array_map(
    fn($uid, $name) => [$uid, $uid . ' - ' . $name],
    array_keys($workshops),
    $workshops,
));
$this->element('addScript', ['script' => JS_NAMESPACE . ".Admin.bindMoveWorknews();"]);
$additionalButtons = $this->Html->link('Abos umziehen', 'javascript:void(0);', [
    'class' => 'button move-worknews-button',
    'data-source-workshops' => $toOptions($sourceWorkshops),
    'data-target-workshops' => $toOptions($targetWorkshops),
    'data-selected-source-workshop-uid' => $selectedSourceWorkshopUid,
]);

echo $this->element('list',
    [
        'objects' => $objects,
        'heading' => 'Abos',
        'selectable' => true,
        'selectableActions' => [
            'overquota' => ['url' => '/admin/worknews/setOverquotaMultiple', 'label' => 'Over Quota', 'yesNo' => true],
        ],
        'optionalSearchForms' => [
            ['options' => ['1' => 'Over Quota: ja', '0' => 'Over Quota: nein'], 'value' => 'Worknews.overquota', 'label' => 'Over Quota'],
        ],
        'additionalButtons' => $additionalButtons,
        'fields' => [
            ['name' => 'id', 'label' => 'ID'],
            ['name' => 'email', 'type' => 'unchanged', 'label' => 'E-Mail'],
            ['name' => 'workshop.name', 'label' => 'Initiative', 'filterParam' => 'Worknews.workshop_uid'],
            ['name' => 'worknews_count', 'label' => 'Termin-Abos'],
            ['name' => 'confirm', 'label' => 'Bestätigung'],
            ['name' => 'activation_email_resent', 'type' => 'datetime', 'label' => 'Link erneut gesendet'],
            ['name' => 'created', 'type' => 'datetime', 'label' => 'erstellt'],
            ['name' => 'modified', 'type' => 'datetime', 'label' => 'geändert'],
            ['name' => 'overquota', 'label' => 'Over Quota', 'template' => 'list/worknews/overquota', 'sortable' => true, 'class' => 'center'],
        ],
    ]
    );
?>
