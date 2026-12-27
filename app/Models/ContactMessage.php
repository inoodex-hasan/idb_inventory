<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ContactMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'team_id',
        'name',
        'email',
        'subject',
        'message',
        'status',
        'ip_address',
    ];
}
