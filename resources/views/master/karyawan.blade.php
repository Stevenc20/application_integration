@extends('layouts.ppc')
@section('title', 'Data Karyawan')

@section('content')
<div class="space-y-6">

    {{-- Flash Messages --}}
    @if(session('success'))
    <div id="flashMsg" class="bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-2xl px-5 py-3 flex items-center gap-3 text-sm font-bold shadow-sm">
        <svg class="w-5 h-5 text-emerald-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        {{ session('success') }}
    </div>
    @endif

    @if(session('error'))
    <div id="flashErr" class="bg-red-50 border border-red-200 text-red-700 rounded-2xl px-5 py-3 flex items-center gap-3 text-sm font-bold shadow-sm">
        <svg class="w-5 h-5 text-red-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        {{ session('error') }}
    </div>
    @endif

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 text-red-700 rounded-2xl px-5 py-3 text-sm shadow-sm">
        <p class="font-bold mb-1">Terjadi kesalahan validasi:</p>
        <ul class="list-disc list-inside text-xs space-y-0.5">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    {{-- Hero Header --}}
    <div class="bg-gradient-to-r from-red-900 via-red-800 to-rose-700 rounded-3xl px-8 py-6 shadow-xl relative overflow-hidden">
        <div class="absolute inset-0 opacity-10">
            <svg class="w-full h-full" viewBox="0 0 800 300" fill="none">
                <circle cx="700" cy="30" r="180" fill="white"/>
                <circle cx="80" cy="280" r="130" fill="white"/>
            </svg>
        </div>
        <div class="relative flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 bg-white/10 backdrop-blur-sm rounded-2xl flex items-center justify-center text-white ring-1 ring-white/20 shadow-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-xl font-black text-white tracking-tight">DATA KARYAWAN</h1>
                    <p class="text-rose-200 text-xs font-semibold flex items-center gap-2 mt-0.5">
                        <span class="inline-block w-1.5 h-1.5 bg-emerald-400 rounded-full animate-pulse"></span>
                        Database Master Karyawan &bull; {{ now()->translatedFormat('d F Y') }}
                    </p>
                </div>
            </div>
            <button onclick="openAddModal()"
                class="flex items-center gap-2 px-5 py-2.5 bg-white/15 hover:bg-white/25 text-white rounded-xl text-xs font-black transition-all ring-1 ring-white/20 backdrop-blur-sm shadow-lg hover:shadow-xl hover:-translate-y-0.5">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                </svg>
                TAMBAH KARYAWAN
            </button>
        </div>
    </div>

    {{-- Stats Row --}}
    <div class="grid grid-cols-3 md:grid-cols-7 gap-3">
        @php
        $statItems = [
            ['label'=>'Total','value'=>$stats['total'],'color'=>'from-rose-500 to-red-700','border'=>'border-rose-100'],
            ['label'=>'Operator','value'=>$stats['operator'],'color'=>'from-sky-500 to-sky-700','border'=>'border-sky-100'],
            ['label'=>'Leader','value'=>$stats['leader'],'color'=>'from-violet-500 to-violet-700','border'=>'border-violet-100'],
            ['label'=>'Foreman','value'=>$stats['foreman'],'color'=>'from-amber-500 to-amber-700','border'=>'border-amber-100'],
            ['label'=>'Supervisor','value'=>$stats['supervisor'],'color'=>'from-emerald-500 to-emerald-700','border'=>'border-emerald-100'],
            ['label'=>'PPC','value'=>$stats['ppc'] ?? 0,'color'=>'from-indigo-500 to-indigo-700','border'=>'border-indigo-100'],
            ['label'=>'Admin','value'=>$stats['admin'],'color'=>'from-slate-500 to-slate-700','border'=>'border-slate-100'],
        ];
        @endphp
        @foreach($statItems as $s)
        <div class="bg-white rounded-2xl border {{ $s['border'] }} p-4 shadow-sm flex items-center gap-3">
            <div class="w-9 h-9 bg-gradient-to-br {{ $s['color'] }} rounded-xl flex items-center justify-center shadow-md flex-shrink-0">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            </div>
            <div>
                <p class="text-xl font-black text-slate-800">{{ $s['value'] }}</p>
                <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest">{{ $s['label'] }}</p>
            </div>
        </div>
        @endforeach
    </div>

    {{-- Filter Bar --}}
    <style>
        .karyawan-filter-bar {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.875rem;
            align-items: end;
        }
        @media (min-width: 768px) {
            .karyawan-filter-bar {
                grid-template-columns: minmax(260px, 1.8fr) 185px 205px auto;
                gap: 1rem;
            }
        }
    </style>
    <form method="GET" action="{{ route('master.karyawan') }}" class="karyawan-filter-bar bg-white rounded-2xl border border-slate-200 shadow-sm px-5 py-4">
        <div class="min-w-0">
            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Cari Karyawan</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </span>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama karyawan, NRP, email, atau departemen..."
                    style="padding-left: 2.4rem;"
                    class="w-full pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-rose-500 focus:border-transparent transition-all">
            </div>
        </div>
        <div class="min-w-0">
            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Filter Role</label>
            <select name="jabatan" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-rose-500 focus:border-transparent transition-all">
                <option value="">Semua Role</option>
                <optgroup label="Admin">
                    <option value="admin_system" @selected(request('jabatan')==='admin_system')>Admin Sistem (Tanpa Dept)</option>
                    <option value="admin_dept" @selected(request('jabatan')==='admin_dept')>Admin Departemen</option>
                    <option value="admin" @selected(request('jabatan')==='admin')>Semua Admin</option>
                </optgroup>
                <optgroup label="Manajemen &amp; Struktural">
                    <option value="presdir" @selected(request('jabatan')==='presdir')>Presdir</option>
                    <option value="direktur" @selected(request('jabatan')==='direktur')>Direktur</option>
                    <option value="kadiv" @selected(request('jabatan')==='kadiv')>Kepala Divisi</option>
                    <option value="manager" @selected(request('jabatan')==='manager')>Manager</option>
                    <option value="supervisor" @selected(request('jabatan')==='supervisor')>Supervisor</option>
                    <option value="foreman" @selected(request('jabatan')==='foreman')>Foreman</option>
                    <option value="group_leader" @selected(request('jabatan')==='group_leader')>Group Leader</option>
                </optgroup>
                <optgroup label="Lapangan &amp; Line">
                    <option value="leader_all" @selected(request('jabatan')==='leader_all')>Semua Leader</option>
                    <option value="leader" @selected(request('jabatan')==='leader')>Leader (Umum)</option>
                    <option value="leader a" @selected(request('jabatan')==='leader a')>Leader A</option>
                    <option value="leader b" @selected(request('jabatan')==='leader b')>Leader B</option>
                    <option value="leader c" @selected(request('jabatan')==='leader c')>Leader C</option>
                    <option value="leader d" @selected(request('jabatan')==='leader d')>Leader D</option>
                    <option value="operator" @selected(request('jabatan')==='operator')>Operator</option>
                    <option value="shearing" @selected(request('jabatan')==='shearing')>Shearing</option>
                    <option value="handwork" @selected(request('jabatan')==='handwork')>Handwork</option>
                </optgroup>
                <optgroup label="Unit / Fungsi">
                    <option value="ppc" @selected(request('jabatan')==='ppc')>PPC</option>
                    <option value="quality" @selected(request('jabatan')==='quality')>Quality</option>
                    <option value="production" @selected(request('jabatan')==='production')>Production</option>
                    <option value="dies_shop" @selected(request('jabatan')==='dies_shop')>Dies Shop</option>
                    <option value="plant_service" @selected(request('jabatan')==='plant_service')>Plant Service</option>
                    <option value="irm" @selected(request('jabatan')==='irm')>IRM</option>
                    <option value="logistik" @selected(request('jabatan')==='logistik')>Logistik</option>
                </optgroup>
            </select>
        </div>
        <div class="min-w-0">
            <label class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Filter Departemen</label>
            <select name="department" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-rose-500 focus:border-transparent transition-all">
                <option value="">Semua Departemen</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept }}" @selected(request('department') === $dept)>{{ $dept }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="px-5 py-2.5 bg-gradient-to-r from-red-800 to-rose-700 hover:from-red-900 hover:to-rose-800 text-white rounded-xl text-xs font-black shadow-md shadow-rose-200/50 transition-all hover:-translate-y-0.5 whitespace-nowrap">
                FILTER
            </button>
            @if(request('search') || request('jabatan') || request('department'))
            <a href="{{ route('master.karyawan') }}" class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-black transition-all whitespace-nowrap">RESET</a>
            @endif
        </div>
    </form>

    {{-- Table Card --}}
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full border-collapse">
                <thead>
                    <tr class="bg-slate-900">
                        <th class="px-4 py-3.5 text-left text-[9px] font-black text-slate-400 uppercase tracking-widest border-r border-slate-700 w-10">#</th>
                        <th class="px-4 py-3.5 text-left text-[9px] font-black text-slate-300 uppercase tracking-widest border-r border-slate-700">NRP</th>
                        <th class="px-4 py-3.5 text-left text-[9px] font-black text-slate-300 uppercase tracking-widest border-r border-slate-700">Nama Karyawan</th>
                        <th class="px-4 py-3.5 text-left text-[9px] font-black text-slate-300 uppercase tracking-widest border-r border-slate-700">Email</th>
                        <th class="px-4 py-3.5 text-center text-[9px] font-black text-amber-400 uppercase tracking-widest border-r border-slate-700">Role</th>
                        <th class="px-4 py-3.5 text-center text-[9px] font-black text-emerald-400 uppercase tracking-widest border-r border-slate-700">Departemen</th>
                        <th class="px-4 py-3.5 text-center text-[9px] font-black text-sky-400 uppercase tracking-widest border-r border-slate-700">Assigned Line</th>
                        <th class="px-4 py-3.5 text-center text-[9px] font-black text-slate-400 uppercase tracking-widest w-28">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($karyawans as $i => $k)
                    @php
                    $kNama = $k->name ?? $k->nama_karyawan;
                    $kNrp = $k->nrp ?? $k->nrp_karyawan;
                    $kEmail = $k->email ?? '';
                    $kJabatan = $k->role ?? $k->jabatan;
                    $kDepartment = $k->department ?? '';
                    $kAssignedLine = $k->assigned_line ?? '';
                    $kId = $k->id ?? $k->id_karyawan;

                    $roleLabelMap = [
                        'admin'         => 'Admin',
                        'group_leader'  => 'Group Leader',
                        'foreman'       => 'Foreman',
                        'supervisor'    => 'Supervisor',
                        'leader'        => 'Leader',
                        'operator'      => 'Operator',
                        'leader a'      => 'Leader A',
                        'leader b'      => 'Leader B',
                        'leader c'      => 'Leader C',
                        'leader d'      => 'Leader D',
                        'dies_shop'     => 'Dies Shop',
                        'plant_service' => 'Plant Service',
                        'irm'           => 'IRM',
                        'logistik'      => 'Logistik',
                        'ppc'           => 'PPC',
                    ];
                    $roleDisplay = $roleLabelMap[strtolower((string) $kJabatan)] ?? ucfirst((string) $kJabatan);

                    $jabatanConfig = [
                        'admin'         => ['bg'=>'bg-slate-100','text'=>'text-slate-700','border'=>'border-slate-200'],
                        'group_leader'  => ['bg'=>'bg-fuchsia-50','text'=>'text-fuchsia-700','border'=>'border-fuchsia-100'],
                        'operator'      => ['bg'=>'bg-sky-50','text'=>'text-sky-700','border'=>'border-sky-100'],
                        'leader'        => ['bg'=>'bg-violet-50','text'=>'text-violet-700','border'=>'border-violet-100'],
                        'leader a'      => ['bg'=>'bg-violet-50','text'=>'text-violet-700','border'=>'border-violet-100'],
                        'leader b'      => ['bg'=>'bg-violet-50','text'=>'text-violet-700','border'=>'border-violet-100'],
                        'leader c'      => ['bg'=>'bg-violet-50','text'=>'text-violet-700','border'=>'border-violet-100'],
                        'leader d'      => ['bg'=>'bg-violet-50','text'=>'text-violet-700','border'=>'border-violet-100'],
                        'shearing'      => ['bg'=>'bg-teal-50','text'=>'text-teal-700','border'=>'border-teal-100'],
                        'handwork'      => ['bg'=>'bg-orange-50','text'=>'text-orange-700','border'=>'border-orange-100'],
                        'foreman'       => ['bg'=>'bg-amber-50','text'=>'text-amber-700','border'=>'border-amber-100'],
                        'supervisor'    => ['bg'=>'bg-emerald-50','text'=>'text-emerald-700','border'=>'border-emerald-200'],
                        'ppc'           => ['bg'=>'bg-indigo-50','text'=>'text-indigo-700','border'=>'border-indigo-100'],
                        'quality'       => ['bg'=>'bg-cyan-50','text'=>'text-cyan-700','border'=>'border-cyan-100'],
                        'production'    => ['bg'=>'bg-blue-50','text'=>'text-blue-700','border'=>'border-blue-100'],
                        'manager'       => ['bg'=>'bg-rose-50','text'=>'text-rose-700','border'=>'border-rose-100'],
                        'kadiv'         => ['bg'=>'bg-red-50','text'=>'text-red-700','border'=>'border-red-100'],
                        'direktur'      => ['bg'=>'bg-purple-50','text'=>'text-purple-700','border'=>'border-purple-100'],
                        'presdir'       => ['bg'=>'bg-yellow-50','text'=>'text-yellow-700','border'=>'border-yellow-100'],
                        'dies_shop'     => ['bg'=>'bg-stone-50','text'=>'text-stone-700','border'=>'border-stone-100'],
                        'plant_service' => ['bg'=>'bg-lime-50','text'=>'text-lime-700','border'=>'border-lime-100'],
                        'irm'           => ['bg'=>'bg-pink-50','text'=>'text-pink-700','border'=>'border-pink-100'],
                        'logistik'      => ['bg'=>'bg-gray-50','text'=>'text-gray-700','border'=>'border-gray-100'],
                    ];
                    $jc = $jabatanConfig[strtolower((string) $kJabatan)] ?? ['bg'=>'bg-slate-100','text'=>'text-slate-600','border'=>'border-slate-200'];
                    @endphp
                    <tr class="border-b border-slate-100 hover:bg-rose-50/30 transition-colors group">
                        <td class="px-4 py-3 text-center text-[11px] font-bold text-slate-400 border-r border-slate-100">{{ $karyawans->firstItem() + $i }}</td>
                        <td class="px-4 py-3 border-r border-slate-100">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-400 flex-shrink-0"></span>
                                <span class="text-sm font-black text-slate-800 tracking-tight">{{ $kNrp }}</span>
                            </span>
                        </td>
                        <td class="px-4 py-3 border-r border-slate-100">
                            <span class="text-sm font-semibold text-slate-800">{{ $kNama }}</span>
                        </td>
                        <td class="px-4 py-3 border-r border-slate-100">
                            @if($kEmail)
                                <span class="text-xs font-medium text-slate-600">{{ $kEmail }}</span>
                            @else
                                <span class="text-xs text-slate-300 font-semibold">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center border-r border-slate-100">
                            <span class="inline-block px-2.5 py-1 rounded-lg {{ $jc['bg'] }} {{ $jc['text'] }} text-[10px] font-black uppercase tracking-wider border {{ $jc['border'] }}">
                                {{ $roleDisplay }}
                                @if(strtolower((string) $kJabatan) === 'supervisor' && $kDepartment)
                                    &bull; {{ $kDepartment }}
                                @endif
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center border-r border-slate-100">
                            @if($kDepartment)
                                <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-50 text-slate-700 text-[11px] font-bold border border-slate-200">{{ $kDepartment }}</span>
                            @else
                                <span class="text-xs text-slate-300 font-semibold">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center border-r border-slate-100">
                            @if($kAssignedLine)
                                <span class="inline-block px-2.5 py-1 rounded-lg bg-sky-50 text-sky-700 text-[10px] font-black uppercase tracking-wider border border-sky-100">{{ $kAssignedLine }}</span>
                            @else
                                <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-50 text-slate-400 text-[10px] font-bold border border-slate-100">Semua Line</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <div class="flex items-center justify-center gap-1.5">
                                <button type="button"
                                    onclick="openKaryawanEditModal({
                                        id: '{{ $kId }}',
                                        nama: '{{ addslashes($kNama) }}',
                                        nrp: '{{ addslashes($kNrp) }}',
                                        email: '{{ addslashes($kEmail) }}',
                                        jabatan: '{{ addslashes($kJabatan) }}',
                                        department: '{{ addslashes($kDepartment) }}',
                                        assigned_line: '{{ addslashes($kAssignedLine) }}'
                                    })"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 hover:text-rose-700 transition-all hover:scale-110 active:scale-95" title="Edit">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                </button>
                                <button type="button"
                                    data-id="{{ $kId }}"
                                    data-nama="{{ $kNama }}"
                                    data-nrp="{{ $kNrp }}"
                                    onclick="openKaryawanDeleteModal(this)"
                                    class="w-7 h-7 flex items-center justify-center rounded-lg bg-slate-100 text-slate-500 hover:bg-red-50 hover:text-red-600 transition-all hover:scale-110 active:scale-95" title="Hapus">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center gap-3">
                                <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <p class="text-sm font-bold text-slate-400">Belum ada data karyawan</p>
                                <p class="text-xs text-slate-300">Klik tombol "TAMBAH KARYAWAN" untuk mulai menambahkan data</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($karyawans->hasPages())
        <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/50">
            {{ $karyawans->links() }}
        </div>
        @endif
    </div>
</div>

{{-- ===== MODAL ADD USER BARU ===== --}}
<div id="addModal" class="fixed inset-0 z-[99999] hidden items-start justify-center overflow-y-auto px-4 pt-10 pb-8 sm:pt-14 sm:pb-10">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeAddModal()"></div>
    <div class="relative w-full max-w-xl mx-auto my-auto">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-100">
            {{-- Header --}}
            <div class="px-7 py-5 flex items-center justify-between border-b border-slate-100">
                <div class="flex items-center gap-4">
                    <div class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-700 flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-800 leading-tight">Tambah User Baru</h2>
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">ISI FORM UNTUK AKUN BARU</p>
                    </div>
                </div>
                <button type="button" onclick="closeAddModal()" class="w-9 h-9 rounded-xl border border-slate-200 text-slate-400 hover:text-slate-600 hover:bg-slate-50 flex items-center justify-center transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Form --}}
            <form action="{{ route('master.karyawan.store') }}" method="POST" class="p-7 space-y-5">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">NRP <span class="text-red-500">*</span></label>
                        <input type="text" name="nrp_karyawan" required placeholder="12345"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">ROLE <span class="text-red-500">*</span></label>
                        <select name="jabatan" id="add_jabatan" required
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <option value="admin">Admin</option>
                            <option value="group_leader">Group Leader</option>
                            <option value="foreman">Foreman</option>
                            <option value="supervisor">Supervisor</option>
                            <option value="leader">Leader</option>
                            <option value="operator" selected>Operator</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">NAMA LENGKAP <span class="text-red-500">*</span></label>
                    <input type="text" name="nama_karyawan" required placeholder="Masukkan nama lengkap"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">EMAIL</label>
                    <input type="email" name="email" placeholder="user@ippi.com"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">DEPARTEMEN</label>
                        <select name="department" id="add_department"
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <option value="">-- Pilih Departemen --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept }}">{{ $dept }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="relative" id="add_line_dropdown">
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">ASSIGNED LINE</label>
                        <input type="hidden" name="assigned_line" id="add_assigned_line" value="">
                        <button type="button" onclick="toggleLineDropup('add')"
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 flex items-center justify-between focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <span id="add_assigned_line_label">Semua Line</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                        </button>
                        <div id="add_line_menu" class="hidden absolute left-0 right-0 bottom-full mb-1.5 bg-white border border-slate-200 rounded-xl shadow-xl py-1.5 z-50">
                            <button type="button" onclick="selectLineDropup('add', '', 'Semua Line')" class="w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 transition-colors">Semua Line</button>
                            @foreach($assignedLines as $line)
                                <button type="button" onclick="selectLineDropup('add', '{{ $line }}', '{{ $line }}')" class="w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 transition-colors">{{ $line }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">PASSWORD <span class="text-slate-400 font-normal normal-case">(default: password123)</span></label>
                    <input type="password" name="password" placeholder="••••••••"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 placeholder-slate-400 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div class="grid grid-cols-2 gap-4 pt-4 border-t border-slate-100">
                    <button type="button" onclick="closeAddModal()" class="w-full px-5 py-3 bg-white hover:bg-slate-50 text-slate-600 border border-slate-200 rounded-xl text-sm font-bold transition-all">
                        Batal
                    </button>
                    <button type="submit" class="w-full px-5 py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl text-sm font-bold shadow-md shadow-red-200 transition-all">
                        Tambah User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===== MODAL EDIT USER ===== --}}
<div id="editModal" class="fixed inset-0 z-[99999] hidden items-start justify-center overflow-y-auto px-4 pt-10 pb-8 sm:pt-14 sm:pb-10">
    <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeKaryawanEditModal()"></div>
    <div class="relative w-full max-w-xl mx-auto my-auto">
        <div class="bg-white rounded-3xl shadow-2xl border border-slate-100">
            {{-- Header --}}
            <div class="px-7 py-5 flex items-center justify-between border-b border-slate-100">
                <div class="flex items-center gap-4">
                    <div class="w-11 h-11 rounded-2xl bg-slate-100 text-slate-700 flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" viewBox="0 0 20 20" fill="currentColor">
                            <path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z" />
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-lg font-extrabold text-slate-800 leading-tight">Edit Data User</h2>
                        <p class="text-[11px] font-bold text-slate-400 uppercase tracking-widest mt-0.5">PERBARUI INFORMASI AKUN</p>
                    </div>
                </div>
                <button type="button" onclick="closeKaryawanEditModal()" class="w-9 h-9 rounded-xl border border-slate-200 text-slate-400 hover:text-slate-600 hover:bg-slate-50 flex items-center justify-center transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Form --}}
            <form id="editForm" method="POST" class="p-7 space-y-5">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">NRP <span class="text-red-500">*</span></label>
                        <input type="text" id="edit_nrp" name="nrp_karyawan" required placeholder="12345"
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">ROLE <span class="text-red-500">*</span></label>
                        <select name="jabatan" id="edit_jabatan" required
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <option value="admin">Admin</option>
                            <option value="group_leader">Group Leader</option>
                            <option value="foreman">Foreman</option>
                            <option value="supervisor">Supervisor</option>
                            <option value="leader">Leader</option>
                            <option value="operator">Operator</option>
                            <optgroup label="Role Lainnya (Legacy)">
                                <option value="leader a">Leader A</option>
                                <option value="leader b">Leader B</option>
                                <option value="leader c">Leader C</option>
                                <option value="leader d">Leader D</option>
                                <option value="shearing">Shearing</option>
                                <option value="handwork">Handwork</option>
                                <option value="ppc">PPC</option>
                                <option value="quality">Quality</option>
                                <option value="production">Production</option>
                                <option value="manager">Manager</option>
                                <option value="kadiv">Kepala Divisi</option>
                                <option value="direktur">Direktur</option>
                                <option value="presdir">Presdir</option>
                                <option value="dies_shop">Dies Shop</option>
                                <option value="plant_service">Plant Service</option>
                                <option value="irm">IRM</option>
                                <option value="logistik">Logistik</option>
                            </optgroup>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">NAMA LENGKAP <span class="text-red-500">*</span></label>
                    <input type="text" id="edit_nama" name="nama_karyawan" required placeholder="Masukkan nama lengkap"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">EMAIL</label>
                    <input type="email" id="edit_email" name="email" placeholder="user@ippi.com"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">DEPARTEMEN</label>
                        <select name="department" id="edit_department"
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <option value="">-- Pilih Departemen --</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept }}">{{ $dept }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="relative" id="edit_line_dropdown">
                        <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">ASSIGNED LINE</label>
                        <input type="hidden" name="assigned_line" id="edit_assigned_line" value="">
                        <button type="button" onclick="toggleLineDropup('edit')"
                            class="w-full px-4 py-3 bg-white border border-slate-200 rounded-xl text-sm font-medium text-slate-700 flex items-center justify-between focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                            <span id="edit_assigned_line_label">Semua Line</span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/></svg>
                        </button>
                        <div id="edit_line_menu" class="hidden absolute left-0 right-0 bottom-full mb-1.5 bg-white border border-slate-200 rounded-xl shadow-xl py-1.5 z-50">
                            <button type="button" onclick="selectLineDropup('edit', '', 'Semua Line')" class="w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 transition-colors">Semua Line</button>
                            @foreach($assignedLines as $line)
                                <button type="button" onclick="selectLineDropup('edit', '{{ $line }}', '{{ $line }}')" class="w-full text-left px-4 py-2 text-sm font-medium text-slate-700 hover:bg-rose-50 hover:text-rose-700 transition-colors">{{ $line }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-2">PASSWORD <span class="text-slate-400 font-normal normal-case">(kosongkan jika tidak diubah)</span></label>
                    <input type="password" id="edit_password" name="password" placeholder="••••••••"
                        class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:bg-white focus:ring-2 focus:ring-red-500/20 focus:border-red-500 outline-none transition-all">
                </div>

                <div class="grid grid-cols-2 gap-4 pt-4 border-t border-slate-100">
                    <button type="button" onclick="closeKaryawanEditModal()" class="w-full px-5 py-3 bg-white hover:bg-slate-50 text-slate-600 border border-slate-200 rounded-xl text-sm font-bold transition-all">
                        Batal
                    </button>
                    <button type="submit" class="w-full px-5 py-3 bg-red-600 hover:bg-red-700 text-white rounded-xl text-sm font-bold shadow-md shadow-red-200 transition-all">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- ===== MODAL DELETE ===== --}}
<div id="deleteModal" class="fixed inset-0 z-[99999] hidden items-center justify-center p-4">
    <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onclick="closeKaryawanDeleteModal()"></div>
    <div class="relative w-full max-w-sm mx-auto">
        <div class="bg-white rounded-3xl shadow-2xl overflow-hidden text-center">
            <div class="px-8 pt-8 pb-6">
                <div class="w-16 h-16 bg-red-100 rounded-2xl flex items-center justify-center mx-auto mb-5">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                    </svg>
                </div>
                <h2 class="text-lg font-black text-slate-800 mb-2">Hapus Karyawan?</h2>
                <p class="text-xs text-red-500 font-bold mb-5">Tindakan ini tidak bisa dibatalkan.</p>
                <div class="bg-slate-50 rounded-2xl px-5 py-4 mb-6 text-left space-y-2 border border-slate-100">
                    <div class="flex gap-3 text-sm">
                        <span class="text-slate-400 font-bold w-12 shrink-0 text-[11px] uppercase tracking-wider">NRP</span>
                        <span id="deleteNrp" class="font-black text-slate-800"></span>
                    </div>
                    <div class="flex gap-3 text-sm">
                        <span class="text-slate-400 font-bold w-12 shrink-0 text-[11px] uppercase tracking-wider">Nama</span>
                        <span id="deleteNama" class="font-bold text-slate-700"></span>
                    </div>
                </div>
                <div class="flex gap-3">
                    <button type="button" onclick="closeKaryawanDeleteModal()" class="flex-1 px-5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-sm font-black transition-all">BATAL</button>
                    <button type="button" onclick="confirmKaryawanDelete()" class="flex-1 px-5 py-3 bg-gradient-to-r from-red-700 to-red-900 hover:from-red-800 hover:to-red-950 text-white rounded-xl text-sm font-black shadow-lg shadow-red-200 transition-all hover:-translate-y-0.5">YA, HAPUS</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
function showModal(id) { const m = document.getElementById(id); m.classList.remove('hidden'); m.classList.add('flex'); }
function hideModal(id) { const m = document.getElementById(id); m.classList.add('hidden'); m.classList.remove('flex'); }

// ================= LINE DROP-UP HANDLERS =================
function toggleLineDropup(prefix) {
    const menu = document.getElementById(prefix + '_line_menu');
    if (menu) menu.classList.toggle('hidden');
}
function selectLineDropup(prefix, val, label) {
    document.getElementById(prefix + '_assigned_line').value = val;
    document.getElementById(prefix + '_assigned_line_label').textContent = label || 'Semua Line';
    const menu = document.getElementById(prefix + '_line_menu');
    if (menu) menu.classList.add('hidden');
}
document.addEventListener('click', function (e) {
    ['add', 'edit'].forEach(prefix => {
        const wrap = document.getElementById(prefix + '_line_dropdown');
        const menu = document.getElementById(prefix + '_line_menu');
        if (wrap && menu && !wrap.contains(e.target)) {
            menu.classList.add('hidden');
        }
    });
});

// ================= ADD =================
function openAddModal() {
    document.getElementById('add_jabatan').value = 'operator';
    document.getElementById('add_department').value = '';
    selectLineDropup('add', '', 'Semua Line');
    showModal('addModal');
}
function closeAddModal() { hideModal('addModal'); }

// ================= EDIT =================
function openKaryawanEditModal(data) {
    document.getElementById('edit_nrp').value           = data.nrp || '';
    document.getElementById('edit_nama').value          = data.nama || '';
    document.getElementById('edit_email').value         = data.email || '';
    document.getElementById('edit_jabatan').value       = data.jabatan || 'operator';
    document.getElementById('edit_department').value    = data.department || '';
    selectLineDropup('edit', data.assigned_line || '', data.assigned_line || 'Semua Line');
    const pwd = document.getElementById('edit_password');
    if (pwd) pwd.value = '';
    document.getElementById('editForm').action = '/master/karyawan/update/' + data.id;
    showModal('editModal');
}
function closeKaryawanEditModal() { hideModal('editModal'); }

// ================= DELETE =================
let deleteId = null;
function openKaryawanDeleteModal(btn) {
    deleteId = btn.dataset.id;
    document.getElementById('deleteNama').textContent = btn.dataset.nama;
    document.getElementById('deleteNrp').textContent  = btn.dataset.nrp;
    showModal('deleteModal');
}
function closeKaryawanDeleteModal() { deleteId = null; hideModal('deleteModal'); }
function confirmKaryawanDelete() { if (deleteId) window.location.href = '/master/karyawan/delete/' + deleteId; }

// Auto-hide flash
setTimeout(() => {
    const f = document.getElementById('flashMsg');
    if (f) f.style.display = 'none';
}, 4000);
</script>
@endsection
