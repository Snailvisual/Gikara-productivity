<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Edit Tugas') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 bg-white border-b border-gray-200">
                    <!-- Menampilkan error validasi jika ada -->
                    @if ($errors->any())
                        <div class="mb-4">
                            <div class="font-medium text-red-600">{{ __('Whoops! Something went wrong.') }}</div>

                            <ul class="mt-3 list-disc list-inside text-sm text-red-600">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <!-- Form untuk mengedit tugas -->
                    <form method="POST" action="{{ route('tasks.update', $task->id) }}">
                        @csrf
                        @method('PUT') <!-- Method spoofing untuk request UPDATE -->

                        <!-- Judul -->
                        <div>
                            <label for="title" class="block font-medium text-sm text-gray-700">Judul</label>
                            <input id="title" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50" type="text" name="title" value="{{ old('title', $task->title) }}" required autofocus />
                        </div>

                        <!-- Deskripsi -->
                        <div class="mt-4">
                            <label for="description" class="block font-medium text-sm text-gray-700">Deskripsi (Opsional)</label>
                            <textarea id="description" name="description" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">{{ old('description', $task->description) }}</textarea>
                        </div>

                        <!-- Tenggat Waktu -->
                        <div class="mt-4">
                            <label for="due_date" class="block font-medium text-sm text-gray-700">Tenggat Waktu (Opsional)</label>
                            <input id="due_date" type="datetime-local" name="due_date" value="{{ old('due_date', $task->due_date ? \Carbon\Carbon::parse($task->due_date)->format('Y-m-d\TH:i') : '') }}" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                        </div>

                        <!-- Prioritas -->
                        <div class="mt-4">
                            <label for="priority" class="block font-medium text-sm text-gray-700">Prioritas</label>
                            <select name="priority" id="priority" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <option value="Rendah" {{ (old('priority', $task->priority) == 'Rendah') ? 'selected' : '' }}>Rendah</option>
                                <option value="Normal" {{ (old('priority', $task->priority) == 'Normal') ? 'selected' : '' }}>Normal</option>
                                <option value="Tinggi" {{ (old('priority', $task->priority) == 'Tinggi') ? 'selected' : '' }}>Tinggi</option>
                            </select>
                        </div>

                        <!-- Pengingat -->
                        <div class="mt-4">
                            <label for="reminder_at" class="block font-medium text-sm text-gray-700">Waktu Pengingat (Opsional)</label>
                            <input id="reminder_at" type="datetime-local" name="reminder_at" value="{{ old('reminder_at', $task->reminder_at ? \Carbon\Carbon::parse($task->reminder_at)->format('Y-m-d\TH:i') : '') }}" class="block mt-1 w-full rounded-md shadow-sm border-gray-300 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <p class="mt-1 text-sm text-gray-500">Notifikasi akan dikirim 30 menit sebelum waktu ini.</p>
                        </div>


                        <div class="flex items-center justify-end mt-4 space-x-3">
                            <a href="{{ route('tasks.index') }}" class="inline-flex items-center px-4 py-2 border border-gray-300 text-sm text-gray-700 hover:text-gray-900 hover:bg-gray-50 rounded-md">
                                Batal
                            </a>
                            <button type="submit" class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 active:bg-gray-900 focus:outline-none focus:border-gray-900 focus:ring ring-gray-300 disabled:opacity-25 transition ease-in-out duration-150">
                                Simpan Perubahan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
