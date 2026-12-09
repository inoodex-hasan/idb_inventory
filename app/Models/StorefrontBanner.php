<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StorefrontBanner extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'team_id',
        'title',
        'subtitle',
        'image',
        'link_url',
        'position',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];
}
