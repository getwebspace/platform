<?php declare(strict_types=1);

namespace App\Domain\Tasks;

use App\Domain\AbstractTask;
use App\Domain\Service\Task\TaskService;

class ClearTaskHistoryTask extends AbstractTask
{
    public const TITLE = 'Clear task history';

    public function execute(array $params = []): \App\Domain\Models\Task
    {
        return parent::execute([]);
    }

    protected function action(array $args = []): void
    {
        $removed = $this->container->get(TaskService::class)->clearHistory();

        $this->logger->info('ClearTaskHistory: result', ['removed' => $removed]);

        $this->setStatusDone("Removed: {$removed}");
    }
}
