<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityTrafficEvent extends Model
{
    protected $fillable = [
        'ip_address',
        'method',
        'path',
        'user_agent',
        'threat_category',
        'severity',
        'payload_snippet',
        'status_code',
        'user_id',
        'user_name',
    ];

    /**
     * Scope events within recent hours.
     */
    public function scopeRecentHours($query, int $hours = 24)
    {
        return $query->where('created_at', '>=', now()->subHours($hours));
    }
}

