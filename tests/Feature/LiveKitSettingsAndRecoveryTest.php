<?php

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveKitSetting;
use App\Models\User;
use App\Models\VirtualClass;
use App\Services\LiveKitTokenService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LiveKitSettingsAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructor;

    private User $student;

    private ClassModel $class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $this->admin = User::factory()->admin()->create(['status' => 'active']);
        $this->instructor = User::factory()->instructor()->create(['status' => 'active']);
        $this->student = User::factory()->student()->create(['status' => 'active']);

        $course = Course::factory()->create(['status' => 'published']);
        $this->class = ClassModel::factory()->create([
            'course_id' => $course->id,
            'instructor_id' => $this->instructor->id,
            'status' => 'active',
        ]);

        Enrollment::create([
            'student_id' => $this->student->id,
            'class_id' => $this->class->id,
            'status' => Enrollment::STATUS_ACTIVE,
            'enrolled_at' => now(),
        ]);
    }

    public function test_admin_can_save_db_livekit_credentials_and_issue_tokens_without_env(): void
    {
        config([
            'services.livekit.url' => null,
            'services.livekit.api_key' => null,
            'services.livekit.api_secret' => null,
        ]);

        // Paste https:// URL — controller normalizes it to wss:// automatically.
        $this->actingAs($this->admin)
            ->put(route('admin.settings.livekit.update'), [
                'livekit_url' => 'https://school-demo.livekit.cloud',
                'livekit_api_key' => 'APIdbkey12345',
                'livekit_api_secret' => 'db-super-secret-value-987654',
                'livekit_verify_token' => 1,
            ])
            ->assertRedirect();

        $setting = LiveKitSetting::current();
        $this->assertNotNull($setting);
        $this->assertSame('wss://school-demo.livekit.cloud', $setting->url);
        $this->assertTrue($setting->hasStoredSecret());
        $this->assertSame('db-super-secret-value-987654', $setting->safeApiSecret());

        // Plaintext secret must never leak on the Settings page.
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('wss://school-demo.livekit.cloud')
            ->assertDontSee('db-super-secret-value-987654');

        // Student token endpoint immediately works from DB credentials.
        $room = VirtualClass::create([
            'course_id' => $this->class->course_id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'DB-Backed LiveKit Session',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => null, // Also tests auto-heal for missing room name!
            'status' => VirtualClass::STATUS_ONGOING,
            'created_by' => $this->instructor->id,
        ]);

        $response = $this->actingAs($this->student)
            ->postJson(route('student.classes.virtual_classes.token', [$this->class, $room]))
            ->assertOk()
            ->assertJsonPath('url', 'wss://school-demo.livekit.cloud');

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotEmpty($room->fresh()->livekit_room_name);
    }

    public function test_admin_can_test_livekit_connection_and_non_admins_are_forbidden(): void
    {
        config([
            'services.livekit.url' => 'wss://verify-test.livekit.cloud',
            'services.livekit.api_key' => 'APIverifykey123',
            'services.livekit.api_secret' => 'verify-secret-key-987654',
        ]);

        $this->actingAs($this->student)
            ->postJson(route('admin.settings.livekit.test'))
            ->assertForbidden();

        $this->actingAs($this->instructor)
            ->put(route('admin.settings.livekit.update'), ['livekit_url' => 'wss://evil.example'])
            ->assertForbidden();

        Http::fake([
            'https://verify-test.livekit.cloud/twirp/livekit.RoomService/ListRooms' => Http::response([
                'rooms' => [['name' => 'lms-room-1']],
            ], 200),
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.settings.livekit.test'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('rooms_count', 1);

        // Clear DB override returns cleanly to config/env
        LiveKitSetting::create([
            'url' => 'wss://override.livekit.cloud',
            'api_key' => 'APIoverride123',
            'api_secret' => 'override-secret-123456',
            'verify_token' => true,
        ]);

        $this->actingAs($this->admin)
            ->put(route('admin.settings.livekit.update'), ['clear_livekit_override' => 1])
            ->assertRedirect();

        $summary = app(LiveKitTokenService::class)->configSummary();
        $this->assertSame('config', $summary['source']);
        $this->assertSame('wss://verify-test.livekit.cloud', $summary['url']);
    }

    public function test_admin_can_disable_verify_token_and_csp_whitelists_db_livekit_host(): void
    {
        config([
            'services.livekit.url' => null,
            'services.livekit.api_key' => null,
            'services.livekit.api_secret' => null,
        ]);

        // Unchecking pre-flight verification sends 0 (or omits the field) and must save false.
        $this->actingAs($this->admin)
            ->put(route('admin.settings.livekit.update'), [
                'livekit_url' => 'wss://csp-db-host.livekit.cloud',
                'livekit_api_key' => 'APIcspkey12345',
                'livekit_api_secret' => 'csp-super-secret-value-987654',
                'livekit_verify_token' => '0',
            ])
            ->assertRedirect();

        $setting = LiveKitSetting::current();
        $this->assertNotNull($setting);
        $this->assertFalse((bool) $setting->verify_token);

        $room = VirtualClass::create([
            'course_id' => $this->class->course_id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'CSP DB LiveKit Session',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-'.$this->class->id.'-csptest123456',
            'status' => VirtualClass::STATUS_ONGOING,
            'created_by' => $this->instructor->id,
        ]);

        $response = $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.room', [$this->class, $room]))
            ->assertOk();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://csp-db-host.livekit.cloud', $csp);
        $this->assertStringContainsString('wss://csp-db-host.livekit.cloud', $csp);
    }

    public function test_html_403_proxy_response_on_validate_falls_back_cleanly_instead_of_503(): void
    {
        config([
            'services.livekit.url' => 'wss://waf-test.livekit.cloud',
            'services.livekit.api_key' => 'APIwafkey12345',
            'services.livekit.api_secret' => 'waf-super-secret-value-987654',
            'services.livekit.verify_in_tests' => true,
        ]);

        Http::fake([
            'https://waf-test.livekit.cloud/rtc/validate*' => Http::response(
                '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body>Cloudflare WAF</body></html>',
                403
            ),
        ]);

        $room = VirtualClass::create([
            'course_id' => $this->class->course_id,
            'class_id' => $this->class->id,
            'instructor_id' => $this->instructor->id,
            'title' => 'WAF Fallback Session',
            'meeting_date' => now()->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'),
            'end_time' => now()->addHour()->format('H:i:s'),
            'meeting_provider' => VirtualClass::PROVIDER_LIVEKIT,
            'livekit_room_name' => 'lms-class-'.$this->class->id.'-waffallback123',
            'status' => VirtualClass::STATUS_ONGOING,
            'created_by' => $this->instructor->id,
        ]);

        $this->actingAs($this->instructor)
            ->postJson(route('instructor.classes.virtual_classes.token', [$this->class, $room]))
            ->assertOk()
            ->assertJsonStructure(['url', 'token', 'identity', 'name']);

        // Enhanced instructor show page renders the live room monitor & student portal link
        $this->actingAs($this->instructor)
            ->get(route('instructor.classes.virtual_classes.show', [$this->class, $room]))
            ->assertOk()
            ->assertSee('Live Room Monitor')
            ->assertSee("This Session's Direct Portal Link", false)
            ->assertSee('Join Virtual Classroom');
    }
}
