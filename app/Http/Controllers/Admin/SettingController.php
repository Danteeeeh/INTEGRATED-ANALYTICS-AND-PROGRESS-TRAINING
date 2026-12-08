<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveKitSetting;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LiveKitTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(
        private AuditService $audit,
        private LiveKitTokenService $livekit,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', User::class);

        $settings = [
            'login_max_attempts' => config('lms.login_max_attempts'),
            'password_min_length' => config('lms.password_min_length'),
            'api_rate_limit' => config('lms.api_rate_limit'),
            'export_chunk_size' => config('lms.export_chunk_size'),
            'registration_default_status' => config('lms.registration_default_status'),
            'dev_seed_password' => config('lms.dev_seed_password'),
        ];

        return view('admin.settings.index', [
            'settings' => $settings,
            'livekit' => $this->livekit->configSummary(),
            'livekitDb' => LiveKitSetting::current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', User::class);

        $validated = $request->validate([
            'login_max_attempts' => 'required|integer|min:1|max:100',
            'password_min_length' => 'required|integer|min:4|max:64',
            'api_rate_limit' => 'required|integer|min:1|max:10000',
            'export_chunk_size' => 'required|integer|min:10|max:10000',
            'registration_default_status' => 'required|in:pending,active',
            'dev_seed_password' => 'nullable|string|min:4',
        ]);

        $old = [
            'login_max_attempts' => config('lms.login_max_attempts'),
            'password_min_length' => config('lms.password_min_length'),
            'api_rate_limit' => config('lms.api_rate_limit'),
            'export_chunk_size' => config('lms.export_chunk_size'),
            'registration_default_status' => config('lms.registration_default_status'),
            'dev_seed_password' => config('lms.dev_seed_password'),
        ];

        $envUpdates = [];
        $envUpdates['LMS_LOGIN_MAX_ATTEMPTS'] = $validated['login_max_attempts'];
        $envUpdates['LMS_PASSWORD_MIN_LENGTH'] = $validated['password_min_length'];
        $envUpdates['LMS_API_RATE_LIMIT'] = $validated['api_rate_limit'];
        $envUpdates['LMS_REGISTRATION_STATUS'] = $validated['registration_default_status'];

        if (isset($validated['dev_seed_password']) && ! empty($validated['dev_seed_password'])) {
            $envUpdates['LMS_DEV_SEED_PASSWORD'] = $validated['dev_seed_password'];
        }

        $envPath = base_path('.env');
        if (file_exists($envPath)) {
            $envContent = file_get_contents($envPath);
            foreach ($envUpdates as $key => $value) {
                $pattern = '/^'.preg_quote($key, '/').'=.*/m';
                if (preg_match($pattern, $envContent)) {
                    $envContent = preg_replace($pattern, $key.'='.$value, $envContent);
                } else {
                    $envContent .= "\n".$key.'='.$value."\n";
                }
            }
            file_put_contents($envPath, $envContent);
        }

        $this->audit->log($request->user(), 'settings.updated', 'settings', null, $old, $validated, $request);

        session()->flash('success', 'Settings updated successfully.');

        return redirect()->route('admin.settings.index');
    }

    public function updateLiveKit(Request $request): RedirectResponse
    {
        $this->authorize('viewAny', User::class);

        $validated = $request->validate([
            'livekit_url' => ['nullable', 'string', 'max:255'],
            'livekit_api_key' => ['nullable', 'string', 'max:255'],
            'livekit_api_secret' => ['nullable', 'string', 'max:500'],
            'clear_livekit_override' => ['nullable', 'boolean'],
            'livekit_verify_token' => ['nullable', 'boolean'],
        ]);

        $record = LiveKitSetting::query()->orderBy('id')->first() ?? new LiveKitSetting;
        $oldUrl = $record->url;

        if ($request->boolean('clear_livekit_override')) {
            $record->url = null;
            $record->api_key = null;
            $record->api_secret = null;
            $record->verify_token = false;
            $record->updated_by = $request->user()->id;
            $record->save();

            $this->audit->log(
                $request->user(),
                'livekit_settings_cleared',
                LiveKitSetting::class,
                $record->id,
                ['url' => $oldUrl],
                ['cleared' => true],
                $request
            );

            return redirect()
                ->route('admin.settings.index', ['#livekit-settings'])
                ->with('success', 'LiveKit database override cleared — now reading from server environment variables.');
        }

        $url = trim((string) ($validated['livekit_url'] ?? ''));
        if ($url !== '' && preg_match('#^https://#i', $url)) {
            // LiveKit Cloud users often copy https:// instead of wss://; normalize automatically.
            $url = (string) preg_replace('#^https://#i', 'wss://', $url);
        }

        $record->url = $url !== '' ? $url : null;
        if (filled($validated['livekit_api_key'] ?? null)) {
            $record->api_key = trim((string) $validated['livekit_api_key']);
        } elseif ($url === '') {
            $record->api_key = null;
        }

        $secretUpdated = false;
        if (filled($validated['livekit_api_secret'] ?? null)) {
            $record->api_secret = trim((string) $validated['livekit_api_secret']);
            $secretUpdated = true;
        }

        $record->verify_token = $request->boolean('livekit_verify_token', false);
        $record->updated_by = $request->user()->id;
        $record->save();

        $this->audit->log(
            $request->user(),
            'livekit_settings_updated',
            LiveKitSetting::class,
            $record->id,
            ['url' => $oldUrl],
            [
                'url' => $record->url,
                'has_api_key' => filled($record->api_key),
                'api_secret_updated' => $secretUpdated,
                'verify_token' => $record->verify_token,
            ],
            $request
        );

        return redirect()
            ->route('admin.settings.index', ['#livekit-settings'])
            ->with('success', 'LiveKit Virtual Classroom settings saved. Click "Test LiveKit Connection" to verify.');
    }

    public function testLiveKit(Request $request): JsonResponse
    {
        $this->authorize('viewAny', User::class);

        $result = $this->livekit->testConnection();

        return response()->json($result, $result['ok'] ? 200 : 422);
    }
}
