<?php declare(strict_types=1);

namespace App\Domain\Tasks;

use App\Domain\AbstractTask;

class ClearLogsTask extends AbstractTask
{
    public const TITLE = 'Clear logs';

    public function execute(array $params = []): \App\Domain\Models\Task
    {
        return parent::execute([]);
    }

    protected function action(array $args = []): void
    {
        /** @var false|string $dir */
        $dir = constant('LOG_DIR');

        if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
            $this->setStatusFail('Log folder not found');

            return;
        }

        // the current file is open in this process: the next record must go to a new one, not to the removed
        if ($this->logger instanceof \Monolog\Logger) {
            $this->logger->close();
        }

        $removed = $failed = 0;

        foreach (glob($dir . '/*.log') ?: [] as $path) {
            @unlink($path) ? ++$removed : ++$failed;
        }

        // the first record of the new log tells why the old ones are gone
        $this->logger->notice('ClearLogs: result', ['removed' => $removed, 'failed' => $failed]);

        if ($failed) {
            $this->setStatusFail("Removed: {$removed}, not removed: {$failed}");

            return;
        }

        $this->setStatusDone("Removed: {$removed}");
    }
}
