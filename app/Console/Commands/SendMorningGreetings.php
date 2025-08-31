<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Notifications\MorningGreeting;
use Carbon\Carbon;

class SendMorningGreetings extends Command
{
    /**
     * Nama dan signature dari command.
     */
    protected $signature = 'app:send-morning-greetings';

    /**
     * Deskripsi dari command.
     */
    protected $description = 'Mengirim sapaan pagi dan jadwal hari ini ke semua pengguna yang mengaktifkannya.';

    /**
     * Jalankan logika command.
     */
    public function handle()
    {
        $this->info('Mulai mengirim sapaan pagi...');

        // Ambil semua user yang mengaktifkan notifikasi pagi
        // (Kita asumsikan relasi User ke UserSetting sudah dibuat)
        $users = User::whereHas('settings', function ($query) {
            $query->where('morning_notification', true);
        })->get();

        foreach ($users as $user) {
            // Ambil tugas user untuk hari ini
            $todaysTasks = $user->tasks()
                ->whereNull('completed_at')
                ->whereDate('due_date', Carbon::today())
                ->pluck('title') // Ambil judulnya saja
                ->toArray();
            
            // Kirim notifikasi ke user
            $user->notify(new MorningGreeting($todaysTasks));
        }

        $this->info('Sapaan pagi berhasil dikirim ke ' . $users->count() . ' pengguna.');
        return 0;
    }
}
