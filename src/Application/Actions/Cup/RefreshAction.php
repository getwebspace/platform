<?php declare(strict_types=1);

namespace App\Application\Actions\Cup;

use App\Domain\AbstractAction;
use App\Domain\Models\Task;
use App\Domain\Service\Task\TaskService;

class RefreshAction extends AbstractAction
{
    /**
     * How many of the latest tasks the panel shows
     */
    private const LIMIT = 50;

    protected function action(): \Slim\Psr7\Response
    {
        $exists = (array) $this->getParam('tasks');

        // the date is kept to a second, the uuid (v7) grows with the time and settles the ties
        $tasks = $this->container->get(TaskService::class)
            ->read(['order' => ['date' => 'desc', 'uuid' => 'desc'], 'limit' => self::LIMIT])
            ->keyBy('uuid');

        $output = ['new' => [], 'update' => [], 'delete' => []];

        /** @var Task $task */
        foreach ($tasks as $uuid => $task) {
            $known = $exists[$uuid] ?? null;

            if (!is_array($known)) {
                $output['new'][] = array_except($task->toArray(), ['params', 'output']);
            } elseif ($task->status !== ($known['status'] ?? null) || $task->progress !== (float) ($known['progress'] ?? 0)) {
                $output['update'][] = array_except($task->toArray(), ['params', 'output']);
            }
        }

        // removed, or pushed out of the list by newer ones
        foreach (array_keys($exists) as $uuid) {
            if (!$tasks->has($uuid)) {
                $output['delete'][] = $uuid;
            }
        }

        return $this->respondWithJson([
            'task' => $output,
        ]);
    }
}
