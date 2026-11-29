<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\Publication;

class PublicationListAction extends PublicationAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $category = (string) $this->getParam('category', '');
        $window = $this->listWindow(['title' => 'title', 'date' => 'date'], [
            'category_uuid' => $category !== '' && \Ramsey\Uuid\Uuid::isValid($category) ? $category : null,
            'order' => ['date' => 'desc'],
        ]);

        return $this->respondWithTemplate('cup/publication/index.twig', [
            'categories' => $this->publicationCategoryService->read(['with' => []]),
            'publications' => $this->publicationService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
            'category' => $category,
        ]);
    }
}
