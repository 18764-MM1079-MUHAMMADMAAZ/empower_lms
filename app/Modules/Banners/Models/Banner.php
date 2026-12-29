<?php

namespace App\Modules\Banners\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A picture from Empower above the courses of every learner. A deleted one keeps its row, not its picture. */
class Banner extends Model
{
    use SoftDeletes;

    /** The private disk for uploads. */
    public const string DISK = 'lessons';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_shown' => 'boolean'];
    }

    /** @param  Builder<self>  $query */
    public function scopeShown(Builder $query): void
    {
        $query->where('is_shown', true);
    }

    /** @param  Builder<self>  $query */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /** Changes with the picture, so browsers can keep a picture without ever showing an old one. */
    public function pictureUrl(): string
    {
        return route('banner', ['banner' => $this, 'v' => substr(hash('sha256', $this->picture_path), 0, 12)]);
    }
}
