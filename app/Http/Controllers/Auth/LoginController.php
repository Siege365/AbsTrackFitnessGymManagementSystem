<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\SecurityThreatAlert;
use App\Rules\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
            $request->session()->regenerate();

            ActivityLog::create([
                'user_id'     => Auth::id(),
                'user_name'   => Auth::user()->name,
                'action'      => 'login',
                'module'      => 'auth',
                'description' => Auth::user()->name . ' logged in',
                'ip_address'  => $request->ip(),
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
}
