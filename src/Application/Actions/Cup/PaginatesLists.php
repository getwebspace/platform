<?php declare(strict_types=1);

namespace App\Application\Actions\Cup;

/**
 * The page, the search and the sort of a list of the admin panel: ?page=2&q=text&sort=title&dir=desc
 *
 * The list reads only its page (limit/offset in the service) and the number of all the rows found,
 * the template shows the pager (src/Template/mixin/ui/list.twig) and the table is replaced by the
 * script without a reload (public/assets/js/cup/components/live-list.js)
 */
trait PaginatesLists
{
    /**
     * @param array<string, string> $sortable the `sort` parameter => the column of the table
     * @param array<string, mixed>  $extra    more of read(): the criteria of the list
     *
     * @return array{read: array<string, mixed>, state: array<string, mixed>, total: \stdClass}
     */
    protected function listWindow(array $sortable = [], array $extra = [], int $perPage = 50): array
    {
        $page = max(1, (int) $this->getParam('page', 1));
        $size = min(200, max(10, (int) $this->getParam('per_page', $perPage)));
        $q = trim((string) $this->getParam('q', ''));
        $sort = (string) $this->getParam('sort', '');
        $dir = strtolower((string) $this->getParam('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $total = new \stdClass();
        $total->count = 0;

        $read = $extra + ['limit' => $size, 'offset' => ($page - 1) * $size, 'total' => $total];

        if ($q !== '') {
            $read['search'] = $q;
        }

        // the chosen column goes first, the order of the list stays behind it
        if (isset($sortable[$sort])) {
            $read['order'] = [$sortable[$sort] => $dir] + ($read['order'] ?? []);
        }

        return [
            'read' => $read,
            'state' => ['page' => $page, 'size' => $size, 'q' => $q, 'sort' => isset($sortable[$sort]) ? $sort : '', 'dir' => $dir],
            'total' => $total,
        ];
    }

    /**
     * What the template needs for the pager and the headers of the table
     *
     * @param array<string, mixed> $state of listWindow()
     *
     * @return array<string, mixed>
     */
    protected function listPager(array $state, \stdClass $total): array
    {
        $count = (int) $total->count;
        $pages = max(1, (int) ceil($count / $state['size']));
        $page = min($state['page'], $pages);

        return [
            'total' => $count,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $state['size'],
            'from' => $count ? ($page - 1) * $state['size'] + 1 : 0,
            'to' => min($count, $page * $state['size']),
            'q' => $state['q'],
            'sort' => $state['sort'],
            'dir' => $state['dir'],
            // the query of the page without the page: the links of the pager add their own
            'query' => array_diff_key($this->request->getQueryParams(), ['page' => 1]),
        ];
    }
}
