<?php declare(strict_types=1);

namespace App\Domain\Tasks;

use App\Domain\AbstractTask;

class ClearCacheTask extends AbstractTask
{
    public const TITLE = 'Clear cache';

    /**
     * Seconds a loose file of the cache folder is kept: downloads and uploads in progress are put there too
     */
    private const TEMPORARY_AGE = 3600;

    public function execute(array $params = []): \App\Domain\Models\Task
    {
        return parent::execute([]);
    }

    protected function action(array $args = []): void
    {
        /** @var false|string $dir */
        $dir = constant('CACHE_DIR');

        // realpath() of a missing folder is false: nothing to clear, and never the root of the disk
        if (!is_string($dir) || $dir === '' || !is_dir($dir)) {
            $this->setStatusFail('Cache folder not found');

            return;
        }

        $removed = $failed = 0;

        foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $item) {
            $name = $item->getFilename();

            // the search index is not a cache: without it the site search finds nothing until it is built again
            if (str_starts_with($name, '.') || preg_match('/\.index(\.tmp)?(-\w+)?$/', $name)) {
                continue;
            }

            if ($item->isDir() && !$item->isLink()) {
                $this->purge($item->getPathname(), $removed, $failed);
            } elseif ($item->getExtension() === 'php' || time() - (int) @filemtime($item->getPathname()) > self::TEMPORARY_AGE) {
                $this->remove($item->getPathname(), $removed, $failed);
            }
        }

        $this->logger->info('ClearCache: result', ['removed' => $removed, 'failed' => $failed]);

        if ($failed) {
            $this->setStatusFail("Removed: {$removed}, not removed: {$failed}");

            return;
        }

        $this->setStatusDone("Removed: {$removed}");
    }

    private function purge(string $dir, int &$removed, int &$failed): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
            \RecursiveIteratorIterator::CATCH_GET_CHILD
        );

        foreach ($items as $item) {
            if ($item->isDir() && !$item->isLink()) {
                // stays when a request has just written to it
                @rmdir($item->getPathname());
            } else {
                $this->remove($item->getPathname(), $removed, $failed);
            }
        }

        @rmdir($dir);
    }

    private function remove(string $path, int &$removed, int &$failed): void
    {
        if (@unlink($path)) {
            ++$removed;

            return;
        }

        clearstatcache(true, $path);

        // a file another process has removed meanwhile is not a failure
        if (file_exists($path)) {
            ++$failed;
        }
    }
}
