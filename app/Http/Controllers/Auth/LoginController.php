<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SecurityThreatAlert;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $rules = [
            'email' => ['required', 'email'],
            'password' => ['required'],
        ];

        if (config('services.turnstile.enabled') && config('services.turnstile.secret_key')) {
            $rules['cf-turnstile-response'] = ['required', new Turnstile];
        }

        $validated = $request->validate($rules);

        $credentials = [
            'email'    => $validated['email'],
            'password' => $validated['password'],
        ];

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();

            // Block suspended / inactive accounts from signing in
            if (($user->status ?? 'active') === 'inactive') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                ActivityLog::create([
                    'user_id'     => $user->id,
                    'user_name'   => $user->name,
                    'action'      => 'failed_login',
                    'module'      => 'auth',
                    'description' => "Blocked login attempt for suspended account ({$user->email})",
                    'ip_address'  => $request->ip(),
                ]);

                throw ValidationException::withMessages([
                    'email' => __('This account has been suspended by an administrator.'),
                ]);
            }

            $request->session()->regenerate();
            $ipAddress = $request->ip() ?? '127.0.0.1';
            $userAgent = substr((string) $request->userAgent(), 0, 250);

            $this->detectConcurrentSession($user, $request->session()->getId(), $ipAddress, $userAgent);

            ActivityLog::create([
                'user_id'     => $user->id,
                'user_name'   => $user->name,
                'action'      => 'login',
                'module'      => 'auth',
                'description' => $user->name . ' logged in',
                'ip_address'  => $ipAddress,
                'metadata'    => ['user_agent' => $userAgent],
            ]);

            return redirect()->intended('/');
        }

        $attemptedEmail = (string) $request->input('email');
        $ipAddress = $request->ip() ?? '127.0.0.1';

        ActivityLog::create([
            'user_id'     => null,
            'user_name'   => $attemptedEmail ?: 'Unknown',
            'action'      => 'failed_login',
            'module'      => 'auth',
            'description' => 'Failed login attempt for ' . ($attemptedEmail ?: 'unknown email'),
            'ip_address'  => $ipAddress,
            'metadata'    => ['user_agent' => substr((string) $request->userAgent(), 0, 200)],
        ]);

        // Escalate brute-force velocity spikes (>= 3 failed attempts in 10 minutes)
        $recentFailures = ActivityLog::where('action', 'failed_login')
            ->where(function ($q) use ($ipAddress, $attemptedEmail) {
                $q->where('ip_address', $ipAddress)
                  ->orWhere('user_name', $attemptedEmail);
            })
            ->where('created_at', '>=', now()->subMinutes(10))
            ->count();

        if ($recentFailures >= 3) {
            $alreadyActive = SecurityThreatAlert::where('threat_type', 'brute_force')
                ->where('source_ip', $ipAddress)
                ->where('status', 'active')
                ->where('created_at', '>=', now()->subMinutes(15))
                ->exists();

            if (!$alreadyActive) {
                SecurityThreatAlert::create([
                    'threat_type'   => 'brute_force',
                    'severity'      => $recentFailures >= 5 ? 'high' : 'medium',
                    'title'         => 'Failed Authentication Velocity Spike',
                    'description'   => "Detected {$recentFailures} consecutive failed login attempts targeting {$attemptedEmail} from IP {$ipAddress} within 10 minutes.",
                    'source_ip'     => $ipAddress,
                    'affected_user' => $attemptedEmail ?: 'Unknown',
                    'metadata'      => ['failure_count' => $recentFailures],
                    'status'        => 'active',
                ]);
            }
        }

        throw ValidationException::withMessages([
            'email' => __('The provided credentials do not match our records.'),
        ]);
    }

    public function logout(Request $request)
    {
        $user = Auth::user();

        if ($user) {
            ActivityLog::create([
                'user_id'     => $user->id,
                'user_name'   => $user->name,
                'action'      => 'logout',
                'module'      => 'auth',
                'description' => $user->name . ' logged out',
                'ip_address'  => $request->ip(),
            ]);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    /**
     * Detect concurrent active sessions / overlapping multi-IP logins for the same account.
     */
    protected function detectConcurrentSession($user, string $currentSessionId, string $newIp, string $newUa): void
    {
        try {
            $existingIp = null;
            $existingCount = 0;

            if (Schema::hasTable('sessions')) {
                $otherSessions = DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $currentSessionId)
                    ->where('last_activity', '>=', now()->subMinutes(30)->timestamp)
                    ->get();

                $conflicting = $otherSessions->first(function ($sess) use ($newIp, $newUa) {
                    $ipDiff = !empty($sess->ip_address) && $sess->ip_address !== $newIp;
                    $uaDiff = !empty($sess->user_agent) && $newUa !== '' && $sess->user_agent !== $newUa;
                    return $ipDiff || $uaDiff;
                });

                if ($conflicting) {
                    $existingIp = $conflicting->ip_address ?: 'Unknown IP';
                    $existingCount = $otherSessions->count();
                }
            }

            // Also check recent login ActivityLogs from a different IP within 30 minutes (without logout)
            if (!$existingIp) {
                $recentDifferentLogin = ActivityLog::where('user_id', $user->id)
                    ->where('action', 'login')
                    ->where('ip_address', '!=', $newIp)
                    ->where('created_at', '>=', now()->subMinutes(30))
                    ->latest()
                    ->first();

                if ($recentDifferentLogin) {
                    $loggedOutAfter = ActivityLog::where('user_id', $user->id)
                        ->where('action', 'logout')
                        ->where('ip_address', $recentDifferentLogin->ip_address)
                        ->where('created_at', '>', $recentDifferentLogin->created_at)
                        ->exists();

                    if (!$loggedOutAfter) {
                        $existingIp = $recentDifferentLogin->ip_address;
                        $existingCount = max(1, $existingCount);
                    }
                }
            }

            if (!$existingIp) {
                return;
            }

            $title = "Concurrent Session Detected ({$user->email})";
            $alreadyActive = SecurityThreatAlert::where('threat_type', 'concurrent_session')
                ->where('title', $title)
                ->where('status', 'active')
                ->where('created_at', '>=', now()->subMinutes(15))
                ->exists();

            if (!$alreadyActive) {
                SecurityThreatAlert::create([
                    'threat_type'   => 'concurrent_session',
                    'severity'      => 'critical',
                    'title'         => $title,
                    'description'   => "Account {$user->name} ({$user->email}, role: {$user->role}) signed in from {$newIp} while an active session already existed from {$existingIp}. Verify authorization or revoke other sessions immediately.",
                    'source_ip'     => $newIp,
                    'affected_user' => $user->email,
                    'metadata'      => [
                        'user_id'           => $user->id,
                        'existing_ip'       => $existingIp,
                        'new_ip'            => $newIp,
                        'existing_sessions' => $existingCount,
                    ],
                    'status'        => 'active',
                ]);
            }
        } catch (\Throwable $e) {
            // Never block login due to telemetry exception
        }
    }
}
