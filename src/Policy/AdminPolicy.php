<?php
declare(strict_types=1);

namespace App\Policy;

use Cake\Http\ServerRequest;
use Authorization\Policy\RequestPolicyInterface;
use Authorization\Policy\ResultInterface;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use Authorization\IdentityInterface;

class AdminPolicy implements RequestPolicyInterface
{

    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool|ResultInterface
    {

        if ($request->getParam('controller') == 'Fundings') {
            if (Configure::read('AppConfig.fundingsEnabled') === false) {
                return false;
            }
            return $identity !== null ? $identity->isAdmin() : false;
        }

        if ($request->getParam('controller') != 'Intern' && $identity !== null) {
            return $identity->isAdmin();
        }

        if ($request->getParam('controller') == 'Intern') {
            if (in_array($request->getParam('action'), [
                'ajaxCancelAdminEditPage',
                'ajaxMiniUploadFormRotateImage',
                'ajaxMiniUploadFormTmpImageUpload',
                ])) {
                return $identity !== null;
            }

            if (in_array($request->getParam('action'), [
                'ajaxMiniUploadFormSaveUploadedImage',
                'ajaxMiniUploadFormSaveUploadedImagesMultiple',
                ])) {
                return $this->isAllowedToChangeImage(
                    $identity,
                    (string) $request->getData('objectType'),
                    (int) $request->getData('uid'),
                );
            }

            if ($request->getParam('action') == 'ajaxMiniUploadFormDeleteImage') {
                $uid = (int) ($request->getParam('pass')[0] ?? 0);
                $root = TableRegistry::getTableLocator()->get('Roots')->find()->where(['uid' => $uid])->first();
                if ($root === null) {
                    return false;
                }
                return $this->isAllowedToChangeImage($identity, (string) $root->object_type, $uid);
            }

            // orgas delete their own fundings via FundingsController::delete (checked in FundingsPolicy)
            if (in_array($request->getParam('action'), [
                'ajaxSetObjectStatusToDeleted',
                'ajaxDeleteObject',
                'ajaxDeleteFunding',
                ])) {
                return $identity !== null && $identity->isAdmin();
            }

        }

        return false;

    }

    private function isAllowedToChangeImage(?IdentityInterface $identity, string $objectType, int $uid): bool
    {

        if ($identity === null) {
            return false;
        }

        if (!in_array($objectType, ['users', 'workshops', 'events', 'posts'])) {
            return false;
        }

        $root = TableRegistry::getTableLocator()->get('Roots')->find()->where(['uid' => $uid])->first();
        if ($root === null || $root->object_type !== $objectType) {
            return false;
        }

        if ($identity->isAdmin()) {
            return true;
        }

        if ($objectType == 'users') {
            return $uid === (int) $identity->uid;
        }

        $workshopUid = $uid;
        if ($objectType == 'events') {
            $event = TableRegistry::getTableLocator()->get('Events')->find('all',
                conditions: [
                    'Events.uid' => $uid,
                    'Events.status > ' . APP_DELETED,
                ]
            )->first();
            if ($event === null) {
                return false;
            }
            $workshopUid = (int) $event->workshop_uid;
        }

        if (in_array($objectType, ['workshops', 'events'])) {
            $workshopsTable = TableRegistry::getTableLocator()->get('Workshops');
            $workshop = $workshopsTable->getWorkshopForIsUserInOrgaTeamCheck($workshopUid);
            if ($workshop === null) {
                return false;
            }
            return $workshopsTable->isUserInOrgaTeam($identity, $workshop);
        }

        return false;

    }

}