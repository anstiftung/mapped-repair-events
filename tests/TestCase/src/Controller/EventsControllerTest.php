<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Log\Log;
use Cake\I18n\Date;
use Cake\I18n\Time;
use Cake\I18n\DateTime;
use Cake\Core\Configure;
use App\Services\GeoService;
use App\Model\Entity\EventSeries;
use Cake\Event\EventInterface;
use Cake\TestSuite\EmailTrait;
use Cake\Controller\Controller;
use App\Test\Fixture\CategoriesFixture;
use App\Test\Mock\GeoServiceMock;
use App\Test\TestCase\AppTestCase;
use Cake\TestSuite\StringCompareTrait;
use App\Test\TestCase\Traits\LoginTrait;
use App\Test\TestCase\Traits\QueueTrait;
use Cake\TestSuite\IntegrationTestTrait;
use App\Test\TestCase\Traits\UserAssertionsTrait;
use App\Test\TestCase\Traits\LogFileAssertionsTrait;

class EventsControllerTest extends AppTestCase
{
    use LoginTrait;
    use IntegrationTestTrait;
    use UserAssertionsTrait;
    use EmailTrait;
    use StringCompareTrait;
    use LogFileAssertionsTrait;
    use QueueTrait;

    /**
     * @var array<string, mixed>
     */
    private array $newEventData;

    private bool $failSeriesSave = false;

    public function tearDown(): void
    {
        DateTime::setTestNow();
        parent::tearDown();
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event
     */
    public function controllerSpy(EventInterface $event, ?Controller $controller = null): void
    {
		parent::controllerSpy($event, $controller);
		$this->_controller->geoService = new GeoServiceMock();

        if ($this->failSeriesSave) {
            $attempt = 0;
            $this->getTableLocator()->get('Events')->getEventManager()->on('Model.beforeSave', function (EventInterface $saveEvent) use (&$attempt): void {
                $attempt++;
                if ($attempt === 2) {
                    $saveEvent->stopPropagation();
                    $saveEvent->setResult(false);
                }
            });
        }
	}

    public function loadNewEventData(): void
    {
        $this->newEventData = [
            'eventbeschreibung' => 'description',
            'datumstart' => '',
            'uhrzeitstart' => '',
            'uhrzeitend' => '',
            'veranstaltungsort' => 'Room 1',
            'strasse' => '',
            'zip' => '',
            'ort' => '',
            'author' => 'John Doe',
            'categories' => [
                '_ids' => [
                    '0' => 87
                ]
            ],
            'use_custom_coordinates' => true,
            'lat' => '',
            'lng' => '',
            'province_id' => '1',
        ];
    }

    /** @return array<string, mixed> */
    private function seriesSettings(): array
    {
        DateTime::setTestNow(new DateTime('2040-12-01'));
        return [
            'enabled' => '1', 'rhythm' => 'monthly-1',
            'monthly_rules' => [['weekday' => 'SA', 'position' => '2']],
            'end' => '31.03.2041',
        ];
    }

    /** @return array<string, mixed> */
    private function seriesEventData(): array
    {
        return [
            'eventbeschreibung' => 'Serientermin', 'workshop_uid' => 2,
            'datumstart' => '01.01.2041',
            'uhrzeitstart' => '14:00', 'uhrzeitend' => '17:00',
            'strasse' => 'Teststrasse 1', 'zip' => '10115', 'ort' => 'Berlin', 'land' => 'de',
            'use_custom_coordinates' => '1', 'lat' => '52.520008', 'lng' => '13.404954',
            'status' => APP_ON, 'categories' => ['_ids' => [CategoriesFixture::MAIN_CATEGORY_ID_ELECTRO]],
        ];
    }

    private function createSeriesThroughForm(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), 'series' => $this->seriesSettings(),
        ]);
        $this->assertResponseCode(302);
    }

    public function testSeriesEditShowsScopeWithoutRecurrenceSettings(): void
    {
        $this->createSeriesThroughForm();
        $events = $this->getTableLocator()->get('Events')->find()->where(['series_uid IS NOT' => null])->all()->toList();
        $this->assertCount(3, $events);
        $this->assertSame($events[0]->series_uid, $events[2]->series_uid);
        $series = $this->getTableLocator()->get('EventSeries')->get($events[0]->series_uid);
        $this->assertSame('monthly', $series->frequency);
        $this->assertSame(1, $series->repeat_interval);
        $this->assertSame('2041-03-31', $series->end_date?->format('Y-m-d'));
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid));
        $this->assertResponseOk();
        $this->assertResponseNotContains('class="event-series"');
        $this->assertResponseContains('<input type="hidden" name="series[scope]" value="event">');
        $this->assertResponseContains('Du bearbeitest <b>nur diesen Termin</b> der Terminserie.');
        $this->assertResponseNotContains('name="series[rhythm]"');
        $this->assertResponseNotContains('Teil einer Terminserie');

        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid) . '?scope=future_series_events');
        $this->assertResponseOk();
        $xpath = $this->getResponseXpath();
        $this->assertSame('future_series_events', $xpath->evaluate('string(//input[@name="series[scope]"]/@value)'));
        $this->assertStringContainsString('diesen und alle zukünftigen Termine der Terminserie (3 Termine)', $xpath->evaluate('string(//div[@class="event-series-edit-scope"])'));
        $this->assertResponseNotContains('nur diesen Termin');
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@id="0-datumstart" and @disabled="disabled" and not(contains(@class,"datepicker-input"))])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@type="hidden" and @name="0[datumstart]"]/following::input[@id="0-datumstart"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//input[@type="hidden" and @name="0[datumstart]"])'));

        $table = $this->getTableLocator()->get('Events');
        $singleEvent = $table->find()->where(['series_uid IS' => null, 'workshop_uid' => 2])->firstOrFail();
        $table->updateAll(['datumstart' => '2041-01-01'], ['uid' => $singleEvent->uid]);
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventEdit($singleEvent->uid));
        $this->assertResponseOk();
        $this->assertResponseNotContains('name="series[scope]"');
    }

    public function testWeeklySeriesDescriptionAppearsInMyEvents(): void
    {
        $this->loginAsOrga();
        $settings = $this->seriesSettings();
        $settings['rhythm'] = 'weekly-2';
        $settings['weekdays'] = ['WE', 'TH'];
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), 'series' => $settings,
        ]);
        $this->assertResponseCode(302);
        $this->get(Configure::read('AppConfig.htmlHelper')->urlMyEvents());
        $this->assertResponseOk();
        $this->assertResponseContains('title="Dieser Termin ist Teil einer Terminserie: jede 2. Woche (Mittwoch und Donnerstag), bis 31.03.2041"');
    }

    public function testAdminEventListShowsSeriesColumnAfterDate(): void
    {
        $this->createSeriesThroughForm();
        $this->getTableLocator()->get('Events')->updateAll(
            ['datumstart' => new Date('2041-01-01')],
            ['series_uid IS' => null],
        );
        $this->loginAsAdmin();
        $this->get('/admin/events');
        $this->assertResponseOk();
        $xpath = $this->getResponseXpath();
        $this->assertSame('Datum', trim($xpath->evaluate('string(//th[text()="TS"]/preceding-sibling::th[1])')));
        $this->assertStringContainsString('sort=datumstart', $xpath->evaluate('string(//th[text()="TS"]/preceding-sibling::th[1]/a/@href)'));
        $this->assertSame('icon', $xpath->evaluate('string(//th[text()="TS"]/@class)'));
        $this->assertSame(3.0, $xpath->evaluate('count(//td[@class="icon"]/i[contains(@class,"event-series-indicator")])'));
        $this->assertSame(3.0, $xpath->evaluate('count(//a[@data-edit-event-series and @href="javascript:void(0);" and starts-with(@data-url,"/termine/edit/")])'));
        $this->assertGreaterThan(0, $xpath->evaluate('count(//a[contains(@href,"/termine/edit/") and not(@data-edit-event-series)])'));
        $this->assertSame(3.0, $xpath->evaluate('count(//a[@class="delete-event" and @data-event-series="1"])'));
        $this->assertSame(0.0, $xpath->evaluate('count(//a[contains(@class,"delete-link")])'));
        $event = $this->getTableLocator()->get('Events')->find()->where(['series_uid IS NOT' => null])->firstOrFail();
        $this->assertSame(
            $event->datumstart->i18nFormat(Configure::read('DateFormat.de.DateLong2WithWeekday')) . ', 14:00 - 17:00 Uhr',
            trim($xpath->evaluate('string(//tr[td[@class="id"]="' . $event->uid . '"]/td[5])')),
        );
        $this->assertSame(
            'Dieser Termin ist Teil einer Terminserie: jeden Monat (2. Samstag), bis 31.03.2041',
            $xpath->evaluate('string(//td/i[contains(@class, "event-series-indicator")]/@title)'),
        );
    }

    public function testCompactSeriesForm(): void
    {
        $this->loginAsOrga();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventNew(2));
        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $xpath = $this->getResponseXpath();

        // checkbox inside date fieldset, rule fields hidden until enabled
        $this->assertSame(1.0, $xpath->evaluate('count(//fieldset[legend="Datum und Uhrzeit"]//input[@type="checkbox" and @name="series[enabled]"])'));
        $this->assertResponseContains('Diesen Termin wiederkehrend anlegen');
        $this->assertResponseContains('<span class="series-enabled-restriction" hidden> (nur mit einem einzigen Ausgangstermin möglich)</span>');
        foreach (['<fieldset class="series-rule-fields" hidden>', '<div class="series-weekly-days" hidden>', '<div class="series-monthly-rules" hidden>', '<div class="series-preview-area" hidden>'] as $hiddenElement) {
            $this->assertResponseContains($hiddenElement);
        }

        // rhythms and defaults
        $this->assertSame(3, substr_count($body, '<option value="monthly-'));
        $this->assertSame(2, substr_count($body, '<option value="weekly-'));
        foreach (['series-rhythm', 'series-monthly-rules-0-position', 'series-monthly-rules-0-weekday'] as $id) {
            $this->assertSame(1.0, $xpath->evaluate('count(//select[@id="' . $id . '" and @required]/option[@value="" and @selected and .="Bitte auswählen..."])'));
        }
        $this->assertSame(0.0, $xpath->evaluate('count(//input[@name="series[weekdays][]" and @checked])'));
        $this->assertSame(Date::now()->addYears(1)->format('d.m.Y'), $xpath->evaluate('string(//input[@name="series[end]" and contains(@class,"datepicker-input")]/@value)'));
    }

    public function testMyEventsMarksOnlySeriesOccurrences(): void
    {
        $this->createSeriesThroughForm();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlMyEvents());
        $this->assertResponseOk();
        $this->assertResponseContains('Teil einer Terminserie');
        $this->assertSame(3, substr_count((string)$this->_response->getBody(), 'class="fa fa-repeat event-series-indicator"'));
        $this->assertResponseContains(' Uhr <i class="fa fa-repeat event-series-indicator"');
        $formXpath = $this->getResponseXpath();
        $this->assertSame(3.0, $formXpath->evaluate('count(//td[contains(.," Uhr")]/i[@class="fa fa-repeat event-series-indicator" and @title="Dieser Termin ist Teil einer Terminserie: jeden Monat (2. Samstag), bis 31.03.2041" and @aria-label=@title])'));
        $this->assertSame(3.0, $formXpath->evaluate('count(//a[@class="delete-event" and @data-event-series="1"])'));
    }

    public function testSeriesPreviewDoesNotSave(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), 'series' => $this->seriesSettings() + ['preview' => '1'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Samstag, 12.01.2041');
        $this->assertResponseContains('<h3>Terminvorschau</h3>');
        $this->assertResponseContains('Diese Terminserie enthält folgende <span class="series-preview-count">3</span> Termine. Du kannst vor dem Speichern einzelne Termine wegklicken.');
        $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('EventSeries')->find()->count());
    }

    public function testSeriesPreviewLeavesPastOccurrencesUnchecked(): void
    {
        $this->loginAsOrga();
        foreach ([[], ['2041-03-09']] as $excluded) {
            $settings = $this->seriesSettings() + ['preview' => '1', 'excluded' => $excluded];
            DateTime::setTestNow(new DateTime('2041-02-09 12:00:00'));
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
                'referer' => '/', $this->seriesEventData(), 'series' => $settings,
            ]);
            $this->assertResponseOk();
            $formXpath = $this->getResponseXpath();
            $this->assertSame(3.0, $formXpath->evaluate('count(//input[@class="series-include-date"])'));
            $this->assertSame(0.0, $formXpath->evaluate('count(//input[@data-date="2041-01-12" and @checked])'));
            $this->assertSame(1.0, $formXpath->evaluate('count(//input[@data-date="2041-02-09" and @checked])'));
            $this->assertSame($excluded === [] ? 1.0 : 0.0, $formXpath->evaluate('count(//input[@data-date="2041-03-09" and @checked])'));
            $this->assertSame($excluded === [] ? '2' : '1', $formXpath->evaluate('string(//span[@class="series-preview-count"])'));
        }
    }

    public function testInvalidSeriesDoesNotPartiallySave(): void
    {
        $this->loginAsOrga();
        $data = $this->seriesEventData();
        $data['strasse'] = '';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $data, 'series' => $this->seriesSettings(),
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Bitte trage die Straße ein.');
        $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('EventSeries')->find()->count());
    }

    public function testFollowingScopeUpdatesSelectedAndLaterOccurrencesButKeepsDates(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $table->updateAll(['datumstart' => '2020-01-01'], ['uid' => $events[0]->uid]);
        $table->updateAll(['eventbeschreibung' => 'Individuelle Beschreibung'], ['uid' => $events[2]->uid]);
        $data = $this->seriesEventData();
        $data['datumstart'] = $events[1]->datumstart->addDays(1)->format('d.m.Y');
        $data['uhrzeitstart'] = '15:00';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[1]->uid), [
            'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
        ]);
        $this->assertResponseCode(302);
        foreach ($events as $index => $event) {
            $saved = $table->get($event->uid);
            $this->assertSame($index >= 1 ? '15:00:00' : '14:00:00', $saved->uhrzeitstart->format('H:i:s'));
            if ($index >= 1) {
                // date must not be changeable when editing future series events
                $this->assertSame($event->datumstart->format('Y-m-d'), $saved->datumstart->format('Y-m-d'));
            }
            $this->assertSame($event->series_uid, $saved->series_uid);
        }
        $this->assertSame('2020-01-01', $table->get($events[0]->uid)->datumstart->format('Y-m-d'));
        $this->assertSame('Individuelle Beschreibung', $table->get($events[2]->uid)->eventbeschreibung);
    }

    public function testFollowingScopeOnlyOverwritesChangedFields(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $table->updateAll(['image' => $events[1]->uid . '.jpg', 'veranstaltungsort' => 'Individueller Raum'], ['uid' => $events[1]->uid]);
        $eventsCategoriesTable = $this->getTableLocator()->get('EventsCategories');
        $eventsCategoriesTable->saveOrFail($eventsCategoriesTable->newEntity(['event_uid' => $events[2]->uid, 'category_id' => CategoriesFixture::MAIN_CATEGORY_ID_THREE_D_REPAIR]));

        // submit the rendered form with only the start time changed
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid) . '?scope=future_series_events');
        $data = $this->getRenderedFormData();
        $data[0]['uhrzeitstart'] = '15:00';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid), $data);
        $this->assertResponseCode(302);

        foreach ($events as $event) {
            $this->assertSame('15:00', $table->get($event->uid)->uhrzeitstart->format('H:i'));
        }
        $member = $table->get($events[1]->uid);
        $this->assertSame($events[1]->uid . '.jpg', $member->image);
        $this->assertSame('Individueller Raum', $member->veranstaltungsort);
        $categoryIds = array_column($table->get($events[2]->uid, contain: ['Categories'])->categories, 'id');
        sort($categoryIds);
        $this->assertSame([CategoriesFixture::MAIN_CATEGORY_ID_ELECTRO, CategoriesFixture::MAIN_CATEGORY_ID_THREE_D_REPAIR], $categoryIds);
        $categoryIds = array_column($table->get($events[1]->uid, contain: ['Categories'])->categories, 'id');
        $this->assertSame([CategoriesFixture::MAIN_CATEGORY_ID_ELECTRO], $categoryIds);
    }

    public function testFollowingScopeKeepsIndividuallyChangedTimeOfOccurrence(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $htmlHelper = Configure::read('AppConfig.htmlHelper');

        // 1. change the time of a single occurrence
        $this->get($htmlHelper->urlEventEdit($events[1]->uid) . '?scope=event');
        $data = $this->getRenderedFormData();
        $data[0]['uhrzeitstart'] = '15:00';
        $this->post($htmlHelper->urlEventEdit($events[1]->uid), $data);
        $this->assertResponseCode(302);

        // 2. change the description of this and all future occurrences
        $this->get($htmlHelper->urlEventEdit($events[0]->uid) . '?scope=future_series_events');
        $data = $this->getRenderedFormData();
        $data[0]['eventbeschreibung'] = 'Neue Beschreibung';
        $this->post($htmlHelper->urlEventEdit($events[0]->uid), $data);
        $this->assertResponseCode(302);

        foreach ($events as $index => $event) {
            $saved = $table->get($event->uid);
            $this->assertSame('Neue Beschreibung', $saved->eventbeschreibung);
            $this->assertSame($index === 1 ? '15:00' : '14:00', $saved->uhrzeitstart->format('H:i'));
        }
    }

    public function testFollowingScopeChangesCategories(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $editUrl = Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[1]->uid);
        $this->get($editUrl . '?scope=future_series_events');
        $data = $this->getRenderedFormData();
        $data[0]['categories']['_ids'] = [(string)CategoriesFixture::MAIN_CATEGORY_ID_THREE_D_REPAIR];
        $this->post($editUrl, $data);
        $this->assertResponseCode(302);
        foreach ($events as $index => $event) {
            $categoryIds = array_column($table->get($event->uid, contain: ['Categories'])->categories, 'id');
            $this->assertSame([$index >= 1 ? CategoriesFixture::MAIN_CATEGORY_ID_THREE_D_REPAIR : CategoriesFixture::MAIN_CATEGORY_ID_ELECTRO], $categoryIds, 'event ' . $index);
        }
    }

    public function testFollowingScopeTakesOverGeoDataOnlyWithChangedLocation(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        // geo data from an earlier geocoding (GeoServiceMock returns 52.520008 / 13.404954 / province 1)
        $table->updateAll(['use_custom_coordinates' => false, 'lat' => 50.1, 'lng' => 10.1, 'province_id' => 2], ['series_uid' => $events[0]->series_uid]);
        $table->updateAll(['strasse' => 'Andere Strasse 2', 'lat' => 48.1, 'lng' => 11.1, 'province_id' => 3], ['uid' => $events[1]->uid]);
        $editUrl = Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid);

        // location unchanged: geo data is not recalculated
        $this->get($editUrl . '?scope=future_series_events');
        $data = $this->getRenderedFormData();
        $data[0]['uhrzeitstart'] = '15:00';
        $this->post($editUrl, $data);
        $this->assertResponseCode(302);
        $this->assertSame([50.1, 10.1, 2], array_values($table->get($events[0]->uid)->extract(['lat', 'lng', 'province_id'])));
        $this->assertSame(['Andere Strasse 2', 48.1, 11.1, 3], array_values($table->get($events[1]->uid)->extract(['strasse', 'lat', 'lng', 'province_id'])));

        // location changed: complete location is taken over
        $this->get($editUrl . '?scope=future_series_events');
        $data = $this->getRenderedFormData();
        $data[0]['zip'] = '10117';
        $this->post($editUrl, $data);
        $this->assertResponseCode(302);
        foreach ($events as $event) {
            $this->assertSame(['Teststrasse 1', '10117', 52.520008, 13.404954, 1], array_values($table->get($event->uid)->extract(['strasse', 'zip', 'lat', 'lng', 'province_id'])));
        }
    }

    /**
     * values of the rendered event edit form (like a browser submit)
     * @return array<string|int, mixed>
     */
    private function getRenderedFormData(): array
    {
        $xpath = $this->getResponseXpath();
        $pairs = [];
        foreach ($xpath->query('//form[@id="eventEditForm"]//*[@name and not(@disabled)]') ?: [] as $element) {
            if (!$element instanceof \DOMElement || $element->tagName === 'button') {
                continue;
            }
            if (in_array($element->getAttribute('type'), ['checkbox', 'radio'], true) && !$element->hasAttribute('checked')) {
                continue;
            }
            $value = match ($element->tagName) {
                'select' => $xpath->evaluate('string(.//option[@selected]/@value)', $element),
                'textarea' => $element->textContent,
                default => $element->getAttribute('value'),
            };
            $pairs[] = urlencode($element->getAttribute('name')) . '=' . urlencode((string)$value);
        }
        parse_str(implode('&', $pairs), $data);
        return $data;
    }

    public function testFollowingScopeCopiesImageForEachOccurrence(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $htmlHelper = Configure::read('AppConfig.htmlHelper');
        $methods = ['getOriginalImage', 'getThumbs50Image', 'getThumbs100Image', 'getThumbs150Image', 'getThumbs300Image'];
        $files = [];
        foreach ($events as $event) {
            foreach ($methods as $method) {
                $files[] = WWW_ROOT . ltrim($htmlHelper->$method($event->uid . '.jpg', 'events'), '/');
            }
        }
        foreach ($files as $file) {
            if (file_exists($file)) {
                $this->markTestSkipped('Existing image file must not be overwritten: ' . $file);
            }
        }
        try {
            foreach ($methods as $method) {
                file_put_contents(WWW_ROOT . ltrim($htmlHelper->$method($events[1]->uid . '.jpg', 'events'), '/'), $method);
            }
            $data = $this->seriesEventData();
            $data['datumstart'] = $events[1]->datumstart->format('d.m.Y');
            $data['image'] = $events[1]->uid . '.jpg?123';
            $this->post($htmlHelper->urlEventEdit($events[1]->uid), [
                'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
            ]);
            $this->assertResponseCode(302);
            $this->assertNull($table->get($events[0]->uid)->image);
            $this->assertSame($events[1]->uid . '.jpg?123', $table->get($events[1]->uid)->image);
            $saved = $table->get($events[2]->uid);
            $this->assertMatchesRegularExpression('/^' . $events[2]->uid . '\.jpg\?\d+$/', $saved->image);
            foreach ($methods as $method) {
                $this->assertSame($method, file_get_contents(WWW_ROOT . ltrim($htmlHelper->$method($events[2]->uid . '.jpg', 'events'), '/')));
            }
            $this->assertFileDoesNotExist(WWW_ROOT . ltrim($htmlHelper->getOriginalImage($events[0]->uid . '.jpg', 'events'), '/'));
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }

    public function testRemovedImageIsDeletedOnSaveForSingleAndFollowingScope(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        /** @var \App\Model\Table\EventsTable $table */
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $files = [];
        foreach ($events as $event) {
            $files[$event->uid] = $table->getImageFiles($event->uid . '.jpg');
            foreach ($files[$event->uid] as $file) {
                if (file_exists($file)) {
                    $this->markTestSkipped('Existing image file must not be overwritten: ' . $file);
                }
            }
        }
        try {
            foreach ($events as $event) {
                $table->updateAll(['image' => $event->uid . '.jpg?123'], ['uid' => $event->uid]);
                foreach ($files[$event->uid] as $file) {
                    file_put_contents($file, 'image');
                }
            }
            // image of another event (shared reference) must not be deleted
            $table->updateAll(['image' => $events[0]->uid . '.jpg?123'], ['uid' => $events[2]->uid]);

            $data = $this->seriesEventData();
            $data['datumstart'] = $events[0]->datumstart->format('d.m.Y');
            $data['image'] = '';
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid), [
                'referer' => '/', $data, 'series' => ['scope' => 'event'],
            ]);
            $this->assertResponseCode(302);
            $this->assertEmpty($table->get($events[0]->uid)->image);
            foreach ($files[$events[0]->uid] as $file) {
                $this->assertFileDoesNotExist($file);
            }
            $this->assertSame($events[1]->uid . '.jpg?123', $table->get($events[1]->uid)->image);
            foreach ($files[$events[1]->uid] as $file) {
                $this->assertFileExists($file);
            }

            $data['datumstart'] = $events[1]->datumstart->format('d.m.Y');
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[1]->uid), [
                'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
            ]);
            $this->assertResponseCode(302);
            foreach ([1, 2] as $index) {
                $this->assertEmpty($table->get($events[$index]->uid)->image);
            }
            foreach ($files[$events[1]->uid] as $file) {
                $this->assertFileDoesNotExist($file);
            }
            foreach ($files[$events[2]->uid] as $file) {
                $this->assertFileExists($file);
            }
        } finally {
            foreach (array_merge(...array_values($files)) as $file) {
                @unlink($file);
            }
        }
    }

    public function testSeriesCreatedFromDuplicatedEventGetsOwnImageForEachOccurrence(): void
    {
        /** @var \App\Model\Table\EventsTable $table */
        $table = $this->getTableLocator()->get('Events');
        $sourceFiles = $table->getImageFiles('6.jpg');
        foreach ($sourceFiles as $file) {
            if (file_exists($file)) {
                $this->markTestSkipped('Existing image file must not be overwritten: ' . $file);
            }
        }
        $files = $sourceFiles;
        try {
            foreach ($sourceFiles as $file) {
                file_put_contents($file, 'image');
            }
            $this->loginAsOrga();
            $data = $this->seriesEventData();
            $data['image'] = '6.jpg?123';
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
                'referer' => '/', $data, 'series' => $this->seriesSettings(),
            ]);
            $this->assertResponseCode(302);
            $events = $table->find()->where(['series_uid IS NOT' => null])->all()->toList();
            $this->assertCount(3, $events);
            foreach ($events as $event) {
                $this->assertMatchesRegularExpression('/^' . $event->uid . '\.jpg\?\d+$/', (string)$event->image);
                $files = array_merge($files, $table->getImageFiles($event->image));
                foreach ($table->getImageFiles($event->image) as $file) {
                    $this->assertFileExists($file);
                }
            }
            foreach ($sourceFiles as $file) {
                $this->assertFileExists($file);
            }
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }
    }

    public function testFollowingScopeSkipsPastAndDeletedOccurrences(): void
    {
        $this->createSeriesThroughForm();
        $this->loginAsAdmin();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $deleted = $table->find()->where(['series_uid IS' => null])->firstOrFail();
        $table->updateAll(['datumstart' => '2020-01-01'], ['uid' => $events[0]->uid]);
        $table->updateAll([
            'series_uid' => $events[0]->series_uid,
            'workshop_uid' => $events[0]->workshop_uid,
            'datumstart' => '2041-04-01',
            'uhrzeitstart' => '14:00:00',
            'status' => APP_DELETED,
        ], ['uid' => $deleted->uid]);
        $data = $this->seriesEventData();
        $data['datumstart'] = $events[1]->datumstart->format('d.m.Y');
        $data['uhrzeitstart'] = '15:00';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[1]->uid), [
            'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
        ]);
        $this->assertResponseCode(302);
        $this->assertSame('14:00:00', $table->get($events[0]->uid)->uhrzeitstart->format('H:i:s'));
        $this->assertSame('15:00:00', $table->get($events[1]->uid)->uhrzeitstart->format('H:i:s'));
        $this->assertSame('15:00:00', $table->get($events[2]->uid)->uhrzeitstart->format('H:i:s'));
        $this->assertSame('14:00:00', $table->get($deleted->uid)->uhrzeitstart->format('H:i:s'));
    }

    public function testFollowingScopeRollsBackIfALaterOccurrenceCannotBeSaved(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $this->failSeriesSave = true;
        $data = $this->seriesEventData();
        $data['datumstart'] = $events[0]->datumstart->format('d.m.Y');
        $data['uhrzeitstart'] = '15:00';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid), [
            'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Es wurde kein Termin gespeichert.');
        foreach ($events as $event) {
            $this->assertSame('14:00:00', $table->get($event->uid)->uhrzeitstart->format('H:i:s'));
        }
    }

    public function testSeriesSaveFailureRollsBackEverything(): void
    {
        $this->loginAsOrga();
        $this->failSeriesSave = true;
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), 'series' => $this->seriesSettings(),
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Es wurde kein Termin gespeichert.');
        $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        $this->assertSame(0, $this->getTableLocator()->get('EventSeries')->find()->count());
    }

    public function testExcludedOccurrenceIsNotPublished(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(),
            'series' => $this->seriesSettings() + ['excluded' => ['2041-02-09']],
        ]);
        $this->assertResponseCode(302);
        $events = $this->getTableLocator()->get('Events');
        $this->assertSame(2, $events->find()->where(['series_uid IS NOT' => null, 'status' => APP_ON])->count());
        $this->assertSame(1, $events->find()->where(['series_uid IS NOT' => null, 'status' => APP_DELETED])->count());
    }

    public function testSubmittedRuleChangeDoesNotRegenerateSeries(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $series = $this->getTableLocator()->get('EventSeries');
        $originalSeries = $series->get($events[1]->series_uid)->toArray();
        $data = $this->seriesEventData();
        $data['datumstart'] = '15.02.2041';
        $data['uhrzeitstart'] = '15:00';
        $data['series_uid'] = 'changed';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[1]->uid) . '?scope=future_series_events', [
            'referer' => '/', $data, 'series' => [
                'enabled' => '1', 'scope' => 'event', 'rhythm' => 'weekly-1', 'end' => '31.12.2042', 'preview' => '1',
            ],
        ]);
        $this->assertResponseCode(302);
        foreach ($events as $index => $event) {
            $saved = $table->get($event->uid);
            $this->assertSame($index === 1 ? '15:00:00' : '14:00:00', $saved->uhrzeitstart->format('H:i:s'));
            $this->assertSame($index === 1 ? '2041-02-15' : $event->datumstart->format('Y-m-d'), $saved->datumstart->format('Y-m-d'));
            $this->assertSame($event->series_uid, $saved->series_uid);
        }
        $this->assertSame(1, $series->find()->count());
        $this->assertEquals($originalSeries, $series->get($events[1]->series_uid)->toArray());
        $this->assertSame(3, $table->find()->where(['series_uid IS NOT' => null])->count());
    }

    public function testEditedOccurrenceSendsOnlySingleEventNotification(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        foreach ($events as $index => $event) {
            $table->updateAll(['datumstart' => Date::now()->addDays($index + 1)], ['uid' => $event->uid]);
        }
        $data = $this->seriesEventData();
        $data['datumstart'] = Date::now()->addDays(1)->format('d.m.Y');
        $data['uhrzeitstart'] = '15:00';
        $data['renotify'] = '1';
        // without scope only the selected event is edited
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid), [
            'referer' => '/', $data,
        ]);
        $this->assertResponseCode(302);
        $this->runAndAssertQueue();
        $this->assertMailCount(1);
        $this->assertMailSentToAt(0, 'worknews-test@mailinator.com');
        $this->assertMailContainsAt(0, 'hat folgende Veranstaltung geändert');
        $this->assertMailContainsAt(0, '15:00');
        $this->assertSame('14:00:00', $table->get($events[1]->uid)->uhrzeitstart->format('H:i:s'));
        $this->assertSame('14:00:00', $table->get($events[2]->uid)->uhrzeitstart->format('H:i:s'));
    }

    /**
     * @return list<\App\Model\Entity\Event>
     */
    private function createSeriesWithDatesInDays(int ...$days): array
    {
        $this->createSeriesThroughForm();
        // dates are relative to today: real now is needed for the mail queue too
        DateTime::setTestNow();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        foreach ($events as $index => $event) {
            $table->updateAll(['datumstart' => Date::now()->addDays($days[$index])], ['uid' => $event->uid]);
        }
        /** @var list<\App\Model\Entity\Event> $events */
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        return $events;
    }

    private function formatMailDate(Date $date): string
    {
        return (string) $date->i18nFormat(Configure::read('DateFormat.de.DateLong2WithWeekday'));
    }

    public function testDeleteAllSeriesOccurrencesSendsEventDeletedMailForOnlineEventsWithinSevenDays(): void
    {
        $events = $this->createSeriesWithDatesInDays(1, 3, 20);
        $this->getTableLocator()->get('Events')->updateAll(['status' => APP_OFF], ['uid' => $events[1]->uid]);
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($events[0]->uid), ['scope' => 'future_series_events']);
        $this->assertResponseCode(302);
        $this->runAndAssertQueue();
        $this->assertMailCount(1);
        $this->assertMailSentToAt(0, 'worknews-test@mailinator.com');
        $this->assertMailSubjectContainsAt(0, 'Veranstaltung gelöscht');
        $this->assertMailContainsAt(0, 'Die von dir abonnierte Initiative <b>Test Workshop</b> hat folgende Veranstaltung gelöscht: <b>' . $this->formatMailDate($events[0]->datumstart) . '</b>');
    }

    public function testEditFutureSeriesEventsSendsEventChangedMailPerEventWithinSevenDays(): void
    {
        $events = $this->createSeriesWithDatesInDays(1, 3, 20);
        $data = $this->seriesEventData();
        $data['datumstart'] = $events[0]->datumstart->format('d.m.Y');
        $data['uhrzeitstart'] = '15:00';
        $data['renotify'] = '1';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventEdit($events[0]->uid), [
            'referer' => '/', $data, 'series' => ['scope' => 'future_series_events'],
        ]);
        $this->assertResponseCode(302);
        $this->runAndAssertQueue();
        $this->assertMailCount(2);
        foreach ([0, 1] as $index) {
            $this->assertMailSubjectContainsAt($index, 'Veranstaltung geändert: Test Workshop');
            $this->assertMailContainsAt($index, 'hat folgende Veranstaltung geändert: <b>' . $this->formatMailDate($events[$index]->datumstart) . '</b>');
            $this->assertMailContainsAt($index, '15:00');
        }
    }

    public function testUncheckedRecurrencePreservesManualMultiDateCreation(): void
    {
        $this->loginAsOrga();
        $settings = $this->seriesSettings();
        $settings['enabled'] = '0';
        $settings['end'] = '';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), ['datumstart' => '02.01.2041'], 'series' => $settings,
        ]);
        $this->assertResponseCode(302);
        $table = $this->getTableLocator()->get('Events');
        $this->assertSame(5, $table->find()->count());
        $this->assertSame(0, $table->find()->where(['series_uid IS NOT' => null])->count());
    }

    public function testAdditionalManualDatesAreKeptWhenRepeating(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), ['datumstart' => '10.02.2041', 'uhrzeitstart' => '12:00'],
            'series' => $this->seriesSettings(),
        ]);
        $this->assertResponseCode(302);
        $table = $this->getTableLocator()->get('Events');
        $this->assertSame(3, $table->find()->where(['series_uid IS NOT' => null])->count());
        $manual = $table->find()->where(['datumstart' => '2041-02-10', 'series_uid IS' => null])->firstOrFail();
        $this->assertSame('12:00:00', $manual->uhrzeitstart->format('H:i:s'));
    }

    public function testSeriesEndIsRequired(): void
    {
        $this->loginAsOrga();
        $settings = $this->seriesSettings();
        $settings['end'] = '';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), 'series' => $settings,
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('gültiges Start- und Enddatum');
        $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
    }

    public function testInvalidSeriesPreservesAdditionalManualDates(): void
    {
        $this->loginAsOrga();
        $settings = $this->seriesSettings();
        $settings['end'] = '';
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/', $this->seriesEventData(), ['datumstart' => '10.02.2041', 'uhrzeitstart' => '12:00'], 'series' => $settings,
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('10.02.2041');
        $this->assertResponseContains('name="1[uhrzeitstart]"');
        $this->assertResponseRegExp('/<input(?=[^>]*type="checkbox")(?=[^>]*name="series\[enabled\]")(?=[^>]*disabled="disabled")[^>]*>/');
        $this->assertResponseContains('<span class="series-enabled-restriction"> (nur mit einem einzigen Ausgangstermin möglich)</span>');
        $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
    }

    public function testSeriesDateCannotBeOmitted(): void
    {
        $this->loginAsOrga();
        $data = $this->seriesEventData();
        $data['datumstart'] = '';
        foreach ([[], ['preview' => '1']] as $preview) {
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
                'referer' => '/', $data, 'series' => $this->seriesSettings() + $preview,
            ]);
            $this->assertResponseOk();
            $formXpath = $this->getResponseXpath();
            $this->assertSame(1.0, $formXpath->evaluate('count(//input[@id="0-datumstart"]/following-sibling::*[contains(@class,"error-message") and contains(.,"Bitte trage ein Datum ein.")])'));
            $this->assertSame(0.0, $formXpath->evaluate('count(//*[@id="event-series-preview"]//*[contains(@class,"error-message")])'));
            $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        }
    }

    public function testSeriesWeekdaysErrorAppearsBelowCheckboxes(): void
    {
        $this->loginAsOrga();
        foreach ([[], ['preview' => '1']] as $preview) {
            $settings = array_replace($this->seriesSettings(), ['rhythm' => 'weekly-1', 'weekdays' => []], $preview);
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
                'referer' => '/', $this->seriesEventData(), 'series' => $settings,
            ]);
            $this->assertResponseOk();
            $formXpath = $this->getResponseXpath();
            $this->assertSame(1.0, $formXpath->evaluate('count(//*[@id="series-weekdays-error" and not(@hidden) and contains(.,"' . EventSeries::ERROR_WEEKDAYS_REQUIRED . '")]/preceding-sibling::div[contains(@class,"series-weekday-options") and @aria-invalid="true"])'));
            $this->assertSame(0.0, $formXpath->evaluate('count(//*[@id="event-series-preview"]//*[contains(@class,"error-message")])'));
            $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        }
    }

    public function testSeriesRequiredFieldErrorsAppearBelowFields(): void
    {
        $this->loginAsOrga();
        $cases = [
            [['rhythm' => ''], ['series-rhythm' => EventSeries::ERROR_RHYTHM_REQUIRED]],
            [['monthly_rules' => [['position' => '', 'weekday' => '']]], [
                'series-monthly-rules-0-position' => EventSeries::ERROR_MONTHLY_POSITION_REQUIRED,
                'series-monthly-rules-0-weekday' => EventSeries::ERROR_MONTHLY_WEEKDAY_REQUIRED,
            ]],
        ];
        foreach ($cases as [$emptySettings, $expectedErrors]) {
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
                'referer' => '/', $this->seriesEventData(), 'series' => array_replace($this->seriesSettings(), $emptySettings),
            ]);
            $this->assertResponseOk();
            $xpath = $this->getResponseXpath();
            foreach ($expectedErrors as $id => $message) {
                $this->assertSame(1.0, $xpath->evaluate('count(//div[contains(@class,"input") and contains(@class,"error")][select[@id="' . $id . '"]]/div[@class="error-message" and .="' . $message . '"])'));
            }
            $this->assertSame(0.0, $xpath->evaluate('count(//*[@id="event-series-preview"]//*[contains(@class,"error-message")])'));
            $this->assertSame(3, $this->getTableLocator()->get('Events')->find()->count());
        }
    }

    public function testSeriesDeleteViaGetIsNotAllowed(): void
    {
        $this->executeLogFileAssertions = false;
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $event = $table->find()->where(['series_uid IS NOT' => null])->firstOrFail();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventDelete($event->uid));
        $this->assertResponseCode(405);
        $this->assertEquals(APP_ON, $table->get($event->uid)->status);
    }

    public function testDeleteEventViaGetIsNotAllowed(): void
    {
        $this->executeLogFileAssertions = false;
        $this->loginAsOrga();
        $table = $this->getTableLocator()->get('Events');
        $statusBefore = $table->get(6)->status;
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventDelete(6));
        $this->assertResponseCode(405);
        $this->assertEquals($statusBefore, $table->get(6)->status);
    }

    public function testDeleteEventViaPost(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete(6));
        $this->assertRedirect();
        $this->assertEquals(APP_DELETED, $this->getTableLocator()->get('Events')->get(6)->status);
    }

    public function testMyEventsKeepsWorkshopOpenAfterEditAndDelete(): void
    {
        $this->createSeriesThroughForm();
        $htmlHelper = Configure::read('AppConfig.htmlHelper');
        $table = $this->getTableLocator()->get('Events');
        $event = $table->find()->where(['series_uid IS NOT' => null])->firstOrFail();
        $refererParams = '?refererParams=workshop-uid%3D' . $event->workshop_uid;

        // without refererParams the first workshop is opened
        $this->get($htmlHelper->urlMyEvents());
        $this->assertResponseContains("openToggleLinkByIdAndScrollToElement('workshop-uid-");
        $this->get($htmlHelper->urlMyEvents() . $refererParams);
        $this->assertResponseContains("openToggleLinkByIdAndScrollToElement('workshop-uid-" . $event->workshop_uid . "')");
        $xpath = $this->getResponseXpath();
        // links opening a popup: url only in data-url (ctrl-click must not open it)
        $this->assertSame(1.0, $xpath->evaluate('count(//a[@data-edit-event-series and @href="javascript:void(0);" and @data-url="' . $htmlHelper->urlEventEdit($event->uid) . $refererParams . '"])'));
        $this->assertSame(1.0, $xpath->evaluate('count(//a[contains(@class,"delete-event") and @href="javascript:void(0);" and @data-url="' . $htmlHelper->urlEventDelete($event->uid) . $refererParams . '"])'));

        // edit: referer (save / cancel) contains refererParams
        $this->configRequest(['headers' => ['Referer' => $htmlHelper->urlMyEvents()]]);
        $this->get($htmlHelper->urlEventEdit($event->uid, 'workshop-uid=' . $event->workshop_uid));
        $this->assertSame($htmlHelper->urlMyEvents() . $refererParams, $this->getResponseXpath()->evaluate('string(//input[@name="referer"]/@value)'));

        // delete: redirect contains refererParams
        $this->configRequest(['headers' => ['Referer' => $htmlHelper->urlMyEvents()]]);
        $this->post($htmlHelper->urlEventDelete($event->uid, 'workshop-uid=' . $event->workshop_uid), ['scope' => 'single']);
        $this->assertRedirect($htmlHelper->urlMyEvents() . $refererParams);
    }

    private function getResponseXpath(): \DOMXPath
    {
        $document = new \DOMDocument();
        $document->loadHTML((string)$this->_response->getBody(), LIBXML_NOERROR | LIBXML_NOWARNING);
        return new \DOMXPath($document);
    }

    public function testSeriesDeleteRequiresExplicitValidScope(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $event = $table->find()->where(['series_uid IS NOT' => null])->firstOrFail();
        foreach ([[], ['scope' => 'invalid'], ['scope' => ['all']]] as $data) {
            $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($event->uid), $data + ['referer' => Configure::read('AppConfig.htmlHelper')->urlMyEvents()]);
            $this->assertRedirect(Configure::read('AppConfig.htmlHelper')->urlMyEvents());
            $this->assertSame(3, $table->find()->where(['series_uid IS NOT' => null, 'status' => APP_ON])->count());
        }
    }

    public function testDeleteOnlySelectedSeriesOccurrence(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($events[1]->uid), ['scope' => 'single', 'referer' => '/admin/events/index']);
        $this->assertRedirect('/admin/events/index');
        $this->assertFlashMessage('Der Termin wurde erfolgreich gelöscht.');
        foreach ($events as $index => $event) {
            $this->assertEquals($index === 1 ? APP_DELETED : APP_ON, $table->get($event->uid)->status);
        }
    }

    public function testDeleteFutureOccurrencesKeepsEarlierEventsAndSeries(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $series = $this->getTableLocator()->get('EventSeries')->get($events[0]->series_uid)->toArray();
        $table->updateAll(['datumstart' => '2020-01-01'], ['uid' => $events[0]->uid]);
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($events[1]->uid), ['scope' => 'future_series_events']);
        $this->assertResponseCode(302);
        $this->assertFlashMessage('2 Termine erfolgreich gelöscht.');
        $this->assertEquals(APP_ON, $table->get($events[0]->uid)->status);
        foreach ([1, 2] as $index) {
            $deletedEvent = $table->get($events[$index]->uid);
            $this->assertEquals(APP_DELETED, $deletedEvent->status);
            $this->assertSame($events[$index]->series_uid, $deletedEvent->series_uid);
        }
        $this->assertEquals($series, $this->getTableLocator()->get('EventSeries')->get($events[0]->series_uid)->toArray());
        $this->assertEquals(APP_ON, $table->get(6)->status);
    }

    public function testDeleteFutureOccurrencesUsesCurrentDatesOfRescheduledEvents(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $table->updateAll(['datumstart' => '2041-03-16'], ['uid' => $events[0]->uid]);
        $table->updateAll(['datumstart' => '2041-02-01'], ['uid' => $events[2]->uid]);
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($events[1]->uid), ['scope' => 'future_series_events']);
        $this->assertResponseCode(302);
        $this->assertEquals(APP_DELETED, $table->get($events[0]->uid)->status);
        $this->assertEquals(APP_DELETED, $table->get($events[1]->uid)->status);
        $this->assertEquals(APP_ON, $table->get($events[2]->uid)->status);
    }

    public function testAjaxGetSeriesInfoReturnsFutureEventsCount(): void
    {
        $this->createSeriesThroughForm();
        $events = $this->getTableLocator()->get('Events')->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->get('/events/ajaxGetSeriesInfo/' . $events[1]->uid);
        $this->assertResponseOk();
        $this->assertSame(['futureSeriesEventsCount' => 2], json_decode((string)$this->_response->getBody(), true));
    }

    public function testAjaxGetSeriesInfoIsForbiddenForOtherUsers(): void
    {
        $this->createSeriesThroughForm();
        $event = $this->getTableLocator()->get('Events')->find()->where(['series_uid IS NOT' => null])->firstOrFail();
        $this->loginAsRepairhelper();
        $this->get('/events/ajaxGetSeriesInfo/' . $event->uid);
        $this->assertRedirectContains('/users/login');
    }

    public function testSeriesDeleteFailureRollsBackEverything(): void
    {
        $this->createSeriesThroughForm();
        $table = $this->getTableLocator()->get('Events');
        $events = $table->find()->where(['series_uid IS NOT' => null])->orderBy(['datumstart' => 'ASC'])->all()->toList();
        $this->failSeriesSave = true;
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete($events[0]->uid), ['scope' => 'future_series_events', 'referer' => Configure::read('AppConfig.htmlHelper')->urlMyEvents()]);
        $this->assertRedirect(Configure::read('AppConfig.htmlHelper')->urlMyEvents());
        foreach ($events as $event) {
            $this->assertEquals(APP_ON, $table->get($event->uid)->status);
        }
    }

    public function testAddEventValidations(): void
    {
        $this->loadNewEventData();
        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventNew(2),
            [
                'referer' => '/',
                $this->newEventData
            ]
        );
        $this->assertResponseContains('Bitte trage die Stadt ein.');
        $this->assertResponseContains('Bitte trage die Straße ein.');
        $this->assertResponseContains('Bitte trage die PLZ ein.');
        $this->assertResponseContains('Bitte trage ein Datum ein.');
        $this->assertResponseContains('Bitte trage eine von-Uhrzeit ein.');
        $this->assertResponseContains('Bitte trage eine bis-Uhrzeit ein.');
        $this->assertResponseContains(GeoService::ERROR_OUT_OF_BOUNDING_BOX);

    }

    public function testAddEventCannotChangeProtectedFieldsAndAssociations(): void
    {
        $workshopsTable = $this->getTableLocator()->get('Workshops');
        $eventsTable = $this->getTableLocator()->get('Events');
        $otherWorkshopBefore = $workshopsTable->get(11);
        $existingEventBefore = $eventsTable->get(12);

        $this->loadNewEventData();
        $this->loginAsOrga();
        $this->newEventData['datumstart'] = '01.02.2020';
        $this->newEventData['uhrzeitstart'] = '10:00:00';
        $this->newEventData['uhrzeitend'] = '20:00:00';
        $this->newEventData['ort'] = 'Berlin';
        $this->newEventData['strasse'] = 'Demo Street 1';
        $this->newEventData['zip'] = '10999';
        $this->newEventData['lat'] = '48,1291558';
        $this->newEventData['lng'] = '11,3626812';
        $this->newEventData['uid'] = 12;
        $this->newEventData['owner'] = 3;
        $this->newEventData['workshop_uid'] = 11;
        $this->newEventData['workshop'] = [
            'uid' => 11,
            'name' => 'Changed Workshop',
            'status' => APP_OFF,
        ];
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventNew(2), [
            'referer' => '/',
            $this->newEventData,
        ]);

        $otherWorkshopAfter = $workshopsTable->get(11);
        $this->assertEquals($otherWorkshopBefore->name, $otherWorkshopAfter->name);
        $this->assertEquals($otherWorkshopBefore->status, $otherWorkshopAfter->status);

        $existingEventAfter = $eventsTable->get(12);
        $this->assertEquals($existingEventBefore->datumstart, $existingEventAfter->datumstart);

        $newEvent = $eventsTable->find()->orderByDesc('Events.uid')->firstOrFail();
        $this->assertNotEquals(12, $newEvent->uid);
        $this->assertEquals(2, $newEvent->workshop_uid);
        $this->assertEquals(1, $newEvent->owner);
    }

    public function testEventCategoriesCanOnlyBeSavedAsIds(): void
    {
        $eventsTable = $this->getTableLocator()->get('Events');
        $event = $eventsTable->newEntity([
            'categories' => [['id' => 87, 'name' => 'Changed']],
            'info_sheets' => [['uid' => 1]],
        ], ['validate' => false]);
        $this->assertFalse($event->has('categories'));
        $this->assertFalse($event->has('info_sheets'));

        $event = $eventsTable->newEntity(['categories' => ['_ids' => [87]]], ['validate' => false]);
        $this->assertEquals(87, $event->categories[0]->id);
    }

    public function testAddEventsOk(): void
    {
        $this->loadNewEventData();
        $this->loginAsOrga();
        $this->newEventData['eventbeschreibung'] = 'description</title></script><img src=n onerror=alert("x")>';
        $this->newEventData['workshop_uid'] = 2;
        $this->newEventData['ort'] = 'Berlin';
        $this->newEventData['strasse'] = 'Demo Street 1';
        $this->newEventData['zip'] = '10999';
        $this->newEventData['lat'] = '48,1291558';
        $this->newEventData['lng'] = '11,3626812';
        $this->newEventData['datumstart'] = '01.02.2020';
        $this->newEventData['uhrzeitstart'] = '10:00:00';
        $this->newEventData['uhrzeitend'] = '20:00:00';

        $newEventData2 = [
            'datumstart' => '02.02.2020',
            'uhrzeitstart' => '12:00:00',
            'uhrzeitend' => '22:00:00',
        ];

        $data = [
            'referer' => '/',
            $this->newEventData,
            $newEventData2,
        ];
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventNew(2),
            $data,
        );
        $this->assertResponseNotContains('error');

        $eventsTable = $this->getTableLocator()->get('Events');
        $events = $eventsTable->find('all', contain: [
            'Categories',
        ])->toArray();

        $eventIndexA = 3;
        $this->assertEquals(5, count($events));
        $this->assertEquals($events[$eventIndexA]->eventbeschreibung, 'description<img src="n" alt="n" />');
        $this->assertEquals($events[$eventIndexA]->strasse, $this->newEventData['strasse']);
        $this->assertEquals($events[$eventIndexA]->datumstart, new Date($this->newEventData['datumstart']));
        $this->assertEquals($events[$eventIndexA]->uhrzeitstart, new Time($this->newEventData['uhrzeitstart']));
        $this->assertEquals($events[$eventIndexA]->uhrzeitend, new Time($this->newEventData['uhrzeitend']));
        $this->assertEquals($events[$eventIndexA]->categories[0]->id, $this->newEventData['categories']['_ids'][0]);
        $this->assertEquals($events[$eventIndexA]->owner, 1);
        $this->assertEquals($events[$eventIndexA]->workshop_uid, 2);
        $this->assertEquals($events[$eventIndexA]->province_id, 1);

        $eventIndexB = 4;
        $this->assertEquals($events[$eventIndexB]->datumstart, new Date($newEventData2['datumstart']));
        $this->assertEquals($events[$eventIndexB]->uhrzeitstart, new Time($newEventData2['uhrzeitstart']));
        $this->assertEquals($events[$eventIndexB]->uhrzeitend, new Time($newEventData2['uhrzeitend']));
        $this->assertEquals($events[$eventIndexB]->province_id, 1);

        $this->assertMailCount(0);

    }

    public function testEditEventWithoutNotifications(): void
    {
        $data = [
            'renotify' => false,
            'eventbeschreibung' => 'new description',
            'strasse' => 'new street',
            'zip' => '46464',
            'ort' => 'testort',
            'land' => 'de',
            'datumstart' => '02.01.2030',
            'uhrzeitstart' => '10:00',
            'uhrzeitend' => '11:00',
            'use_custom_coordinates' => true,
            'lat' => '48.1291558',
            'lng' => '11.3626812',
            'status' => APP_ON,
        ];
        $this->doTestEditForm($data);
        $this->assertMailCount(0);
    }

    public function testEditEventWithNotifications(): void
    {
        $data = [
            'renotify' => true,
            'status' => APP_OFF,
            'eventbeschreibung' => 'new description',
            'strasse' => 'new street',
            'zip' => '46464',
            'ort' => 'testort',
            'datumstart' => '02.01.2030',
            'uhrzeitstart' => '10:00',
            'uhrzeitend' => '11:00',
            'use_custom_coordinates' => true,
            'lat' => '48.1291558',
            'lng' => '11.3626812',
            'is_online_event' => true,
        ];

        $this->doTestEditForm($data);
        $this->runAndAssertQueue();

        $this->assertMailCount(1);
        $this->assertMailSentToAt(0, 'worknews-test@mailinator.com');
        $this->assertMailContainsAt(0, '- Die Veranstaltung wurde deaktiviert.');
        $this->assertMailContainsAt(0, '- Das Datum der Veranstaltung wurde von Sonntag, 01.01.2040 auf <b>Mittwoch, 02.01.2030</b> geändert.');
        $this->assertMailContainsAt(0, '- Neue Uhrzeit: <b>10:00 - 11:00 Uhr</b>');
        $this->assertMailContainsAt(0, '- Neuer Veranstaltungsort: <b>testort, new street</b>');
        $this->assertMailContainsAt(0, '- Die Veranstaltung findet jetzt als <b>Online-Veranstaltung</b> statt.');
    }

    public function testAjaxGetAllEventsForMap(): void
    {
        $this->configRequest([
            'headers' => [
                'X_REQUESTED_WITH' => 'XMLHttpRequest'
            ]
        ]);
        $expectedResult = (string)file_get_contents(TESTS . 'comparisons' . DS . 'events-for-map.json');
        $expectedNextEventDate = Date::now()->addDays(7)->format('Y-m-d');
        $expectedResult = $this->correctExpectedDate($expectedResult, $expectedNextEventDate);
        $this->get('/events/ajaxGetAllEventsForMap');
        $this->assertResponseContains($expectedResult);
        $this->assertResponseOk();
    }

    public function testDeleteEventWithInfoMail(): void
    {

        $eventsTable = $this->getTableLocator()->get('Events');
        $eventUid = 6;
        $event = $eventsTable->get($eventUid);
        $event->datumstart = Date::now()->addDays(5);
        $eventsTable->save($event);

        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete(6));
        $this->runAndAssertQueue();

        $event = $eventsTable->get($eventUid);
        $this->assertEquals($event->status, APP_DELETED);
        $this->assertMailCount(1);
        $this->assertMailSentToAt(0, 'worknews-test@mailinator.com');
        $this->assertMailContainsAt(0, 'Die von dir abonnierte Initiative <b>Test Workshop</b> hat folgende Veranstaltung gelöscht');
    }

    public function testDeleteEventWithoutInfoMail(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlEventDelete(6));
        $this->runAndAssertQueue();

        $eventsTable = $this->getTableLocator()->get('Events');
        $event = $eventsTable->get(6);
        $this->assertEquals($event->status, APP_DELETED);
        $this->assertMailCount(0);
    }

    /**
     * @param array<string, string|int|bool> $data
     */
    private function doTestEditForm(array $data): void
    {
        $eventsTable = $this->getTableLocator()->get('Events');
        $event = $eventsTable->find('all', conditions: [
            'Events.uid' => 6,
        ])->first();

        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventEdit($event->uid),
            [
                'referer' => '/',
                $data,
            ]
        );

        $event = $eventsTable->find('all',
            conditions: [
                'Events.uid' => 6,
            ]
        )->first();

        $this->assertEquals($event->eventbeschreibung, $data['eventbeschreibung']);
        $this->assertEquals($event->strasse, $data['strasse']);
        $this->assertEquals($event->datumstart, new Date((string)$data['datumstart']));
        $this->assertEquals($event->uhrzeitstart, new Time((string)$data['uhrzeitstart']));
        $this->assertEquals($event->uhrzeitend, new Time((string)$data['uhrzeitend']));

    }

    public function testIcalForWorkshop(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventIcal(2));
        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Type', 'text/calendar');
        $this->assertHeaderContains('Content-Disposition', 'attachment; filename="2.ics"');
        $this->assertResponseContains('BEGIN:VCALENDAR');
        $this->assertResponseContains('PRODID:-//eluceo/ical//2.0/EN');
        $this->assertResponseContains('VERSION:2.0');
        $this->assertResponseContains('CALSCALE:GREGORIAN');
        $this->assertResponseContains('BEGIN:VEVENT');
        $this->assertResponseContains("UID:6");
        $this->assertResponseContains("UID:9");
        $this->assertResponseContains('SUMMARY:Test Workshop');
        $this->assertResponseContains('DESCRIPTION:description');
        $this->assertResponseContains('LOCATION:Müllerstraße 123 10115 Berlin Haus Drei');
    }

    public function testIcalAll(): void
    {
        $this->get(Configure::read('AppConfig.htmlHelper')->urlEventIcalAll());
        $this->assertResponseOk();
        $this->assertHeaderContains('Content-Type', 'text/calendar');
        $this->assertHeaderContains('Content-Disposition', 'attachment; filename="events.ics"');
    }

    public function testMyEventsAsOrga(): void
    {
        // offline events must be shown
        $eventsTable = $this->getTableLocator()->get('Events');
        $event = $eventsTable->get(6);
        $event->status = APP_OFF;
        $eventsTable->save($event);

        $this->loginAsOrga();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlMyEvents());
        $this->assertResponseOk();
        $this->assertResponseContains('Meine Termine');
        $this->assertResponseContains('Test Workshop (2 Termine, 8 Laufzettel, 1 Termin-Abonnement)');
        $this->assertResponseContains('Berlin, Müllerstraße 123');
        $this->assertResponseContains('01.01.2040');
        $this->assertResponseContains('09:00 - 18:00 Uhr');
        $this->assertResponseContains('<td class="eventUid">6</td>');
        $this->assertResponseContains('<td class="eventUid">9</td>');
        $this->assertResponseNotContains('event-series-indicator');
    }

    public function testAddDuplicateEventValidation(): void
    {
        $this->loadNewEventData();
        $this->loginAsOrga();

        // Prepare valid event data
        $this->newEventData['workshop_uid'] = 2;
        $this->newEventData['ort'] = 'Berlin';
        $this->newEventData['strasse'] = 'Demo Street 1';
        $this->newEventData['zip'] = '10999';
        $this->newEventData['lat'] = '48,1291558';
        $this->newEventData['lng'] = '11,3626812';
        $this->newEventData['datumstart'] = '01.01.2025';
        $this->newEventData['uhrzeitstart'] = '10:00:00';
        $this->newEventData['uhrzeitend'] = '12:00:00';

        // Second event with same date/time but SAME location with trailing spaces (should fail - spaces will be trimmed)
        $newEventData2 = [
            'datumstart' => '01.01.2025',
            'uhrzeitstart' => '10:00:00',
            'uhrzeitend' => '12:00:00',
            'ort' => ' Berlin ',  // trailing space
            'strasse' => ' Demo Street 1 ',  // trailing space
            'zip' => ' 10999 ',  // trailing space
        ];

        // Third event with same date/time as fixture event 9 at same location (should fail against saved event)
        $fixtureDate = Date::now()->addDays(7)->format('d.m.Y');
        $newEventData3 = [
            'datumstart' => $fixtureDate,
            'uhrzeitstart' => '09:00:00',
            'uhrzeitend' => '18:00:00',
            'ort' => 'Berlin',
            'strasse' => 'Müllerstraße 123',
            'zip' => '10115',
        ];

        // Try to create events with same date/time/location
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventNew(2),
            [
                'referer' => '/',
                $this->newEventData,
                $newEventData2,
                $newEventData3,
            ]
        );

        $foundCount = substr_count($this->_response->getBody()->__toString(), 'Du kannst keine Veranstaltungen zur gleichen Zeit, am gleichen Tag und am gleichen Ort anlegen.');
        $this->assertEquals(2, $foundCount);

        $foundCount = substr_count($this->_response->getBody()->__toString(), 'Es existiert bereits ein Termin für diese Initiative zur gleichen Zeit, am gleichen Tag und am gleichen Ort.');
        $this->assertEquals(1, $foundCount);
    }

    public function testEditEventDoesNotTriggerDuplicateValidation(): void
    {
        $this->loadNewEventData();
        $this->loginAsOrga();

        // Use existing event from fixture (uid: 6)
        $editData = [
            'uid' => 6,
            'workshop_uid' => 2,
            'eventbeschreibung' => 'Updated description',
            'ort' => 'Berlin',
            'strasse' => 'Demo Street 1',
            'zip' => '10999',
            'lat' => '48,1291558',
            'lng' => '11,3626812',
            'datumstart' => '01.01.2040', // Same as fixture
            'uhrzeitstart' => '09:00',     // Same as fixture
            'uhrzeitend' => '18:00',       // Same as fixture
            'use_custom_coordinates' => true,
            'province_id' => '1',
        ];

        // Edit existing event - should work even with same date/times because it excludes itself
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventEdit(6),
            [
                'referer' => '/',
                $editData
            ]
        );

        // Should NOT show duplicate validation error
        $this->assertResponseNotContains('Es existiert bereits ein Termin für diese Initiative zur gleichen Zeit, am gleichen Tag und am gleichen Ort.');
        // Should redirect on success or show form without validation errors
        $this->assertResponseCode(302); // Redirect on success
    }

    public function testAddEventsWithSameDateTimeButDifferentLocation(): void
    {
        $this->loadNewEventData();
        $this->loginAsOrga();

        // First event at location A
        $eventData1 = [
            'workshop_uid' => 2,
            'ort' => 'Berlin',
            'strasse' => 'Demo Street 1',
            'zip' => '10999',
            'lat' => '52.520008',
            'lng' => '13.404954',
            'datumstart' => '15.03.2025',
            'uhrzeitstart' => '14:00:00',
            'uhrzeitend' => '16:00:00',
            'eventbeschreibung' => 'Event at location A',
            'use_custom_coordinates' => true,
            'province_id' => '1',
        ];

        // Second event at location B with same date/time
        $eventData2 = [
            'workshop_uid' => 2,
            'ort' => 'München',
            'strasse' => 'Marienplatz 1',
            'zip' => '80331',
            'lat' => '48.137154',
            'lng' => '11.576124',
            'datumstart' => '15.03.2025',
            'uhrzeitstart' => '14:00:00',
            'uhrzeitend' => '16:00:00',
            'eventbeschreibung' => 'Event at location B',
            'use_custom_coordinates' => true,
            'province_id' => '2',
        ];

        // Try to create two events with same date/time but DIFFERENT locations - should succeed
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlEventNew(2),
            [
                'referer' => '/',
                $eventData1,
                $eventData2,
            ]
        );

        // Should NOT show any duplicate validation errors
        $this->assertResponseNotContains('Du kannst keine Veranstaltungen zur gleichen Zeit, am gleichen Tag und am gleichen Ort anlegen.');
        $this->assertResponseNotContains('Es existiert bereits ein Termin für diese Initiative zur gleichen Zeit, am gleichen Tag und am gleichen Ort.');
        // Should redirect on success
        $this->assertResponseCode(302);
    }

}
?>