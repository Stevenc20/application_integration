@extends('layouts.supervisor')
@section('title', 'Man Power - Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen flex items-center justify-center">
    <div class="max-w-lg w-full bg-white rounded-3xl border border-slate-200 shadow-sm p-8 text-center space-y-4">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-red-50 border border-red-200 flex items-center justify-center text-red-600">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
            </svg>
        </div>
        <div>
            <span class="inline-block px-3 py-1 rounded-full bg-slate-100 text-slate-600 text-[10px] font-black uppercase tracking-widest">Sub Assy</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-2">Man Power Sub Assy</h1>
            <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                Halaman ini akan digunakan untuk pengelolaan dan alokasi <strong>Man Power (MP)</strong> per Line (Line 1–14), pembagian shift, serta kebutuhan operator untuk mendukung Schedule Sub Assy.
            </p>
        </div>
    </div>
</div>
@endsection
