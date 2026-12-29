<?php

namespace App\Modules\Paths\Models;

use App\Modules\Companies\Models\CompanyMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone who takes the courses of a path in its order. Taking them off the path leaves their courses as they are. */
class PathMember extends Model
{
    protected $table = 'learning_path_members';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['added_at' => 'datetime'];
    }

    /** @return BelongsTo<LearningPath, $this> */
    public function path(): BelongsTo
    {
        return $this->belongsTo(LearningPath::class, 'learning_path_id');
    }

    /** @return BelongsTo<CompanyMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(CompanyMember::class, 'company_member_id');
    }
}
