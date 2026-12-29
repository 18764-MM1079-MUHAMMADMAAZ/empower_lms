<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;
use Livewire\Attributes\Url;

/** For a Livewire page with a table that can be sorted by its headings (x-ui.th). Needs WithPagination. */
trait SortsTable
{
    /** A key of sortable(), with a minus in front for descending. Comes from the address: only used after sorting(). */
    #[Url(except: '')]
    public string $sort = '';

    /** @return array<string, string> database column by the name used in the heading; the first one sorts at the start */
    abstract protected function sortable(): array;

    /** For lists that begin with the newest. */
    protected function startsDescending(): bool
    {
        return false;
    }

    public function sortBy(string $name): void
    {
        [$current, $direction] = $this->sorting();
        $this->sort = $name === $current && $direction === 'asc' ? '-'.$name : $name;
        $this->resetPage();
    }

    /** @return array{string, 'asc'|'desc'} */
    public function sorting(): array
    {
        $name = ltrim($this->sort, '-');

        return isset($this->sortable()[$name]) ? [$name, str_starts_with($this->sort, '-') ? 'desc' : 'asc'] : [(string) array_key_first($this->sortable()), $this->startsDescending() ? 'desc' : 'asc'];
    }

    /**
     * @template TBuilder of Builder
     *
     * @param  TBuilder  $query
     * @param  string  $key  unique, so that no row appears on two pages
     * @return TBuilder
     */
    protected function sorted(Builder $query, string $key): Builder
    {
        [$name, $direction] = $this->sorting();

        return $query->orderBy($this->sortable()[$name], $direction)->orderBy($key, $direction);
    }
}
