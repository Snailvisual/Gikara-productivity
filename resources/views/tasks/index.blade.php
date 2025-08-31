<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Daftar Tugas') }}</h2>
            <div class="flex items-center gap-2">
                <a href="{{ route('tasks.create') }}" class="inline-flex items-center px-3 py-1.5 bg-gray-800 text-white text-xs rounded hover:bg-gray-700">+ Tambah Tugas Baru</a>
                @if(!auth()->user()->google_access_token)
                    <a href="{{ route('google.redirect') }}" class="px-3 py-1.5 text-xs rounded bg-green-600 text-white">Hubungkan Google</a>
                @endif
            </div>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-0 text-gray-900">
                    <!-- Tabs (sticky) -->
                    <div class="flex items-center gap-2 border-b p-4 sticky top-0 z-20 bg-white">
                        <button id="tab-btn-active" data-tab="active" class="tab-btn px-3 py-1.5 text-sm rounded bg-gray-800 text-white">Aktif (<span id="count-active">0</span>)</button>
                        <button id="tab-btn-done" data-tab="done" class="tab-btn px-3 py-1.5 text-sm rounded bg-gray-100 text-gray-700">Selesai (<span id="count-done">0</span>)</button>
                        <div class="ml-auto flex items-center gap-2">
                            <form method="GET" action="{{ route('tasks.index') }}" class="flex items-center gap-2">
                                <select name="month" class="rounded border-gray-300 text-xs">
                                    @foreach(($monthOptions ?? []) as $mo)
                                        <option value="{{ $mo }}" @selected(($selectedMonth ?? '') === $mo)>{{ $mo }}</option>
                                    @endforeach
                                </select>
                                <select name="type" class="rounded border-gray-300 text-xs">
                                    <option value="all" @selected(($filterType ?? 'all')==='all')>Semua</option>
                                    <option value="task" @selected(($filterType ?? 'all')==='task')>Tugas</option>
                                    <option value="google" @selected(($filterType ?? 'all')==='google')>Event Google</option>
                                </select>
                                <select name="priority" class="rounded border-gray-300 text-xs">
                                    <option value="" @selected(empty($filterPriority))>Semua Prioritas</option>
                                    @foreach(($priorityOptions ?? ['Rendah','Normal','Tinggi']) as $po)
                                        <option value="{{ $po }}" @selected(($filterPriority ?? '')===$po)>{{ $po }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="px-3 py-1.5 text-xs rounded bg-gray-800 text-white">Filter</button>
                            </form>
                        </div>
                    </div>

                    <!-- Panel: Aktif -->
                    <div id="panel-active" class="tab-panel block p-4">
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-[11px] font-medium text-gray-500 uppercase">Selesai</th>
                                        <th class="px-4 py-2 text-left text-[11px] font-medium text-gray-500 uppercase">Judul</th>
                                        <th class="px-4 py-2 text-left text-[11px] font-medium text-gray-500 uppercase">Tipe</th>
                                        <th class="px-4 py-2 text-left text-[11px] font-medium text-gray-500 uppercase">Prioritas</th>
                                        <th class="px-4 py-2 text-left text-[11px] font-medium text-gray-500 uppercase">Tenggat</th>
                                        <th class="px-4 py-2"></th>
                                    </tr>
                                </thead>
                                <tbody id="tbody-active" class="bg-white divide-y divide-gray-200">
                                    @forelse(($items ?? []) as $it)
                                        <tr class="{{ !empty($it['completed']) ? 'opacity-80' : '' }}" data-type="{{ $it['type'] }}" data-id="{{ $it['id'] }}" data-synced="{{ !empty($it['synced']) ? '1' : '0' }}">
                                            <td class="px-4 py-2">
                                                <input type="checkbox" class="cb-done rounded border-gray-300" data-type="{{ $it['type'] }}" data-id="{{ $it['id'] }}" @checked($it['completed'])>
                                            </td>
                                            <td class="px-4 py-2">
                                                <div class="flex items-center gap-1">
                                                    @if($it['type']==='task')
                                                        <span class="inline-block w-2 h-2 rounded-full dot-priority {{ strtolower($it['priority'])==='tinggi' ? 'bg-rose-500' : (strtolower($it['priority'])==='rendah' ? 'bg-emerald-500' : 'bg-slate-500') }}"></span>
                                                    @else
                                                        <span class="inline-block w-2 h-2 rounded-full bg-blue-500"></span>
                                                    @endif
                                                    <a href="{{ $it['link'] ?? '#' }}" @if($it['type']==='google') target="_blank" @endif class="task-title text-sm font-medium hover:underline {{ !empty($it['completed']) ? 'line-through text-gray-500' : 'text-gray-900' }}">{{ $it['title'] }}</a>
                                                </div>
                                            </td>
                                            <td class="px-4 py-2 text-xs">
                                                @if($it['type']==='task')
                                                    <select class="sel-type rounded border-gray-300 text-xs" data-id="{{ $it['id'] }}">
                                                        <option value="task" selected>Task</option>
                                                        <option value="google" @selected(!empty($it['synced']))>Sync ke Google</option>
                                                    </select>
                                                @else
                                                    <span class="text-gray-600">GOOGLE</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-xs">
                                                @if($it['type']==='task')
                                                    <button type="button" class="chip-priority px-2 py-0.5 rounded border text-xs {{ strtolower($it['priority'])==='tinggi' ? 'bg-rose-100 text-rose-700 border-rose-300' : (strtolower($it['priority'])==='rendah' ? 'bg-emerald-100 text-emerald-700 border-emerald-300' : 'bg-slate-100 text-slate-700 border-slate-300') }}" data-id="{{ $it['id'] }}" data-priority="{{ $it['priority'] }}">{{ $it['priority'] }}</button>
                                                    <div class="dropdown-priority hidden absolute z-50 bg-white border rounded shadow text-xs">
                                                        <button type="button" data-val="Tinggi" class="block w-full text-left px-3 py-1 hover:bg-rose-50">Tinggi</button>
                                                        <button type="button" data-val="Normal" class="block w-full text-left px-3 py-1 hover:bg-slate-50">Normal</button>
                                                        <button type="button" data-val="Rendah" class="block w-full text-left px-3 py-1 hover:bg-emerald-50">Rendah</button>
                                                    </div>
                                                @else
                                                    <span class="text-gray-600">Normal</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-xs text-gray-600 due-col">{{ $it['due_at'] ? \Carbon\Carbon::parse($it['due_at'])->format('d M Y, H:i') : '-' }}</td>
                                            <td class="px-4 py-2 text-right">
                                                @if($it['type']==='task')
                                                    <a href="{{ $it['link'] }}" class="text-indigo-600 text-sm hover:text-indigo-900">Edit</a>
                                                @elseif(!empty($it['link']))
                                                    <a href="{{ $it['link'] }}" target="_blank" class="text-indigo-600 text-sm hover:text-indigo-900">Buka di Google</a>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-gray-400">Tidak ada tugas aktif.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Panel: Selesai -->
                    <div id="panel-done" class="tab-panel hidden p-4">
                        <ul id="list-done" class="space-y-2">
                            @forelse(($completedTasks ?? []) as $ct)
                                <li class="flex items-center justify-between" data-type="task" data-id="{{ $ct['id'] }}">
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" class="cb-done rounded border-gray-300" data-type="task" data-id="{{ $ct['id'] }}" checked>
                                        <a href="{{ $ct['link'] }}" class="text-sm text-gray-600 line-through">{{ $ct['title'] }}</a>
                                    </label>
                                    <span class="text-xs text-gray-500">{{ $ct['due_at'] ? \Carbon\Carbon::parse($ct['due_at'])->format('d M Y, H:i') : '-' }}</span>
                                </li>
                            @empty
                                <li class="text-sm text-gray-400">Belum ada yang selesai.</li>
                            @endforelse
                        </ul>
                    </div>

                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
    (function(){
        const csrf = '{{ csrf_token() }}';
        const btnA = document.getElementById('tab-btn-active');
        const btnD = document.getElementById('tab-btn-done');
        const panelA = document.getElementById('panel-active');
        const panelD = document.getElementById('panel-done');
        const tbodyA = document.getElementById('tbody-active');
        const listD = document.getElementById('list-done');
        const countA = document.getElementById('count-active');
        const countD = document.getElementById('count-done');

        function updateCounts(){
            const a = tbodyA ? tbodyA.querySelectorAll('tr').length : 0;
            let d = 0; if (listD){ listD.querySelectorAll('li').forEach(li=>{ if (li.getAttribute('data-id')) d++; }); }
            countA.textContent = String(a);
            countD.textContent = String(d);
        }
        function setTab(tab){
            if (tab === 'done'){
                panelA.classList.add('hidden'); panelD.classList.remove('hidden');
                btnA.classList.remove('bg-gray-800','text-white'); btnA.classList.add('bg-gray-100','text-gray-700');
                btnD.classList.add('bg-gray-800','text-white'); btnD.classList.remove('bg-gray-100','text-gray-700');
            } else {
                panelD.classList.add('hidden'); panelA.classList.remove('hidden');
                btnD.classList.remove('bg-gray-800','text-white'); btnD.classList.add('bg-gray-100','text-gray-700');
                btnA.classList.add('bg-gray-800','text-white'); btnA.classList.remove('bg-gray-100','text-gray-700');
            }
            try { localStorage.setItem('tasks_tab', tab); } catch(e) {}
        }
        btnA.addEventListener('click', () => setTab('active'));
        btnD.addEventListener('click', () => setTab('done'));
        const saved = (localStorage.getItem('tasks_tab')||'active'); setTab(saved);
        updateCounts();

        async function toggleDone(type, id, completed){
            const resp = await fetch('{{ url('/tasks/toggle-complete') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ type, id, completed })
            });
            const data = await resp.json().catch(()=>({ ok:false }));
            if (!resp.ok || !data.ok) throw new Error('failed');
            return data;
        }
        async function inlineUpdate(taskId, field, value){
            const resp = await fetch(`{{ url('/tasks') }}/${taskId}/inline-update`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ field, value })
            });
            const data = await resp.json().catch(()=>({ ok:false }));
            if (!resp.ok || !data.ok) throw new Error(data.error||'update_failed');
            return data;
        }

        function makeDoneListItem(type, title, link, dateText, id){
            const li = document.createElement('li');
            li.className = 'flex items-center justify-between';
            li.setAttribute('data-type', type); li.setAttribute('data-id', String(id));
            const target = type==='google' ? ' target="_blank"' : '';
            li.innerHTML = `<label class=\"flex items-center gap-2\"><input type=\"checkbox\" class=\"cb-done rounded border-gray-300\" data-type=\"${type}\" data-id=\"${id}\" checked><a href=\"${link}\" class=\"text-sm text-gray-600 line-through\"${target}>${title}</a></label><span class=\"text-xs text-gray-500\">${dateText||'-'}</span>`;
            return li;
        }
        function makeActiveRowTask(title, link, dateText, id, priority, synced){
            const tr = document.createElement('tr');
            tr.setAttribute('data-type','task'); tr.setAttribute('data-id', String(id)); tr.setAttribute('data-synced', synced ? '1' : '0');
            const dot = priority==='Tinggi'?'bg-rose-500':(priority==='Rendah'?'bg-emerald-500':'bg-slate-500');
            const chip = priority==='Tinggi'?'bg-rose-100 text-rose-700 border-rose-300':(priority==='Rendah'?'bg-emerald-100 text-emerald-700 border-emerald-300':'bg-slate-100 text-slate-700 border-slate-300');
            tr.innerHTML = `<td class=\"px-4 py-2\"><input type=\"checkbox\" class=\"cb-done rounded border-gray-300\" data-type=\"task\" data-id=\"${id}\"></td>
                <td class=\"px-4 py-2\"><div class=\"flex items-center gap-1\"><span class=\"inline-block w-2 h-2 rounded-full dot-priority ${dot}\"></span><a href=\"${link}\" class=\"task-title text-sm font-medium text-gray-900 hover:underline\">${title}</a></div></td>
                <td class=\"px-4 py-2 text-xs\"><select class=\"sel-type rounded border-gray-300 text-xs\" data-id=\"${id}\"><option value=\"task\" selected>Task</option><option value=\"google\" ${synced?'selected':''}>Sync ke Google</option></select></td>
                <td class=\"px-4 py-2 text-xs\"><button type=\"button\" class=\"chip-priority px-2 py-0.5 rounded border text-xs ${chip}\" data-id=\"${id}\" data-priority=\"${priority}\">${priority}</button><div class=\"dropdown-priority hidden absolute z-50 bg-white border rounded shadow text-xs\"><button type=\"button\" data-val=\"Tinggi\" class=\"block w-full text-left px-3 py-1 hover:bg-rose-50\">Tinggi</button><button type=\"button\" data-val=\"Normal\" class=\"block w-full text-left px-3 py-1 hover:bg-slate-50\">Normal</button><button type=\"button\" data-val=\"Rendah\" class=\"block w-full text-left px-3 py-1 hover:bg-emerald-50\">Rendah</button></div></td>
                <td class=\"px-4 py-2 text-xs text-gray-600 due-col\">${dateText||'-'}</td>
                <td class=\"px-4 py-2 text-right\"><a href=\"${link}\" class=\"text-indigo-600 text-sm hover:text-indigo-900\">Edit</a></td>`;
            return tr;
        }
        function makeActiveRowGoogle(title, link, dateText, id){
            const tr = document.createElement('tr');
            tr.setAttribute('data-type','google'); tr.setAttribute('data-id', String(id));
            tr.innerHTML = `<td class=\"px-4 py-2\"><input type=\"checkbox\" class=\"cb-done rounded border-gray-300\" data-type=\"google\" data-id=\"${id}\" checked></td>
                <td class=\"px-4 py-2\"><div class=\"flex items-center gap-1\"><span class=\"inline-block w-2 h-2 rounded-full bg-blue-500\"></span><a href=\"${link}\" target=\"_blank\" class=\"task-title text-sm font-medium text-gray-900 hover:underline\">${title}</a></div></td>
                <td class=\"px-4 py-2 text-xs text-gray-600\">GOOGLE</td>
                <td class=\"px-4 py-2 text-xs text-gray-600\">Normal</td>
                <td class=\"px-4 py-2 text-xs text-gray-600 due-col\">${dateText||'-'}</td>
                <td class=\"px-4 py-2 text-right\"><a href=\"${link}\" target=\"_blank\" class=\"text-indigo-600 text-sm hover:text-indigo-900\">Buka di Google</a></td>`;
            return tr;
        }

        function handleToggleUI(el, completed){
            const type = el.getAttribute('data-type');
            const id = el.getAttribute('data-id');
            if (type === 'task'){
                if (completed){
                    const row = document.querySelector(`tr[data-type=\"task\"][data-id=\"${CSS.escape(id)}\"]`);
                    if (row){
                        const title = row.querySelector('.task-title')?.textContent || '';
                        const link = row.querySelector('.task-title')?.getAttribute('href') || '#';
                        const dateText = row.querySelector('.due-col')?.textContent || '-';
                        const li = makeDoneListItem('task', title, link, dateText, id);
                        listD.prepend(li);
                        row.remove();
                    }
                    setTab('done');
                } else {
                    const li = document.querySelector(`#list-done li[data-type=\"task\"][data-id=\"${CSS.escape(id)}\"]`);
                    if (li){
                        const title = li.querySelector('a')?.textContent || '';
                        const link = li.querySelector('a')?.getAttribute('href') || '#';
                        const dateText = li.querySelector('span.text-xs')?.textContent || '-';
                        const tr = makeActiveRowTask(title, link, dateText, id, 'Normal', false);
                        tbodyA.prepend(tr);
                        li.remove();
                        setTab('active');
                    }
                }
                updateCounts();
                return;
            }
            // type === 'google' => ikut pindah tab saat selesai
            if (completed){
                const row = document.querySelector(`tr[data-type=\"google\"][data-id=\"${CSS.escape(id)}\"]`);
                if (row){
                    const title = row.querySelector('.task-title')?.textContent || '';
                    const link = row.querySelector('.task-title')?.getAttribute('href') || '#';
                    const dateText = row.querySelector('.due-col')?.textContent || '-';
                    const li = makeDoneListItem('google', title, link, dateText, id);
                    listD.prepend(li);
                    row.remove();
                }
                setTab('done');
            } else {
                const li = document.querySelector(`#list-done li[data-type=\"google\"][data-id=\"${CSS.escape(id)}\"]`);
                if (li){
                    const title = li.querySelector('a')?.textContent || '';
                    const link = li.querySelector('a')?.getAttribute('href') || '#';
                    const dateText = li.querySelector('span.text-xs')?.textContent || '-';
                    const tr = makeActiveRowGoogle(title, link, dateText, id);
                    tbodyA.prepend(tr);
                    li.remove();
                    setTab('active');
                }
            }
            updateCounts();
        }

        // Delegasi: checkbox toggle
        document.addEventListener('change', async (e) => {
            const target = e.target;
            if (!(target instanceof HTMLInputElement)) return;
            if (!target.classList.contains('cb-done')) return;
            const type = target.getAttribute('data-type');
            const id = target.getAttribute('data-id');
            const completed = target.checked ? 1 : 0;
            try {
                await toggleDone(type, id, completed);
                handleToggleUI(target, !!completed);
            } catch(err){
                alert('Gagal memperbaharui status');
                target.checked = !target.checked;
            }
        });

        // Delegasi: ubah tipe (local <-> sync ke google) untuk task lokal saja
        document.addEventListener('change', async (e) => {
            const sel = e.target;
            if (!(sel instanceof HTMLSelectElement)) return;
            if (!sel.classList.contains('sel-type')) return;
            const id = sel.getAttribute('data-id');
            const val = sel.value;
            try {
                const res = await inlineUpdate(id, 'type', val);
                const row = sel.closest('tr');
                if (row){ row.setAttribute('data-synced', res.synced ? '1' : '0'); }
            } catch(err){
                alert('Gagal mengubah tipe');
                sel.value = 'task';
            }
        });

        // Chip priority dropdown (task lokal saja)
        function closeAllDropdowns(){ document.querySelectorAll('.dropdown-priority').forEach(dd => dd.classList.add('hidden')); }
        document.addEventListener('click', async (e) => {
            const tgt = e.target;
            if (tgt.classList && tgt.classList.contains('chip-priority')){
                closeAllDropdowns();
                const btn = tgt;
                let dd = btn.nextElementSibling; if (!dd || !dd.classList.contains('dropdown-priority')) return;
                const r = btn.getBoundingClientRect();
                dd.style.position = 'absolute'; dd.style.left = (r.left)+'px'; dd.style.top = (window.scrollY + r.bottom + 4)+'px';
                dd.classList.remove('hidden');
                e.stopPropagation();
                return;
            }
            if (tgt.hasAttribute && tgt.hasAttribute('data-val') && tgt.closest('.dropdown-priority')){
                const dd = tgt.closest('.dropdown-priority');
                const btn = dd.previousElementSibling;
                const id = btn.getAttribute('data-id');
                const val = tgt.getAttribute('data-val');
                try {
                    const res = await inlineUpdate(id, 'priority', val);
                    btn.textContent = val;
                    btn.setAttribute('data-priority', val);
                    btn.className = `chip-priority px-2 py-0.5 rounded border text-xs ${res.chip}`;
                    const row = btn.closest('tr');
                    const dot = row && row.querySelector('.dot-priority');
                    if (dot){
                        dot.classList.remove('bg-rose-500','bg-emerald-500','bg-slate-500');
                        dot.classList.add(res.dot);
                    }
                    closeAllDropdowns();
                } catch(err){
                    alert('Gagal mengubah prioritas');
                }
                return;
            }
            closeAllDropdowns();
        });

    })();
    </script>
    @endpush
</x-app-layout>
