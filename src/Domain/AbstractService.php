<?php declare(strict_types=1);

namespace App\Domain;

use App\Domain\Traits\HasParameters;
use Illuminate\Cache\ArrayStore as ArrayCache;
use Illuminate\Cache\FileStore as FileCache;
use Illuminate\Database\Connection as DataBase;
use Illuminate\Database\Eloquent\Builder;
use Psr\Container\ContainerInterface;

abstract class AbstractService
{
    use HasParameters;

    protected ContainerInterface $container;

    protected DataBase $db;

    protected ArrayCache $arrayCache;

    protected FileCache $fileCache;

    protected static array $default_read = [
        'search' => null,
        'with' => null,
        'order' => [],
        'limit' => null,
        'offset' => null,
        // a \stdClass: the number of rows the criteria and the search find (before limit/offset) is put into ->count
        'total' => null,
    ];

    /**
     * Columns a non-strict `search` looks through, empty means search is not supported
     */
    protected static array $search_columns = [];

    /**
     * Relations preloaded on list reads
     *
     * These are the relations `toArray()` reaches for, and without preloading
     * each serialised row queries them again. Pass `with` to `read()` to use a
     * different set, or an empty one to skip it for lists that stay unserialised
     */
    protected static array $eager = [];

    public function __construct(ContainerInterface $container)
    {
        $this->container = $container;
        $this->db = $container->get(DataBase::class);
        $this->arrayCache = $container->get(ArrayCache::class);
        $this->fileCache = $container->get(FileCache::class);
    }

    abstract public function create(array $data = []);

    abstract public function read(array $data = []);

    abstract public function update($entity, array $data = []);

    abstract public function delete($entity);

    /**
     * The Email and Phone casts quietly turn a malformed value into an empty one,
     * which would store the record without the contact and tell nobody. Call
     * this right after fill(): a value that was sent but did not survive is an error
     *
     * @throws \Throwable the given exception
     */
    protected function failIfDropped(\Illuminate\Database\Eloquent\Model $model, array $data, string $field, \Throwable $exception): void
    {
        if (!blank($data[$field] ?? null) && blank($model->getAttributes()[$field] ?? null)) {
            throw $exception;
        }
    }

    /**
     * Keep only the values present in the reference list
     *
     * Used for enum-like criteria (status, type), where an unknown value
     * must not become a filter at all
     */
    protected function limitByList(mixed $value, array $list): array
    {
        if (is_array($value)) {
            return array_values(array_intersect($value, $list));
        }

        return in_array($value, $list, true) ? [$value] : [];
    }

    /**
     * Apply strict equality criteria: scalars match exactly, arrays match any of
     */
    protected function applyCriteria(Builder $query, array $criteria): Builder
    {
        foreach ($criteria as $key => $value) {
            if (is_array($value)) {
                // null in the list means "or not set": whereIn alone never matches NULL
                if (in_array(null, $value, true)) {
                    $values = array_values(array_filter($value, fn ($item) => $item !== null));

                    $query->where(fn (Builder $query) => $query->whereNull($key)->when($values, fn (Builder $query) => $query->orWhereIn($key, $values)));

                    continue;
                }

                $query->whereIn($key, $value);
            } else {
                $query->where($key, $value);
            }
        }

        return $query;
    }

    /**
     * Apply a non-strict, case-insensitive partial match across the given columns
     *
     * Unlike the criteria above this never narrows a column to an exact value,
     * it is the "search box" half of `read()`
     */
    protected function applySearch(Builder $query, mixed $search, array $columns): Builder
    {
        if (!is_string($search) || blank($search) || !$columns) {
            return $query;
        }

        $lower = $this->lowerFunction();
        // the needle is user input, so its own wildcards must not act as wildcards
        $needle = '%' . addcslashes(mb_strtolower(trim($search)), '%_\\') . '%';

        // grouped, otherwise the OR chain would escape and defeat the strict criteria
        return $query->where(function (Builder $query) use ($columns, $lower, $needle): void {
            foreach ($columns as $column) {
                if (preg_match('/^[a-z0-9_.]+$/i', $column) !== 1) {
                    continue;
                }

                $query->orWhereRaw("{$lower}({$column}) like ? escape '\\'", [$needle]);
            }
        });
    }

    /**
     * Optional `date_from` / `date_to` for models with a `date` column
     *
     * A plain date (Y-m-d) covers the whole day: from - its start, to - its end.
     * The value is passed in the format the column is stored in, SQLite compares dates as strings
     */
    protected function applyDateRange(Builder $query, array $data): Builder
    {
        foreach (['date_from' => ['>=', false], 'date_to' => ['<=', true]] as $key => [$operator, $end]) {
            if (($value = $data[$key] ?? null) === null) {
                continue;
            }

            $date = datetime($value);

            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $date = $end ? $date->endOfDay() : $date->startOfDay();
            }

            $query->where('date', $operator, $date->format('Y-m-d H:i:s'));
        }

        return $query;
    }

    /**
     * Apply order, limit and offset
     */
    protected function applyOptions(Builder $query, array $data): Builder
    {
        foreach ($data['order'] ?? [] as $column => $direction) {
            $query->orderBy($column, $direction);
        }
        if ($data['limit'] ?? null) {
            $query->limit($data['limit']);
        }
        if ($data['offset'] ?? null) {
            $query->offset($data['offset']);
        }

        return $query;
    }

    /**
     * Strict criteria + non-strict search + order/limit/offset in one call
     */
    protected function buildQuery(Builder $query, array $criteria, array $data): Builder
    {
        $with = is_array($data['with'] ?? null) ? $data['with'] : static::$eager;

        if ($with) {
            $query->with($with);
        }

        $this->applyCriteria($query, $criteria);
        $this->applySearch($query, $data['search'] ?? null, static::$search_columns);
        $this->applyDateRange($query, $data);

        if (($data['total'] ?? null) instanceof \stdClass) {
            $data['total']->count = (int) $query->toBase()->getCountForPagination();
        }

        return $this->applyOptions($query, $data);
    }

    /**
     * Name of a SQL function that lowercases multibyte text
     *
     * MySQL does this natively, but sqlite's own lower() only folds ASCII -
     * lower('Ёлка') comes back unchanged - so a PHP-backed function is
     * registered on the connection instead
     */
    private function lowerFunction(): string
    {
        if ($this->db->getDriverName() !== 'sqlite') {
            return 'lower';
        }

        static $registered = [];

        $pdo = $this->db->getPdo();
        $id = spl_object_id($pdo);

        if (!isset($registered[$id])) {
            $function = fn (?string $value): ?string => $value === null ? null : mb_strtolower($value);

            if (class_exists(\Pdo\Sqlite::class) && $pdo instanceof \Pdo\Sqlite) {
                $pdo->createFunction('mb_lower', $function, 1);
            } elseif (method_exists($pdo, 'sqliteCreateFunction')) {
                // a plain PDO (what Eloquent creates): PHP 8.5 calls the method deprecated and offers
                // Pdo\Sqlite, which a plain PDO is not - there is no other way to register the function
                @$pdo->sqliteCreateFunction('mb_lower', $function, 1);
            } else {
                return 'lower';
            }

            $registered[$id] = true;
        }

        return 'mb_lower';
    }
}
