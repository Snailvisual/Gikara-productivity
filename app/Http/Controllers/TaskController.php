<?php

namespace App\Http\Controllers;

use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;
use Google\Service\Calendar\Event as GoogleEvent;

class TaskController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $selectedMonth = $request->query('month');
        $filterType = $request->query('type', 'all');
        $filterPriority = $request->query('priority');

        if ($selectedMonth && preg_match('/^\d{4}-\d{2}$/', $selectedMonth)) {
            [$yy, $mm] = [intval(substr($selectedMonth, 0, 4)), intval(substr($selectedMonth, 5, 2))];
            $start = \Carbon\Carbon::createFromDate($yy, $mm, 1, config('app.timezone', 'UTC'))->startOfMonth();
        } else {
            $start = now()->startOfMonth();
            $selectedMonth = $start->format('Y-m');
        }
        $end = $start->copy()->endOfMonth();

        $tasks = $user->tasks()
            ->whereBetween('due_date', [$start->copy()->setTimezone('UTC'), $end->copy()->setTimezone('UTC')])
            ->orderByDesc('due_date')
            ->get();

        $google = [];
        try {
            $google = $this->fetchGoogleEvents($user, $start, $end);
        } catch (\Throwable $e) {
            $google = [];
        }

        $completedMap = [];
        if (!empty($google)) {
            $ids = array_values(array_filter(array_map(fn($e) => $e['id'] ?? null, $google)));
            if (!empty($ids) && Schema::hasTable('event_completions')) {
                $rows = DB::table('event_completions')
                    ->where('user_id', $user->id)
                    ->where('source', 'google')
                    ->whereIn('source_id', $ids)
                    ->pluck('source_id')
                    ->all();
                foreach ($rows as $rid) { $completedMap[$rid] = true; }
            }
        }

        $items = [];
        $completedItems = [];

        // Local tasks: split into active and completed
        foreach ($tasks as $t) {
            if (!$t->completed_at) {
                $items[] = [
                    'type' => 'task',
                    'id' => (string) $t->id,
                    'title' => $t->title,
                    'due_at' => $t->due_date,
                    'completed' => false,
                    'link' => route('tasks.edit', $t->id),
                    'priority' => $t->priority ?? 'Normal',
                    'synced' => !empty($t->google_event_id),
                ];
            } else {
                $completedItems[] = [
                    'type' => 'task',
                    'id' => (string) $t->id,
                    'title' => $t->title,
                    'due_at' => $t->due_date,
                    'link' => route('tasks.edit', $t->id),
                    'priority' => $t->priority ?? 'Normal',
                ];
            }
        }

        // Google events: split based on completion map
        foreach ($google as $e) {
            $isCompleted = isset($completedMap[$e['id'] ?? '']);
            $base = [
                'type' => 'google',
                'id' => (string) ($e['id'] ?? ''),
                'title' => $e['summary'] ?? '(Tanpa judul)',
                'due_at' => \Carbon\Carbon::parse($e['start']),
                'link' => $e['link'] ?? '#',
                'priority' => 'Normal',
            ];
            if ($isCompleted) {
                $completedItems[] = $base;
            } else {
                $items[] = array_merge($base, ['completed' => false]);
            }
        }

        // Sort: incomplete first, then by due desc (for items)
        usort($items, function($a, $b){
            $ca = !empty($a['completed']);
            $cb = !empty($b['completed']);
            if ($ca !== $cb) return $ca <=> $cb;
            return \Carbon\Carbon::parse($b['due_at'])->timestamp <=> \Carbon\Carbon::parse($a['due_at'])->timestamp;
        });
        // Sort completed list by most recent due date
        usort($completedItems, fn($a,$b) => \Carbon\Carbon::parse($b['due_at'])->timestamp <=> \Carbon\Carbon::parse($a['due_at'])->timestamp);

        // Month/priority options
        $monthKeys = [];
        $addMonth = function ($dt) use (&$monthKeys) { try { $m = \Carbon\Carbon::parse($dt)->format('Y-m'); $monthKeys[$m] = true; } catch (\Throwable $e) {} };
        foreach ($items as $it) { if (!empty($it['due_at'])) $addMonth($it['due_at']); }
        foreach ($completedItems as $ct) { if (!empty($ct['due_at'])) $addMonth($ct['due_at']); }
        $monthOptions = array_keys($monthKeys); sort($monthOptions);
        if (!in_array($selectedMonth, $monthOptions, true)) { $monthOptions[] = $selectedMonth; sort($monthOptions); }

        $priorityOptions = array_values(array_unique(array_map(fn($it) => (string) ($it['priority'] ?? 'Normal'), array_merge($items, $completedItems))));
        sort($priorityOptions);

        // Apply filters to active items only
        $items = array_values(array_filter($items, function ($it) use ($filterType, $filterPriority) {
            if ($filterType !== 'all' && $it['type'] !== $filterType) return false;
            if ($filterPriority && strcasecmp($it['priority'] ?? 'Normal', $filterPriority) !== 0) return false;
            return true;
        }));

        return view('tasks.index')
            ->with('items', $items)
            ->with('completedTasks', $completedItems)
            ->with('selectedMonth', $selectedMonth)
            ->with('monthOptions', $monthOptions)
            ->with('filterType', $filterType)
            ->with('filterPriority', $filterPriority)
            ->with('priorityOptions', $priorityOptions);
    }

    public function create()
    {
        return view('tasks.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|string',
            'priority' => 'required|in:Rendah,Normal,Tinggi',
            'reminder_at' => 'nullable|string',
        ]);

        if (!empty($validated['due_date'])) {
            $validated['due_date'] = \Carbon\Carbon::parse($validated['due_date']);
        }
        if (!empty($validated['reminder_at'])) {
            $validated['reminder_at'] = \Carbon\Carbon::parse($validated['reminder_at']);
        }

        $task = Auth::user()->tasks()->create($validated);

        try {
            $user = Auth::user();
            if ($user->google_access_token && !empty($task->due_date)) {
                $tz = $user->google_timezone ?: config('app.timezone', 'UTC');
                $start = \Carbon\Carbon::parse($task->due_date)->setTimezone($tz);
                $duration = (int) ($task->duration_minutes ?? 60); if ($duration <= 0) { $duration = 60; }
                $end = $start->copy()->addMinutes($duration);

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
                $calendarId = config('google-calendar.calendar_id') ?: 'primary';
                $prio = $task->priority ?? 'Normal';
                $colorId = $prio === 'Tinggi' ? '11' : ($prio === 'Rendah' ? '2' : '7');
                $event = new GoogleEvent([
                    'summary' => $task->title,
                    'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => $tz],
                    'end' => ['dateTime' => $end->toIso8601String(), 'timeZone' => $tz],
                    'colorId' => $colorId,
                ]);
                try {
                    $created = $service->events->insert($calendarId, $event);
                    $task->google_event_id = $created->id;
                    $task->save();
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {}

        return redirect()->route('tasks.index')->with('success', 'Tugas baru berhasil ditambahkan!');
    }

    public function edit(Task $task)
    {
        if ($task->user_id !== Auth::id()) { abort(403); }
        return view('tasks.edit', compact('task'));
    }

    public function update(Request $request, Task $task)
    {
        if ($task->user_id !== Auth::id()) { abort(403); }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'due_date' => 'nullable|string',
            'priority' => 'required|in:Rendah,Normal,Tinggi',
            'reminder_at' => 'nullable|string',
        ]);

        if (!empty($validated['due_date'])) {
            $validated['due_date'] = \Carbon\Carbon::parse($validated['due_date']);
        }
        if (!empty($validated['reminder_at'])) {
            $validated['reminder_at'] = \Carbon\Carbon::parse($validated['reminder_at']);
        }

        $task->update($validated);

        return redirect()->route('tasks.index')->with('success', 'Tugas berhasil diperbarui!');
    }

    public function destroy(Task $task)
    {
        if ($task->user_id !== Auth::id()) { abort(403); }
        $task->delete();
        return redirect()->route('tasks.index')->with('success', 'Tugas berhasil dihapus!');
    }

    public function schedule(Request $request, Task $task)
    {
        if ($task->user_id !== Auth::id()) { abort(403); }

        $data = $request->validate([
            'start' => 'required|date',
            'duration_minutes' => 'required|integer|min:5|max:1440',
        ]);

        $task->due_date = \Carbon\Carbon::parse($data['start']);
        $task->duration_minutes = $data['duration_minutes'];
        $task->save();

        return response()->json([
            'status' => 'ok',
            'task' => [
                'id' => $task->id,
                'due_date' => $task->due_date->toDateTimeString(),
                'duration_minutes' => $task->duration_minutes,
            ],
        ]);
    }

    public function toggleComplete(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:task,google',
            'id' => 'required',
            'completed' => 'nullable|boolean',
        ]);
        $user = Auth::user();
        $completed = $request->boolean('completed', true);

        if ($data['type'] === 'task') {
            $task = Task::where('id', $data['id'])->where('user_id', $user->id)->firstOrFail();
            $task->completed_at = $completed ? now() : null;
            $task->save();
            return response()->json(['ok' => true, 'type' => 'task', 'id' => $task->id, 'completed' => (bool) $task->completed_at]);
        }

        $eventId = (string) $data['id'];
        if (!Schema::hasTable('event_completions')) {
            try {
                Schema::create('event_completions', function ($table) {
                    $table->id();
                    $table->foreignId('user_id')->constrained()->onDelete('cascade');
                    $table->string('source')->default('google');
                    $table->string('source_id');
                    $table->timestamp('completed_at')->nullable();
                    $table->timestamps();
                    $table->unique(['user_id','source','source_id']);
                });
            } catch (\Throwable $e) { }
        }
        if (Schema::hasTable('event_completions')) {
            if ($completed) {
                DB::table('event_completions')->updateOrInsert(
                    ['user_id' => $user->id, 'source' => 'google', 'source_id' => $eventId],
                    ['completed_at' => now()]
                );
            } else {
                DB::table('event_completions')->where([
                    'user_id' => $user->id,
                    'source' => 'google',
                    'source_id' => $eventId,
                ])->delete();
            }
        }
        return response()->json(['ok' => true, 'type' => 'google', 'id' => $eventId, 'completed' => $completed]);
    }

    public function inlineUpdate(Request $request, Task $task)
    {
        if ($task->user_id !== Auth::id()) { abort(403); }

        $field = $request->input('field');
        $value = $request->input('value');
        if ($field === 'priority') {
            if (!in_array($value, ['Rendah','Normal','Tinggi'], true)) {
                return response()->json(['ok' => false, 'error' => 'invalid_priority'], 422);
            }
            $task->priority = $value; $task->save();
            $dot = $value === 'Tinggi' ? 'bg-rose-500' : ($value === 'Rendah' ? 'bg-emerald-500' : 'bg-slate-500');
            $chipBg = $value === 'Tinggi' ? 'bg-rose-100 text-rose-700 border-rose-300' : ($value === 'Rendah' ? 'bg-emerald-100 text-emerald-700 border-emerald-300' : 'bg-slate-100 text-slate-700 border-slate-300');
            return response()->json(['ok' => true, 'priority' => $value, 'dot' => $dot, 'chip' => $chipBg]);
        }
        if ($field === 'type') {
            if (!in_array($value, ['task','google'], true)) {
                return response()->json(['ok' => false, 'error' => 'invalid_type'], 422);
            }
            if ($value === 'google') {
                if (!$task->google_event_id) {
                    $user = Auth::user();
                    if (!$user->google_access_token) {
                        return response()->json(['ok' => false, 'error' => 'not_connected', 'redirect' => route('google.redirect')], 403);
                    }
                    $tz = $user->google_timezone ?: config('app.timezone', 'UTC');
                    $start = \Carbon\Carbon::parse($task->due_date)->setTimezone($tz);
                    $duration = (int) ($task->duration_minutes ?? 60); if ($duration <= 0) { $duration = 60; }
                    $end = $start->copy()->addMinutes($duration);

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
                    $calendarId = config('google-calendar.calendar_id') ?: 'primary';
                    $prio = $task->priority ?? 'Normal';
                    $colorId = $prio === 'Tinggi' ? '11' : ($prio === 'Rendah' ? '2' : '7');
                    $event = new GoogleEvent([
                        'summary' => $task->title,
                        'start' => ['dateTime' => $start->toIso8601String(), 'timeZone' => $tz],
                        'end' => ['dateTime' => $end->toIso8601String(), 'timeZone' => $tz],
                        'colorId' => $colorId,
                    ]);
                    try {
                        $created = $service->events->insert($calendarId, $event);
                        $task->google_event_id = $created->id; $task->save();
                    } catch (\Throwable $e) {
                        return response()->json(['ok' => false, 'error' => 'sync_failed', 'message' => $e->getMessage()], 500);
                    }
                }
                return response()->json(['ok' => true, 'synced' => true]);
            } else {
                $task->google_event_id = null; $task->save();
                return response()->json(['ok' => true, 'synced' => false]);
            }
        }
        return response()->json(['ok' => false, 'error' => 'invalid_field'], 422);
    }

    private function fetchGoogleEvents($user, $start, $end): array
    {
        $events = [];
        if (!$user->google_access_token) { return $events; }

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
        $timeMin = \Carbon\Carbon::parse($start)->toRfc3339String();
        $timeMax = \Carbon\Carbon::parse($end)->toRfc3339String();

        $selected = [];
        if (!empty($user->google_calendar_ids)) {
            $decoded = json_decode($user->google_calendar_ids, true);
            if (is_array($decoded)) $selected = array_filter($decoded);
        }
        if (empty($selected)) {
            $selected = [config('google-calendar.calendar_id') ?: 'primary'];
        }

        foreach ($selected as $calendarId) {
            try {
                $list = $service->events->listEvents($calendarId, [
                    'timeMin' => $timeMin,
                    'timeMax' => $timeMax,
                    'singleEvents' => true,
                    'orderBy' => 'startTime',
                ]);
                foreach ($list->getItems() as $item) {
                    $st = $item->start->dateTime ?: $item->start->date;
                    $en = $item->end->dateTime ?: $item->end->date;
                    $events[] = [
                        'id' => $item->id,
                        'summary' => $item->summary ?? '(Tanpa judul)',
                        'start' => $st,
                        'end' => $en,
                        'link' => $item->htmlLink,
                        'calendar_id' => $calendarId,
                    ];
                }
            } catch (\Throwable $e) { }
        }
        return $events;
    }

    public function quickCreate(Request $request)
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'start' => 'required|date',
            'end' => 'nullable|date',
            'priority' => 'nullable|in:Rendah,Normal,Tinggi',
            'sync_google' => 'nullable|boolean',
        ]);

        $title = trim((string)($data['title'] ?? ''));
        if ($title === '') { $title = 'untitled task'; }

        $start = \Carbon\Carbon::parse($data['start']);
        $duration = 60;
        if (!empty($data['end'])) {
            $end = \Carbon\Carbon::parse($data['end']);
            $diff = $end->diffInMinutes($start, false);
            if ($diff > 0) { $duration = $diff; }
        }
        if ($duration <= 0) { $duration = 60; }

        try {
            $payload = [
                'title' => $title,
                'description' => null,
                'due_date' => $start,
                'priority' => $data['priority'] ?? 'Normal',
                'reminder_at' => null,
            ];
            if (Schema::hasColumn('tasks', 'duration_minutes')) {
                $payload['duration_minutes'] = $duration;
            }
            $task = Auth::user()->tasks()->create($payload);

            if ($request->boolean('sync_google') && Auth::user()->google_access_token) {
                $tz = Auth::user()->google_timezone ?: config('app.timezone', 'UTC');
                $end = (clone $start)->addMinutes($duration);
                $client = new GoogleClient();
                $client->setClientId(config('services.google.client_id'));
                $client->setClientSecret(config('services.google.client_secret'));
                $client->setRedirectUri(config('services.google.redirect'));
                $client->setAccessType('offline');
                $client->setScopes([GoogleCalendar::CALENDAR_EVENTS]);
                $client->setAccessToken([
                    'access_token' => Auth::user()->google_access_token,
                    'refresh_token' => Auth::user()->google_refresh_token,
                ]);
                try {
                    if (Auth::user()->google_token_expires_at && now()->gte(Auth::user()->google_token_expires_at->subMinute())) {
                        $newToken = $client->fetchAccessTokenWithRefreshToken(Auth::user()->google_refresh_token);
                        if (!empty($newToken['access_token'])) {
                            Auth::user()->update([
                                'google_access_token' => $newToken['access_token'],
                                'google_token_expires_at' => now()->addSeconds($newToken['expires_in'] ?? 3600),
                            ]);
                            $client->setAccessToken(array_merge($client->getAccessToken(), $newToken));
                        }
                    }
                } catch (\Throwable $e) {}

                $service = new GoogleCalendar($client);
                $calendarId = config('google-calendar.calendar_id') ?: 'primary';
                $prio = $data['priority'] ?? 'Normal';
                $colorId = $prio === 'Tinggi' ? '11' : ($prio === 'Rendah' ? '2' : '7');
                $event = new GoogleEvent([
                    'summary' => $title,
                    'start' => ['dateTime' => $start->setTimezone($tz)->toIso8601String(), 'timeZone' => $tz],
                    'end' => ['dateTime' => $end->setTimezone($tz)->toIso8601String(), 'timeZone' => $tz],
                    'colorId' => $colorId,
                ]);
                try {
                    $created = $service->events->insert($calendarId, $event);
                    $task->google_event_id = $created->id;
                    $task->save();
                } catch (\Throwable $e) {
                }
            }

            return response()->json([
                'ok' => true,
                'task' => [
                    'id' => $task->id,
                    'title' => $task->title,
                    'due_date' => optional($task->due_date)->toDateTimeString(),
                    'duration_minutes' => $task->duration_minutes ?? $duration,
                    'edit_link' => route('tasks.edit', $task->id),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => 'persist_failed',
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
