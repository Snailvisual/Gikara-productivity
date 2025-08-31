<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Calendar\Event as GoogleEvent;
use Illuminate\Support\Facades\Schema;

class GoogleCalendarController extends Controller
{
    /**
     * Arahkan pengguna ke halaman otentikasi Google.
     */
    public function redirectToGoogle()
    {
        // Minta akses offline agar kita mendapatkan refresh token
        // Minta scope untuk membaca dan menulis event kalender
        return Socialite::driver('google')
            ->scopes(['https://www.googleapis.com/auth/calendar.events', 'https://www.googleapis.com/auth/calendar.readonly'])
            ->with(["access_type" => "offline", "prompt" => "consent select_account"])
            ->redirect();
    }

    /**
     * Tangani callback dari Google setelah otentikasi.
     */
    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->user();
            $user = Auth::user();

            // Simpan token ke database
            $user->update([
                'google_access_token' => $googleUser->token,
                'google_refresh_token' => $googleUser->refreshToken,
                'google_token_expires_at' => now()->addSeconds($googleUser->expiresIn),
            ]);

            // Ambil timezone default kalender primary user
            try {
                $client = new GoogleClient();
                $client->setClientId(config('services.google.client_id'));
                $client->setClientSecret(config('services.google.client_secret'));
                $client->setRedirectUri(config('services.google.redirect'));
                $client->setAccessType('offline');
                $client->setScopes([GoogleCalendar::CALENDAR_READONLY, GoogleCalendar::CALENDAR_EVENTS]);
                $client->setAccessToken([
                    'access_token' => $user->google_access_token,
                    'refresh_token' => $user->google_refresh_token,
                ]);
                $service = new GoogleCalendar($client);
                $primary = $service->calendarList->get('primary');
                if ($primary && $primary->getTimeZone()) {
                    $user->update(['google_timezone' => $primary->getTimeZone()]);
                }
            } catch (\Throwable $e) {
                // Lewati jika gagal, tidak kritis
            }

            return redirect()->route('calendar.index')->with('success', 'Berhasil menautkan akun Google Calendar!');
        } catch (\Exception $e) {
            return redirect()->route('calendar.index')->with('error', 'Gagal menautkan akun Google Calendar. Silakan coba lagi.');
        }
    }

    /**
     * Memutuskan akun Google yang tertaut dan mencabut token jika memungkinkan.
     */
    public function disconnect()
    {
        $user = Auth::user();

        try {
            if ($user->google_access_token) {
                try {
                    $client = new GoogleClient();
                    $client->revokeToken($user->google_access_token);
                } catch (\Throwable $e) {
                    // Abaikan kegagalan revoke; tetap hapus token lokal
                }
            }

            $user->update([
                'google_access_token' => null,
                'google_refresh_token' => null,
                'google_token_expires_at' => null,
                'google_timezone' => null,
            ]);

            return redirect()->route('calendar.index')->with('success', 'Akun Google berhasil diputuskan.');
        } catch (\Throwable $e) {
            return redirect()->route('calendar.index')->with('error', 'Gagal memutuskan akun Google.');
        }
    }

    /**
     * Membuat event di Google Calendar untuk tanggal tertentu.
     */
    public function createEvent(Request $request)
    {
        $user = Auth::user();

        if (!$user->google_access_token) {
            return response()->json([
                'ok' => false,
                'error' => 'not_connected',
                'redirect' => route('google.redirect'),
            ], 403);
        }

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'end_date' => ['nullable', 'date'],
            'end_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:43200'], // up to 30 days
            'priority' => ['nullable', 'in:Rendah,Normal,Tinggi'],
        ]);

        $tz = $user->google_timezone ?: config('app.timezone', 'UTC');
        $date = $validated['date'];
        $time = $validated['time'] ?? '09:00';
        $dur = (int)($validated['duration_minutes'] ?? 60);

        $start = \Carbon\Carbon::parse($date.' '.$time, $tz);
        if (!empty($validated['end_date'])) {
            $et = $validated['end_time'] ?? $time;
            $end = \Carbon\Carbon::parse($validated['end_date'].' '.$et, $tz);
            if ($end->lessThanOrEqualTo($start)) {
                $end = $start->copy()->addMinutes(max(15, $dur));
            }
        } else {
            $end = $start->copy()->addMinutes($dur);
        }

        // Siapkan Google Client
        $client = new GoogleClient();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect'));
        $client->setAccessType('offline');
        $client->setScopes([GoogleCalendar::CALENDAR_EVENTS]);
        $client->setAccessToken([
            'access_token' => $user->google_access_token,
            'refresh_token' => $user->google_refresh_token,
        ]);

        // Refresh token jika hampir kedaluwarsa
        try {
            if ($user->google_token_expires_at && now()->gte($user->google_token_expires_at->subMinute())) {
                $newToken = $client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
                if (!empty($newToken['access_token'])) {
                    $user->update([
                        'google_access_token' => $newToken['access_token'],
                        'google_token_expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
                    ]);
                    $client->setAccessToken(array_merge($client->getAccessToken(), $newToken));
                }
            }
        } catch (\Throwable $e) {
            // lanjutkan, Google SDK akan memvalidasi token kembali
        }

        $service = new GoogleCalendar($client);
        $calendarId = config('google-calendar.calendar_id') ?: 'primary';

        $colorId = match(($validated['priority'] ?? 'Normal')) {
            'Tinggi' => '11',
            'Rendah' => '2',
            default => '7',
        };
        $event = new GoogleEvent([
            'summary' => $validated['title'],
            'start' => [
                'dateTime' => $start->toIso8601String(),
                'timeZone' => $tz,
            ],
            'end' => [
                'dateTime' => $end->toIso8601String(),
                'timeZone' => $tz,
            ],
            'colorId' => $colorId,
        ]);

        try {
            $created = $service->events->insert($calendarId, $event);
            return response()->json([
                'ok' => true,
                'id' => $created->id,
                'htmlLink' => $created->htmlLink,
                'start' => $start->toDateTimeString(),
                'end' => $end->toDateTimeString(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => 'create_failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * List available Google calendars for the user (JSON).
     */
    public function listCalendars()
    {
        $user = \Auth::user();
        if (!$user->google_access_token) {
            return response()->json(['ok' => false, 'error' => 'not_connected'], 403);
        }

        $client = new GoogleClient();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect'));
        $client->setAccessType('offline');
        $client->setScopes([GoogleCalendar::CALENDAR_READONLY, GoogleCalendar::CALENDAR_EVENTS]);
        $client->setAccessToken([
            'access_token' => $user->google_access_token,
            'refresh_token' => $user->google_refresh_token,
        ]);
        try {
            if ($user->google_token_expires_at && now()->gte($user->google_token_expires_at->subMinute())) {
                $newToken = $client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
                if (!empty($newToken['access_token'])) {
                    $user->update([
                        'google_access_token' => $newToken['access_token'],
                        'google_token_expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
                    ]);
                    $client->setAccessToken(array_merge($client->getAccessToken(), $newToken));
                }
            }
        } catch (\Throwable $e) {}

        $service = new GoogleCalendar($client);
        $list = $service->calendarList->listCalendarList();
        $selected = [];
        $colors = [];
        if (!empty($user->google_calendar_ids)) {
            $decoded = json_decode($user->google_calendar_ids, true);
            if (is_array($decoded)) $selected = array_filter($decoded);
        }
        if (!empty($user->google_calendar_colors)) {
            $decoded = json_decode($user->google_calendar_colors, true);
            if (is_array($decoded)) $colors = $decoded;
        }
        $result = [];
        foreach ($list->getItems() as $cal) {
            $result[] = [
                'id' => $cal->getId(),
                'summary' => $cal->getSummary(),
                'primary' => (bool) $cal->getPrimary(),
                'selected' => in_array($cal->getId(), $selected, true),
                'color' => $colors[$cal->getId()] ?? ($cal->getBackgroundColor() ?: '#60A5FA'),
                'bg' => $cal->getBackgroundColor() ?: '#60A5FA',
            ];
        }
        return response()->json(['ok' => true, 'calendars' => $result]);
    }

    /**
     * Save selected calendar IDs.
     */
    public function saveCalendars(\Illuminate\Http\Request $request)
    {
        // Terima baik JSON maupun form-encoded
        $ids = $request->input('ids', []);
        if (is_string($ids)) {
            // dukung string "id1,id2"
            $ids = array_filter(array_map('trim', explode(',', $ids)));
        } elseif (!is_array($ids)) {
            $ids = [];
        }
        $ids = array_values(array_unique(array_filter($ids)));

        $colors = $request->input('colors', []);
        if (!is_array($colors)) { $colors = []; }

        // Filter colors hanya untuk id yang dipilih dan valid hex
        $colorMap = [];
        foreach ($ids as $id) {
            if (isset($colors[$id])) {
                $val = (string) $colors[$id];
                if (preg_match('/^#?[0-9A-Fa-f]{6}$/', $val)) {
                    if ($val[0] !== '#') { $val = '#'.$val; }
                    $colorMap[$id] = strtoupper($val);
                }
            }
        }

        $user = \Auth::user();
        $updates = [];
        if (Schema::hasColumn('users', 'google_calendar_ids')) {
            $updates['google_calendar_ids'] = json_encode($ids);
        }
        if (Schema::hasColumn('users', 'google_calendar_colors')) {
            $updates['google_calendar_colors'] = json_encode($colorMap);
        }
        if (!empty($updates)) {
            $user->fill($updates)->save();
        }
        return response()->json(['ok' => true, 'ids' => $ids, 'colors' => $colorMap]);
    }
}
