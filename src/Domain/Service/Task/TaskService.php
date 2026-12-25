<?php declare(strict_types=1);

namespace App\Domain\Service\Task;

use App\Domain\AbstractService;
use App\Domain\Models\Task;
use App\Domain\Service\Task\Exception\MissingActionValueException;
use App\Domain\Service\Task\Exception\MissingTitleValueException;
use App\Domain\Service\Task\Exception\TaskNotFoundException;
use Illuminate\Support\Collection;
use Ramsey\Uuid\UuidInterface as Uuid;

class TaskService extends AbstractService
{
    protected static array $search_columns = ['title'];

    /**
     * @throws MissingTitleValueException
     * @throws MissingActionValueException
     */
    public function create(array $data = []): Task
    {
        $task = new Task();
        $task->fill($data);

        if (!$task->title) {
            throw new MissingTitleValueException();
        }

        if (!$task->action) {
            throw new MissingActionValueException();
        }

        $task->save();

        return $task;
    }

    /**
     * @throws TaskNotFoundException
     *
     * @return Collection|Task
     */
    public function read(array $data = [])
    {
        $default = [
            'uuid' => null,
            'action' => null,
            'status' => null,
        ];
        $data = array_merge($default, static::$default_read, $data);

        $criteria = [];

        if ($data['uuid'] !== null) {
            $criteria['uuid'] = $data['uuid'];
        }
        if ($data['action'] !== null) {
            $criteria['action'] = $data['action'];
        }
        if ($data['status'] !== null) {
            $criteria['status'] = $data['status'];
        }
        if ($data['status'] !== null && ($statuses = $this->limitByList($data['status'], \App\Domain\Casts\Task\Status::LIST))) {
            $criteria['status'] = $statuses;
        }

        switch (true) {
            case !is_array($data['uuid']) && $data['uuid'] !== null:
                /** @var null|Task $task */
                $task = $this->buildQuery(Task::query(), $criteria, $data)->first();

                return $task ?: throw new TaskNotFoundException();

            default:
                return $this->buildQuery(Task::query(), $criteria, $data)->get();
        }
    }

    /**
     * @param string|Task|Uuid $entity
     *
     * @throws TaskNotFoundException
     */
    public function update($entity, array $data = []): Task
    {
        switch (true) {
            case is_string($entity) && \Ramsey\Uuid\Uuid::isValid($entity):
            case is_object($entity) && is_a($entity, Uuid::class):
                $entity = $this->read(['uuid' => $entity]);

                break;
        }

        if (is_object($entity) && is_a($entity, Task::class)) {
            $entity->fill($data);
            $entity->save();

            return $entity;
        }

        throw new TaskNotFoundException();
    }

    /**
     * @param string|Task|Uuid $entity
     *
     * @throws TaskNotFoundException
     */
    public function delete($entity): bool
    {
        switch (true) {
            case is_string($entity) && \Ramsey\Uuid\Uuid::isValid($entity):
            case is_object($entity) && is_a($entity, Uuid::class):
                $entity = $this->read(['uuid' => $entity]);

                break;
        }

        if (is_object($entity) && is_a($entity, Task::class)) {
            $entity->delete();

            return true;
        }

        throw new TaskNotFoundException();
    }

    /**
     * Removes the finished tasks, the queued and the working ones stay
     *
     * @return int how many are removed
     */
    public function clearHistory(): int
    {
        return Task::query()->whereIn('status', \App\Domain\Casts\Task\Status::FINISHED)->delete();
    }
}
