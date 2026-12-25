<?php declare(strict_types=1);

namespace tests\Domain\Tasks;

use App\Domain\Casts\Task\Status;
use App\Domain\Models\Task;
use App\Domain\Tasks\ClearCacheTask;
use App\Domain\Tasks\ClearLogsTask;
use App\Domain\Tasks\ClearTaskHistoryTask;
use App\Domain\Tasks\SearchIndexTask;
use tests\Concerns\RunsTasks;
use tests\TestCase;

/**
 * @internal
 *
 * #[CoversNothing]
 */
class ClearTasksTest extends TestCase
{
    use RunsTasks;

    /**
     * @var string[]
     */
    private array $made = [];

    public function setUp(): void
    {
        parent::setUp();

        // the logs of the developer are put aside: the task removes every *.log
        foreach (glob(LOG_DIR . '/*.log') ?: [] as $path) {
            rename($path, $path . '.kept');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $path) {
            @unlink($path);
        }
        foreach (glob(LOG_DIR . '/*.log.kept') ?: [] as $path) {
            rename($path, mb_substr($path, 0, -5));
        }

        parent::tearDown();
    }

    private function put(string $path, int $age = 0): string
    {
        @mkdir(dirname($path), 0o777, true);
        file_put_contents($path, 'x');
        touch($path, time() - $age);

        return $this->made[] = $path;
    }

    public function testCacheIsRemovedButTheSearchIndexAndFreshTemporaryFilesStay(): void
    {
        $gone = [
            $this->put(CACHE_DIR . '/ab/cd/abcdef'),
            $this->put(CACHE_DIR . '/ab/abcdef.php'),
            $this->put(CACHE_DIR . '/zz-routes.cache.php'),
            $this->put(CACHE_DIR . '/zz-old.txt', 7200),
        ];
        $stay = [
            $this->put(CACHE_DIR . '/zz.index', 7200),
            $this->put(CACHE_DIR . '/zz.index-wal', 7200),
            $this->put(CACHE_DIR . '/zz.index.tmp', 7200),
            $this->put(CACHE_DIR . '/zz-fresh.txt'),
            $this->put(CACHE_DIR . '/.zz-dot', 7200),
        ];

        $task = $this->runTask(ClearCacheTask::class);

        $this->assertEquals(Status::DONE, $task->status, $task->output);
        foreach ($gone as $path) {
            $this->assertFileDoesNotExist($path);
        }
        $this->assertDirectoryDoesNotExist(CACHE_DIR . '/ab');
        foreach ($stay as $path) {
            $this->assertFileExists($path);
        }
    }

    public function testLogsAreRemovedAndTheNewOneSaysWhy(): void
    {
        $old = $this->put(LOG_DIR . '/app-2001-01-01.log');
        $other = $this->put(LOG_DIR . '/zz-other.txt');

        $task = $this->runTask(ClearLogsTask::class);

        $this->assertEquals(Status::DONE, $task->status, $task->output);
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($other);

        $files = glob(LOG_DIR . '/*.log') ?: [];
        $this->assertCount(1, $files);
        $this->assertStringContainsString('ClearLogs: result', (string) file_get_contents($files[0]));
    }

    /**
     * The worker turns warnings into exceptions, the test process does not
     */
    public function testLogsAreRemovedByTheRealWorker(): void
    {
        $old = $this->put(LOG_DIR . '/app-2001-01-01.log');
        $entity = $this->queueTask(ClearLogsTask::class);

        exec('php ' . BIN_DIR . '/task_worker.php ' . escapeshellarg(ClearLogsTask::class) . ' 2>&1', $output);

        $task = Task::find($entity->uuid);
        $this->assertEquals(Status::DONE, $task->status, $task->output . implode("\n", $output));
        $this->assertFileDoesNotExist($old);
    }

    public function testHistoryLosesOnlyTheFinishedTasks(): void
    {
        foreach (Status::LIST as $status) {
            $this->queueTask(SearchIndexTask::class)->update(['status' => $status]);
        }

        $task = $this->runTask(ClearTaskHistoryTask::class);

        $this->assertEquals(Status::DONE, $task->status);
        $this->assertSame('Removed: 4', $task->output);
        $this->assertEqualsCanonicalizing(
            [Status::QUEUE, Status::WORK],
            Task::where('action', SearchIndexTask::class)->get()->pluck('status')->all()
        );
    }
}
