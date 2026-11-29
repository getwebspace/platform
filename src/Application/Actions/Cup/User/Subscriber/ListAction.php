<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\User\Subscriber;

use App\Application\Actions\Cup\User\UserAction;

class ListAction extends UserAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $window = $this->listWindow(['email' => 'email', 'date' => 'date'], ['order' => ['date' => 'desc']]);

        return $this->respondWithTemplate('cup/user/subscriber/index.twig', [
            'list' => $this->userSubscriberService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
        ]);
    }
}
