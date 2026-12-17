@extends('layouts.supervisor')
@section('title', 'Dashboard Sub Assy')

@section('content')
<div class="p-3 sm:p-4 md:p-6 bg-gray-50 min-h-screen flex items-center justify-center">
    <div class="max-w-lg w-full bg-white rounded-3xl border border-red-200 shadow-sm p-8 text-center space-y-4">
        <div class="w-14 h-14 mx-auto rounded-2xl bg-red-50 border border-red-200 flex items-center justify-center text-red-500">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
            </svg>
        </div>
        <div>
            <span class="inline-block px-3 py-1 rounded-full bg-red-100 text-red-700 text-[10px] font-black uppercase tracking-widest">Under Construction</span>
            <h1 class="text-xl font-extrabold text-slate-800 mt-2">Dashboard Sub Assy</h1>
            <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
                Halaman Dashboard khusus departemen Sub Assy sedang dalam tahap pengembangan (Under Construction).
            </p>
        </div>
    </div>
</div>
@endsection
