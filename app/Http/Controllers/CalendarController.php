<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DBSchema;
use Carbon\Carbon;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;

class CalendarController extends Controller
{
    private function normalizeToTz($value, string $tz, bool $isEnd = false): Carbon
    {
        $str = (string) $value;
        // Google all-day events use date without time
        $isDateOnly = !str_contains($str, 'T') && !str_contains($str, ':');
        if ($isDateOnly) {
            $time = $isEnd ? '23:59:00' : '00:00:00';
            return Carbon::parse($str.' '.$time, $tz)->setTimezone($tz);
        }
        // Respect offset if present, then convert to app timezone
        return Carbon::parse($str)->setTimezone($tz);
    }

    private function fetchEventsForUser($user, $start = null, $end = null): array
    {
        $events = [];
        if (!$user->google_access_token) {
            return $events;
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

        // Refresh jika kedaluwarsa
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

        $service = new GoogleCalendar($client);
        $start = $start ? Carbon::parse($start) : now()->startOfDay();
        $end = $end ? Carbon::parse($end) : now()->addDays(30)->endOfDay();
        $timeMin = $start->toRfc3339String();
        $timeMax = $end->toRfc3339String();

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
                    $st = $item->start->dateTime ?: $item->start->date; // all-day fallback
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
            } catch (\Throwable $e) {
                // skip broken calendar
            }
        }

        return $events;
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        // Ambil tugas milik user untuk kebutuhan kalender jika diperlukan
        $tasks = $user->tasks()->orderBy('due_date')->get();

        $events = [];
        try {
            // List untuk 30 hari ke depan
            $events = $this->fetchEventsForUser($user);
        } catch (\Throwable $e) {
            Log::warning('Gagal memuat event Google Calendar: '.$e->getMessage());
        }

        // Timeline harian pada halaman kalender (bisa diubah lewat query ?date=YYYY-MM-DD)
        $userTz = $user->google_timezone ?? config('app.timezone', 'UTC');
        $selectedDate = Carbon::parse($request->query('date', now($userTz)->toDateString()), $userTz);
        $mode = $request->query('mode', 'today');
        $rangeStart = $selectedDate->copy()->startOfDay();
        $rangeEnd = $selectedDate->copy()->endOfDay();

        // Gabungkan tasks + Google events untuk hari yang dipilih
        // Query fleksibel + normalisasi ke timezone user
        $startUtc = $rangeStart->copy()->setTimezone('UTC');
        $endUtc = $rangeEnd->copy()->setTimezone('UTC');
        $taskEvents = $user->tasks()
            ->where(function ($q) use ($selectedDate, $startUtc, $endUtc) {
                $q->whereBetween('due_date', [$startUtc, $endUtc])
                  ->orWhereDate('due_date', $selectedDate->toDateString());
            })
            ->orderBy('due_date')
            ->get()
            ->map(function ($t) use ($userTz) {
                $start = Carbon::parse($t->due_date)->setTimezone($userTz);
                $duration = (int) ($t->duration_minutes ?? 30);
                if ($duration <= 0) { $duration = 30; }
                $end = $start->copy()->addMinutes($duration);
                return [
                    'id' => 'task-'.$t->id,
                    'task_id' => $t->id,
                    'summary' => $t->title,
                    'start' => $start->toDateTimeString(),
                    'end' => $end->toDateTimeString(),
                    'link' => route('tasks.edit', $t->id),
                    'source' => 'task',
                    'editable' => true,
                    'priority' => $t->priority ?? null,
                    'completed' => (bool) $t->completed_at,
                ];
            })->values()->toArray();

        $googleDayEvents = [];
        try {
            $googleDayEvents = $this->fetchEventsForUser($user, $rangeStart, $rangeEnd);
        } catch (\Throwable $e) {
            // ignore
        }
        $colorMap = [];
        if (!empty($user->google_calendar_colors)) {
            $decoded = json_decode($user->google_calendar_colors, true);
            if (is_array($decoded)) $colorMap = $decoded;
        }
        // Completed map for today's range
        $gCompleted = [];
        if (!empty($googleDayEvents)) {
            $gids = array_values(array_filter(array_map(fn($ev) => $ev['id'] ?? null, $googleDayEvents)));
            if (!empty($gids) && DBSchema::hasTable('event_completions')) {
                $rows = DB::table('event_completions')
                    ->where('user_id', $user->id)
                    ->where('source', 'google')
                    ->whereIn('source_id', $gids)
                    ->pluck('source_id')->all();
                foreach ($rows as $rid) { $gCompleted[$rid] = true; }
            }
        }
        $googleDayEvents = array_map(function ($e) use ($userTz, $colorMap, $gCompleted) {
            // Normalisasi waktu ke timezone user dan tambahkan sumber
            $start = $this->normalizeToTz($e['start'], $userTz, false);
            $end = $this->normalizeToTz($e['end'] ?? $e['start'], $userTz, true);
            return [
                'id' => $e['id'] ?? null,
                'summary' => $e['summary'] ?? '(Tanpa judul)',
                'start' => $start->toDateTimeString(),
                'end' => $end->toDateTimeString(),
                'link' => $e['link'] ?? null,
                'source' => 'google',
                'editable' => false,
                'calendar_id' => $e['calendar_id'] ?? null,
                'hex' => isset($e['calendar_id']) && isset($colorMap[$e['calendar_id']]) ? $colorMap[$e['calendar_id']] : '#60A5FA',
                'completed' => isset($gCompleted[$e['id'] ?? '']),
            ];
        }, $googleDayEvents);

        $timeline = array_merge($taskEvents, $googleDayEvents);
        usort($timeline, fn ($a, $b) => strtotime($a['start']) <=> strtotime($b['start']));

        // Hitung bar grafik (chips) seperti di Dashboard
        $timelineBars = [];
        $timelineRows = 0;
        try {
            $total = max(1, $rangeEnd->diffInSeconds($rangeStart));
            $rowEnds = [];
            foreach ($timeline as $item) {
                $s = Carbon::parse($item['start']);
                $e = isset($item['end']) ? Carbon::parse($item['end']) : $s;
                if ($e->lessThan($s)) { $e = (clone $s)->addMinutes(30); }
                if ($s->lessThan($rangeStart)) $s = $rangeStart->copy();
                if ($e->greaterThan($rangeEnd)) $e = $rangeEnd->copy();
                if ($e->equalTo($s)) { $e = $e->copy()->addMinutes(30); }

                $leftPct = round(($s->diffInSeconds($rangeStart) / $total) * 100, 2);
                $widthPct = round(($e->diffInSeconds($s) / $total) * 100, 2);
                if ($widthPct < 1) $widthPct = 1;

                $rowIndex = 0;
                while (isset($rowEnds[$rowIndex]) && $leftPct < $rowEnds[$rowIndex]) { $rowIndex++; }
                $rowEnds[$rowIndex] = $leftPct + $widthPct + 0.5;
                $timelineRows = max($timelineRows, $rowIndex + 1);

                $color = 'bg-blue-500';
                if (($item['source'] ?? '') === 'task') {
                    $prio = strtolower((string)($item['priority'] ?? ''));
                    $color = $prio === 'tinggi' ? 'bg-red-500' : ($prio === 'rendah' ? 'bg-green-500' : 'bg-gray-700');
                }

                $timelineBars[] = [
                    'label' => $item['summary'],
                    'left' => $leftPct,
                    'width' => $widthPct,
                    'row' => $rowIndex,
                    'color' => $color,
                    'link' => $item['link'] ?? null,
                    'source' => $item['source'] ?? null,
                ];
            }
        } catch (\Throwable $e) {
            // ignore
        }

        // Siapkan data untuk vertical timeline jika mode=today
        $timelineVertical = [];
        if ($mode === 'today') {
            $totalDay = max(1, $rangeEnd->diffInSeconds($rangeStart));
            foreach ($timeline as $item) {
                $s = Carbon::parse($item['start']);
                $e = isset($item['end']) ? Carbon::parse($item['end']) : $s->copy()->addMinutes(30);
                if ($e->lessThanOrEqualTo($s)) $e = $s->copy()->addMinutes(30);
                if ($s->lessThan($rangeStart)) $s = $rangeStart->copy();
                if ($e->greaterThan($rangeEnd)) $e = $rangeEnd->copy();

                // Hitung berbasis detik agar akurat di view (hindari anomali persen)
                $startSec = $s->diffInSeconds($rangeStart, false);
                if ($startSec < 0) $startSec = 0;
                $durSec = $e->diffInSeconds($s, false);
                if ($durSec <= 0) $durSec = 1800; // minimum 30 menit

                // Masih sediakan nilai persen untuk debug lama
                $topPct = round(($startSec / max(1, $totalDay)) * 100, 2);
                $heightPct = round(($durSec / max(1, $totalDay)) * 100, 2);
                if ($heightPct < 1) $heightPct = 1;

                $color = 'bg-blue-400';
                $hex = $item['hex'] ?? null;
                if (($item['source'] ?? '') === 'task') {
                    $prio = strtolower((string)($item['priority'] ?? ''));
                    $color = $prio === 'tinggi' ? 'bg-rose-400' : ($prio === 'rendah' ? 'bg-emerald-400' : 'bg-slate-400');
                }

                $timelineVertical[] = [
                    'label' => $item['summary'],
                    'top' => $topPct,
                    'height' => $heightPct,
                    'start_min' => ($s->hour * 60) + $s->minute,
                    'dur_min' => max(30, (int) ceil($durSec / 60)),
                    'start_sec' => $startSec,
                    'dur_sec' => $durSec,
                    'time' => $s->format('H:i') . ' - ' . $e->format('H:i'),
                    'link' => $item['link'] ?? null,
                    'source' => $item['source'] ?? null,
                    'color' => $color,
                    'hex' => $hex,
                    'completed' => (bool)($item['completed'] ?? false),
                ];
            }

            // Susun kolom agar tidak tumpang tindih (lane packing sederhana)
            // Tambah end_min untuk kemudahan
            foreach ($timelineVertical as &$blk) {
                $blk['end_min'] = $blk['start_min'] + $blk['dur_min'];
                $blk['lane'] = 0;
                $blk['group'] = 1;
            }
            unset($blk);

            // Urutkan berdasarkan mulai, lalu selesai
            $idxOrder = array_keys($timelineVertical);
            usort($idxOrder, function ($a, $b) use ($timelineVertical) {
                $sa = $timelineVertical[$a]['start_min'];
                $sb = $timelineVertical[$b]['start_min'];
                if ($sa === $sb) {
                    return ($timelineVertical[$a]['end_min'] <=> $timelineVertical[$b]['end_min']);
                }
                return $sa <=> $sb;
            });

            $active = [];// list of indices currently overlapping
            foreach ($idxOrder as $i) {
                $curStart = $timelineVertical[$i]['start_min'];
                // keluarkan yang sudah selesai
                foreach ($active as $k => $ai) {
                    if ($timelineVertical[$ai]['end_min'] <= $curStart) {
                        unset($active[$k]);
                    }
                }
                $active = array_values($active);
                // tentukan lane terkecil yang kosong
                $used = [];
                foreach ($active as $ai) { $used[$timelineVertical[$ai]['lane']] = true; }
                $lane = 0;
                while (isset($used[$lane])) { $lane++; }
                $timelineVertical[$i]['lane'] = $lane;

                // group size adalah jumlah aktif + current
                $groupSize = count($active) + 1;
                $timelineVertical[$i]['group'] = max($timelineVertical[$i]['group'], $groupSize);
                foreach ($active as $ai) {
                    $timelineVertical[$ai]['group'] = max($timelineVertical[$ai]['group'], $groupSize);
                }

                // masukkan current ke aktif
                $active[] = $i;
            }
        }

        // Hitung posisi marker waktu sekarang untuk Today
        $nowMarkerTop = null;
        if ($selectedDate->isToday()) {
            $totalDay = max(1, $rangeEnd->diffInSeconds($rangeStart));
            $now = now($userTz);
            if ($now->betweenIncluded($rangeStart, $rangeEnd)) {
                $nowMarkerTop = round(($now->diffInSeconds($rangeStart) / $totalDay) * 100, 2);
            }
        }

        // Data untuk kalender bulanan (menggunakan bulan dari tanggal terpilih)
        $monthGrid = $this->buildMonthGrid($user, $selectedDate->copy(), $userTz);

        return view('calendar.index', compact('tasks', 'events', 'timeline'))
            ->with('selectedDate', $selectedDate)
            ->with('rangeStart', $rangeStart)
            ->with('rangeEnd', $rangeEnd)
            ->with('timelineBars', $timelineBars)
            ->with('timelineRows', $timelineRows)
            ->with('agendaDays', $this->buildAgenda($user))
            ->with('timelineVertical', $timelineVertical)
            ->with('mode', $mode)
            ->with('nowMarkerTop', $nowMarkerTop)
            ->with('monthGrid', $monthGrid);
    }

    private function buildAgenda($user): array
    {
        $start = now()->startOfDay();
        // Tampilkan awal 7 hari (termasuk hari ini)
        $end = now()->addDays(6)->endOfDay();

        // Kumpulkan events Google dalam rentang
        $google = [];
        try {
            $google = $this->fetchEventsForUser($user, $start, $end);
            $colorMap = [];
            if (!empty($user->google_calendar_colors)) {
                $decoded = json_decode($user->google_calendar_colors, true);
                if (is_array($decoded)) $colorMap = $decoded;
            }
            $completedMap = [];
            if (!empty($google)) {
                $ids = array_values(array_filter(array_map(fn($e) => $e['id'] ?? null, $google)));
                if (!empty($ids) && DBSchema::hasTable('event_completions')) {
                    $rows = DB::table('event_completions')
                        ->where('user_id', $user->id)
                        ->where('source', 'google')
                        ->whereIn('source_id', $ids)
                        ->pluck('source_id')->all();
                    foreach ($rows as $rid) { $completedMap[$rid] = true; }
                }
            }
            $google = array_map(function ($e) use ($colorMap, $completedMap) {
                $s = \Carbon\Carbon::parse($e['start']);
                $eTime = isset($e['end']) ? \Carbon\Carbon::parse($e['end']) : null;
                return [
                    'date' => $s->format('Y-m-d'),
                    'title' => $e['summary'] ?? '(Tanpa judul)',
                    'time' => $eTime ? $s->format('H:i').' - '.$eTime->format('H:i') : $s->format('H:i'),
                    'color' => 'bg-blue-400',
                    'hex' => $colorMap[$e['calendar_id'] ?? ''] ?? '#60A5FA',
                    'link' => $e['link'] ?? null,
                    'source' => 'google',
                    'completed' => isset($completedMap[$e['id'] ?? '']),
                ];
            }, $google);
        } catch (\Throwable $ex) {
            $google = [];
        }

        // Kumpulkan tasks dalam rentang
        $tasks = $user->tasks()->whereBetween('due_date', [$start, $end])->orderBy('due_date')->get()->map(function ($t) {
            $s = \Carbon\Carbon::parse($t->due_date);
            $prio = strtolower((string)($t->priority ?? ''));
            // Warna lebih flat untuk priority
            $color = $prio === 'tinggi' ? 'bg-rose-400' : ($prio === 'rendah' ? 'bg-emerald-400' : 'bg-slate-400');
            return [
                'date' => $s->format('Y-m-d'),
                'title' => $t->title,
                'time' => $s->format('H:i'),
                'color' => $color,
                'link' => route('tasks.edit', $t->id),
                'source' => 'task',
                'completed' => (bool) $t->completed_at,
            ];
        })->toArray();

        // Gabungkan
        $items = array_merge($google, $tasks);

        // Susun per hari selama 14 hari ke depan
        $days = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $key = $cursor->format('Y-m-d');
            $days[$key] = [
                'label_day' => $cursor->format('d'),
                'label_weekday' => strtoupper($cursor->format('D')),
                'items' => [],
            ];
            $cursor->addDay();
        }

        foreach ($items as $it) {
            if (!isset($days[$it['date']])) continue;
            $days[$it['date']]['items'][] = $it;
        }

        // Urutkan item per hari berdasarkan waktu
        foreach ($days as &$d) {
            usort($d['items'], function ($a, $b) {
                return strcmp($a['time'], $b['time']);
            });
        }

        return $days;
    }

    private function buildMonthGrid($user, \Carbon\Carbon $refDate, string $userTz): array
    {
        // Tentukan rentang bulan berdasarkan tanggal terpilih
        $firstOfMonth = $refDate->copy()->setTimezone($userTz)->startOfMonth();
        $lastOfMonth = $refDate->copy()->setTimezone($userTz)->endOfMonth();

        // Mulai grid Minggu s/d Sabtu (bukan Senin)
        $gridStart = $firstOfMonth->copy()->startOfWeek(\Carbon\Carbon::SUNDAY);
        $gridEnd = $lastOfMonth->copy()->endOfWeek(\Carbon\Carbon::SATURDAY);

        // Ambil tasks dalam rentang bulan
        $tasks = $user->tasks()
            ->whereBetween('due_date', [$firstOfMonth->copy()->setTimezone('UTC'), $lastOfMonth->copy()->setTimezone('UTC')])
            ->orderBy('due_date')
            ->get()
            ->map(function ($t) use ($userTz) {
                $s = \Carbon\Carbon::parse($t->due_date)->setTimezone($userTz);
                $prio = strtolower((string)($t->priority ?? ''));
                $color = $prio === 'tinggi' ? 'bg-rose-400' : ($prio === 'rendah' ? 'bg-emerald-400' : 'bg-slate-400');
                return [
                    'priority' => $t->priority ?? 'Normal',
                    'id' => $t->id,
                    'google_event_id' => $t->google_event_id ?? null,
                    'date' => $s->format('Y-m-d'),
                    'title' => $t->title,
                    'time' => $s->format('H:i'),
                    'color' => $color,
                    'link' => route('tasks.edit', $t->id),
                    'source' => 'task',
                    'start' => $s->copy(),
                    'duration' => (int) ($t->duration_minutes ?? 60),
                    'completed' => (bool) $t->completed_at,
                ];
            })->toArray();

        // Tambahkan Google events untuk seluruh bulan sebagai item harian
        $googleItems = [];
        $syncedIds = [];
        foreach ($tasks as $tk) { if (!empty($tk['google_event_id'])) { $syncedIds[$tk['google_event_id']] = true; } }
        try {
            $gm = $this->fetchEventsForUser($user, $firstOfMonth, $lastOfMonth);
            $colorMap = [];
            if (!empty($user->google_calendar_colors)) {
                $decoded = json_decode($user->google_calendar_colors, true);
                if (is_array($decoded)) $colorMap = $decoded;
            }
            $completedMap = [];
            if (!empty($gm) && DBSchema::hasTable('event_completions')) {
                $ids = array_values(array_filter(array_map(fn($e) => $e['id'] ?? null, $gm)));
                if (!empty($ids)) {
                    $rows = DB::table('event_completions')
                        ->where('user_id', $user->id)
                        ->where('source', 'google')
                        ->whereIn('source_id', $ids)
                        ->pluck('source_id')->all();
                    foreach ($rows as $rid) { $completedMap[$rid] = true; }
                }
            }
            foreach ($gm as $e) {
                if (!empty($e['id']) && isset($syncedIds[$e['id']])) { continue; }
                $s = $this->normalizeToTz($e['start'], $userTz, false);
                $googleItems[] = [
                    'date' => $s->format('Y-m-d'),
                    'title' => $e['summary'] ?? '(Tanpa judul)',
                    'time' => $s->format('H:i'),
                    'color' => 'bg-blue-400',
                    'hex' => $colorMap[$e['calendar_id'] ?? ''] ?? '#60A5FA',
                    'link' => $e['link'] ?? null,
                    'source' => 'google',
                    'completed' => isset($completedMap[$e['id'] ?? '']),
                ];
            }
        } catch (\Throwable $e) {
            $googleItems = [];
        }

        // Hanya tampilkan task single-day sebagai list item; multi-day tampil sebagai overlay bar
        $singleDayTasks = array_filter($tasks, function ($t) {
            if (!($t['start'] instanceof \Carbon\Carbon)) return true;
            $s = $t['start'];
            $dur = max(1, (int)($t['duration'] ?? 60));
            $e = $s->copy()->addMinutes($dur);
            return $e->isSameDay($s);
        });

        // Untuk tampilan bulanan, tampilkan Task single-day + Google
        // Gabungkan dan deduplikasi berdasarkan (date,title,time) dengan prioritas item yang punya hex custom (warna setting)
        $itemsRaw = array_merge(array_values($singleDayTasks), $googleItems);
        $byKey = [];
        foreach ($itemsRaw as $it) {
            $k = strtolower(trim($it['title'] ?? '')) . '|' . ($it['date'] ?? '') . '|' . ($it['time'] ?? '');
            if (!isset($byKey[$k]) || (!empty($it['hex']) && empty($byKey[$k]['hex']))) {
                $byKey[$k] = $it;
            }
        }
        $items = array_values($byKey);

        // Siapkan bar multi-hari (Google dan Task)
        $multiBars = [];
        try {
            $google = $this->fetchEventsForUser($user, $gridStart, $gridEnd);
            $colorMap = [];
            if (!empty($user->google_calendar_colors)) {
                $decoded = json_decode($user->google_calendar_colors, true);
                if (is_array($decoded)) $colorMap = $decoded;
            }
            $completedMap = [];
            if (!empty($google) && DBSchema::hasTable('event_completions')) {
                $ids = array_values(array_filter(array_map(fn($e) => $e['id'] ?? null, $google)));
                if (!empty($ids)) {
                    $rows = DB::table('event_completions')
                        ->where('user_id', $user->id)
                        ->where('source', 'google')
                        ->whereIn('source_id', $ids)
                        ->pluck('source_id')->all();
                    foreach ($rows as $rid) { $completedMap[$rid] = true; }
                }
            }
            foreach ($google as $e) {
                if (!empty($e['id']) && isset($syncedIds[$e['id']])) { continue; }
                $s = $this->normalizeToTz($e['start'], $userTz, false);
                $en = $this->normalizeToTz($e['end'] ?? $e['start'], $userTz, true);
                // Hanya event yang melintasi lebih dari satu tanggal
                if ($en->startOfDay()->gt($s->startOfDay())) {
                    $multiBars[] = [
                        'title' => $e['summary'] ?? '(Tanpa judul)',
                        'start_date' => $s->format('Y-m-d'),
                        'start_time' => $s->format('H:i'),
                        'end_date' => $en->format('Y-m-d'),
                        'end_time' => $en->format('H:i'),
                        'color' => 'blue',
                        'type' => 'google',
                        'edit' => $e['link'] ?? null,
                        'bar_hex' => $colorMap[$e['calendar_id'] ?? ''] ?? '#60A5FA',
                        'completed' => isset($completedMap[$e['id'] ?? '']),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // abaikan
        }

        // Multi-day bars untuk Task berdasarkan duration
        foreach ($tasks as $tk) {
            $s = $tk['start'];
            if ($s instanceof \Carbon\Carbon) {
                $dur = max(1, (int)($tk['duration'] ?? 60));
                $end = $s->copy()->addMinutes($dur);
                if ($end->startOfDay()->gt($s->startOfDay())) {
                    $prio = strtolower((string)($tk['priority'] ?? ''));
                    $hex = $prio === 'tinggi' ? '#FB7185' : ($prio === 'rendah' ? '#34D399' : '#94A3B8');
                    $multiBars[] = [
                        'title' => $tk['title'] ?? '(Task)',
                        'start_date' => $s->format('Y-m-d'),
                        'start_time' => $s->format('H:i'),
                        'end_date' => $end->format('Y-m-d'),
                        'end_time' => $end->format('H:i'),
                        'color' => 'slate',
                        'type' => 'task',
                        'edit' => route('tasks.edit', $tk['id'] ?? null),
                        'bar_hex' => $hex,
                        'completed' => (bool) ($tk['completed'] ?? false),
                    ];
                }
            }
        }

        // Susun per tanggal dalam grid Minggu x 7
        $days = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $key = $cursor->format('Y-m-d');
            $days[$key] = [
                'date' => $key,
                'day' => $cursor->format('j'),
                'in_month' => $cursor->month === $firstOfMonth->month,
                'items' => [],
            ];
            $cursor->addDay();
        }
        foreach ($items as $it) {
            if (isset($days[$it['date']])) {
                $days[$it['date']]['items'][] = $it;
            }
        }
        foreach ($days as &$d) {
            // Deduplikasi per hari sebelum sort: pilih item dengan hex custom jika ada
            $unique = [];
            foreach ($d['items'] as $it) {
                $kk = strtolower(trim($it['title'] ?? '')) . '|' . ($it['time'] ?? '');
                if (!isset($unique[$kk]) || (!empty($it['hex']) && empty($unique[$kk]['hex']))) {
                    $unique[$kk] = $it;
                }
            }
            $d['items'] = array_values($unique);
            usort($d['items'], fn($a, $b) => strcmp($a['time'], $b['time']));
        }
        unset($d);

        // Bentuk menjadi minggu (array of 7 hari)
        $weeks = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $k = $cursor->format('Y-m-d');
                $week[] = $days[$k];
                $cursor->addDay();
            }
            $weeks[] = $week;
        }

        return [
            'month_label' => $firstOfMonth->isoFormat('MMMM YYYY'),
            'weeks' => $weeks,
            // Tampilkan mulai Minggu
            'weekday_labels' => ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'],
            'multi_bars' => $multiBars,
        ];
    }

    public function refresh()
    {
        try {
            $this->fetchEventsForUser(Auth::user());
            return redirect()->route('calendar.index')->with('success', 'Data kalender diperbarui.');
        } catch (\Throwable $e) {
            return redirect()->route('calendar.index')->with('error', 'Gagal menyinkronkan kalender: '.$e->getMessage());
        }
    }
}
