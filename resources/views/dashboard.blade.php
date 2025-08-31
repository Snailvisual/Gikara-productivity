<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">

            <!-- Greeting -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-bold">{{ $greetingTitle ?? ('Selamat Pagi, '.Auth::user()->name.'!') }}</h3>
                    @if(!empty($greetingMessage))
                        <p class="mt-1 text-sm text-gray-700">{{ $greetingMessage }}</p>
                    @endif
                </div>
            </div>

            <!-- Tugas Hari Ini -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-bold mb-4">Fokus Hari Ini</h3>
                    @forelse ($todaysTasks as $task)
                        <div class="flex items-center justify-between p-3 rounded-md hover:bg-gray-50">
                            <p>{{ $task->title }}</p>
                            <span class="text-sm text-gray-500">{{ \Carbon\Carbon::parse($task->due_date)->format('H:i') }}</span>
                        </div>
                    @empty
                        <p class="text-gray-500">Tidak ada tugas yang dijadwalkan untuk hari ini. Waktunya merencanakan!</p>
                    @endforelse
                </div>
            </div>

            <!-- Timeline -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-4">
                            <h3 class="text-lg font-bold">Timeline</h3>
                            <div class="inline-flex rounded-md shadow-sm" role="group">
                                <a href="{{ route('dashboard', ['range' => 'today']) }}" class="px-3 py-1.5 text-xs font-semibold border {{ ($range ?? 'today') === 'today' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700' }} rounded-l-md">Hari Ini</a>
                                <a href="{{ route('dashboard', ['range' => 'tomorrow']) }}" class="px-3 py-1.5 text-xs font-semibold border -ms-px {{ ($range ?? '') === 'tomorrow' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700' }}">Besok</a>
                                <a href="{{ route('dashboard', ['range' => '7days']) }}" class="px-3 py-1.5 text-xs font-semibold border -ms-px {{ ($range ?? '') === '7days' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700' }} rounded-r-md">7 Hari</a>
                            </div>
                        </div>
                        <a href="{{ route('calendar.index') }}" class="text-sm text-indigo-600 hover:text-indigo-800">Lihat Kalender</a>
                    </div>

                    @if(isset($timeline) && count($timeline))
                        <ul class="mt-4 divide-y divide-gray-100">
                            @foreach ($timeline as $item)
                                <li class="py-3 flex items-center justify-between">
                                    <div>
                                        <div class="flex items-center space-x-2">
                                            <div class="font-medium text-gray-900">{{ $item['summary'] }}</div>
                                            @if(($item['source'] ?? '') === 'task')
                                                <span class="px-2 py-0.5 text-xs rounded bg-gray-100 text-gray-700">Tugas</span>
                                            @else
                                                <span class="px-2 py-0.5 text-xs rounded bg-blue-100 text-blue-700">Google</span>
                                            @endif
                                        </div>
                                        <div class="text-sm text-gray-500">{{ \Carbon\Carbon::parse($item['start'])->format('H:i') }}</div>
                                    </div>
                                    @if(!empty($item['link']))
                                        <a href="{{ $item['link'] }}" @if(($item['source'] ?? '') !== 'task') target="_blank" @endif class="text-indigo-600 hover:text-indigo-800 text-sm">Buka</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 text-gray-600">Belum ada jadwal hari ini.</p>
                    @endif
                </div>
            </div>

            <!-- Grafik Timeline (untuk Hari Ini/Besok/7 Hari: grafik ditampilkan untuk hari ini & besok) -->
            @if(in_array($range ?? 'today', ['today','tomorrow']))
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-bold mb-3">Grafik Timeline</h3>
                    @php($__rs = \Carbon\Carbon::parse($rangeStart))
                    @php($__re = \Carbon\Carbon::parse($rangeEnd))
                    <div class="text-xs text-gray-500 mb-2">
                        Rentang: {{ $__rs->format('d M Y H:i') }} - {{ $__re->format('d M Y H:i') }}
                    </div>
                    <div class="relative w-full bg-gray-100 rounded p-2">
                        <!-- Axis labels -->
                        <div class="flex justify-between text-[10px] text-gray-500 mb-1">
                            <span>{{ $__rs->copy()->startOfDay()->format('H:i') }}</span>
                            <span>{{ $__rs->copy()->startOfDay()->addHours(6)->format('H:i') }}</span>
                            <span>{{ $__rs->copy()->startOfDay()->addHours(12)->format('H:i') }}</span>
                            <span>{{ $__rs->copy()->startOfDay()->addHours(18)->format('H:i') }}</span>
                            <span>{{ $__rs->copy()->endOfDay()->format('H:i') }}</span>
                        </div>
                        <div class="relative w-full" style="height: {{ max(1, ($timelineRows ?? 1)) * 28 }}px">
                            @foreach(($timelineBars ?? []) as $bar)
                                @php($__hex = [
                                    'bg-blue-500' => '#3B82F6',
                                    'bg-red-500' => '#EF4444',
                                    'bg-green-500' => '#22C55E',
                                    'bg-gray-700' => '#374151',
                                ][$bar['color']] ?? '#3B82F6')
                                <a @if($bar['link']) href="{{ $bar['link'] }}" @if(($bar['source'] ?? '') !== 'task') target="_blank" @endif @endif
                                   class="absolute text-[10px] text-white rounded {{ $bar['color'] }} hover:opacity-90 z-10"
                                   style="left: {{ $bar['left'] }}%; width: {{ $bar['width'] }}%; min-width: 10px; top: {{ ($bar['row'] * 28) }}px; height: 22px; padding: 2px 6px; background-color: {{ $__hex }}; border: 1px solid rgba(255,255,255,.6);">
                                    <span class="truncate block" title="{{ $bar['label'] }}">{{ $bar['label'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <!-- Tugas Mendatang -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-bold mb-4">Tugas Mendatang</h3>
                     @forelse ($upcomingTasks as $task)
                        <div class="flex items-center justify-between p-3 rounded-md hover:bg-gray-50">
                            <div>
                                <p>{{ $task->title }}</p>
                                <p class="text-sm text-gray-500">{{ \Carbon\Carbon::parse($task->due_date)->diffForHumans() }}</p>
                            </div>
                            <span class="text-sm text-gray-500">{{ \Carbon\Carbon::parse($task->due_date)->format('d M Y') }}</span>
                        </div>
                    @empty
                        <p class="text-gray-500">Tidak ada tugas yang akan datang.</p>
                    @endforelse
                </div>
            </div>

        </div>
    </div>
</x-app-layout>
