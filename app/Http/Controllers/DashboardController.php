<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Google\Client as GoogleClient;
use Google\Service\Calendar as GoogleCalendar;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $today = Carbon::today();

        // Rentang timeline berdasarkan query
        $range = $request->query('range', 'today'); // today|tomorrow|7days
        if ($range === 'tomorrow') {
            $start = $today->copy()->addDay()->startOfDay();
            $end   = $today->copy()->addDay()->endOfDay();
        } elseif ($range === '7days') {
            $start = $today->copy()->startOfDay();
            $end   = $today->copy()->addDays(7)->endOfDay();
        } else { // default today
            $start = $today->copy()->startOfDay();
            $end   = $today->copy()->endOfDay();
            $range = 'today';
        }

        // Ambil tugas yang belum selesai dan batas waktunya hari ini
        $todaysTasks = $user->tasks()
            ->whereNull('completed_at')
            ->whereDate('due_date', $today)
            ->orderBy('due_date', 'asc')
            ->get();
            
        // Ambil tugas yang akan datang (selain hari ini)
        $upcomingTasks = $user->tasks()
            ->whereNull('completed_at')
            ->whereDate('due_date', '>', $today)
            ->orderBy('due_date', 'asc')
            ->take(5)
            ->get();
            
        // Timeline: gabungkan tugas + event Google untuk rentang terpilih
        $timeline = [];
        try {
            // Tasks dalam rentang
            $taskEvents = $user->tasks()
                ->whereBetween('due_date', [$start, $end])
                ->orderBy('due_date', 'asc')
                ->get()
                ->map(function ($t) {
                    return [
                        'id' => 'task-'.$t->id,
                        'summary' => $t->title,
                        'start' => (string) $t->due_date,
                        'end' => (string) $t->due_date,
                        'link' => route('tasks.edit', $t->id),
                        'source' => 'task',
                        'priority' => $t->priority,
                    ];
                })->values()->toArray();

            // Event Google untuk rentang
            if ($user->google_access_token) {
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
                $calendarId = config('google-calendar.calendar_id') ?: 'primary';
                $timeMin = $start->copy()->toRfc3339String();
                $timeMax = $end->copy()->toRfc3339String();
                $list = $service->events->listEvents($calendarId, [
                    'timeMin' => $timeMin,
                    'timeMax' => $timeMax,
                    'singleEvents' => true,
                    'orderBy' => 'startTime',
                ]);

                $googleEvents = [];
                foreach ($list->getItems() as $item) {
                    $gStart = $item->start->dateTime ?: $item->start->date;
                    $gEnd = $item->end->dateTime ?: $item->end->date;
                    $googleEvents[] = [
                        'id' => $item->id,
                        'summary' => $item->summary ?? '(Tanpa judul)',
                        'start' => $gStart,
                        'end' => $gEnd,
                        'link' => $item->htmlLink,
                        'source' => 'google',
                    ];
                }

                $timeline = array_merge($taskEvents, $googleEvents);
            } else {
                $timeline = $taskEvents;
            }

            usort($timeline, fn ($a, $b) => strtotime($a['start']) <=> strtotime($b['start']));
        } catch (\Throwable $e) {
            Log::warning('Gagal memuat timeline dashboard: '.$e->getMessage());
        }

        // Grafik timeline
        $timelineBars = [];
        $rowsCount = 0;
        try {
            if ($range !== '7days' && !empty($timeline)) {
                $total = max(1, $end->diffInSeconds($start));
                $rowEnds = [];
                foreach ($timeline as $item) {
                    $s = \Carbon\Carbon::parse($item['start']);
                    $e = isset($item['end']) ? \Carbon\Carbon::parse($item['end']) : $s; 
                    if ($e->lessThan($s)) { $e = (clone $s)->addMinutes(30); }
                    if ($s->lessThan($start)) $s = $start->copy();
                    if ($e->greaterThan($end)) $e = $end->copy();
                    if ($e->equalTo($s)) { $e = $e->copy()->addMinutes(30); }
                    $leftPct = round(($s->diffInSeconds($start) / $total) * 100, 2);
                    $widthPct = round(($e->diffInSeconds($s) / $total) * 100, 2);
                    if ($widthPct < 1) $widthPct = 1;
                    $rowIndex = 0;
                    while (isset($rowEnds[$rowIndex]) && $leftPct < $rowEnds[$rowIndex]) { $rowIndex++; }
                    $rowEnds[$rowIndex] = $leftPct + $widthPct + 0.5;
                    $rowsCount = max($rowsCount, $rowIndex + 1);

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
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal merender grafik timeline: '.$e->getMessage());
        }

        // Greeting dinamis + pengingat tugas aktif
        $now = now();
        $hour = (int) $now->format('H');
        if ($hour >= 5 && $hour < 11) {
            $segment = 'pagi';
        } elseif ($hour >= 11 && $hour < 15) {
            $segment = 'siang';
        } elseif ($hour >= 15 && $hour < 18) {
            $segment = 'sore';
        } else {
            $segment = 'malam';
        }
        $greetingTitle = 'Selamat '.ucfirst($segment).', '.$user->name.'!';

        $nextTask = $user->tasks()
            ->whereNull('completed_at')
            ->whereDate('due_date', $today)
            ->where('due_date', '>=', $now)
            ->orderBy('due_date', 'asc')
            ->first();
        if (!$nextTask) {
            $nextTask = $user->tasks()
                ->whereNull('completed_at')
                ->where('due_date', '>', $now)
                ->orderBy('due_date', 'asc')
                ->first();
        }

        $greetingMessage = '';
        if ($nextTask) {
            $taskTime = \Carbon\Carbon::parse($nextTask->due_date);
            $clock = $taskTime->format('H:i');
            $whenStr = $taskTime->isSameDay($today) ? 'hari ini' : $taskTime->isoFormat('dddd');
            if ($segment === 'pagi') {
                $greetingMessage = "Jangan lupa untuk {$nextTask->title} pada pukul {$clock}. Semoga harimu produktif — sempatkan sarapan dan peregangan ringan, ya.";
            } elseif ($segment === 'siang') {
                $greetingMessage = "Siang ini ada {$nextTask->title} pukul {$clock}. Usai itu, jangan lupa makan siang dan rehat sejenak.";
            } elseif ($segment === 'sore') {
                $greetingMessage = "Sore ini terjadwal {$nextTask->title} pukul {$clock}. Setelahnya, ambil waktu untuk pendinginan dan evaluasi singkat.";
            } else {
                $greetingMessage = "Malam ini terdapat {$nextTask->title} pukul {$clock}. Setelah selesai, luangkan waktu untuk beristirahat yang cukup.";
            }
        } else {
            if ($segment === 'pagi') {
                $greetingMessage = 'Nikmati pagi ini dan rencanakan prioritas utama — langkah kecil hari ini berdampak besar esok.';
            } elseif ($segment === 'siang') {
                $greetingMessage = 'Gunakan waktu siang untuk menuntaskan pekerjaan inti — jangan lupa makan siang, ya.';
            } elseif ($segment === 'sore') {
                $greetingMessage = 'Sore hari cocok untuk wrapping up dan review progres. Pertahankan ritme terbaikmu!';
            } else {
                $greetingMessage = 'Malam hari adalah waktu yang tepat untuk refleksi ringan dan mempersiapkan to-do besok.';
            }
        }

        return view('dashboard', compact('todaysTasks', 'upcomingTasks', 'timeline', 'range'))
            ->with('timelineBars', $timelineBars)
            ->with('timelineRows', $rowsCount)
            ->with('rangeStart', $start)
            ->with('rangeEnd', $end)
            ->with('greetingTitle', $greetingTitle)
            ->with('greetingMessage', $greetingMessage);
    }
}
