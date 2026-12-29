<?php

namespace App\Modules\Scorm\Models;

use Illuminate\Database\Eloquent\Model;

/** How far someone is in a package, and what the package wants to remember about it. */
class ScormState extends Model
{
    protected $attributes = ['completion' => 'incomplete', 'success' => 'unknown', 'seconds' => 0];
}
