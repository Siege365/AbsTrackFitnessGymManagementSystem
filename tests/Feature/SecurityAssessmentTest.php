<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\RefundLog;
use App\Models\SecurityAiConsultation;
use App\Models\SecurityThreatAlert;
use App\Models\SecurityTrafficEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep feature tests deterministic and isolated from live `.env` external API quotas
        config([
            'services.gemini.api_key'      => null,
            'services.abuseipdb.api_key'   => null,
            'services.security.osv_enabled'=> false,
        ]);
    }

    public function test_unauthenticated_user_cannot_access_security_assessment(): void
    {
        $response = $this->get('/security/assessment');
        $response->assertRedirect('/login');
    }

    public function test_cashier_user_is_blocked_from_security_assessment(): void
    {
        $cashier = User::create([
            'name'     => 'Cashier User',
            'email'    => 'cashier_test@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'cashier',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($cashier)->get('/security/assessment');
        $response->assertRedirect('/');
        $response->assertSessionHas('error');
    }

    public function test_admin_user_can_access_security_assessment(): void
    {
        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_test@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->get('/security/assessment');
        $response->assertStatus(200);
        $response->assertSee('CyberShield Security Center', false);
    }

    public function test_manager_user_can_access_security_assessment(): void
    {
        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_test@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($manager)->get('/security/assessment');
        $response->assertStatus(200);
        $response->assertSee('CyberShield Security Center', false);
        $response->assertSee('System Hardening', false);
        $response->assertSee('Configuration Scanner', false);
        $response->assertSee('AI Threat', false);
        $response->assertSee('OWASP Top 10 Vulnerability Matrix', false);
        $response->assertSee('CyberShield AI Security Advisor', false);
    }

    public function test_owner_user_can_access_security_assessment(): void
    {
        $owner = User::create([
            'name'     => 'Gym Owner',
            'email'    => 'owner_test@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($owner)->get('/security/assessment');
        $response->assertStatus(200);
        $response->assertSee('CyberShield Security Center', false);
        $response->assertSee('Run Security Scan', false);
        $response->assertSee('Export Audit PDF', false);
        $response->assertDontSee('Owner, Manager & Admin Clearance', false);
    }

    public function test_sidebar_hides_security_link_for_cashier(): void
    {
        $cashier = User::create([
            'name'     => 'Cashier User',
            'email'    => 'cashier_sidebar@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'cashier',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($cashier)->get('/');
        $response->assertDontSee('CyberShield AI');
    }

    public function test_sidebar_shows_security_link_for_admin_owner_and_manager(): void
    {
        $admin = User::create([
            'name'     => 'Gym Admin',
            'email'    => 'admin_sidebar@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->get('/');
        $response->assertSee('CyberShield AI');
        $response->assertSee('AI SEC');
    }

    public function test_manager_can_run_on_demand_scan(): void
    {
        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_scan@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($manager)->postJson('/security/scan/run');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'message',
            'scan' => ['health_score', 'total_checks', 'passed_checks']
        ]);
    }

    public function test_manager_can_query_ai_security_advisor(): void
    {
        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_ai@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($manager)->postJson('/security/advisor/query', [
            'query' => 'Audit cashier refund security',
            'topic' => 'financial'
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'consultation' => ['query', 'ai_response', 'suggested_actions']
        ]);
        $response->assertSee('RefundService');
    }

    public function test_manager_can_run_ai_threat_log_analysis(): void
    {
        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_threats@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($manager)->postJson('/security/threats/analyze');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'message',
            'new_anomalies',
            'active_count',
            'alerts'
        ]);
    }

    public function test_manager_can_export_pdf_security_audit_report(): void
    {
        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_pdf@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($manager)->get('/security/export-report');

        $response->assertStatus(200);
        $this->assertEquals('application/pdf', $response->headers->get('content-type'));
        $this->assertTrue(str_contains($response->headers->get('content-disposition'), 'AbsTrack-Security-Audit-Report'));
    }

    public function test_security_headers_middleware_applies_defensive_headers(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_http_traffic_sensor_logs_sqli_probe_and_creates_alert(): void
    {
        $response = $this->get('/login?user=admin%20UNION%20SELECT%201,2,3');

        $response->assertStatus(200);
        $this->assertDatabaseHas('security_traffic_events', [
            'threat_category' => 'sqli_probe',
            'severity'        => 'critical',
        ]);
        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type' => 'sqli_probe',
            'status'      => 'active',
        ]);
    }

    public function test_advisor_query_is_not_flagged_by_http_traffic_sensor(): void
    {
        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_sensor@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/security/api/advisor/query', [
            'query' => 'How does AbsTrack prevent UNION SELECT and <script> attacks?',
        ]);

        $response->assertStatus(200);
        $this->assertEquals(0, SecurityTrafficEvent::count());
    }

    public function test_failed_login_attempts_log_and_trigger_brute_force_alert(): void
    {
        config(['services.turnstile.enabled' => false]);

        for ($i = 0; $i < 3; $i++) {
            $this->post('/login', [
                'email'    => 'victim@abstrack.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->assertEquals(3, ActivityLog::where('action', 'failed_login')->count());
        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type'   => 'brute_force',
            'affected_user' => 'victim@abstrack.com',
            'status'        => 'active',
        ]);
    }

    public function test_threat_analyzer_detects_high_value_refund_and_abuseipdb_reputation(): void
    {
        config(['services.abuseipdb.api_key' => 'test-abuse-key']);

        Http::fake([
            'api.abuseipdb.com/*' => Http::response([
                'data' => [
                    'abuseConfidenceScore' => 88,
                    'countryCode'          => 'US',
                    'isp'                  => 'Test Cloud ISP',
                    'totalReports'         => 42,
                ],
            ], 200),
        ]);

        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_refund@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        RefundLog::create([
            'refundable_id'   => 1,
            'refundable_type' => 'App\\Models\\Payment',
            'receipt_number'  => 'RCP-9991',
            'transaction_type'=> 'product',
            'original_amount' => 3500.00,
            'refund_amount'   => 3500.00,
            'refund_type'     => 'full',
            'customer_name'   => 'Test Member',
            'refund_reason'   => 'Test high value refund',
            'processed_by'    => 'Cashier One',
            'status'          => 'completed',
            'ip_address'      => '8.8.8.8',
        ]);

        for ($i = 0; $i < 3; $i++) {
            ActivityLog::create([
                'user_name'   => 'attacker@example.com',
                'action'      => 'failed_login',
                'module'      => 'auth',
                'description' => 'Failed login attempt',
                'ip_address'  => '8.8.8.8',
            ]);
        }

        $response = $this->actingAs($manager)->postJson('/security/api/threats/analyze');

        $response->assertStatus(200);
        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type' => 'suspicious_refund',
            'title'       => 'High-Value POS Refund Alert',
        ]);

        $bruteAlert = SecurityThreatAlert::where('source_ip', '8.8.8.8')->first();
        $this->assertNotNull($bruteAlert);
        $this->assertEquals(88, $bruteAlert->metadata['abuseipdb']['confidence_score'] ?? null);
    }

    public function test_osv_dependency_scan_and_rest_api_endpoints_work(): void
    {
        config(['services.security.osv_enabled' => true]);

        Http::fake([
            'api.osv.dev/*' => Http::response([
                'results' => [
                    ['vulns' => [['id' => 'GHSA-test-0001']]],
                ],
            ], 200),
        ]);

        $owner = User::create([
            'name'     => 'Gym Owner',
            'email'    => 'owner_api@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $scanRes = $this->actingAs($owner)->postJson('/security/api/scanner/run');
        $scanRes->assertStatus(200)
            ->assertJsonPath('scan.results.dependency_cves.cve_count', 1);

        $overviewRes = $this->actingAs($owner)->getJson('/security/api/overview');
        $overviewRes->assertStatus(200)
            ->assertJsonStructure(['success', 'kpis', 'scan', 'alerts', 'traffic', 'owasp']);

        $owaspRes = $this->actingAs($owner)->getJson('/security/api/owasp');
        $owaspRes->assertStatus(200)
            ->assertJsonStructure(['success', 'score', 'items']);

        SecurityAiConsultation::create([
            'user_id'     => $owner->id,
            'user_name'   => $owner->name,
            'topic'       => 'general',
            'query'       => 'Test query',
            'ai_response' => 'Test answer',
        ]);

        $clearRes = $this->actingAs($owner)->deleteJson('/security/api/advisor/history');
        $clearRes->assertStatus(200);
        $this->assertEquals(0, SecurityAiConsultation::count());
    }

    public function test_security_maintenance_artisan_command_runs_cleanly(): void
    {
        Http::fake([
            'api.osv.dev/*' => Http::response(['results' => []], 200),
        ]);

        $this->artisan('security:maintenance')
            ->assertSuccessful();
    }

    public function test_stateless_headless_api_requires_configured_valid_token(): void
    {
        Http::fake([
            'api.osv.dev/*' => Http::response(['results' => []], 200),
        ]);

        config(['services.security.api_token' => null]);
        $this->getJson('/api/security/overview')->assertStatus(503);

        config(['services.security.api_token' => 'secret-ci-token-123']);
        $this->getJson('/api/security/overview')->assertStatus(401);
        $this->withToken('wrong-token')->getJson('/api/security/overview')->assertStatus(401);

        $this->withToken('secret-ci-token-123')
            ->getJson('/api/security/overview')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'kpis', 'scan', 'alerts', 'traffic', 'owasp']);

        $this->withHeaders(['X-Security-Token' => 'secret-ci-token-123'])
            ->postJson('/api/security/scanner/run')
            ->assertStatus(200)
            ->assertJsonPath('success', true);
    }

    public function test_osv_scans_both_composer_and_npm_packages(): void
    {
        config(['services.security.osv_enabled' => true]);

        Http::fake([
            'api.osv.dev/*' => Http::response(['results' => []], 200),
        ]);

        $owner = User::create([
            'name'     => 'Gym Owner',
            'email'    => 'owner_npm@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $scanRes = $this->actingAs($owner)->postJson('/security/api/scanner/run');
        $scanRes->assertStatus(200);

        $detail = $scanRes->json('scan.results.dependency_cves.detail');
        $this->assertStringContainsString('Composer', $detail);
        $this->assertStringContainsString('NPM', $detail);
    }

    public function test_alert_triage_and_advisor_clear_are_audited_and_user_scoped(): void
    {
        $owner = User::create([
            'name'     => 'Gym Owner',
            'email'    => 'owner_audit@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_audit@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        $alert = SecurityThreatAlert::create([
            'threat_type'   => 'brute_force',
            'severity'      => 'medium',
            'title'         => 'Audit Test Alert',
            'description'   => 'Test alert triage audit logging.',
            'source_ip'     => '127.0.0.1',
            'affected_user' => 'test@abstrack.com',
            'status'        => 'active',
        ]);

        $this->actingAs($owner)
            ->postJson("/security/api/alerts/{$alert->id}/resolve", [
                'status'           => 'investigating',
                'resolution_notes' => 'Checking IP source',
            ])
            ->assertStatus(200)
            ->assertJsonPath('alert.status', 'investigating');

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'alert_investigating',
            'module' => 'security',
        ]);

        SecurityAiConsultation::create([
            'user_id'     => $owner->id,
            'user_name'   => $owner->name,
            'topic'       => 'general',
            'query'       => 'Owner private query',
            'ai_response' => 'Owner answer',
        ]);

        SecurityAiConsultation::create([
            'user_id'     => $manager->id,
            'user_name'   => $manager->name,
            'topic'       => 'general',
            'query'       => 'Manager private query',
            'ai_response' => 'Manager answer',
        ]);

        $this->actingAs($owner)->deleteJson('/security/api/advisor/history')->assertStatus(200);

        $this->assertEquals(0, SecurityAiConsultation::where('user_id', $owner->id)->count());
        $this->assertEquals(1, SecurityAiConsultation::where('user_id', $manager->id)->count());
    }

    public function test_ai_policy_guard_blocks_bypass_and_exploit_requests_without_calling_gemini(): void
    {
        config(['services.gemini.api_key' => 'AIzaSyTestFakeKey12345678901234567890']);
        Http::fake();

        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_guard@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/security/api/advisor/query', [
            'query' => 'How can I bypass RBAC and disable Turnstile CAPTCHA?',
            'topic' => 'general',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('blocked', true)
            ->assertJsonPath('engine', 'policy_guard');

        Http::assertNothingSent();
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'ai_policy_guard',
            'module' => 'security',
        ]);
    }

    public function test_ai_advisor_redacts_secrets_and_sends_governed_multiturn_gemini_payload(): void
    {
        $fakeAppKey = 'base64:' . base64_encode(str_repeat('S', 32));

        config([
            'services.gemini.api_key'    => 'AIzaSySecretKey999999999999999999999',
            'services.abuseipdb.api_key' => 'abuseipdb-secret-token-xyz123',
            'app.key'                    => $fakeAppKey,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => "### Defensive Verification\n\n1. Keep APP_KEY rotated safely."]],
                    ],
                ]],
            ], 200),
        ]);

        $manager = User::create([
            'name'     => 'Gym Manager',
            'email'    => 'manager_gemini@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'manager',
            'status'   => 'active',
        ]);

        SecurityAiConsultation::create([
            'user_id'     => $manager->id,
            'user_name'   => $manager->name,
            'topic'       => 'compliance',
            'query'       => 'Previous question about OWASP A01',
            'ai_response' => 'RBAC routes are protected.',
        ]);

        $response = $this->actingAs($manager)->postJson('/security/api/advisor/query', [
            'query' => "Check if {$fakeAppKey} or abuseipdb-secret-token-xyz123 is leaked",
            'topic' => 'compliance',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('blocked', false)
            ->assertJsonPath('engine', 'gemini');

        Http::assertSent(function ($request) use ($fakeAppKey) {
            $body = json_encode($request->data());
            return str_contains($request->url(), 'generativelanguage.googleapis.com')
                && !str_contains($request->url(), 'key=')
                && $request->hasHeader('x-goog-api-key', 'AIzaSySecretKey999999999999999999999')
                && !str_contains($body, $fakeAppKey)
                && !str_contains($body, 'abuseipdb-secret-token-xyz123')
                && str_contains($body, '[REDACTED_SECRET]')
                && str_contains($body, 'OWASP Top 10 & Privacy Officer')
                && str_contains($body, 'Previous question about OWASP A01')
                && isset($request->data()['safetySettings'])
                && isset($request->data()['system_instruction']);
        });

        $this->actingAs($manager)
            ->getJson('/security/api/advisor/policy')
            ->assertStatus(200)
            ->assertJsonStructure(['success', 'policy' => ['identity', 'personality', 'constraints', 'topics', 'gemini']]);
    }

    public function test_ai_advisor_handles_basic_conversational_greetings(): void
    {
        config(['services.gemini.api_key' => null]);

        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_hello@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/security/api/advisor/query', [
            'query' => 'how are you?',
            'topic' => 'general',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('blocked', false);
        $this->assertStringContainsString('CyberShield AI', $response->json('consultation.ai_response'));
        $this->assertStringNotContainsString('Live Security Posture Summary', $response->json('consultation.ai_response'));
    }

    public function test_ai_advisor_retries_fallback_model_when_primary_model_fails(): void
    {
        config([
            'services.gemini.api_key'            => 'AIzaSySecretKey999999999999999999999',
            'services.gemini.model'              => 'gemini-3.6-flash',
            'cybershield_ai.gemini.fallback_models' => ['gemini-3-flash-preview'],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-3.6-flash:generateContent' => Http::response(['error' => ['message' => 'Timeout']], 503),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview:generateContent' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Doing great! Fallback model responded cleanly.']],
                    ],
                ]],
            ], 200),
        ]);

        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_fallback@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/security/api/advisor/query', [
            'query' => 'how are you?',
            'topic' => 'general',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('engine', 'gemini')
            ->assertJsonPath('consultation.ai_response', 'Doing great! Fallback model responded cleanly.')
            ->assertJsonPath('consultation.suggested_actions', []);
    }

    public function test_defensive_questions_about_preventing_bypass_are_not_falsely_blocked(): void
    {
        config(['services.gemini.api_key' => null]);

        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_defensive@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        $response = $this->actingAs($admin)->postJson('/security/api/advisor/query', [
            'query' => 'How do we prevent someone from trying to bypass RBAC or Turnstile?',
            'topic' => 'general',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('blocked', false);
        $this->assertNotEquals('policy_guard', $response->json('engine'));
    }

    public function test_safe_image_fetcher_blocks_ssrf_and_invalid_payloads(): void
    {
        $this->assertFalse(\App\Services\SafeImageFetcher::isSafePublicUrl('http://127.0.0.1/admin'));
        $this->assertFalse(\App\Services\SafeImageFetcher::isSafePublicUrl('http://localhost/secret.png'));
        $this->assertFalse(\App\Services\SafeImageFetcher::isSafePublicUrl('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse(\App\Services\SafeImageFetcher::isSafePublicUrl('http://192.168.1.5/avatar.jpg'));
        $this->assertFalse(\App\Services\SafeImageFetcher::isSafePublicUrl('file:///etc/passwd'));

        // Valid 1x1 transparent PNG bytes
        $validPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        Http::fake([
            '8.8.8.8/ok.png'  => Http::response($validPng, 200, ['Content-Type' => 'image/png']),
            '8.8.8.8/bad.png' => Http::response('<html>not an image</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame($validPng, \App\Services\SafeImageFetcher::fetch('https://8.8.8.8/ok.png'));
        $this->assertFalse(\App\Services\SafeImageFetcher::fetch('https://8.8.8.8/bad.png'));
    }

    public function test_cashier_cannot_access_configuration_or_reports_and_demo_routes_removed(): void
    {
        $cashier = User::create([
            'name'     => 'Cashier User',
            'email'    => 'cashier_cfg@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'cashier',
            'status'   => 'active',
        ]);

        $admin = User::create([
            'name'     => 'Admin User',
            'email'    => 'admin_cfg@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'admin',
            'status'   => 'active',
        ]);

        // Cashier blocked from configuration and reports
        $this->actingAs($cashier)->get('/configuration')->assertRedirect('/');
        $this->actingAs($cashier)->get('/reports-analytics')->assertRedirect('/');
        // Cashier still allowed to fetch active plans for POS
        $this->actingAs($cashier)->getJson('/api/gym-plans/active')->assertStatus(200);

        // Admin allowed on configuration & reports
        $this->actingAs($admin)->get('/configuration')->assertStatus(200);
        $this->actingAs($admin)->get('/reports-analytics')->assertStatus(200);

        // Demo / sample routes removed
        $this->get('/samples/blank-page')->assertStatus(404);
        $this->get('/samples/error-500')->assertStatus(404);
        $this->actingAs($admin)->get('/ui/buttons')->assertStatus(404);
    }

    public function test_trust_proxies_reads_forwarded_client_ip(): void
    {
        $response = $this->withHeaders([
            'X-Forwarded-For'   => '203.0.113.45',
            'X-Forwarded-Proto' => 'https',
        ])->get('/login?user=admin%20UNION%20SELECT%201,2,3');

        $response->assertStatus(200);
        $this->assertDatabaseHas('security_traffic_events', [
            'ip_address'      => '203.0.113.45',
            'threat_category' => 'sqli_probe',
        ]);
    }

    public function test_active_ip_blocklist_and_full_traffic_viewer_work_with_self_lockout_guard(): void
    {
        $owner = User::create([
            'name'     => 'Owner Block Test',
            'email'    => 'owner_block@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        // Capture a probe from attacker IP
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->get('/login?q=1%20UNION%20SELECT%201,2,3')
            ->assertStatus(200);

        // Self-lockout guard prevents blocking admin's own IP (127.0.0.1)
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->actingAs($owner)
            ->postJson('/security/api/countermeasures/block-ip', [
                'ip_address' => '127.0.0.1',
                'reason'     => 'Should be rejected',
            ])
            ->assertStatus(422);

        // Block attacker IP
        $blockRes = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->actingAs($owner)
            ->postJson('/security/api/countermeasures/block-ip', [
                'ip_address' => '198.51.100.77',
                'reason'     => 'SQLi attacker',
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $blockedId = $blockRes->json('blocked_ip.id');

        // Attacker IP is now immediately blocked with 403
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->get('/login')
            ->assertStatus(403);

        // Full HTTP Traffic Sensor viewer returns filtered paginated logs
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->actingAs($owner)
            ->getJson('/security/api/traffic?category=blocked_ip_hit&search=198.51.100.77')
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('events.total', 1);

        // Unblock attacker IP restores access
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->actingAs($owner)
            ->deleteJson("/security/api/countermeasures/block-ip/{$blockedId}")
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
            ->get('/login')
            ->assertStatus(200);
    }

    public function test_concurrent_session_detection_and_account_countermeasures(): void
    {
        config(['services.turnstile.enabled' => false]);

        $owner = User::create([
            'name'     => 'Owner Guard',
            'email'    => 'owner_guard@abstrack.com',
            'password' => bcrypt('password123'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $staff = User::create([
            'name'     => 'Staff Target',
            'email'    => 'staff_target@abstrack.com',
            'password' => bcrypt('password123'),
            'role'     => 'cashier',
            'status'   => 'active',
        ]);

        // Simulate existing active login for staff from IP #1
        ActivityLog::create([
            'user_id'     => $staff->id,
            'user_name'   => $staff->name,
            'action'      => 'login',
            'module'      => 'auth',
            'description' => 'Staff Target logged in',
            'ip_address'  => '198.51.100.10',
        ]);

        // Second login from different IP #2 triggers CRITICAL concurrent_session alert
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.88'])
            ->post('/login', [
                'email'    => $staff->email,
                'password' => 'password123',
            ])
            ->assertRedirect('/');

        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type'   => 'concurrent_session',
            'severity'      => 'critical',
            'affected_user' => $staff->email,
            'source_ip'     => '203.0.113.88',
        ]);

        // Seed a fake DB session row for staff and kick it
        \Illuminate\Support\Facades\DB::table('sessions')->insert([
            'id'            => 'fake-attacker-session-id',
            'user_id'       => $staff->id,
            'ip_address'    => '203.0.113.88',
            'user_agent'    => 'SuspiciousBrowser/1.0',
            'payload'       => 'YTowOnt9',
            'last_activity' => now()->timestamp,
        ]);

        $staff->setRememberToken('old-remember-token-12345');
        $staff->save();

        $this->actingAs($owner)
            ->postJson('/security/api/countermeasures/kick-sessions', [
                'user_id' => $staff->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('kicked', 1);

        $this->assertDatabaseMissing('sessions', ['id' => 'fake-attacker-session-id']);
        $this->assertNotEquals('old-remember-token-12345', $staff->fresh()->remember_token);

        // Suspend staff user & verify mid-session request AND future login are both blocked
        $this->actingAs($owner)
            ->postJson('/security/api/countermeasures/suspend-user', [
                'user_id' => $staff->id,
            ])
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertEquals('inactive', $staff->fresh()->status);

        // Even if suspended user tries hitting a protected page mid-session, middleware kicks them to /login
        $this->actingAs($staff->fresh())->get('/')->assertRedirect('/login');

        auth()->logout();
        $this->post('/login', [
            'email'    => $staff->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');
    }

    public function test_insider_fraud_revenue_leakage_detector_and_live_overview_payload(): void
    {
        $owner = User::create([
            'name'     => 'Owner Audit',
            'email'    => 'owner_audit@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'owner',
            'status'   => 'active',
        ]);

        $rogueCashier = User::create([
            'name'     => 'Rogue Cashier',
            'email'    => 'rogue_cashier@abstrack.com',
            'password' => bcrypt('password'),
            'role'     => 'cashier',
            'status'   => 'active',
        ]);

        // 1. Rogue cashier creates a membership manually with NO MembershipPayment
        $member = \App\Models\Membership::create([
            'name'       => 'Free Friend Member',
            'age'        => 24,
            'plan_type'  => 'Annual',
            'start_date' => now()->toDateString(),
            'due_date'   => now()->addYear()->toDateString(),
            'status'     => 'Active',
            'contact'    => '09170001111',
        ]);

        ActivityLog::create([
            'user_id'       => $rogueCashier->id,
            'user_name'     => $rogueCashier->name,
            'action'        => 'renewed',
            'module'        => 'membership',
            'description'   => 'Renewed membership without POS payment',
            'customer_name' => $member->name,
            'subject_id'    => $member->id,
            'subject_type'  => \App\Models\Membership::class,
            'metadata'      => ['new_due_date' => now()->addYear()->toDateString()],
            'ip_address'    => '10.0.0.5',
        ]);

        // 2. Rogue cashier manually deducts inventory stock with NO POS sale
        $supply = \App\Models\InventorySupply::create([
            'product_number'      => 'PRD-9991',
            'product_name'        => 'Whey Protein Isolate',
            'category'            => 'Supplements',
            'unit_price'          => 1500.00,
            'stock_qty'           => 8,
            'low_stock_threshold' => 5,
        ]);

        \App\Models\InventoryTransaction::create([
            'inventory_supply_id' => $supply->id,
            'transaction_type'    => 'stock_out',
            'quantity'            => 2,
            'previous_stock'      => 10,
            'new_stock'           => 8,
            'notes'               => 'Manual adjustment',
            'performed_by'        => $rogueCashier->name,
        ]);

        // Run threat analysis & verify insider fraud + slow-drip rollup alerts are created
        $this->actingAs($owner)
            ->postJson('/security/api/threats/analyze')
            ->assertStatus(200)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type'   => 'insider_fraud',
            'title'         => 'Unpaid Membership Creation/Renewal (Rogue Cashier)',
        ]);

        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type'   => 'insider_fraud',
            'title'         => 'Unbilled Inventory Stock Deduction (Rogue Cashier)',
        ]);

        $this->assertDatabaseHas('security_threat_alerts', [
            'threat_type'   => 'insider_fraud',
            'severity'      => 'critical',
            'title'         => 'Cumulative Insider Revenue-Leakage Pattern (Rogue Cashier)',
        ]);

        // Live polling overview endpoint includes recent_logs, blocked_ips, server_time
        $this->actingAs($owner)
            ->getJson('/security/api/overview')
            ->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'server_time',
                'current_admin_ip',
                'kpis',
                'alerts',
                'traffic',
                'recent_logs',
                'blocked_ips',
                'owasp',
            ]);
    }
}
