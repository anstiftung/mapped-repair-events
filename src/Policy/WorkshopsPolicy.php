<?php
declare(strict_types=1);

namespace App\Policy;

use Cake\Http\ServerRequest;
use Authorization\Policy\RequestPolicyInterface;
use Authorization\Policy\ResultInterface;
use Cake\ORM\TableRegistry;
use Authorization\IdentityInterface;

class WorkshopsPolicy implements RequestPolicyInterface
{

    public function canAccess(?IdentityInterface $identity, ServerRequest $request): bool|ResultInterface
    {

        if ($request->getParam('action') == 'verwalten') {

            if (is_null($identity)) {
                return false;
            }

            if (!($identity->isAdmin() || $identity->isOrga())) {
                return false;
            }

            return true;
            
        }

        // die action "edit" ist für alle eingeloggten user erlaubt, die orga-mitglieder der initiative sind
        if ($request->getParam('action') == 'add') {

            if (is_null($identity)) {
                return false;
            }

            if ($identity->isAdmin()) {
                return true;
            }

            if ($identity->isOrga()) {
                return true;
            }

            return false;

        }

        // ajaxGetWorkshopDetail prefills the event form with data of the (possibly inactive) workshop
        if (in_array($request->getParam('action'), ['edit', 'ajaxGetWorkshopDetail'])) {

            if (is_null($identity)) {
                return false;
            }

            if (!($identity->isOrga() || $identity->isAdmin())) {
                return false;
            }

            if ($identity->isAdmin()) {
                return true;
            }

            $workshopUid = (int) ($request->getParam('pass')[0] ?? 0);

            // all approved orgas are allowed to edit and add workshops
            $workshopsTable = TableRegistry::getTableLocator()->get('Workshops');
            $workshop = $workshopsTable->getWorkshopForIsUserInOrgaTeamCheck($workshopUid);
            if ($workshopsTable->isUserInOrgaTeam($identity, $workshop)) {
                return true;
            }

            return false;
        }

        if (in_array($request->getParam('action'), ['userApprove', 'userRefuse', 'userResign'])) {

            if (is_null($identity)) {
                return false;
            }

            if ($identity->isAdmin()) {
                return true;
            }

            $pass = $request->getParam('pass');
            $userUid = (int) ($pass[1] ?? 0);
            $workshopUid = (int) ($pass[2] ?? 0);

            // users can only resign themselves
            if ($request->getParam('action') == 'userResign') {
                return $userUid > 0 && $userUid === (int) $identity->uid;
            }

            // approving and refusing team members is only allowed for approved orgas of the workshop
            $workshopsTable = TableRegistry::getTableLocator()->get('Workshops');
            $workshop = $workshopsTable->getWorkshopForIsUserInOrgaTeamCheck($workshopUid);
            if ($workshop === null) {
                return false;
            }
            return $workshopsTable->isUserInOrgaTeam($identity, $workshop);
        }

        return true;

    }

}