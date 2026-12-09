<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\Fixture\BrandsFixture;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Traits\LogFileAssertionsTrait;
use App\Test\TestCase\Traits\LoginTrait;
use App\Test\TestCase\Traits\UserAssertionsTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\StringCompareTrait;

class InfoSheetsControllerTest extends AppTestCase
{
    use LoginTrait;
    use IntegrationTestTrait;
    use UserAssertionsTrait;
    use StringCompareTrait;
    use LogFileAssertionsTrait;

        /**
     * @var array<string, mixed>
     */
    private array $newInfoSheetData = [
        'category_id' => '',
        'new_subcategory_parent_id' => '',
        'new_subcategory_name' => '',
        'brand_id' => 1,
        'new_brand_name' => '',
        'device_name' => '',
        'device_age' => 1.5,
        'form_field_options' => [
            '_ids' => [
                '0' => 1
            ]
        ],
        'defect_description' => '',
        'defect_found_reason' => 2,
        'repair_postponed_reason' => 3,
        'no_repair_reason' => '',
        'device_must_not_be_used_anymore' => '',
        'no_repair_reason_text' => ''
    ];

    public function testAddInfoSheetValidations(): void
    {
        $this->loginAsOrga();
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'InfoSheets' => $this->newInfoSheetData
            ]
        );
        $this->assertResponseContains('Bitte gib die Fehlerbeschreibung an (maximal 1.000 Zeichen).');
        $this->assertResponseContains('Bitte wähle eine Kategorie aus.');
    }

    public function testAddInfoSheetOk(): void
    {
        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name';
        $this->newInfoSheetData['category_id'] = 87;
        $this->newInfoSheetData['device_age'] = 1;
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'referer' => '/',
                'InfoSheets' => $this->newInfoSheetData
            ]
        );
        $this->assertResponseNotContains('error');

        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $infoSheets = $infoSheetsTable->find('all',
        contain: [
            'Events.Workshops',
            'Categories',
            'FormFieldOptions'
        ],
        order: [
            'InfoSheets.uid' => 'DESC',
        ])->toArray();
        $this->assertEquals(9, count($infoSheets));
        $newInfoSheet = array_values(array_filter($infoSheets, function($infoSheet): bool {
            return $infoSheet->device_name === $this->newInfoSheetData['device_name'];
        }))[0];
        $this->assertEquals($newInfoSheet->device_name, $this->newInfoSheetData['device_name']);
        $this->assertEquals($newInfoSheet->defect_description, $this->newInfoSheetData['defect_description']);
        $this->assertEquals($newInfoSheet->owner, 1);

        $expectedUid = $this->getTableLocator()->get('Roots')->find('all')->count();
        $this->assertFlashMessage('Laufzettel erfolgreich gespeichert. UID: ' . $expectedUid);
    }

    public function testAddInfoSheetWithDuplicateBrandUsesExistingBrand(): void
    {
        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $brandsTable = $this->getTableLocator()->get('Brands');
        $initialInfoSheetsCount = $infoSheetsTable->find()->count();
        $initialBrandsCount = $brandsTable->find()->count();

        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name duplicate brand';
        $this->newInfoSheetData['category_id'] = 87;
        $this->newInfoSheetData['brand_id'] = -1;
        $this->newInfoSheetData['new_brand_name'] = 'abacom';

        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'referer' => '/',
                'InfoSheets' => $this->newInfoSheetData,
            ],
        );

        $this->assertEquals($initialInfoSheetsCount + 1, $infoSheetsTable->find()->count());
        $this->assertEquals($initialBrandsCount, $brandsTable->find()->count());
        $infoSheet = $infoSheetsTable->find()->where([
            'device_name' => $this->newInfoSheetData['device_name'],
        ])->orderByDesc('uid')->first();
        $this->assertEquals(BrandsFixture::BRAND_ABACOM_ID, $infoSheet->brand_id);
    }

    public function testAddInfoSheetWithDuplicateSubcategoryUsesExistingCategory(): void
    {
        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $categoriesTable = $this->getTableLocator()->get('Categories');
        $initialInfoSheetsCount = $infoSheetsTable->find()->count();
        $initialCategoriesCount = $categoriesTable->find()->count();

        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name duplicate subcategory';
        $this->newInfoSheetData['category_id'] = -1;
        $this->newInfoSheetData['new_subcategory_parent_id'] = 1;
        $this->newInfoSheetData['new_subcategory_name'] = 'elektro sonstiges';

        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'referer' => '/',
                'InfoSheets' => $this->newInfoSheetData,
            ],
        );

        $this->assertEquals($initialInfoSheetsCount + 1, $infoSheetsTable->find()->count());
        $this->assertEquals($initialCategoriesCount, $categoriesTable->find()->count());
        $infoSheet = $infoSheetsTable->find()->where([
            'device_name' => $this->newInfoSheetData['device_name'],
        ])->orderByDesc('uid')->first();
        $this->assertEquals(87, $infoSheet->category_id);
    }

    public function testAddInfoSheetWithSameSubcategoryNameInDifferentParentCategory(): void
    {
        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $categoriesTable = $this->getTableLocator()->get('Categories');
        $initialInfoSheetsCount = $infoSheetsTable->find()->count();
        $initialCategoriesCount = $categoriesTable->find()->count();

        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name same subcategory different parent';
        $this->newInfoSheetData['category_id'] = -1;
        $this->newInfoSheetData['new_subcategory_parent_id'] = 630;
        $this->newInfoSheetData['new_subcategory_name'] = 'elektro sonstiges';

        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'referer' => '/',
                'InfoSheets' => $this->newInfoSheetData,
            ],
        );

        $this->assertEquals($initialInfoSheetsCount + 1, $infoSheetsTable->find()->count());
        $this->assertEquals($initialCategoriesCount + 1, $categoriesTable->find()->count());
        $infoSheet = $infoSheetsTable->find()->where([
            'device_name' => $this->newInfoSheetData['device_name'],
        ])->orderByDesc('uid')->first();
        $this->assertNotEquals(87, $infoSheet->category_id);
    }

    public function testAddInfoSheetIgnoresEventUidFromRequest(): void
    {
        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name';
        $this->newInfoSheetData['category_id'] = 87;
        $this->newInfoSheetData['device_age'] = 1;
        $this->newInfoSheetData['event_uid'] = 12;
        $this->post(
            Configure::read('AppConfig.htmlHelper')->urlInfoSheetNew(6),
            [
                'referer' => '/',
                'InfoSheets' => $this->newInfoSheetData
            ]
        );
        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $this->assertSame(0, $infoSheetsTable->find()->where(['InfoSheets.event_uid' => 12])->count());
        $this->assertSame(1, $infoSheetsTable->find()->where(['InfoSheets.device_name' => 'Device name', 'InfoSheets.event_uid' => 6])->count());
    }

    public function testEditInfoSheetEventUid(): void
    {
        $this->loginAsOrga();
        $this->newInfoSheetData['defect_description'] = 'Defect description';
        $this->newInfoSheetData['device_name'] = 'Device name';
        $this->newInfoSheetData['category_id'] = 87;
        $this->newInfoSheetData['device_age'] = 1;
        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');

        // event of another workshop
        $this->newInfoSheetData['event_uid'] = 12;
        $this->post(Configure::read('AppConfig.htmlHelper')->urlInfoSheetEdit(7), [
            'referer' => '/',
            'InfoSheets' => $this->newInfoSheetData
        ]);
        $this->assertEquals(6, $infoSheetsTable->get(7)->event_uid);

        // event of the same workshop
        $this->newInfoSheetData['event_uid'] = 9;
        $this->post(Configure::read('AppConfig.htmlHelper')->urlInfoSheetEdit(7), [
            'referer' => '/',
            'InfoSheets' => $this->newInfoSheetData
        ]);
        $this->assertEquals(9, $infoSheetsTable->get(7)->event_uid);
    }

    public function testEditInfoSheetRefererIsEncodedInScript(): void
    {
        $this->loginAsOrga();
        $this->configRequest(['headers' => ['Referer' => "http://localhost/x');probe();//"]]);
        $this->get(Configure::read('AppConfig.htmlHelper')->urlInfoSheetEdit(7));
        $this->assertResponseOk();
        $this->assertResponseNotContains("'/x');probe();//'");
        $this->assertResponseContains('bindCancelButtonWithFixedRedirect(\'7\', "\\/x\\u0027);probe();\\/\\/");');
    }

    public function testDeleteInfoSheetViaGetIsNotAllowed(): void
    {
        $this->executeLogFileAssertions = false;
        $this->loginAsOrga();
        $this->get(Configure::read('AppConfig.htmlHelper')->urlInfoSheetDelete(7));
        $this->assertResponseCode(405);
        $infoSheet = $this->getTableLocator()->get('InfoSheets')->get(7);
        $this->assertNotEquals(APP_DELETED, $infoSheet->status);
    }

    public function testDeleteInfoSheetAsOrga(): void
    {
        $this->loginAsOrga();
        $this->post(Configure::read('AppConfig.htmlHelper')->urlInfoSheetDelete(7));
        $this->assertFlashMessage('Der Laufzettel wurde erfolgreich gelöscht.');

        $infoSheetsTable = $this->getTableLocator()->get('InfoSheets');
        $infoSheet = $infoSheetsTable->find('all', conditions: [
            'InfoSheets.uid' => 7
        ])->first();
        $this->assertEquals($infoSheet->status, APP_DELETED);
    }

    public function testDownloadEscapesFormulas(): void
    {
        $this->getTableLocator()->get('InfoSheets')->updateAll(['device_name' => '=1+1'], ['uid' => 7]);
        $this->loginAsOrga();
        $this->get('/laufzettel/download/2');
        $this->assertResponseCode(200);
        $this->assertResponseContains("'=1+1");
    }

    public function testFullDownloadAsAdmin(): void
    {
        $this->loginAsAdmin();
        $this->get('/laufzettel/full-download');
        $this->assertResponseCode(200);
    }

    public function testDownloadAsOrga(): void
    {
        $this->loginAsOrga();
        $this->get('/laufzettel/download/2');
        $this->assertResponseCode(200);
        $this->_compareBasePath = ROOT . DS . 'tests' . DS . 'comparisons' . DS;
        $this->assertSameAsFile('info-sheets-download.csv', $this->_response->getBody()->__toString());
    }

}
?>