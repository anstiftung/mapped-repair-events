<?php
declare(strict_types=1);
namespace App\Controller;

use App\Controller\Traits\Api\ApiGetSplitterTrait;
use App\Controller\Traits\Api\ApiGetStatisticsTrait;
use App\Controller\Traits\Api\ApiGetWorkshopsTrait;
use Cake\Event\EventInterface;
use Cake\View\JsonView;

class ApiController extends AppController
{

    use ApiGetSplitterTrait;
    use ApiGetStatisticsTrait;
    use ApiGetWorkshopsTrait;

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authentication->disableIdentityCheck();

        // the api token is only checked by ApiTokenAuthMiddleware on the /api routes (and only if the api is enabled)
        // the generic route /{controller}/{action} also leads here, so a missing token must be rejected here as well
        if ($this->request->getAttribute('apiToken') === null) {
            $event->setResult(
                $this->response
                    ->withStatus(401)
                    ->withType('application/json')
                    ->withStringBody((string) json_encode(['error' => 'API token is required.']))
            );
            $event->stopPropagation();
        }
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->addViewClasses([JsonView::class]);
        $this->request = $this->request->withParam('_ext', 'json');
    }

}
?>
