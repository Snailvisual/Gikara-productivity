<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MorningGreeting extends Notification
{
    use Queueable;

    protected $tasks;

    /**
     * Buat instance notifikasi baru.
     */
    public function __construct(array $tasks)
    {
        $this->tasks = $tasks;
    }

    /**
     * Tentukan channel pengiriman notifikasi.
     */
    public function via(object $notifiable): array
    {
        // Kita hanya akan menyimpannya di database untuk ditampilkan di web
        return ['database'];
    }

    /**
     * Ubah notifikasi menjadi array yang bisa disimpan di database.
     */
    public function toArray(object $notifiable): array
    {

        $message = "Selamat pagi! ";

        if (count($this->tasks) > 0) {
            $message .= " Tugas utamamu hari ini: " . implode(', ', $this->tasks) . ". Semangat!";
        } else {
            $message .= " Sepertinya jadwalmu kosong, waktu yang tepat untuk merencanakan harimu!";
        }

        return [
            'icon' => 'sun', // Ikon untuk notifikasi pagi (misalnya dari Heroicons)
            'message' => $message,
            'url' => route('dashboard'), // URL tujuan jika notifikasi diklik
        ];
    }
}
