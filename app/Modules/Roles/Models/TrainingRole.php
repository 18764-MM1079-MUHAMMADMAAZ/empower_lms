<?php

namespace App\Modules\Roles\Models;

use Database\Factories\TrainingRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Decides which courses a member gets. It gives no permissions; access roles do that. */
#[Fillable(['key', 'name', 'is_active'])]
#[UseFactory(TrainingRoleFactory::class)]
class TrainingRole extends Model
{
    /** @use HasFactory<TrainingRoleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
