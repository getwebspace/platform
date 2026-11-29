<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\Review;

class ReviewListAction extends ReviewAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $context = $this->context();
        $status = (string) $this->getParam('status', '');
        $window = $this->listWindow(['date' => 'date'], [
            'type' => $context['type'],
            'entity_type' => $context['entity_type'],
            'parent_uuid' => false,
            'status' => in_array($status, \App\Domain\Casts\Review\Status::LIST, true) ? $status : null,
            'with' => ['user', 'children'],
            'order' => ['date' => 'desc'],
        ]);

        return $this->respondWithTemplate('cup/review/index.twig', [
            'context' => $context,
            'list' => $this->reviewService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
            'status' => $status,
        ]);
    }
}
