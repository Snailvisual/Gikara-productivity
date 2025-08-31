<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SettingController extends Controller
{
    // Menampilkan halaman pengaturan
    public function edit()
    {
        // Ambil pengaturan user, atau buat baru jika belum ada
        $settings = Auth::user()->settings()->firstOrCreate([]);
        return view('settings.edit', compact('settings'));
    }

    // Memperbarui pengaturan
    public function update(Request $request)
    {
        $settings = Auth::user()->settings()->firstOrCreate([]);

        $settings->update([
            'morning_notification' => $request->has('morning_notification'),
            'afternoon_notification' => $request->has('afternoon_notification'),
            'evening_notification' => $request->has('evening_notification'),
        ]);

        return redirect()->route('settings.edit')->with('success', 'Pengaturan berhasil disimpan.');
    }
}
