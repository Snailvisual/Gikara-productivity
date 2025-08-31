<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Pengaturan Notifikasi') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    
                    @if (session('success'))
                        <div class="mb-4 p-4 bg-green-100 text-green-700 rounded-lg">
                            {{ session('success') }}
                        </div>
                    @endif

                    <form action="{{ route('settings.update') }}" method="POST">
                        @csrf
                        @method('PATCH')

                        <div class="space-y-6">
                            <label for="morning_notification" class="flex items-center">
                                <input type="checkbox" name="morning_notification" id="morning_notification" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" {{ $settings->morning_notification ? 'checked' : '' }}>
                                <span class="ms-2 text-sm text-gray-600">Aktifkan Notifikasi Pagi (Sapaan & Jadwal)</span>
                            </label>

                            <label for="afternoon_notification" class="flex items-center">
                                <input type="checkbox" name="afternoon_notification" id="afternoon_notification" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" {{ $settings->afternoon_notification ? 'checked' : '' }}>
                                <span class="ms-2 text-sm text-gray-600">Aktifkan Notifikasi Siang (Cek Progres)</span>
                            </label>

                            <label for="evening_notification" class="flex items-center">
                                <input type="checkbox" name="evening_notification" id="evening_notification" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500" {{ $settings->evening_notification ? 'checked' : '' }}>
                                <span class="ms-2 text-sm text-gray-600">Aktifkan Notifikasi Malam (Rangkuman Harian)</span>
                            </label>
                        </div>

                        <div class="mt-8">
                            <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500">
                                {{ __('Simpan Pengaturan') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
