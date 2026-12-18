@extends('layouts.supervisor')
@section('title', 'Man Power & Shift - Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen space-y-5">
    {{-- Header --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-red-50 text-red-600 text-[10px] font-black uppercase tracking-widest">Sub Assy • Master Data</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-1">Master Man Power (MP) &amp; Pengaturan Jam Shift</h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Kelola data pegawai (Grup A/B/C), keahlian per item, serta jam mulai &amp; istirahat shift harian untuk Auto Line Balancing.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('sub_assy.man_power', ['tab' => 'employees']) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-bold {{ $activeTab === 'employees' ? 'bg-slate-800 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                Pegawai &amp; Keahlian ({{ $totalAll }})
            </a>
            <a href="{{ route('sub_assy.man_power', ['tab' => 'shifts']) }}"
               class="px-3.5 py-2 rounded-xl text-xs font-bold {{ $activeTab === 'shifts' ? 'bg-slate-800 text-white' : 'bg-white border border-slate-200 text-slate-700 hover:bg-slate-50' }}">
                Pengaturan Jam Shift ({{ $shiftSettings->count() }})
            </a>
            @if ($activeTab === 'employees')
                <button type="button" onclick="openAddEmpModal()" class="px-4 py-2 rounded-xl bg-red-600 text-white text-xs font-bold hover:bg-red-700 shadow-sm">
                    + Tambah Pegawai
                </button>
            @endif
        </div>
    </div>

    {{-- Alerts --}}
    @if (session('success'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold">
            {{ session('success') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-xs">
            <ul class="list-disc pl-4 space-y-0.5">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($activeTab === 'employees')
        {{-- Filter Group & Search --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-1.5">
                <a href="{{ route('sub_assy.man_power', ['tab' => 'employees', 'grup' => 'all', 'q' => $search]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $groupFilter === 'all' ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                    Semua ({{ $totalAll }})
                </a>
                @foreach ($groupOptions as $g)
                    <a href="{{ route('sub_assy.man_power', ['tab' => 'employees', 'grup' => $g, 'q' => $search]) }}"
                       class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $groupFilter === $g ? 'bg-red-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                        Grup {{ $g }} ({{ $groupCounts[$g] ?? 0 }})
                    </a>
                @endforeach
            </div>
            <form method="GET" action="{{ route('sub_assy.man_power') }}" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="employees">
                <input type="hidden" name="grup" value="{{ $groupFilter }}">
                <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama / NRP..."
                       class="px-3 py-1.5 rounded-xl border border-slate-200 text-xs w-48 focus:outline-none focus:ring-2 focus:ring-red-500">
                <button type="submit" class="px-3 py-1.5 rounded-xl bg-slate-800 text-white text-xs font-bold">Cari</button>
            </form>
        </div>

        {{-- Employees Table --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                            <th class="px-4 py-3 w-12 text-center">No</th>
                            <th class="px-4 py-3 w-28">NRP</th>
                            <th class="px-4 py-3 w-48">Nama Pegawai</th>
                            <th class="px-4 py-3 w-28 text-center">Grup</th>
                            <th class="px-4 py-3">Keahlian Item</th>
                            <th class="px-4 py-3 w-48 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($employees as $idx => $emp)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-4 py-2.5 text-center text-slate-400 font-semibold">{{ $idx + 1 }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-600">{{ $emp->nrp ?? '-' }}</td>
                                <td class="px-4 py-2.5 font-bold text-slate-800">{{ $emp->nama_pegawai }}</td>
                                <td class="px-4 py-2.5 text-center">
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-indigo-50 text-indigo-700">
                                        {{ $emp->grup }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5">
                                    @if ($emp->skills->isEmpty())
                                        <span class="text-slate-400 italic">Belum ada keahlian</span>
                                    @else
                                        <div class="flex flex-wrap gap-1">
                                            @foreach ($emp->skills->take(6) as $sk)
                                                <span class="px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[11px] font-semibold">{{ $sk->nama_item }}</span>
                                            @endforeach
                                            @if ($emp->skills->count() > 6)
                                                <span class="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-bold">+{{ $emp->skills->count() - 6 }} lainnya</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                onclick='openSkillModal(@json($emp), @json($emp->skills->pluck("id")))'
                                                class="px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 font-semibold text-[11px]">
                                            Keahlian ({{ $emp->skills->count() }})
                                        </button>
                                        <button type="button"
                                                onclick='openEditEmpModal(@json($emp))'
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 font-semibold text-[11px]">
                                            Edit
                                        </button>
                                        <button type="button"
                                                onclick="deleteEmp({{ $emp->id }}, @json($emp->nama_pegawai))"
                                                class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px]">
                                            Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-10 text-center text-slate-400">Belum ada data pegawai.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        {{-- Shift Settings Tab --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 space-y-4">
            <h2 class="text-sm font-extrabold text-slate-800">Tambah Pengaturan Jam Shift / Istirahat</h2>
            <form method="POST" action="{{ route('sub_assy.man_power.shifts.store') }}" class="grid grid-cols-2 md:grid-cols-6 gap-3 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Hari</label>
                    <select name="day_of_week" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        @foreach ($dayNames as $num => $name)
                            <option value="{{ $num }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Shift</label>
                    <select name="shift" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        <option value="1">Shift 1</option>
                        <option value="2">Shift 2</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Tipe</label>
                    <select name="setting_type" class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        <option value="start_time">Batas Shift</option>
                        <option value="break">Istirahat</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Mulai</label>
                    <input type="time" name="start_time" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Selesai</label>
                    <input type="time" name="end_time" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Keterangan</label>
                    <div class="flex gap-2">
                        <input type="text" name="keterangan" placeholder="Istirahat..." class="w-full px-3 py-2 rounded-xl border border-slate-200">
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-red-600 text-white font-bold hover:bg-red-700">+</button>
                    </div>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 text-[11px] font-bold text-slate-500 uppercase tracking-wider border-b border-slate-200">
                            <th class="px-4 py-3">Hari</th>
                            <th class="px-4 py-3 text-center">Shift</th>
                            <th class="px-4 py-3">Tipe</th>
                            <th class="px-4 py-3 text-center">Jam Mulai</th>
                            <th class="px-4 py-3 text-center">Jam Selesai</th>
                            <th class="px-4 py-3">Keterangan</th>
                            <th class="px-4 py-3 text-center w-24">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach ($shiftSettings as $s)
                            <tr class="hover:bg-slate-50/80">
                                <td class="px-4 py-2.5 font-bold text-slate-800">{{ $dayNames[$s->day_of_week] ?? $s->day_of_week }}</td>
                                <td class="px-4 py-2.5 text-center font-bold">Shift {{ $s->shift }}</td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase {{ $s->setting_type === 'start_time' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $s->setting_type === 'start_time' ? 'Batas Shift' : 'Istirahat' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-center font-mono font-bold">{{ substr((string)$s->start_time, 0, 5) }}</td>
                                <td class="px-4 py-2.5 text-center font-mono font-bold">{{ substr((string)$s->end_time, 0, 5) }}</td>
                                <td class="px-4 py-2.5 text-slate-600">{{ $s->keterangan ?? '-' }}</td>
                                <td class="px-4 py-2.5 text-center">
                                    <form method="POST" action="{{ route('sub_assy.man_power.shifts.destroy', $s->id) }}" onsubmit="return confirm('Hapus pengaturan shift ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-[11px]">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<form id="deleteEmpForm" method="POST" class="hidden">
    @csrf
    @method('DELETE')
</form>

{{-- Add/Edit Employee Modal --}}
<div id="empModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-md overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="empModalTitle" class="text-sm font-extrabold text-slate-800">Tambah Pegawai</h3>
            <button type="button" onclick="closeEmpModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="empForm" method="POST" action="{{ route('sub_assy.man_power.store') }}" class="p-5 space-y-3.5 text-xs">
            @csrf
            <input type="hidden" name="_method" id="empFormMethod" value="POST">
            <div>
                <label class="block font-bold text-slate-700 mb-1">NRP</label>
                <input type="text" name="nrp" id="modalNrp" maxlength="50" class="w-full px-3 py-2 rounded-xl border border-slate-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Nama Pegawai</label>
                <input type="text" name="nama_pegawai" id="modalNamaPegawai" required maxlength="100" class="w-full px-3 py-2 rounded-xl border border-slate-200">
            </div>
            <div>
                <label class="block font-bold text-slate-700 mb-1">Grup</label>
                <select name="grup" id="modalGrup" required class="w-full px-3 py-2 rounded-xl border border-slate-200">
                    @foreach ($groupOptions as $g)
                        <option value="{{ $g }}">{{ $g }}</option>
                    @endforeach
                </select>
            </div>
            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeEmpModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white font-bold">Simpan</button>
            </div>
        </form>
    </div>
</div>

{{-- Skills Modal --}}
<div id="skillModal" class="fixed inset-0 z-50 hidden bg-slate-900/50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-slate-200 w-full max-w-lg overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <h3 id="skillModalTitle" class="text-sm font-extrabold text-slate-800">Atur Keahlian Item</h3>
            <button type="button" onclick="closeSkillModal()" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
        </div>
        <form id="skillForm" method="POST" class="p-5 space-y-3 text-xs">
            @csrf
            <div id="skillChecklist" class="max-h-72 overflow-y-auto border border-slate-200 rounded-xl p-3 space-y-1"></div>
            <div class="pt-3 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeSkillModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold">Simpan Keahlian</button>
            </div>
        </form>
    </div>
</div>

<script>
const allItemsList = @json($allItems);

function openAddEmpModal() {
    document.getElementById('empModalTitle').textContent = 'Tambah Pegawai';
    document.getElementById('empForm').action = "{{ route('sub_assy.man_power.store') }}";
    document.getElementById('empFormMethod').value = 'POST';
    document.getElementById('modalNrp').value = '';
    document.getElementById('modalNamaPegawai').value = '';
    document.getElementById('modalGrup').value = 'A';
    document.getElementById('empModal').classList.remove('hidden');
}

function openEditEmpModal(emp) {
    document.getElementById('empModalTitle').textContent = 'Edit Pegawai';
    document.getElementById('empForm').action = "{{ url('/sub-assy/man-power/employees') }}/" + emp.id;
    document.getElementById('empFormMethod').value = 'PUT';
    document.getElementById('modalNrp').value = emp.nrp || '';
    document.getElementById('modalNamaPegawai').value = emp.nama_pegawai;
    document.getElementById('modalGrup').value = emp.grup || 'Belum diatur';
    document.getElementById('empModal').classList.remove('hidden');
}

function closeEmpModal() {
    document.getElementById('empModal').classList.add('hidden');
}

function deleteEmp(id, nama) {
    if (!confirm(`Hapus pegawai "${nama}"?`)) return;
    const form = document.getElementById('deleteEmpForm');
    form.action = "{{ url('/sub-assy/man-power/employees') }}/" + id;
    form.submit();
}

function openSkillModal(emp, selectedIds) {
    document.getElementById('skillModalTitle').textContent = `Keahlian Item — ${emp.nama_pegawai} (Grup ${emp.grup})`;
    document.getElementById('skillForm').action = "{{ url('/sub-assy/man-power/employees') }}/" + emp.id + "/skills";
    const container = document.getElementById('skillChecklist');
    container.innerHTML = allItemsList.map(it => {
        const checked = selectedIds.includes(it.id) ? 'checked' : '';
        return `<label class="flex items-center gap-2 p-1.5 rounded-lg hover:bg-slate-50 cursor-pointer">
            <input type="checkbox" name="item_ids[]" value="${it.id}" ${checked} class="rounded border-slate-300 text-emerald-600">
            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">L${it.line_raw || '-'}</span>
            <span class="font-semibold text-slate-700">${it.nama_item}</span>
        </label>`;
    }).join('');
    document.getElementById('skillModal').classList.remove('hidden');
}

function closeSkillModal() {
    document.getElementById('skillModal').classList.add('hidden');
}
</script>
@endsection
