<?php

use App\Http\Controllers\SecurityAssessmentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| CyberShield Headless Security REST API (/api/security/*)
|--------------------------------------------------------------------------
| Authenticated via Bearer token or X-Security-Token (SECURITY_API_TOKEN)
| for CI/CD gates, uptime monitors, and external SOC automation.
*/
Route::middleware(['security.token', 'throttle:20,1'])
    ->prefix('security')
    ->name('api.security.')
    ->group(function () {
        Route::get('/overview', [SecurityAssessmentController::class, 'overview'])->name('overview');
        Route::post('/scanner/run', [SecurityAssessmentController::class, 'runScan'])->name('scanner.run');
        Route::post('/threats/analyze', [SecurityAssessmentController::class, 'analyzeLogs'])->name('threats.analyze');
        Route::get('/owasp', [SecurityAssessmentController::class, 'getOwasp'])->name('owasp');
    });

