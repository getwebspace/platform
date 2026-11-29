<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\Form\Data;

use App\Application\Actions\Cup\Form\FormAction;

class DataListAction extends FormAction
{
    use \App\Application\Actions\Cup\PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        if ($this->resolveArg('uuid') && \Ramsey\Uuid\Uuid::isValid($this->resolveArg('uuid'))) {
            try {
                $form = $this->formService->read(['uuid' => $this->resolveArg('uuid')]);
            } catch (\App\Domain\Service\Form\Exception\FormNotFoundException $e) {
                return $this->respondWithRedirect('/cup/form');
            }

            if ($form) {
                $spam = (bool) $this->getQueryParam('spam');
                $window = $this->listWindow(['date' => 'date'], [
                    'form_uuid' => $form->uuid,
                    'is_spam' => $spam,
                    'order' => [
                        'date' => 'desc',
                    ],
                ]);
                $list = $this->formDataService->read($window['read']);

                return $this->respondWithTemplate('cup/form/view/list.twig', [
                    'form' => $form,
                    'list' => $list,
                    'pager' => $this->listPager($window['state'], $window['total']),
                    'spam' => $spam,
                    'spam_count' => $this->formDataService->read(['form_uuid' => $form->uuid, 'is_spam' => true])->count(),
                ]);
            }
        }

        return $this->respondWithRedirect('/cup/form');
    }
}
