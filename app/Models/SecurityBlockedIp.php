<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SecurityBlockedIp extends Model
{
    public const CACHE_KEY = 'cybershield_active_blocked_ips';

    protected $fillable = [
        'ip_address',
        'reason',
        'blocked_by',
        'is_active',
        'expires_at',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'expires_at' => 'datetime',
    ];

    /**
     * Check whether the given IP address is currently actively blocked.
     */
    public static function isIpBlocked(?string $ip): bool
    {
        if (empty($ip)) {
            return false;
        }

        try {
            $blocked = Cache::remember(self::CACHE_KEY, now()->addSeconds(60), function () {
                if (!Schema::hasTable('security_blocked_ips')) {
                    return [];
                }

                return self::query()
                    ->where('is_active', true)
                    ->where(function ($q) {
                        $q->whereNull('expires_at')
                          ->orWhere('expires_at', '>', now());
                    })
                    ->pluck('ip_address')
                    ->all();
            });

            return in_array($ip, $blocked, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Clear the cached blocklist immediately after any block/unblock change.
     */
    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Non-blocking
        }
    }
}

