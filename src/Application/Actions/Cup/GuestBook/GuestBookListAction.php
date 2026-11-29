<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\GuestBook;

class GuestBookListAction extends GuestBookAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $status = (string) $this->getParam('status', '');
        $window = $this->listWindow(['author' => 'name', 'date' => 'date'], [
            'status' => in_array($status, \App\Domain\Casts\GuestBook\Status::LIST, true) ? $status : null,
            'order' => ['date' => 'desc'],
        ]);

        return $this->respondWithTemplate('cup/guestbook/index.twig', [
            'list' => $this->guestBookService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
            'status' => $status,
        ]);
    }
}
