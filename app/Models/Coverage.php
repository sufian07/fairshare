<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An area and a skill together: someone may do plumbing in the north but only painting in the south.
 *
 * @property string $area
 * @property string $skill
 */
class Coverage extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
