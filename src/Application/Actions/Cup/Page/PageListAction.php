<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\Page;

class PageListAction extends PageAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $window = $this->listWindow(['title' => 'title', 'date' => 'date'], ['order' => ['title' => 'asc']]);

        return $this->respondWithTemplate('cup/page/index.twig', [
            'list' => $this->pageService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
        ]);
    }
}
