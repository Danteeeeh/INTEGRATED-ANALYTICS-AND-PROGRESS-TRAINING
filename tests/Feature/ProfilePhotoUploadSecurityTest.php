<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserPreference;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoUploadSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_photo_with_embedded_php_is_rejected_before_replacing_the_current_photo(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'profile_photo_path' => 'profile-photos/current.png',
        ]);

        Storage::disk('public')->put('profile-photos/current.png', 'existing photo');

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );

        $file = UploadedFile::fake()->createWithContent(
            'avatar.png',
            $png."<?php echo 'safe'; ?>"
        );

        $response = $this->actingAs($user)->put(route('profile.update'), [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'profile_photo' => $file,
        ]);

        $response->assertSessionHasErrors([
            'profile_photo' => 'The file contains suspicious content and cannot be uploaded.',
        ]);

        $this->assertSame('profile-photos/current.png', $user->fresh()->profile_photo_path);
        Storage::disk('public')->assertExists('profile-photos/current.png');
        $this->assertDatabaseCount('media_files', 0);
    }

    public function test_all_four_roles_render_profile_with_correct_dashboard_and_sidebar(): void
    {
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $cases = [
            [User::factory()->admin()->create(['status' => 'active']), route('admin.dashboard'), 'role-admin'],
            [User::factory()->instructor()->create(['status' => 'active']), route('instructor.dashboard'), 'role-instructor'],
            [User::factory()->aaStaff()->create(['status' => 'active']), route('aa.dashboard'), 'role-aa-staff'],
            [User::factory()->student()->create(['status' => 'active']), route('student.dashboard'), 'role-student'],
        ];

        foreach ($cases as [$user, $expectedDashboard, $expectedBodyClass]) {
            $this->actingAs($user)
                ->get(route('profile.edit'))
                ->assertOk()
                ->assertSee($expectedDashboard, false)
                ->assertSee($expectedBodyClass, false)
                ->assertSee('Profile &amp; Security', false);
        }
    }

    public function test_user_can_update_profile_photo_preferences_and_password(): void
    {
        Storage::fake('public');
        $this->seed([RoleSeeder::class, PermissionSeeder::class]);

        $user = User::factory()->student()->create([
            'status' => 'active',
            'password' => Hash::make('OldPass123!'),
        ]);

        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='
        );
        $validPhoto = UploadedFile::fake()->createWithContent('me.png', $png);

        // 1. Update personal info + photo
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'phone' => '09171234567',
                'address' => 'Quezon City',
                'profile_photo' => $validPhoto,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Profile information updated successfully.');

        $user->refresh();
        $this->assertSame('Maria', $user->first_name);
        $this->assertSame('Santos', $user->last_name);
        $this->assertSame('09171234567', $user->phone);
        $this->assertSame('Quezon City', $user->address);
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);

        // Uploaded photo renders on profile and in topbar avatar
        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('storage/'.$user->profile_photo_path, false);

        // 2. Remove photo
        $oldPath = $user->profile_photo_path;
        $this->actingAs($user)
            ->put(route('profile.update'), [
                'first_name' => 'Maria',
                'last_name' => 'Santos',
                'remove_photo' => '1',
            ])
            ->assertRedirect();

        $this->assertNull($user->fresh()->profile_photo_path);
        Storage::disk('public')->assertMissing($oldPath);

        // 3. Update notification preferences
        $this->actingAs($user)
            ->put(route('profile.preferences.update'), [
                'email_notifications' => '1',
                'weekly_summary' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Notification preferences updated successfully.');

        $this->assertSame('1', UserPreference::where('user_id', $user->id)->where('key', 'email_notifications')->value('value'));
        $this->assertSame('0', UserPreference::where('user_id', $user->id)->where('key', 'in_app_notifications')->value('value'));
        $this->assertSame('1', UserPreference::where('user_id', $user->id)->where('key', 'weekly_summary')->value('value'));

        // 4. Reject wrong current password, accept valid password change
        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'WrongPass!',
                'password' => 'NewSecurePass99!',
                'password_confirmation' => 'NewSecurePass99!',
            ])
            ->assertSessionHasErrors('current_password');

        $this->actingAs($user)
            ->put(route('profile.password.update'), [
                'current_password' => 'OldPass123!',
                'password' => 'NewSecurePass99!',
                'password_confirmation' => 'NewSecurePass99!',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Password updated successfully.');

        $this->assertTrue(Hash::check('NewSecurePass99!', $user->fresh()->password));
    }
}
