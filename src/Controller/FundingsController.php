<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Traits\Fundings\ConfirmEventsTrait;
use Cake\Core\Configure;
use App\Model\Entity\Funding;
use Cake\Utility\Inflector;
use App\Model\Entity\Fundingupload;
use Cake\Http\Exception\NotFoundException;
use App\Controller\Traits\Fundings\EditTrait;
use App\Controller\Traits\Fundings\IndexTrait;
use App\Controller\Traits\Fundings\UploadsTrait;
use App\Controller\Traits\Fundings\VerwendungsnachweisTrait;
use Cake\I18n\DateTime;
use App\Services\PdfWriter\FoerderbewilligungPdfWriterService;
use App\Services\PdfWriter\FoerderantragPdfWriterService;
use Cake\Http\Response;
use App\Model\Entity\User;
use App\Services\PdfWriter\VerwendungsnachweisPdfWriterService;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Association;

class FundingsController extends AppController
{

    use ConfirmEventsTrait;
    use EditTrait;
    use IndexTrait;
    use UploadsTrait;
    use VerwendungsnachweisTrait;

    /**
     * @return string[]
     */
    private function getBasicErrorMessages(Funding $funding): array
    {
        $errors = ['Zugriff auf diese Seite nicht möglich.'];
        if (isset($funding->workshop) && $funding->workshop->status == APP_DELETED) {
            $errors[] = 'Die Initiative ist gelöscht.';
        }
        return $errors;

    }

    private function createdByOtherOwnerCheck(int $workshopUid): false|User
    {
        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $funding = $fundingsTable->find()->where([
            $fundingsTable->aliasField('workshop_uid') => $workshopUid,
            'NOT' => [
                $fundingsTable->aliasField('owner') => $this->loggedUser->uid,
            ],
        ])->contain(['OwnerUsers']);
        if ($funding->count() > 0) {
            $owner = $funding->first()->owner_user;
            $owner->revertPrivatizeData();
            return $owner;
        }
        return false;
    }

    /**
     * @param array<int|string, mixed> $associations
     */
    private function patchFunding(Funding $funding, array $associations): Funding
    {
        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $data = $this->removeForeignHasManyRecords($funding, $this->request->getData());
        $patchedEntity = $fundingsTable->patchEntity($funding, $data, [
            'associated' => $associations,
        ]);
        return $patchedEntity;
    }

    private function updatePrivateFieldsForFieldsThatAreNotRequiredInUserProfile(string $privateFields): string
    {
        $fields = ['street', 'city', 'phone'];
        $existingArray = array_map('trim', explode(',', $privateFields));
        $updatedArray = array_unique(array_merge($existingArray, $fields));
        return implode(',', $updatedArray);
    }

    /**
     * @param array<string, mixed> $newFundinguploads
     * @param array<string, mixed> $deleteFundinguploads
     */
    private function patchFundingStatusIfNewUploadWasUploadedOrDeleted(array $newFundinguploads, Funding $patchedEntity, string $uploadType, ?array $deleteFundinguploads): Funding
    {
        if (!empty($newFundinguploads) || !empty($deleteFundinguploads)) {
            $newStatus = Funding::STATUS_PENDING;
            $singularizedUploadType = Inflector::singularize($uploadType);
            if (!empty($deleteFundinguploads)) {
                $noUploadAvailable = count($patchedEntity->{'fundinguploads_' . $uploadType}) == 0;
                if ($noUploadAvailable) {
                    $newStatus = Funding::STATUS_UPLOAD_MISSING;
                }
            }
            $this->request = $this->request->withData('Fundings.' . $singularizedUploadType . '_status', $newStatus);
            $patchedEntity->{$singularizedUploadType . '_status'} = $newStatus;
        }
        return $patchedEntity;
    }

    private function updateCoordinates(EntityInterface $entity, string $index, string $addressString): void
    {
        if (!$entity->use_custom_coordinates) {
            $geoData = $this->geoService->getGeoDataByAddress($addressString);
            $this->request = $this->request->withData('Fundings.'.$index.'.lat', $geoData['lat']);
            $this->request = $this->request->withData('Fundings.'.$index.'.lng', $geoData['lng']);
            $this->request = $this->request->withData('Fundings.'.$index.'.province_id', $geoData['provinceId'] ?? 0);
        }
    }

    public function delete(): Response
    {
        $fundingUid = (int) $this->request->getParam('uid');
        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $fundingsTable->deleteCustom($fundingUid);
        $this->AppFlash->setFlashMessage('Der Förderantrag wurde erfolgreich gelöscht.');
        return $this->redirect(Configure::read('AppConfig.htmlHelper')->urlFundings());
    }

    /**
     * @param array<string, mixed> $errors
     * @param array<int|string, mixed> $associationsWithoutValidation
     */
    private function getPatchedFundingForValidFields(array $errors, int $workshopUid, array $associationsWithoutValidation, Funding $patchedFundingWithErrors): Funding
    {
        $data = $this->request->getData();
        $verifiedFieldsWithErrors = [];
        foreach ($errors as $entity => $fieldErrors) {
            if (!in_array($entity, ['workshop', 'owner_user', 'fundingsupporter'])) {
                continue;
            }
            $fieldNames = array_keys($fieldErrors);
            foreach($fieldNames as $fieldName) {
                $verifiedFieldsWithErrors[] = Inflector::dasherize('fundings-' . $entity . '-' . $fieldName);
                unset($data['Fundings'][$entity][$fieldName]);
            }
        }
        // never save "verified" if field has error
        $verifiedFields = $data['Fundings']['verified_fields'];
        $patchedVerifiedFieldsWithoutErrorFields = array_diff($verifiedFields, $verifiedFieldsWithErrors);
        $data['Fundings']['verified_fields'] = array_values($patchedVerifiedFieldsWithoutErrorFields);

        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $fundingForSaving = $fundingsTable->findOrCreateCustom($workshopUid);
        $data = $this->removeForeignHasManyRecords($fundingForSaving, $data);
        $patchedEntity = $fundingsTable->patchEntity($fundingForSaving, $data, [
            'associated' => $associationsWithoutValidation,
        ]);

        // upload status fields are not accessible from request data, they are set directly in patchFundingStatusIfNewUploadWasUploadedOrDeleted
        foreach (['activity_proof_status', 'freistellungsbescheid_status'] as $statusField) {
            if ($patchedFundingWithErrors->isDirty($statusField)) {
                $patchedEntity->set($statusField, $patchedFundingWithErrors->get($statusField));
            }
        }
        return $patchedEntity;
    }

    /**
     * CakePHP (Marshaller::mergeMany) loads hasMany records with an id from the database even if they belong to another funding
     * and would attach them to this funding on save - so records of other fundings are removed from the data
     * (unknown ids are created as new records as before, the id itself is not accessible)
     * funding_uid is always set to the uid of this funding (new uploads are added to the request data with funding_uid)
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function removeForeignHasManyRecords(Funding $funding, array $data): array
    {
        $fundingsTable = $this->getTableLocator()->get('Fundings');
        foreach ($fundingsTable->associations() as $association) {
            if ($association->type() !== Association::ONE_TO_MANY) {
                continue;
            }
            $property = $association->getProperty();
            $ownIds = [];
            foreach ((array) ($funding->get($property) ?? []) as $record) {
                if ($record instanceof EntityInterface) {
                    $ownIds[] = (string) $record->get('id');
                }
            }
            $isForeignRecord = function (mixed $record) use ($association, $ownIds): bool {
                if (!is_array($record) || !isset($record['id']) || $record['id'] === '' || in_array((string) $record['id'], $ownIds, true)) {
                    return false;
                }
                return $association->getTarget()->exists([
                    $association->getTarget()->aliasField('id') => $record['id'],
                ]);
            };
            // data can be sent with or without alias key "Fundings"
            foreach ([null, $fundingsTable->getAlias()] as $alias) {
                $records = $alias === null ? ($data[$property] ?? null) : ($data[$alias][$property] ?? null);
                if (!is_array($records)) {
                    continue;
                }
                foreach ($records as $index => $record) {
                    if ($isForeignRecord($record)) {
                        unset($records[$index]);
                        continue;
                    }
                    if (is_array($record) && array_key_exists('funding_uid', $record)) {
                        $records[$index]['funding_uid'] = $funding->uid;
                    }
                }
                if ($alias === null) {
                    $data[$property] = $records;
                } else {
                    $data[$alias][$property] = $records;
                }
            }
        }
        return $data;
    }

    /**
     * @param array<int|string, mixed> $associations
     * @return array<string, array<string, bool|string>>
     */
    private function removeValidationFromAssociations(array $associations): array
    {
        $result = array_map(function($association): array {
            return ['validate' => false];
        }, array_flip($associations));
        // some association's data should not be saved if invalid
        foreach($result as $entity => $value) {
            if (in_array($entity, ['Fundingbudgetplans', 'Fundingreceiptlists'])) {
                $result[$entity] = ['validate' => 'default'];
            }
        }
        return $result;
    }

    public function uploadZuwendungsbestaetigung(): void
    {

        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $fundingUid = (int) $this->getRequest()->getParam('uid');
        $funding = $fundingsTable->getUnprivatizedFundingWithAllAssociations($fundingUid);

        if (!$funding->is_submitted) {
            throw new NotFoundException('Förderantrag (UID: '.$fundingUid.') wurde noch nicht eingereicht.');
        }

        $this->setReferer();

        if (!empty($this->request->getData())) {
            $associations = ['FundinguploadsZuwendungsbestaetigungs'];
            $patchedEntity = $this->patchFunding($funding, $associations);
            $newFundinguploads = $this->handleNewFundinguploads($funding, $associations, $patchedEntity, Fundingupload::TYPE_MAP_STEP_2);
            $this->handleDeleteFundinguploads($funding, $associations, $patchedEntity, $newFundinguploads, Fundingupload::TYPE_MAP_STEP_2);

            $patchedEntity->modified = DateTime::now();
            $fundingsTable->save($patchedEntity);
            $this->AppFlash->setFlashMessage('Die Zuwendungsbestägigung wurde erfolgreich gespeichert.');
            $patchedEntity = $this->handleUpdateNewFundinguploadsWithIds($funding, $associations, $patchedEntity, Fundingupload::TYPE_MAP_STEP_2);

        }

        $this->set('metaTags', [
            'title' => 'Upload Zuwendungsbestätigung zu Förderantrag UID: ' . $funding->uid . ')',
        ]);
        $this->set('funding', $funding);

    }

    public function download(): Response
    {

        $fundingUid = $this->getRequest()->getParam('uid');
        $type = $this->getRequest()->getParam('type');

        $databaseField = 'submit_date';
        if ($type == 'foerderantrag') {
            $pdfWriterService = new FoerderantragPdfWriterService();
        }
        if ($type == 'foerderbewilligung') {
            $pdfWriterService = new FoerderbewilligungPdfWriterService();
        }
        if ($type == 'verwendungsnachweis') {
            $pdfWriterService = new VerwendungsnachweisPdfWriterService();
            $databaseField = 'usageproof_submit_date';
        }

        $fundingsTable = $this->getTableLocator()->get('Fundings');
        $funding = $fundingsTable->find()->where([
            $fundingsTable->aliasField('uid') => $fundingUid,
            $fundingsTable->aliasField($databaseField . ' IS NOT NULL'),
        ])->first();

        if (empty($funding)) {
            throw new NotFoundException;
        }
        if (!$funding instanceof Funding) {
            throw new NotFoundException;
        }

        if (isset($pdfWriterService)) {
            $filename = $pdfWriterService->getFilenameCustom($funding, $funding->{$databaseField});
            $filenameWithPath = $pdfWriterService->getUploadPath($funding->uid) . $filename;

            $response = $this->response->withFile($filenameWithPath);
            $response = $response->withHeader('Content-Disposition', 'inline; filename="' . $filename . '"');
            return $response;
        }
        
        throw new NotFoundException;

    }

    public function uploadDetail(): Response
    {

        $fundinguploadUid = $this->getRequest()->getParam('uid');
        $fundinguploadsTable = $this->getTableLocator()->get('Fundinguploads');
        $fundingupload = $fundinguploadsTable->find('all',
        conditions: [
            $fundinguploadsTable->aliasField('id') => $fundinguploadUid,
        ])->first();

        if (empty($fundingupload)) {
            throw new NotFoundException;
        }

        $response = $this->response->withFile($fundingupload->full_path);
        $response = $response->withHeader('Content-Disposition', 'inline; filename="' . $fundingupload->filename . '"');
        return $response;

    }

}