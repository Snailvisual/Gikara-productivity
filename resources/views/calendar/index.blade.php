<x-app-layout>
    <x-slot name="header">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Kalender Tugas') }}
            </h2>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-8">
            <!-- Card 1: Today / Weekly (terpisah background putih) -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="flex items-center justify-between mb-4">
                        <div class="inline-flex rounded-md shadow-sm" role="group">
                            <a href="{{ route('calendar.index', ['mode' => 'today', 'date' => (isset($selectedDate) ? \Carbon\Carbon::parse($selectedDate)->format('Y-m-d') : now()->format('Y-m-d'))]) }}"
                               class="px-3 py-1.5 text-xs font-semibold border {{ ($mode ?? 'weekly') === 'today' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700' }} rounded-l-md">Today</a>
                            <a href="{{ route('calendar.index', ['mode' => 'weekly']) }}"
                               class="px-3 py-1.5 text-xs font-semibold border -ms-px {{ ($mode ?? 'weekly') === 'weekly' ? 'bg-gray-800 text-white' : 'bg-white text-gray-700' }} rounded-r-md">Weekly</a>
                        </div>
                        <form action="{{ route('calendar.index') }}" method="GET" class="flex items-center space-x-2">
                            <input type="hidden" name="mode" value="{{ $mode ?? 'weekly' }}" />
                            @if(!auth()->user()->google_access_token)
                                <a href="{{ route('google.redirect') }}" class="px-3 py-2 text-xs rounded-md bg-green-600 text-white hover:bg-green-500">Hubungkan</a>
                            @else
                                <a href="{{ route('calendar.refresh') }}" class="px-3 py-2 text-xs rounded-md bg-blue-400 text-white hover:bg-blue-300">Sinkronkan</a>
                                @if(\Illuminate\Support\Facades\Route::has('google.disconnect'))
                                    <button type="submit" form="disconnect-form" onclick="return confirm('Putuskan Google Calendar?')" class="px-3 py-2 text-xs rounded-md bg-red-600 text-white hover:bg-red-500">Putuskan</button>
                                @endif
                            @endif
                        </form>
                        <!-- Hidden standalone form for disconnect to avoid nested form issue -->
                        @if(\Illuminate\Support\Facades\Route::has('google.disconnect'))
                            <form id="disconnect-form" action="{{ route('google.disconnect') }}" method="POST" class="hidden">
                                @csrf
                            </form>
                        @endif
                    </div>

                    @if(($mode ?? 'weekly') === 'today')
                        @php($__rs = \Carbon\Carbon::parse($rangeStart ?? now()))
                        @php($__re = \Carbon\Carbon::parse($rangeEnd ?? now()))
                        @php($hourHeight = 64)
                        @php($containerHeight = 24 * $hourHeight)
                        <div id="today-scroll" class="grid grid-cols-12 gap-4 overflow-y-auto" style="max-height: {{ 6 * $hourHeight }}px;">
                            <!-- Left hour marks -->
                            <div class="col-span-2 text-right text-[11px] text-gray-500 pr-1">
                                @for ($h = 0; $h < 24; $h++)
                                    <div class="pr-2" style="height: {{ $hourHeight }}px">{{ str_pad($h,2,'0',STR_PAD_LEFT) }}:00</div>
                                @endfor
                            </div>
                            <!-- Timeline area -->
                            <div class="col-span-10">
                                <div class="relative w-full border-l border-gray-200 bg-white" style="height: {{ $containerHeight }}px;">
                                    @for ($h = 0; $h <= 24; $h++)
                                        <div class="absolute left-0 right-0 border-t border-gray-100" style="top: {{ $h * $hourHeight }}px;"></div>
                                    @endfor

                                    @foreach(($timelineVertical ?? []) as $blk)
                                        @php($__hex = [
                                            'bg-blue-400' => '#60A5FA',
                                            'bg-rose-400' => '#FB7185',
                                            'bg-emerald-400' => '#34D399',
                                            'bg-slate-400' => '#94A3B8',
                                        ][$blk['color']] ?? '#60A5FA')
                                        @php($topPx = round((($blk['start_min'] ?? 0) / 60) * $hourHeight, 2))
                                        @php($heightPx = round((max(30, ($blk['dur_min'] ?? 30)) / 60) * $hourHeight, 2))
                                        @php($cols = max(1, $blk['group'] ?? 1))
                                        @php($lane = max(0, $blk['lane'] ?? 0))
                                        @php($leftCalc = "calc(6px + (100% - 12px) * $lane / $cols)")
                                        @php($widthCalc = "calc((100% - 12px) / $cols - 6px)")
                                        <a @if(!empty($blk['link'])) href="{{ $blk['link'] }}" @if(($blk['source'] ?? '') !== 'task') target="_blank" @endif @endif
                                           title="{{ $blk['label'] }} — {{ $blk['time'] }}"
                                           data-editable="{{ $blk['editable'] ?? false ? '1' : '0' }}"
                                           data-task-id="{{ $blk['task_id'] ?? '' }}"
                                           data-start-min="{{ $blk['start_min'] ?? 0 }}"
                                           data-dur-min="{{ $blk['dur_min'] ?? 30 }}"
                                           data-date="{{ $__rs->format('Y-m-d') }}"
                                           class="event-block absolute text-[10px] rounded hover:opacity-95 shadow-sm z-20 select-none text-gray-800"
                                           style="top: {{ $topPx }}px; left: {{ $leftCalc }}; width: {{ $widthCalc }}; height: {{ max(12, $heightPx) }}px; background-color: {{ $__hex }}33; border: 1px solid {{ $__hex }}55; display: block;">
                                              <span class="absolute left-0 top-0 bottom-0 w-1.5 rounded-l" style="background-color: {{ $__hex }}"></span>
                                              <div class="pl-3 pr-2 py-0.5 whitespace-normal">
                                                  <div class="leading-tight font-semibold text-[11px]">{{ $blk['label'] }} @if(!empty($blk['completed']))<span class="ml-1">✓</span>@endif</div>
                                                  <div class="text-[10px] text-gray-600 mt-0.5 leading-none">{{ $blk['time'] }}</div>
                                              </div>
                                              @if(($blk['editable'] ?? false))
                                              <div class="resize-handle absolute bottom-0 right-1 w-2 h-2 bg-gray-400/70 rounded cursor-ns-resize"></div>
                                              @endif
                                          </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @elseif(($mode ?? 'weekly') === 'weekly')
                        <div class="space-y-6">
                            @foreach(($agendaDays ?? []) as $date => $day)
                                <div class="flex">
                                    <div class="w-16 text-center mr-4">
                                        <div class="text-2xl font-semibold text-gray-800 leading-none">{{ $day['label_day'] }}</div>
                                        <div class="text-xs text-gray-500">{{ $day['label_weekday'] }}</div>
                                    </div>
                                    <div class="flex-1 space-y-2">
                                        @php($__agendaItems = collect($day['items'] ?? [])->sortByDesc(function($it){ return !empty($it['hex']) ? 1 : 0; })->unique(function($it){ return strtolower(trim($it['title'] ?? '')) . '|' . ($it['time'] ?? ''); })->values())
                                        @forelse($__agendaItems as $it)
                                            @php($__hex = [
                                                'bg-blue-500' => '#3B82F6',
                                                'bg-red-500' => '#EF4444',
                                                'bg-green-500' => '#22C55E',
                                                'bg-gray-700' => '#374151',
                                                'bg-blue-400' => '#60A5FA',
                                                'bg-rose-400' => '#FB7185',
                                                'bg-emerald-400' => '#34D399',
                                                'bg-slate-400' => '#94A3B8',
                                            ][$it['color']] ?? '#60A5FA')
                                            <a @if(!empty($it['link'])) href="{{ $it['link'] }}" @if(($it['source'] ?? '') !== 'task') target="_blank" @endif @endif
                                               class="inline-flex items-center rounded-full px-3 py-1 text-xs text-white {{ $it['color'] }}">
                                                <span class="truncate max-w-[60vw] md:max-w-[40rem]">{{ $it['title'] }}</span>
                                                <span class="ml-2 opacity-90">• {{ $it['time'] }}</span>
                                                @if(!empty($it['completed']))
                                                    <span class="ml-2">✓</span>
                                                @endif
                                            </a>
                                        @empty
                                            <div class="text-sm text-gray-400">Tidak ada event</div>
                                        @endforelse
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                </div>
            </div>

            <!-- Card 2: Monthly Calendar (background putih terpisah) -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="flex items-center justify-between mb-4">
                        <div class="text-2xl md:text-3xl font-semibold text-gray-900">{{ $monthGrid['month_label'] ?? '' }}</div>
                        <div class="flex items-center gap-2">
                            <a href="{{ route('calendar.index', ['mode' => $mode ?? 'weekly', 'date' => $selectedDate->copy()->subMonth()->format('Y-m-d')]) }}" class="px-2 py-1 rounded border text-sm hover:bg-gray-50" title="Bulan sebelumnya">‹</a>
                            <a href="{{ route('calendar.index', ['mode' => $mode ?? 'weekly', 'date' => now()->format('Y-m-d')]) }}" class="px-2 py-1 rounded border text-sm hover:bg-gray-50" title="Ke bulan ini">Today</a>
                            <a href="{{ route('calendar.index', ['mode' => $mode ?? 'weekly', 'date' => $selectedDate->copy()->addMonth()->format('Y-m-d')]) }}" class="px-2 py-1 rounded border text-sm hover:bg-gray-50" title="Bulan berikutnya">›</a>
                            @if(auth()->user()->google_access_token)
                            <button type="button" id="btn-calendars" class="px-2 py-1 rounded text-sm bg-gray-700 text-white hover:bg-gray-600" title="Pilih kalender">Settings</button>
                            @endif
                        </div>
                    </div>
                    <!-- Weekday headers -->
                    <div class="grid grid-cols-7 gap-2 text-xs text-gray-500 mb-2">
                        @foreach(($monthGrid['weekday_labels'] ?? []) as $w)
                            <div class="text-center font-medium">{{ $w }}</div>
                        @endforeach
                    </div>
                    <!-- Month grid -->
                    <div id="month-grid" class="relative">
                      <div class="grid grid-cols-7 gap-0">
                        @php($todayStr = now()->format('Y-m-d'))
                        @foreach(($monthGrid['weeks'] ?? []) as $week)
                            @foreach($week as $day)
                                @php($cellId = 'cell-'.str_replace('-', '', $day['date']))
                                <div class="border rounded-md p-2 h-40 overflow-hidden relative {{ $day['in_month'] ? 'bg-white' : 'bg-gray-50' }}">
                                    <div class="flex justify-between items-start mb-2">
                                        <div class="flex items-center gap-1">
                                            <div class="text-sm font-semibold text-gray-700 flex items-center">
                                                @php($isToday = $day['date'] === $todayStr)
                                                <span class="mr-1 {{ $isToday ? 'inline-flex items-center justify-center w-5 h-5 rounded-full bg-red-500 text-white text-[11px]' : '' }}">{{ $day['day'] }}</span>
                                            </div>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <button type="button" class="w-6 h-6 flex items-center justify-center rounded text-gray-700 bg-gray-400/30 hover:bg-gray-400/50 text-xs"
                                                    onclick="openCreateModal('{{ $day['date'] }}', '{{ $cellId }}')" title="Tambah">+
                                             </button>
                                        </div>
                                    </div>
                                    <div id="{{ $cellId }}" data-date="{{ $day['date'] }}" class="space-y-1 overflow-y-auto h-[calc(100%-1.75rem)] pr-1">
                                        @php($__dayItems = collect($day['items'] ?? [])->sortByDesc(function($it){ return !empty($it['hex']) ? 1 : 0; })->unique(function($it){ return strtolower(trim($it['title'] ?? '')) . '|' . ($it['time'] ?? ''); })->values())
                                        @forelse($__dayItems as $it)
                                            <a @if(!empty($it['link'])) href="{{ $it['link'] }}" @endif
                                               class="block w-full rounded-md px-2 py-1 text-[12px] truncate text-white @if(($it['source'] ?? '') === 'google') chip-month @else {{ $it['color'] }} @endif"
                                               data-source="{{ $it['source'] ?? '' }}"
                                               @if(!empty($it['calendar_id'])) data-cal-id="{{ $it['calendar_id'] }}" @endif
                                               @if(!empty($it['hex'])) data-hex="{{ $it['hex'] }}" style="--chip-bg: {{ $it['hex'] }};" @endif>
                                                <span class="truncate">{{ $it['title'] }}</span>
                                                @if(!empty($it['completed']))
                                                    <span>✓</span>
                                                @endif
                                            </a>
                                        @empty
                                            <div class="text-[11px] text-gray-300">–</div>
                                        @endforelse
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                      </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
    .chip-month{ background-color: var(--chip-bg, #60A5FA) !important; border: 1px solid var(--chip-bg, #60A5FA) !important; color:#fff !important; }
    </style>
    @push('scripts')
    <script>
    (function(){
        const hourHeight = 64;
        const container = document.getElementById('today-scroll');
        const csrf = '{{ csrf_token() }}';
        @php($createEventUrl = \Illuminate\Support\Facades\Route::has('google.events.create') ? route('google.events.create') : url('/google/events'))
        const createEventUrl = @json($createEventUrl);
        @php($quickCreateUrl = \Illuminate\Support\Facades\Route::has('tasks.quick_create') ? route('tasks.quick_create') : url('/tasks/quick-create'))
        const quickCreateTaskUrl = @json($quickCreateUrl);
        const monthMulti = @json($monthGrid['multi_bars'] ?? []);
        const hasGoogle = @json((bool) auth()->user()->google_access_token);
        @php($calListUrl = \Illuminate\Support\Facades\Route::has('google.calendars') ? route('google.calendars') : url('/google/calendars'))
        @php($calSaveUrl = \Illuminate\Support\Facades\Route::has('google.calendars.save') ? route('google.calendars.save') : url('/google/calendars'))
        const calListUrl = @json($calListUrl);
        const calSaveUrl = @json($calSaveUrl);

        const btnNow = document.getElementById('btn-scroll-now');
        if (btnNow && container){
            btnNow.addEventListener('click', () => {
                const now = new Date();
                const min = now.getHours()*60 + now.getMinutes();
                const y = (min/60) * hourHeight - (container.clientHeight/2);
                container.scrollTo({top: Math.max(0, y), behavior: 'smooth'});
            });
        }

        // Auto-scroll anchor ~1 hour before now
        const run = () => {
            if (!container) return;
            const now = new Date();
            let min = now.getHours()*60 + now.getMinutes() - 60;
            if (min < 0) min = 0;
            const y = (min/60) * hourHeight;
            const target = Math.max(0, Math.min(y, container.scrollHeight - container.clientHeight));
            container.scrollTop = target;
        };
        if (document.readyState === 'complete') run(); else window.addEventListener('load', run);

        // Drag/resize (tasks only)
        const blocks = document.querySelectorAll('.event-block');
        let dragging=null,resizing=null,startY=0,origTop=0,origHeight=0;
        function pxToMin(px){ return Math.round(px / hourHeight * 60); }
        function minToPx(min){ return (min/60) * hourHeight; }
        function submitSchedule(el){
            if (el.dataset.editable !== '1') return;
            const startMin = Math.round(parseFloat(el.style.top||'0') / hourHeight * 60);
            const durMin = Math.round(parseFloat(el.style.height||'0') / hourHeight * 60);
            const dateStr = el.dataset.date; const taskId = el.dataset.taskId; if (!taskId) return;
            const d = new Date(dateStr + 'T00:00:00'); d.setMinutes(d.getMinutes() + startMin);
            const pad=(n)=>String(n).padStart(2,'0');
            const payloadStart = `${dateStr} ${pad(d.getHours())}:${pad(d.getMinutes())}:00`;
            fetch(`{{ url('/tasks') }}/${taskId}/schedule`,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},body:JSON.stringify({start:payloadStart,duration_minutes:durMin})});
        }
        blocks.forEach(b=>{
            if (b.dataset.editable!=='1') return;
            b.addEventListener('mousedown',(e)=>{ if(e.target.classList.contains('resize-handle')){resizing=b;startY=e.clientY;origHeight=b.getBoundingClientRect().height;e.preventDefault();return;} dragging=b;startY=e.clientY;origTop=b.getBoundingClientRect().top-b.offsetParent.getBoundingClientRect().top;e.preventDefault();});
        });
        document.addEventListener('mousemove',(e)=>{ if(dragging){const delta=e.clientY-startY;let nt=origTop+delta; if(nt<0) nt=0; const maxT=(24*hourHeight)-dragging.getBoundingClientRect().height; if(nt>maxT) nt=maxT; dragging.style.top=nt+'px'; } else if(resizing){ const delta=e.clientY-startY; let nh=origHeight+delta; const minH=minToPx(30); if(nh<minH) nh=minH; const bt=parseFloat(resizing.style.top||'0'); const maxH=(24*hourHeight)-bt; if(nh>maxH) nh=maxH; resizing.style.height=nh+'px'; }});
        document.addEventListener('mouseup',()=>{ if(dragging){submitSchedule(dragging); dragging=null;} if(resizing){submitSchedule(resizing); resizing=null;} });


        // Modal state
        const modal = document.createElement('div');
        modal.innerHTML = `
<div id="create-modal" class="fixed inset-0 z-50 hidden">
  <div class="absolute inset-0 bg-black/30"></div>
  <div class="relative max-w-md w-full bg-white rounded-lg shadow-lg p-4 mx-auto mt-24">
    <div class="flex items-center justify-between mb-3">
      <div class="font-semibold">Tambah Item</div>
      <button type="button" id="cm-close" class="text-gray-400 hover:text-gray-600">✕</button>
    </div>
    <div class="space-y-3">
      <div>
        <label class="block text-xs text-gray-600 mb-1">Nama</label>
        <input id="cm-title" type="text" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300" placeholder="untitled task" />
      </div>
      <div>
        <label class="block text-xs text-gray-600 mb-1">Tipe</label>
        <select id="cm-type" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300">
          <option value="task">Task</option>
          <option value="event">Event</option>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block text-xs text-gray-600 mb-1">Start Date</label>
          <input id="cm-start-date" type="date" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300" />
        </div>
        <div>
          <label class="block text-xs text-gray-600 mb-1">Start Time</label>
          <input id="cm-start-time" type="time" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300" />
        </div>
      </div>
      <div class="grid grid-cols-2 gap-2">
        <div>
          <label class="block text-xs text-gray-600 mb-1">End Date</label>
          <input id="cm-end-date" type="date" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300" />
        </div>
        <div>
          <label class="block text-xs text-gray-600 mb-1">End Time</label>
          <input id="cm-end-time" type="time" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300" />
        </div>
      </div>
      <div id="cm-priority-wrap">
        <label class="block text-xs text-gray-600 mb-1">Prioritas</label>
        <select id="cm-priority" class="w-full rounded border-gray-300 focus:ring-indigo-200 focus:border-indigo-300">
          <option value="Normal" selected>Normal</option>
          <option value="Tinggi">Tinggi</option>
          <option value="Rendah">Rendah</option>
        </select>
      </div>
      <div id="cm-sync-wrap" class="hidden items-center gap-2">
        <input id="cm-sync" type="checkbox" class="rounded border-gray-300">
        <label for="cm-sync" class="text-sm text-gray-700">Sinkronkan ke Google</label>
      </div>
      <div id="cm-error" class="hidden text-xs text-red-600"></div>
      <div class="flex items-center justify-end gap-2 pt-2">
        <button type="button" id="cm-cancel" class="px-3 py-1.5 text-sm rounded border hover:bg-gray-50">Batal</button>
        <button type="button" id="cm-save" class="px-3 py-1.5 text-sm rounded bg-indigo-600 text-white hover:bg-indigo-500">Simpan</button>
      </div>
    </div>
 </div>
 </div>`;
        document.body.appendChild(modal);

        // Toast container
        const toast = document.createElement('div');
        toast.id='toast';
        toast.className='fixed bottom-4 right-4 z-50 hidden';
        document.body.appendChild(toast);
        function showToast(msg){
            toast.innerHTML = `<div class=\"px-3 py-2 bg-gray-900 text-white text-sm rounded shadow\">${msg}</div>`;
            toast.classList.remove('hidden');
            setTimeout(()=>toast.classList.add('hidden'), 2000);
        }

        let placeholderEl = null;
        let placeholderCellId = null;
        let placeholderDate = null;

        function showModal(dateStr){
            const el = document.getElementById('create-modal');
            el.classList.remove('hidden');
            const start = new Date(dateStr+'T09:00');
            const end = new Date(dateStr+'T10:00');
            const pad=n=>String(n).padStart(2,'0');
            document.getElementById('cm-title').value='';
            document.getElementById('cm-type').value='task';
            document.getElementById('cm-start-date').value=`${start.getFullYear()}-${pad(start.getMonth()+1)}-${pad(start.getDate())}`;
            document.getElementById('cm-start-time').value=`${pad(start.getHours())}:${pad(start.getMinutes())}`;
            document.getElementById('cm-end-date').value=`${end.getFullYear()}-${pad(end.getMonth()+1)}-${pad(end.getDate())}`;
            document.getElementById('cm-end-time').value=`${pad(end.getHours())}:${pad(end.getMinutes())}`;
            document.getElementById('cm-priority').value='Normal';
            document.getElementById('cm-priority-wrap').classList.remove('hidden');
            const syncWrap = document.getElementById('cm-sync-wrap');
            if (hasGoogle) { syncWrap.classList.remove('hidden'); } else { syncWrap.classList.add('hidden'); }
            const err = document.getElementById('cm-error'); err.textContent=''; err.classList.add('hidden');
        }

        function hideModal(){ document.getElementById('create-modal').classList.add('hidden'); }
        modal.querySelector('#cm-close').addEventListener('click', ()=>{ hideModal(); removePlaceholder(); });
        modal.querySelector('#cm-cancel').addEventListener('click', ()=>{ hideModal(); removePlaceholder(); });
        modal.querySelector('#cm-save').addEventListener('click', ()=>{
            const title = (document.getElementById('cm-title').value||'').trim() || 'untitled task';
            const type = document.getElementById('cm-type').value;
            const sd = document.getElementById('cm-start-date').value;
            const st = document.getElementById('cm-start-time').value || '09:00';
            const ed = document.getElementById('cm-end-date').value || sd;
            const et = document.getElementById('cm-end-time').value || st;
            const start = sd+"T"+st;
            const end = ed+"T"+et;
            const priority = document.getElementById('cm-priority').value;
            const syncGoogle = document.getElementById('cm-sync').checked;

            if (type === 'event') {
                // create event in Google
                const s = new Date(start);
                const e = new Date(end);
                const pad=n=>String(n).padStart(2,'0');
                const dateStr = `${s.getFullYear()}-${pad(s.getMonth()+1)}-${pad(s.getDate())}`;
                const time = `${pad(s.getHours())}:${pad(s.getMinutes())}`;
                const endDateStr = `${e.getFullYear()}-${pad(e.getMonth()+1)}-${pad(e.getDate())}`;
                const endTime = `${pad(e.getHours())}:${pad(e.getMinutes())}`;
                fetch(createEventUrl, { method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}, body:JSON.stringify({ title, date: dateStr, time, end_date: endDateStr, end_time: endTime, priority }) })
                    .then(r=>r.json().catch(()=>({ok:false})) ).then(res=>{
                        if(res && res.ok){ addMultiDayEventBar(title, sd, st, ed, et, {bar_hex: (priority==='Tinggi')?'#FB7185':(priority==='Rendah')?'#34D399':'#60A5FA'}); hideModal(); removePlaceholder(); showToast('Event berhasil dibuat'); }
                        else if(res && res.error==='not_connected' && res.redirect){ window.location.href = res.redirect; }
                        else { const err=document.getElementById('cm-error'); err.textContent='Gagal membuat event.'; err.classList.remove('hidden'); }
                    }).catch(()=>{ const err=document.getElementById('cm-error'); err.textContent='Gagal membuat event.'; err.classList.remove('hidden'); });
            } else {
                // create local task
                fetch(quickCreateTaskUrl, { method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}, body:JSON.stringify({ title, start, end, priority, sync_google: syncGoogle }) })
                    .then(r=>r.json().catch(()=>({ok:false}))).then(res=>{
                        if(res && res.ok){
                            const color = (priority==='Tinggi') ? 'bg-rose-400' : (priority==='Rendah' ? 'bg-emerald-400' : 'bg-slate-400');
                            const a = document.createElement('a');
                            a.href = res.task.edit_link;
                            a.className = 'flex items-center text-[12px] text-gray-700 hover:text-gray-900';
                            a.innerHTML = `<span class=\"inline-block w-1.5 h-3 rounded ${color}\"></span><span class=\"ml-1 truncate\">${res.task.title}</span>`;
                            if (placeholderEl) placeholderEl.remove();
                            const cell = document.getElementById(placeholderCellId);
                            if (cell) cell.appendChild(a); else document.body.appendChild(a);
                            if (sd !== ed) { addMultiDayEventBar(res.task.title, sd, st, ed, et, {type:'task', edit: res.task.edit_link, bar_hex: (priority==='Tinggi')?'#FB7185':(priority==='Rendah')?'#34D399':'#94A3B8'}); }
                            hideModal();
                            showToast('Task berhasil dibuat');
                        } else {
                            const err=document.getElementById('cm-error'); err.textContent='Gagal membuat task.'; err.classList.remove('hidden'); removePlaceholder();
                        }
                    }).catch(()=>{ const err=document.getElementById('cm-error'); err.textContent='Gagal membuat task.'; err.classList.remove('hidden'); });
            }
        });

        function removePlaceholder(){ if(placeholderEl){ placeholderEl.remove(); placeholderEl=null; } }

        // Open modal + create placeholder chip
        window.openCreateModal = function(dateStr, cellId){
            placeholderDate = dateStr; placeholderCellId = cellId;
            const cell = document.getElementById(cellId);
            if (cell){
                // remove empty dash if present
                const last = cell.querySelector('div.text-\\[11px\\].text-gray-300');
                if(last) last.remove();
                placeholderEl = document.createElement('span');
                placeholderEl.className = 'inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] text-white bg-slate-300 opacity-70';
                placeholderEl.innerHTML = '<span class="truncate">untitled task</span>';
                cell.prepend(placeholderEl);
            }
            showModal(dateStr);
        }

        // Render existing multi-day events from server
        try { monthMulti.forEach(e => addMultiDayEventBar(e.title, e.start_date, e.start_time, e.end_date, e.end_time, e)); } catch(_) {}
        // Force apply custom colors for monthly Google chips using CSS var
        (async function applyMonthlyChipColors(){
            try {
                const chips = document.querySelectorAll('#month-grid a[data-source="google"]');
                if (!chips || chips.length === 0) return;
                // First pass: use provided data-hex
                chips.forEach(el => {
                    const hx = el.getAttribute('data-hex');
                    if (hx) { el.classList.add('chip-month'); el.style.setProperty('--chip-bg', hx); }
                });
            } catch(e) { /* noop */ }
        })();

        // Toggle sync checkbox only for Task
        modal.querySelector('#cm-type').addEventListener('change', (e)=>{
            const syncWrap = document.getElementById('cm-sync-wrap');
            if (hasGoogle && e.target.value === 'task') syncWrap.classList.remove('hidden'); else syncWrap.classList.add('hidden');
        });

        // Render multi-day event bar across consecutive days
        function addMultiDayEventBar(title, startDate, startTime, endDate, endTime, meta){
            const s = new Date(startDate+'T'+(startTime||'00:00'));
            const e = new Date(endDate+'T'+(endTime||'00:00'));
            if (isNaN(s.getTime()) || isNaN(e.getTime()) || e < s) return;

            // Dedup key across renders (avoid duplicate bars based on content, regardless of differing IDs)
            const norm = (s)=>String(s||'').trim().toLowerCase();
            const barKey = `${norm(meta && meta.type)||'item'}:${norm(title)}|${startDate}|${endDate}|${startTime||''}|${endTime||''}`;
            window.__monthBarKeys = window.__monthBarKeys || new Set();
            if (window.__monthBarKeys.has(barKey)) return;

            const pad=n=>String(n).padStart(2,'0');
            const startCell = document.getElementById('cell-'+(`${s.getFullYear()}${pad(s.getMonth()+1)}${pad(s.getDate())}`));
            const endCell = document.getElementById('cell-'+(`${e.getFullYear()}${pad(e.getMonth()+1)}${pad(e.getDate())}`));
            const container = document.getElementById('month-grid');
            if (!startCell || !endCell || !container) return;
            const cr = container.getBoundingClientRect();
            const sr = startCell.getBoundingClientRect();
            const er = endCell.getBoundingClientRect();
            const topSameRow = Math.abs(sr.top - er.top) < 1; // same week row

            // Per-day fallback when spanning multiple rows
            if (!topSameRow) {
                let cursor = new Date(s);
                while (cursor <= e){
                    const k = `${cursor.getFullYear()}${pad(cursor.getMonth()+1)}${pad(cursor.getDate())}`;
                    const cell = document.getElementById('cell-'+k);
                    if (cell){
                        const bar = document.createElement('div');
                        bar.className = 'block w-full text-white text-[10px] leading-5 px-2 rounded';
                        bar.style.height = '20px';
                        bar.style.backgroundColor = (meta && meta.bar_hex) ? meta.bar_hex : '#60A5FA';
                        bar.setAttribute('data-bar-key', barKey+`|${k}`);
                        if (!cell.querySelector(`[data-bar-key="${bar.getAttribute('data-bar-key')}"]`)){
                            const isStart = (cursor.getFullYear()===s.getFullYear() && cursor.getMonth()===s.getMonth() && cursor.getDate()===s.getDate());
                            bar.textContent = isStart ? (title + ((meta && meta.completed) ? ' ✓' : '')) : '';
                            cell.prepend(bar);
                        }
                    }
                    cursor.setDate(cursor.getDate()+1);
                }
                window.__monthBarKeys.add(barKey);
                return;
            }

            // Overlay bar across same row with lane stacking
            const left = sr.left - cr.left + 4; // small padding
            const right = er.right - cr.left - 4;
            const baseTop = sr.top - cr.top + 22; // below date header

            const BAR_H = 20; // px
            const GAP = 3; // px between bars

            // Build lanes for this row to avoid overlap
            const rowKey = Math.round(sr.top - cr.top);
            window.__monthRowLanes = window.__monthRowLanes || {};
            const lanes = window.__monthRowLanes[rowKey] || (window.__monthRowLanes[rowKey] = []);
            const interval = { left, right };
            const overlaps = (a,b) => Math.max(a.left, b.left) < Math.min(a.right, b.right);
            let laneIdx = 0;
            for (; laneIdx < lanes.length; laneIdx++){
                const lane = lanes[laneIdx];
                if (!lane.some(iv => overlaps(iv, interval))){
                    lane.push(interval);
                    break;
                }
            }
            if (laneIdx === lanes.length){
                lanes.push([ interval ]);
            }

            const bar = document.createElement('div');
            bar.className = 'absolute z-20 text-white text-[10px] leading-5 px-2 flex items-center';
            bar.style.left = left + 'px';
            bar.style.top = (baseTop + laneIdx * (BAR_H + GAP)) + 'px';
            bar.style.width = Math.max(10, right - left) + 'px';
            bar.style.height = BAR_H + 'px';
            bar.style.backgroundColor = (meta && meta.bar_hex) ? meta.bar_hex : '#60A5FA';
            bar.style.borderRadius = '6px';
            bar.title = title;
            bar.textContent = title + ((meta && meta.completed) ? ' ✓' : '');
            bar.setAttribute('data-row-key', String(rowKey));
            bar.setAttribute('data-bar-key', barKey);

            if (meta && meta.type==='task' && meta.edit){
                bar.style.cursor='pointer';
                bar.addEventListener('click', ()=>{ window.location.href = meta.edit; });
            }

            // Avoid duplicate DOM elements for the same key
            if (!container.querySelector(`[data-bar-key="${barKey}"]`)){
                container.appendChild(bar);
            }

            window.__monthBarKeys.add(barKey);
        }

        // Calendars modal (load + save)
        const calModalWrap = document.createElement('div');
        calModalWrap.innerHTML = `
<div id="cal-modal" class="fixed inset-0 z-50 hidden">
  <div class="absolute inset-0 bg-black/30"></div>
  <div class="relative max-w-md w-full bg-white rounded-lg shadow-lg p-4 mx-auto mt-24">
    <div class="flex items-center justify-between mb-3">
      <div class="font-semibold">Pilih Kalender Google</div>
      <button type="button" id="cal-close" class="text-gray-400 hover:text-gray-600">✕</button>
    </div>
    <div class="space-y-2 max-h-80 overflow-auto" id="cal-list"></div>
    <div class="flex items-center justify-between mt-2">
      <button type="button" id="cal-reset" class="text-xs text-gray-600 hover:text-gray-800">Reset ke warna default Google</button>
      <span></span>
    </div>
    <div class="flex items-center justify-end gap-2 pt-3">
      <button type="button" id="cal-cancel" class="px-3 py-1.5 text-sm rounded border hover:bg-gray-50">Batal</button>
      <button type="button" id="cal-save" class="px-3 py-1.5 text-sm rounded bg-indigo-600 text-white hover:bg-indigo-500">Simpan</button>
    </div>
  </div>
</div>`;
        document.body.appendChild(calModalWrap);
        const calModal = document.getElementById('cal-modal');
        function openCalModal(){ calModal.classList.remove('hidden'); }
        function closeCalModal(){ calModal.classList.add('hidden'); }
        const btnCal = document.getElementById('btn-calendars');
        if (btnCal){ btnCal.addEventListener('click', async ()=>{
            openCalModal();
            const listEl = document.getElementById('cal-list');
            listEl.innerHTML = '<div class="text-sm text-gray-500">Memuat...</div>';
            try {
                const r = await fetch(calListUrl, { headers: { 'Accept':'application/json' }, credentials: 'same-origin' });
                const j = await r.json();
                if (!j.ok){ listEl.innerHTML = '<div class="text-sm text-red-600">Gagal memuat daftar.</div>'; return; }
                listEl.innerHTML = '';
                j.calendars.forEach(c => {
                    const row = document.createElement('div');
                    row.className = 'flex items-center justify-between gap-3 text-sm px-2 py-1 rounded hover:bg-gray-50';
                    row.innerHTML = `
                      <label class="flex items-center gap-2">
                        <input type="checkbox" class="cal-check rounded" value="${c.id}" ${c.selected?'checked':''}>
                        <span>${c.summary}${c.primary?' (primary)':''}</span>
                      </label>
                      <input type="color" class="cal-color w-8 h-6 border rounded" value="${c.color||'#60A5FA'}" data-id="${c.id}" data-bg="${c.bg||'#60A5FA'}">
                    `;
                    listEl.appendChild(row);
                });
            } catch(e){ listEl.innerHTML = '<div class="text-sm text-red-600">Gagal memuat daftar.</div>'; }
        }); }
        calModal.querySelector('#cal-close').addEventListener('click', closeCalModal);
        calModal.querySelector('#cal-reset').addEventListener('click', ()=>{ document.querySelectorAll('#cal-list .cal-color').forEach(inp=>{ const def=inp.getAttribute('data-bg'); if(def) inp.value=def; }); });
        calModal.querySelector('#cal-cancel').addEventListener('click', closeCalModal);
        calModal.querySelector('#cal-save').addEventListener('click', async ()=>{
            const ids = Array.from(document.querySelectorAll('#cal-list .cal-check')).filter(i=>i.checked).map(i=>i.value);
            const params = new URLSearchParams();
            ids.forEach(v => params.append('ids[]', v));
            document.querySelectorAll('#cal-list .cal-color').forEach(inp => { params.append(`colors[${inp.dataset.id}]`, inp.value); });
            try {
                const resp = await fetch(calSaveUrl, { method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8','X-CSRF-TOKEN':csrf,'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}, credentials: 'same-origin', body: params.toString() });
                const data = await resp.json().catch(()=>({ ok:false }));
                if (!resp.ok || !data.ok) { alert('Gagal menyimpan pilihan kalender'); return; }
                closeCalModal(); window.location.reload();
            } catch(e){ alert('Gagal menyimpan pilihan kalender'); }
        });

    })();
    </script>
    @endpush
</x-app-layout>
