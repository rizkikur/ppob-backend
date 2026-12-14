<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Model;

class ApiAvailabilityControl extends Model
{
    protected $fillable = ['key', 'is_enabled', 'changed_by_admin_id'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
