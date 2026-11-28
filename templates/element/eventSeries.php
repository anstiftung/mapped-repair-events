<?php
declare(strict_types=1);

use Cake\I18n\Date;

/**
 * @var array<string, mixed> $seriesSettings
 * @var bool $isEditMode
 * @var \App\Model\Entity\Event $event
 * @var list<string>|null $seriesPreview
 * @var string|null $seriesError
 * @var array<string, string>|null $seriesFieldErrors
 * @var bool $hasMultipleDates
 */
if ($isEditMode) {
    return;
}
$this->Form->unlockField('series');
// same limit as in EventSeries::calculateDates()
// setting an option re-parses the value - german date format is not yet set at this point, so the value has to be restored
$this->element('addScript', ['script' => "
    var seriesEndInput = $('#series-end');
    var seriesEnd = seriesEndInput.val();
    seriesEndInput.datepicker('option', 'maxDate', '+2y').val(seriesEnd);
"]);
$weekdays = $this->Time->getWeekdays();
$seed = $event->datumstart ?? Date::now();
$settings = $seriesSettings + [
    'enabled' => false, 'rhythm' => '',
    'monthly_rules' => [],
    'start' => $seed->format('Y-m-d'), 'end' => Date::now()->addYears(1)->format('Y-m-d'),
    'excluded' => [],
];
$selectedWeekdays = $settings['weekdays'] ?? [];
$fieldErrors = $seriesFieldErrors ?? [];
$weekdayError = $fieldErrors['weekdays'] ?? null;
// required fields: error message below the field (like datumstart)
$errorOptions = static function (string $field) use ($fieldErrors): array {
    if (!isset($fieldErrors[$field])) {
        return [];
    }
    return [
        'class' => 'form-error',
        'templates' => ['inputContainer' => '<div class="input {{type}}{{required}} error">{{content}}<div class="error-message">' . h($fieldErrors[$field]) . '</div></div>'],
    ];
};
$monthlyRules = $settings['monthly_rules'];
$monthlyRule = is_array($monthlyRules) && $monthlyRules !== [] ? array_values($monthlyRules)[0] : [];
$monthlyRule = is_array($monthlyRule) ? $monthlyRule : [];
$rhythms = [
    'Monatlich' => [
        'monthly-1' => 'Jeden Monat',
        'monthly-2' => 'Jeden 2. Monat',
        'monthly-3' => 'Jeden 3. Monat (quartalsweise)',
    ],
    'Wöchentlich' => [
        'weekly-1' => 'Jede Woche',
        'weekly-2' => 'Alle 2 Wochen',
    ],
];
$rhythm = $settings['rhythm'];
$emptyOption = 'Bitte auswählen...';
$seriesEnd = (string)$settings['end'];
$seriesEndDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $seriesEnd);
if ($seriesEndDate !== false && $seriesEndDate->format('Y-m-d') === $seriesEnd) {
    $seriesEnd = $seriesEndDate->format('d.m.Y');
}
?>
<section class="event-series" data-configured="<?= $seriesSettings !== [] ? '1' : '0' ?>">
        <?= $this->Form->control('series.enabled', [
            'type' => 'checkbox',
            'label' => [
                'text' => 'Diesen Termin wiederkehrend anlegen<span class="series-enabled-restriction"' . ($hasMultipleDates ? '' : ' hidden') . '> (nur mit einem einzigen Ausgangstermin möglich)</span>',
                'escape' => false,
            ],
            'checked' => !$hasMultipleDates && !empty($settings['enabled']),
            'disabled' => $hasMultipleDates,
        ]) ?>
    <fieldset class="series-rule-fields" hidden>
        <?= $this->Form->control('series.rhythm', [
            'type' => 'select', 'data-minimum-results-for-search' => -1, 'label' => 'Wiederholung', 'value' => $rhythm,
            'options' => $rhythms, 'empty' => $emptyOption, 'required' => true,
        ] + $errorOptions('rhythm')) ?>
        <div class="series-weekly-days" hidden>
            <div class="input select required">
                <label id="series-weekdays-label">Wochentage</label>
                <div class="series-weekday-options" role="group" aria-labelledby="series-weekdays-label" aria-describedby="series-weekdays-error" aria-invalid="<?= $weekdayError !== null ? 'true' : 'false' ?>">
                    <?= $this->Form->control('series.weekdays', [
                        'type' => 'select', 'multiple' => 'checkbox', 'label' => false,
                        'options' => $weekdays, 'value' => $selectedWeekdays,
                        'templates' => ['inputContainer' => '{{content}}', 'inputContainerError' => '{{content}}{{error}}'],
                    ]) ?>
                </div>
                <div id="series-weekdays-error" class="error-message"<?= $weekdayError === null ? ' hidden' : '' ?>><?= h($weekdayError ?? '') ?></div>
            </div>
        </div>
        <div class="series-monthly-rules" hidden>
            <div class="series-monthly-rule-list">
                    <div class="series-monthly-rule">
                        <?= $this->Form->control('series.monthly_rules.0.position', [
                            'type' => 'select', 'data-minimum-results-for-search' => -1, 'label' => 'Position im Monat',
                            'options' => [1 => '1.', 2 => '2.', 3 => '3.', 4 => '4.', -1 => 'Letzter'],
                            'value' => $monthlyRule['position'] ?? '', 'empty' => $emptyOption, 'required' => true,
                        ] + $errorOptions('monthly_rules.0.position')) ?>
                        <?= $this->Form->control('series.monthly_rules.0.weekday', [
                            'type' => 'select', 'data-minimum-results-for-search' => -1, 'label' => 'Wochentag', 'options' => $weekdays,
                            'value' => $monthlyRule['weekday'] ?? '', 'empty' => $emptyOption, 'required' => true,
                        ] + $errorOptions('monthly_rules.0.weekday')) ?>
                    </div>
            </div>
        </div>
        <?= $this->Form->control('series.end', ['type' => 'text', 'class' => 'datepicker-input', 'label' => 'Wiederholen bis', 'value' => $seriesEnd, 'required' => true]) ?>
    </fieldset>
    <div class="series-preview-area" hidden>
        <div id="event-series-preview" aria-live="polite" aria-busy="false">
            <?php if ($seriesError): ?><p class="error-message"><?= h($seriesError) ?></p><?php endif; ?>
            <?php if ($seriesPreview !== null): ?>
                <?php
                $today = Date::now()->format('Y-m-d');
                $selectedPreviewDates = array_filter($seriesPreview, static fn(string $date): bool => $date >= $today && !in_array($date, $settings['excluded'], true));
                ?>
                <h3>Terminvorschau</h3>
                <p class="series-preview-description">Diese Terminserie enthält folgende <span class="series-preview-count"><?= count($selectedPreviewDates) ?></span> Termine. Du kannst vor dem Speichern einzelne Termine wegklicken.</p>
                <div class="series-preview-list">
                    <?php foreach ($seriesPreview as $date): ?>
                        <label class="series-preview-row">
                            <input type="checkbox" class="series-include-date" data-date="<?= h($date) ?>" <?= in_array($date, $selectedPreviewDates, true) ? 'checked' : '' ?>>
                            <?= h((new Date($date))->i18nFormat('EEEE, dd.MM.yyyy')) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="series-excluded-dates">
        <?php foreach ($settings['excluded'] as $date): ?>
            <?= $this->Form->hidden('series.excluded[]', ['value' => $date]) ?>
        <?php endforeach; ?>
    </div>
</section>