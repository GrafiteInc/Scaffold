<?php

namespace App\Services;

use Grafite\Archive\Concerns\Archiveable;
use Grafite\Archive\Services\ArchiveReader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads and restores the files `archive:run` (grafite/archive) writes.
 *
 * Only models listed in `archive.models` are shown or restored. An archive
 * names its own model, so that list is what decides which tables can be read
 * into and written to.
 */
class ArchiveService
{
    /** An archive's file name, and nothing that could leave the archive folder. */
    public const FILE_PATTERN = '[a-z0-9_]+-\d{14}\.archive\.(?:enc|jsonl)';

    protected const RESTORE_BATCH = 200;

    public function __construct(
        protected ArchiveReader $reader,
    ) {}

    /**
     * Archives, newest first. Only the files on the page are opened.
     */
    public function paginate(int $perPage = 20): LengthAwarePaginator
    {
        $files = collect(Storage::disk($this->disk())->files($this->folder()))
            ->map(fn (string $path) => basename($path))
            ->filter(fn (string $file) => $this->isArchiveFile($file))
            ->sortByDesc(fn (string $file) => Str::match('/\d{14}/', $file))
            ->values();

        $page = LengthAwarePaginator::resolveCurrentPage();

        return new LengthAwarePaginator(
            $files->forPage($page, $perPage)->map(fn (string $file) => $this->describe($file))->values(),
            $files->count(),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    public function exists(string $file): bool
    {
        return $this->isArchiveFile($file) && Storage::disk($this->disk())->exists($this->path($file));
    }

    /**
     * What an archive's header says about it.
     *
     * @return array{file: string, model: ?string, encrypted: bool, record_count: int, exported_at: ?Carbon, filters: array, error: ?string, restore_problem: ?string}
     */
    public function describe(string $file): array
    {
        try {
            $header = $this->reader->header($this->disk(), $this->path($file));
        } catch (RuntimeException $exception) {
            return $this->description($file, ['error' => $this->withoutPath($exception, $file)]);
        }

        $manifest = $header['manifest'];
        $model = (string) ($manifest['model'] ?? '');

        if (! $this->isAllowed($model)) {
            return $this->description($file, ['error' => 'Its model is not listed in archive.models.']);
        }

        return $this->description($file, [
            'model' => $model,
            'encrypted' => $header['encrypted'],
            'record_count' => (int) ($manifest['record_count'] ?? 0),
            'exported_at' => Carbon::parse($manifest['exported_at'] ?? null),
            'filters' => array_filter((array) ($manifest['filters'] ?? [])),
            'restore_problem' => $this->restoreProblem($model),
        ]);
    }

    /**
     * One page of an archive's records.
     *
     * @throws RuntimeException when the archive is damaged
     */
    public function records(string $file, int $perPage = 25): LengthAwarePaginator
    {
        $archive = $this->describe($file);
        $page = LengthAwarePaginator::resolveCurrentPage();

        $this->refuseUnreadable($archive);

        return new LengthAwarePaginator(
            $this->reader->records($this->disk(), $this->path($file))
                ->skip(($page - 1) * $perPage)
                ->take($perPage)
                ->values()
                ->collect(),
            $archive['record_count'],
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()],
        );
    }

    /**
     * Put back the records that are missing from the table. Existing rows are
     * never changed, so running it again is safe.
     *
     * @return array{restored: int, existing: int, failed: int}
     *
     * @throws RuntimeException when the archive is damaged or can't be restored
     */
    public function restore(string $file): array
    {
        $archive = $this->describe($file);

        $this->refuseUnreadable($archive);

        if ($archive['restore_problem']) {
            throw new RuntimeException($archive['restore_problem']);
        }

        // A cut-off archive only shows at its end, so read it all before writing anything.
        $this->reader->records($this->disk(), $this->path($file))->each(fn () => null);

        $model = new $archive['model'];
        $columns = $this->columns($model);
        $totals = ['restored' => 0, 'existing' => 0, 'failed' => 0];

        $this->reader->records($this->disk(), $this->path($file))
            ->chunk(self::RESTORE_BATCH)
            ->each(function ($records) use ($model, $columns, &$totals) {
                foreach ($this->restoreBatch($model, $columns, $records->values()->collect()) as $key => $count) {
                    $totals[$key] += $count;
                }
            });

        return $totals;
    }

    /**
     * Why a model's archives can be viewed but not restored, if they can't.
     */
    public function restoreProblem(string $modelClass): ?string
    {
        $model = new $modelClass;
        $columns = $this->columns($model);
        $visible = $model->getVisible();

        $missing = array_values(array_intersect($columns, $visible
            ? array_diff($columns, $visible)
            : $model->getHidden()));

        // Archives hold what toArray() gives, which leaves these out.
        return $missing
            ? 'Archives of this model leave out its hidden fields: '.implode(', ', $missing).'.'
            : null;
    }

    /**
     * @param  array<int, string>  $columns
     * @param  Collection<int, array>  $records
     * @return array{restored: int, existing: int, failed: int}
     */
    protected function restoreBatch(Model $model, array $columns, Collection $records): array
    {
        $key = $model->getKeyName();
        $valid = $records->filter(fn ($record) => is_array($record) && filled($record[$key] ?? null));
        $existing = $model->newQueryWithoutScopes()->whereKey($valid->pluck($key)->all())->toBase()->pluck($key)->flip();
        $missing = $valid->reject(fn (array $record) => $existing->has($record[$key]))
            ->map(fn (array $record) => $this->toRow($model, $columns, $record))
            ->values();

        $restored = $this->insert($model, $missing);

        return [
            'restored' => $restored,
            'existing' => $existing->count(),
            'failed' => $records->count() - $existing->count() - $restored,
        ];
    }

    /**
     * Insert the rows and say how many went in. If the batch is refused, each
     * row is tried alone, so one whose user is gone doesn't hold back the rest.
     *
     * Goes around the model, so restoring fires no events.
     */
    protected function insert(Model $model, Collection $rows): int
    {
        if ($rows->isEmpty()) {
            return 0;
        }

        try {
            $model->newQueryWithoutScopes()->toBase()->insert($rows->all());

            return $rows->count();
        } catch (QueryException) {
            return $rows->filter(function (array $row) use ($model) {
                try {
                    return $model->newQueryWithoutScopes()->toBase()->insert($row);
                } catch (QueryException) {
                    return false;
                }
            })->count();
        }
    }

    /**
     * An archived record as a database row: real columns only, with dates and
     * casts turned back into what the table stores.
     */
    protected function toRow(Model $model, array $columns, array $record): array
    {
        $values = array_intersect_key($record, array_flip($columns));

        foreach ($values as $column => $value) {
            // Archived as UTC, stored in the app's timezone.
            if (is_string($value) && $this->isDate($model, $column)) {
                $values[$column] = Carbon::parse($value)->setTimezone(config('app.timezone'));
            }
        }

        $attributes = $model->newInstance()->forceFill($values)->getAttributes();

        // Every row in an insert needs the same columns, in the same order.
        return array_merge(array_fill_keys(array_keys($values), null), array_intersect_key($attributes, $values));
    }

    protected function isDate(Model $model, string $column): bool
    {
        return in_array($column, $model->getDates(), true)
            || Str::startsWith((string) ($model->getCasts()[$column] ?? ''), ['date', 'immutable_date', 'custom_datetime']);
    }

    /**
     * @return array<int, string>
     */
    protected function columns(Model $model): array
    {
        return $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());
    }

    protected function isAllowed(string $modelClass): bool
    {
        return in_array($modelClass, (array) config('archive.models'), true)
            && in_array(Archiveable::class, class_uses_recursive($modelClass), true);
    }

    protected function isArchiveFile(string $file): bool
    {
        return preg_match('/\A'.self::FILE_PATTERN.'\z/', $file) === 1;
    }

    protected function refuseUnreadable(array $archive): void
    {
        if ($archive['error']) {
            throw new RuntimeException($archive['error']);
        }
    }

    protected function description(string $file, array $details): array
    {
        return $details + [
            'file' => $file,
            'model' => null,
            'encrypted' => Str::endsWith($file, '.enc'),
            'record_count' => 0,
            'exported_at' => null,
            'filters' => [],
            'error' => null,
            'restore_problem' => null,
        ];
    }

    protected function withoutPath(RuntimeException $exception, string $file): string
    {
        return str_replace($this->path($file), $file, $exception->getMessage());
    }

    protected function disk(): string
    {
        return (string) config('archive.disk');
    }

    protected function folder(): string
    {
        return trim((string) config('archive.path'), '/');
    }

    protected function path(string $file): string
    {
        return $this->folder().'/'.$file;
    }
}
