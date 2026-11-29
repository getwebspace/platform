<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\File;

class FileListAction extends FileAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $window = $this->listWindow(['name' => 'name', 'date' => 'date'], ['order' => ['date' => 'desc']]);

        return $this->respondWithTemplate('cup/file/index.twig', [
            'list' => $this->fileService->read($window['read']),
            'pager' => $this->listPager($window['state'], $window['total']),
        ]);
    }
}
