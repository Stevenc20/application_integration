@extends('layouts.supervisor')
@section('title', 'Dashboard Admin')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen flex items-center justify-center">
    <div class="max-w-lg w-full bg-white rounded-3xl border border-amber-200 shadow-sm p-8 text-center space-y-4">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-500">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86l-7.5 13A1 1 0 003.65 18h16.7a1 1 0 00.86-1.5l-7.5-13a1 1 0 00-1.72 0z"/>
            </svg>
        </div>
        <div>
            <span class="inline-block px-3 py-1 rounded-full bg-amber-100 text-amber-700 text-[10px] font-black uppercase tracking-widest">Maintenance</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-2">Dashboard Admin Dalam Maintenance</h1>
            <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                Halaman Dashboard Admin sedang dalam tahap pemeliharaan dan persiapan perombakan ulang. Silakan gunakan menu di sidebar untuk mengakses fitur lainnya.
            </p>
        </div>
    </div>
</div>
@endsection
