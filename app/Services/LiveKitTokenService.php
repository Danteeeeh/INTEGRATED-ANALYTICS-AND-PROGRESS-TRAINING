<?php

namespace App\Services;

use App\Exceptions\LiveKitTokenRejectedException;
use App\Models\LiveKitSetting;
use App\Models\User;
use App\Models\VirtualClass;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Creates short-lived LiveKit participant JWTs without requiring a separate
 * Node.js service. API secrets remain on the Laravel server.
 */
class LiveKitTokenService
{
    /**
     * Normalized WebSocket URL (trimmed, unquoted, scheme lowercased, without
     * a trailing slash or /rtc suffix).
     */
    public function serverUrl(): string
    {
        return $this->normalizeUrl($this->resolveSettingValue('url', 'services.livekit.url', 'LIVEKIT_URL'));
    }

    /**
     * Safe configuration summary for Super Admin diagnostics (never exposes API secret).
     *
     * @return array{
     *     configured: bool,
     *     source: string,
     *     url: string,
     *     api_key_preview: ?string,
     *     has_api_key: bool,
     *     has_api_secret: bool,
     *     has_db_secret: bool,
     *     verify_token: bool,
     *     problem: ?string
     * }
     */
    public function configSummary(): array
    {
        $db = LiveKitSetting::current();
        $url = $this->serverUrl();
        $key = $this->apiKey();
        $secret = $this->apiSecret();
        $problem = $this->diagnose();

        $source = 'none';
        if ($db && (filled($db->url) || filled($db->api_key) || $db->hasStoredSecret())) {
            $source = 'database';
        } elseif (filled(config('services.livekit.url')) || filled(config('services.livekit.api_key')) || filled(config('services.livekit.api_secret'))) {
            $source = 'config';
        } elseif ($url !== '' || $key !== '' || $secret !== '') {
            $source = 'runtime_env';
        }

        return [
            'configured' => $problem === null,
            'source' => $source,
            'url' => $url,
            'api_key_preview' => $key !== '' ? Str::limit($key, 8, '…') : null,
            'has_api_key' => $key !== '',
            'has_api_secret' => $secret !== '',
            'has_db_secret' => $db ? $db->hasStoredSecret() : false,
            'verify_token' => $this->verifyTokenEnabled(),
            'problem' => $problem,
        ];
    }

    /**
     * Active server-to-server connectivity test for Super Admin Settings.
     * Signs a short-lived RoomService token and calls ListRooms on LiveKit so
     * key/secret/URL/clock issues are diagnosed immediately.
     *
     * @return array{
     *     ok: bool,
     *     http_status: ?int,
     *     duration_ms: int,
     *     rooms_count: ?int,
     *     clock_offset: ?int,
     *     message: string
     * }
     */
    public function testConnection(): array
    {
        $problem = $this->diagnose();
        if ($problem !== null) {
            return [
                'ok' => false,
                'http_status' => null,
                'duration_ms' => 0,
                'rooms_count' => null,
                'clock_offset' => null,
                'message' => $problem,
            ];
        }

        $started = hrtime(true);
        $now = time() + $this->cachedClockOffset();
        $adminToken = $this->sign([
            'iss' => $this->apiKey(),
            'sub' => 'lms-diagnostic',
            'nbf' => $now - 60,
            'iat' => $now - 60,
            'exp' => $now + 60,
            'jti' => bin2hex(random_bytes(8)),
            'video' => [
                'roomList' => true,
            ],
        ], $this->apiSecret());

        try {
            $response = Http::withToken($adminToken)
                ->acceptJson()
                ->timeout(6)
                ->post($this->twirpUrl('ListRooms'), (object) []);

            $durationMs = (int) round((hrtime(true) - $started) / 1_000_000);
            $clockOffset = $this->extractClockOffsetFromResponse($response);

            if ($response->successful()) {
                if ($clockOffset !== null && abs($clockOffset) > 15) {
                    $this->rememberClockOffset($clockOffset);
                }

                $rooms = $response->json('rooms');
                $count = is_array($rooms) ? count($rooms) : 0;

                return [
                    'ok' => true,
                    'http_status' => $response->status(),
                    'duration_ms' => $durationMs,
                    'rooms_count' => $count,
                    'clock_offset' => $clockOffset,
                    'message' => "LiveKit connected ({$this->serverUrl()}) in {$durationMs}ms. API key and secret verified ({$count} active room(s)).",
                ];
            }

            if (in_array($response->status(), [401, 403], true) && $clockOffset !== null && abs($clockOffset) > 5) {
                $this->rememberClockOffset($clockOffset);
            }

            return [
                'ok' => false,
                'http_status' => $response->status(),
                'duration_ms' => $durationMs,
                'rooms_count' => null,
                'clock_offset' => $clockOffset,
                'message' => $this->formatServerRejectionMessage($response->status(), $response->body()),
            ];
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'http_status' => null,
                'duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
                'rooms_count' => null,
                'clock_offset' => null,
                'message' => 'Could not reach LiveKit server ('.$this->httpBaseUrl().'): '.$exception->getMessage(),
            ];
        }
    }

    /**
     * Human-readable setup problems with the LiveKit configuration. Returns
     * null when everything looks right. These messages are what the Super
     * Admin sees instead of a bare "invalid token" from the LiveKit client.
     */
    public function diagnose(): ?string
    {
        $url = $this->serverUrl();
        $key = $this->apiKey();
        $secret = $this->apiSecret();

        $db = LiveKitSetting::current();
        if ($secret === '' && $db !== null && $db->hasStoredSecret() && $db->safeApiSecret() === null) {
            return 'The saved LiveKit API secret in the database could not be decrypted (APP_KEY may have changed). '
                .'Re-enter and save your LiveKit API secret in Super Admin → Settings → Virtual Classroom (LiveKit), '
                .'or clear the database override to use HostForge environment variables.';
        }

        $missing = [];
        if ($url === '') $missing[] = 'LIVEKIT_URL';
        if ($key === '') $missing[] = 'LIVEKIT_API_KEY';
        if ($secret === '') $missing[] = 'LIVEKIT_API_SECRET';

        if ($missing !== []) {
            return 'LiveKit is not configured — '.implode(', ', $missing).' '.($missing === ['LIVEKIT_URL'] ? 'is' : 'are').' empty. '
                .'Set the LIVEKIT_* values in the HostForge environment variables, then redeploy '
                .'(or run "php artisan config:clear") so the new values are picked up — a cached config keeps serving the old empty values.';
        }

        if (! Str::startsWith(strtolower($url), ['ws://', 'wss://'])) {
            return 'LIVEKIT_URL must be the WebSocket URL of your LiveKit server (for LiveKit Cloud it looks like wss://your-project.livekit.cloud) — '
                .'it is currently set to "'.$url.'". Using an http(s) address or the LiveKit Cloud dashboard URL will fail the signal connection.';
        }

        $livekitHost = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($livekitHost === '') {
            return 'LIVEKIT_URL is missing a host name — expected a full address like wss://your-project.livekit.cloud.';
        }

        $appHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
        if ($appHost !== '' && $livekitHost === $appHost && ! in_array($livekitHost, ['localhost', '127.0.0.1'], true)) {
            return 'LIVEKIT_URL points to this LMS domain ('.$livekitHost.') instead of your LiveKit server (e.g. wss://your-project.livekit.cloud).';
        }

        if (Str::startsWith(strtolower($key), ['ws://', 'wss://', 'http://', 'https://'])) {
            return 'LIVEKIT_API_KEY contains a URL instead of a LiveKit API key — check that LIVEKIT_URL and LIVEKIT_API_KEY are not mixed up.';
        }

        if (preg_match('/\s/', $key) === 1) {
            return 'LIVEKIT_API_KEY contains whitespace — copy only the API key string with no extra spaces or line breaks.';
        }

        if (preg_match('/\s/', $secret) === 1) {
            return 'LIVEKIT_API_SECRET contains whitespace — copy only the API secret string with no extra spaces or line breaks.';
        }

        if (strlen($key) < 8) {
            return 'LIVEKIT_API_KEY looks too short ('.strlen($key).' characters) — copy the full API key from the LiveKit Cloud project settings.';
        }

        if (strlen($secret) < 16) {
            return 'LIVEKIT_API_SECRET looks too short ('.strlen($secret).' characters) — copy the full API secret from the LiveKit Cloud project settings.';
        }

        if (hash_equals($key, $secret)) {
            return 'LIVEKIT_API_KEY and LIVEKIT_API_SECRET are set to the same value — copy both distinct credentials from your LiveKit project settings.';
        }

        return null;
    }

    /**
     * The setup warning worth showing for one class, or null when there is
     * nothing to warn about. The classroom and both class-details pages read
     * this, so the warning appears — and stays quiet — in the same situations
     * on every page that leads to the room.
     *
     * Returning null does not mean the configuration is fine: legacy
     * external-provider classes do not use LiveKit at all, and a class that was
     * cancelled, is already over, or has not been created yet cannot be joined,
     * where the warning would be noise rather than help.
     */
    public function diagnoseForClass(VirtualClass $virtualClass): ?string
    {
        if ($virtualClass->meeting_provider !== VirtualClass::PROVIDER_LIVEKIT) {
            return null;
        }

        if (! in_array($virtualClass->status, [VirtualClass::STATUS_SCHEDULED, VirtualClass::STATUS_ONGOING], true)) {
            return null;
        }

        if ($virtualClass->hasEnded()) {
            return null;
        }

        return $this->diagnose();
    }

    /**
     * The setup warning for a page that lists several classes, or null when
     * there is nothing to say. A list shows one warning for the whole page, and
     * only when at least one class in the set could still be joined — a page of
     * finished classes stays quiet, exactly like their detail pages.
     *
     * @param  iterable<int, VirtualClass>  $virtualClasses
     */
    public function diagnoseForClasses(iterable $virtualClasses): ?string
    {
        foreach ($virtualClasses as $virtualClass) {
            $problem = $this->diagnoseForClass($virtualClass);
            if ($problem !== null) {
                return $problem;
            }
        }

        return null;
    }

    /**
     * Create the join token. Hardened against the environmental causes of
     * "invalid token" that are not wrong credentials:
     *   1. clock skew — both `nbf` and `iat` share the same 60s backward slack
     *      (so `iat` never defeats `nbf` in strict JWT verifiers) and accept an
     *      optional server-calibrated clock offset;
     *   2. replay detection — every token carries a unique `jti`.
     * The claim set itself stays on the official LiveKit spec:
     * iss (API key), sub (identity), exp/nbf/iat, video grant.
     */
    public function createJoinToken(User $user, VirtualClass $virtualClass, int $clockOffset = 0): string
    {
        $apiKey = $this->apiKey();
        $apiSecret = $this->apiSecret();
        $roomName = trim((string) $virtualClass->livekit_room_name);

        if ($apiKey === '' || $apiSecret === '' || $roomName === '') {
            throw new RuntimeException('LiveKit is not configured for this class.');
        }

        $issuedAt = time() + $clockOffset;
        $videoGrant = [
            'roomJoin' => true,
            'room' => $roomName,
            'canPublish' => true,
            'canSubscribe' => true,
            'canPublishData' => true,
        ];

        // Allow the owning instructor to open the room even if the LiveKit
        // project disables auto-create on roomJoin.
        if ($user->isInstructor() && (int) $user->getKey() === (int) $virtualClass->instructor_id) {
            $videoGrant['roomCreate'] = true;
        }

        $payload = [
            'iss' => $apiKey,
            'sub' => 'user-'.$user->getKey(),
            'name' => (string) ($user->full_name ?: $user->name),
            'nbf' => $issuedAt - 60,
            'iat' => $issuedAt - 60,
            'exp' => $issuedAt + 1740,
            'jti' => bin2hex(random_bytes(8)),
            'video' => $videoGrant,
        ];

        $token = $this->sign($payload, $apiSecret);

        $this->assertTokenIsWellFormed($token, $apiKey, $apiSecret);

        return $token;
    }

    /**
     * Mint a join token and pre-flight it against LiveKit's `/rtc/validate`
     * endpoint when reachable.
     *
     * If LiveKit rejects the token due to server clock skew, we calibrate the
     * timestamp against LiveKit's HTTP `Date` header, cache the offset briefly,
     * and re-issue a valid token transparently. If LiveKit rejects credentials
     * or project matching, a safe diagnostic exception is thrown before the
     * browser connects. Network errors from the backend probe fall back to the
     * locally signed token so firewalls on the web server never block clients.
     */
    public function createVerifiedJoinToken(User $user, VirtualClass $virtualClass): string
    {
        $offset = $this->cachedClockOffset();
        $token = $this->createJoinToken($user, $virtualClass, $offset);

        if (! $this->shouldVerifyWithServer()) {
            return $token;
        }

        $response = $this->probeValidationEndpoint($token);
        if ($response === null) {
            return $token;
        }

        if ($response->successful()) {
            $this->maybeCacheOffsetFromResponse($response, 15);

            return $token;
        }

        // A 404 from /rtc/validate normally means "requested room does not
        // exist yet", not that the token is invalid. The first instructor
        // joins before the room exists, so treating 404 as an auth failure
        // made every new classroom fail even with correct credentials. The
        // browser's WebSocket join (with roomCreate) creates the room.
        if ($response->status() === 404) {
            return $token;
        }

        if (in_array($response->status(), [401, 403], true)) {
            $body = (string) $response->body();

            // An HTML 403 page (e.g. Cloudflare / WAF / reverse proxy blocking
            // server-side PHP probes) is not a LiveKit token rejection; fall
            // back to the locally signed token so the browser can connect.
            if ($response->status() === 403 && $this->looksLikeHtmlProxyResponse($body)) {
                return $token;
            }

            $measuredOffset = $this->extractClockOffsetFromResponse($response);

            if ($measuredOffset !== null && abs($measuredOffset - $offset) > 5) {
                $this->rememberClockOffset($measuredOffset);
                $calibratedToken = $this->createJoinToken($user, $virtualClass, $measuredOffset);
                $retryResponse = $this->probeValidationEndpoint($calibratedToken);

                if ($retryResponse === null || $retryResponse->successful() || $retryResponse->status() === 404) {
                    return $calibratedToken;
                }

                $response = $retryResponse;
            }

            throw new LiveKitTokenRejectedException(
                $this->formatServerRejectionMessage($response->status(), $response->body())
            );
        }

        return $token;
    }

    /**
     * Who is connected to a room right now, straight from LiveKit's
     * RoomService. Returns null when LiveKit is unconfigured, unreachable or
     * answers with an error, so callers can fall back to attendance rows.
     *
     * @return array<int, array{identity: string, name: string, joined_at: ?string}>|null
     */
    public function liveParticipants(string $roomName): ?array
    {
        if ($roomName === '' || $this->diagnose() !== null) {
            return null;
        }

        $token = $this->createServerToken($roomName);

        if ($token === null) {
            return null;
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(4)
                ->post($this->twirpUrl('ListParticipants'), ['room' => $roomName]);

            if (! $response->successful()) {
                return null;
            }

            // state 3 = DISCONNECTED: LiveKit still lists the participant for a
            // short while, but they are not in the room.
            return collect($response->json('participants') ?? [])
                ->filter(fn ($participant) => is_array($participant)
                    && (int) ($participant['state'] ?? 0) !== 3
                    && (string) ($participant['identity'] ?? '') !== '')
                ->map(fn (array $participant) => [
                    'identity' => (string) $participant['identity'],
                    'name' => (string) ($participant['name'] ?? ''),
                    'joined_at' => $participant['joinedAt'] ?? null,
                ])
                ->values()
                ->all();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Delete a room on the server. Every participant is disconnected, which is
     * the only reliable way to close a class for people who never press Leave.
     */
    public function deleteRoom(string $roomName): bool
    {
        if ($roomName === '' || $this->diagnose() !== null) {
            return false;
        }

        $token = $this->createServerToken($roomName);

        if ($token === null) {
            return false;
        }

        try {
            return Http::withToken($token)
                ->acceptJson()
                ->timeout(4)
                ->post($this->twirpUrl('DeleteRoom'), ['room' => $roomName])
                ->successful();
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /**
     * Short-lived room-admin token for RoomService calls. It never reaches the
     * browser; it only authorises ListParticipants / DeleteRoom.
     */
    public function createServerToken(string $roomName): ?string
    {
        $apiKey = $this->apiKey();
        $apiSecret = $this->apiSecret();
        $roomName = trim($roomName);

        if ($apiKey === '' || $apiSecret === '' || $roomName === '') {
            return null;
        }

        $now = time() + $this->cachedClockOffset();

        return $this->sign([
            'iss' => $apiKey,
            'sub' => 'lms-server',
            'nbf' => $now - 60,
            'iat' => $now - 60,
            'exp' => $now + 60,
            'jti' => bin2hex(random_bytes(8)),
            'video' => [
                // One token serves both RoomService calls, and LiveKit checks a
                // different grant for each: ListParticipants needs roomAdmin
                // (plus room), DeleteRoom needs roomCreate. Without roomCreate
                // DeleteRoom answers 401 and the room outlives the ended class.
                'roomAdmin' => true,
                'room' => $roomName,
                'roomCreate' => true,
            ],
        ], $apiSecret);
    }

    /**
     * RoomService lives on the Twirp surface of the same server. LiveKit's
     * WebSocket URL maps to https (wss) or http (ws).
     */
    protected function twirpUrl(string $method): string
    {
        return $this->httpBaseUrl().'/twirp/livekit.RoomService/'.$method;
    }

    protected function validateUrl(): string
    {
        return $this->httpBaseUrl().'/rtc/validate';
    }

    protected function httpBaseUrl(): string
    {
        $url = $this->serverUrl();
        $base = preg_replace('#^wss://#i', 'https://', $url);
        $base = preg_replace('#^ws://#i', 'http://', (string) $base);

        return rtrim((string) $base, '/');
    }

    protected function apiKey(): string
    {
        return $this->normalizeValue($this->resolveSettingValue('api_key', 'services.livekit.api_key', 'LIVEKIT_API_KEY'));
    }

    protected function apiSecret(): string
    {
        return $this->normalizeValue($this->resolveSettingValue('api_secret', 'services.livekit.api_secret', 'LIVEKIT_API_SECRET'));
    }

    protected function verifyTokenEnabled(): bool
    {
        $db = LiveKitSetting::current();
        if ($db !== null && (filled($db->url) || filled($db->api_key) || $db->hasStoredSecret())) {
            return (bool) $db->verify_token;
        }

        return (bool) config('services.livekit.verify_token', false);
    }

    /**
     * Resolve a LiveKit credential from:
     *  1. Admin DB override (`livekit_settings`) when configured;
     *  2. Laravel config (`services.livekit.*`);
     *  3. Runtime container environment (`$_SERVER`/`$_ENV`/`getenv`) outside
     *     unit tests so a stale build-time `bootstrap/cache/config.php` on
     *     HostForge can never mask live environment variables.
     */
    protected function resolveSettingValue(string $dbField, string $configKey, string $envKey): string
    {
        $db = LiveKitSetting::current();
        if ($db !== null) {
            $dbValue = $dbField === 'api_secret' ? $db->safeApiSecret() : $db->{$dbField};
            if (is_string($dbValue) && trim($dbValue) !== '') {
                return $dbValue;
            }
        }

        $configValue = config($configKey);
        if (is_string($configValue) && trim($configValue) !== '') {
            return $configValue;
        }

        if (! app()->runningUnitTests()) {
            $runtime = $_SERVER[$envKey] ?? $_ENV[$envKey] ?? getenv($envKey);
            if (is_string($runtime) && trim($runtime) !== '') {
                return $runtime;
            }
        }

        return '';
    }

    protected function normalizeValue(string $value): string
    {
        $trimmed = trim($value);
        if (strlen($trimmed) >= 2) {
            $first = $trimmed[0];
            $last = $trimmed[strlen($trimmed) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $trimmed = trim(substr($trimmed, 1, -1));
            }
        }

        return $trimmed;
    }

    protected function normalizeUrl(string $url): string
    {
        $normalized = $this->normalizeValue($url);
        if ($normalized === '') {
            return '';
        }

        $normalized = preg_replace('#^wss://#i', 'wss://', $normalized) ?? $normalized;
        $normalized = preg_replace('#^ws://#i', 'ws://', $normalized) ?? $normalized;
        $normalized = preg_replace('#/rtc(?:/v1)?(?:/validate)?/?$#i', '', $normalized) ?? $normalized;

        return rtrim($normalized, '/');
    }

    protected function shouldVerifyWithServer(): bool
    {
        if (app()->runningUnitTests()) {
            return (bool) config('services.livekit.verify_in_tests', false) && $this->serverUrl() !== '';
        }

        if (! $this->verifyTokenEnabled()) {
            return false;
        }

        return $this->serverUrl() !== '';
    }

    protected function probeValidationEndpoint(string $token): ?Response
    {
        try {
            $validateUrl = $this->validateUrl();
            $targetHost = strtolower((string) parse_url($validateUrl, PHP_URL_HOST));
            $appHost = strtolower((string) parse_url((string) config('app.url', ''), PHP_URL_HOST));
            if ($targetHost === '' || ($appHost !== '' && $targetHost === $appHost && ! in_array($targetHost, ['localhost', '127.0.0.1'], true))) {
                return null;
            }

            // Match livekit-client's own /rtc/validate request: pass access_token
            // in the query string without a duplicate Authorization header.
            $response = Http::connectTimeout(2)
                ->timeout(3)
                ->withHeaders([
                    'Accept' => 'application/json, text/plain;q=0.9, */*;q=0.8',
                    'User-Agent' => 'LMS-LiveKit-Validator/1.0',
                ])
                ->get($validateUrl, [
                    'access_token' => $token,
                    'auto_subscribe' => '1',
                    'sdk' => 'js',
                    'protocol' => '16',
                ]);

            if ($response->serverError()) {
                return null;
            }

            return $response;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    protected function looksLikeHtmlProxyResponse(string $body): bool
    {
        return preg_match('/<!doctype\s+html|<html\b|<head\b|<body\b/i', $body) === 1;
    }

    protected function extractClockOffsetFromResponse(Response $response): ?int
    {
        $dateHeader = trim((string) $response->header('Date'));
        if ($dateHeader === '') {
            return null;
        }

        $serverTimestamp = strtotime($dateHeader);
        if ($serverTimestamp === false) {
            return null;
        }

        return $serverTimestamp - time();
    }

    protected function maybeCacheOffsetFromResponse(Response $response, int $thresholdSeconds): void
    {
        $offset = $this->extractClockOffsetFromResponse($response);
        if ($offset !== null && abs($offset) > $thresholdSeconds) {
            $this->rememberClockOffset($offset);
        }
    }

    protected function cachedClockOffset(): int
    {
        $key = $this->clockOffsetCacheKey();
        if ($key === null) {
            return 0;
        }

        try {
            return (int) Cache::get($key, 0);
        } catch (Throwable) {
            return 0;
        }
    }

    protected function rememberClockOffset(int $offset): void
    {
        $key = $this->clockOffsetCacheKey();
        if ($key === null) {
            return;
        }

        try {
            Cache::put($key, $offset, now()->addMinutes(5));
        } catch (Throwable) {
            // Cache failures must never break token generation.
        }
    }

    protected function clockOffsetCacheKey(): ?string
    {
        $url = $this->serverUrl();

        return $url === '' ? null : 'livekit.clock_offset.'.md5($url);
    }

    protected function formatServerRejectionMessage(int $status, string $body): string
    {
        $safeBody = trim($body);
        $secret = $this->apiSecret();
        if ($secret !== '') {
            $safeBody = str_replace($secret, '[redacted]', $safeBody);
        }

        $safeBody = (string) preg_replace(
            '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\b/',
            '[token]',
            $safeBody
        );
        $safeBody = trim((string) preg_replace('/\s+/', ' ', strip_tags($safeBody)));
        $detail = $safeBody !== '' ? Str::limit($safeBody, 160) : 'HTTP '.$status;

        if ($status === 404) {
            return 'LiveKit validation endpoint or room was not found (404: '.$detail.'). '
                .'Verify LIVEKIT_URL points directly to your LiveKit server host (e.g. wss://your-project.livekit.cloud) with no extra path.';
        }

        if (stripos($safeBody, 'signature') !== false) {
            return 'LiveKit rejected the token signature (401). Confirm LIVEKIT_API_SECRET matches LIVEKIT_API_KEY and LIVEKIT_URL for the same LiveKit project, '
                .'then redeploy or run "php artisan config:clear".';
        }

        if (stripos($safeBody, 'api key') !== false || stripos($safeBody, 'key not found') !== false) {
            return 'LiveKit did not recognize LIVEKIT_API_KEY ('.$status.': '.$detail.'). '
                .'Confirm LIVEKIT_API_KEY and LIVEKIT_URL belong to the same LiveKit project, then run "php artisan config:clear".';
        }

        if (stripos($safeBody, 'expired') !== false || stripos($safeBody, 'not valid yet') !== false) {
            return 'LiveKit rejected the token timestamp ('.$status.': '.$detail.'). Check that the server clock is synchronized with NTP.';
        }

        return 'LiveKit rejected the classroom token ('.$status.': '.$detail.'). '
            .'Verify LIVEKIT_URL, LIVEKIT_API_KEY, and LIVEKIT_API_SECRET belong to the same LiveKit project, then run "php artisan config:clear".';
    }

    /**
     * HS256 JWT with a compact header, shared by the join and server tokens.
     */
    protected function sign(array $payload, string $secret): string
    {
        $header = ['typ' => 'JWT', 'alg' => 'HS256'];
        $segments = [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        ];
        $signingInput = implode('.', $segments);
        $signature = hash_hmac('sha256', $signingInput, $secret, true);

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    /**
     * Prove the token we just signed actually verifies with the configured
     * secret before it reaches the browser. A malformed token fails here with
     * a clear message instead of surfacing as "invalid token" in the room.
     */
    protected function assertTokenIsWellFormed(string $token, string $apiKey, string $apiSecret): void
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new RuntimeException('LiveKit token generation produced a malformed token.');
        }

        [$head, $body, $signature] = $parts;
        $expected = $this->base64UrlEncode(hash_hmac('sha256', $head.'.'.$body, $apiSecret, true));
        if (! hash_equals($expected, $signature)) {
            throw new RuntimeException('LiveKit token signature verification failed — the API key and API secret do not belong together.');
        }

        $claims = json_decode($this->base64UrlDecode($body), true);
        if (! is_array($claims) || ($claims['iss'] ?? null) !== $apiKey) {
            throw new RuntimeException('LiveKit token claims are malformed.');
        }
    }

    protected function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'));
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
