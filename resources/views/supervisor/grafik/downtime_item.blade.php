@extends('layouts.supervisor')

@section('title', 'Grafik Downtime per Item')

@section('head')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
@endsection

@section('content')
<div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
    <div class="p-5 border-b border-gray-200 bg-gray-50 rounded-t-lg">
        <h5 class="text-xl font-bold text-gray-800">Grafik Downtime per Item/Alasan</h5>
    </div>
    
    <div class="p-5">
        <form class="flex items-center w-full md:w-auto mb-6" onsubmit="event.preventDefault(); loadData();">
            <input type="month" id="monthFilter" class="form-input rounded-md border-gray-300 shadow-sm focus:border-red-500 focus:ring focus:ring-red-200 focus:ring-opacity-50 text-sm" value="{{ date('Y-m') }}">
            <button type="submit" class="ml-2 bg-gray-600 hover:bg-gray-700 text-white font-medium py-2 px-4 rounded-md transition-colors shadow-sm text-sm">Update Grafik</button>
        </form>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
            <div class="border border-gray-200 rounded-lg p-4 bg-white shadow-sm text-center">
                <p class="text-sm text-gray-500">Total Downtime</p>
                <p class="text-2xl font-bold text-gray-800 mt-1" id="totalMinutes">0</p>
                <p class="text-xs text-gray-400">menit</p>
            </div>
            <div class="border border-gray-200 rounded-lg p-4 bg-white shadow-sm text-center">
                <p class="text-sm text-gray-500">Total Kejadian</p>
                <p class="text-2xl font-bold text-gray-800 mt-1" id="totalEvents">0</p>
                <p class="text-xs text-gray-400">kali</p>
            </div>
            <div class="border border-gray-200 rounded-lg p-4 bg-white shadow-sm text-center">
                <p class="text-sm text-gray-500">Rata-rata per Kejadian</p>
                <p class="text-2xl font-bold text-gray-800 mt-1" id="avgMinutes">0</p>
                <p class="text-xs text-gray-400">menit</p>
            </div>
            <div class="border border-gray-200 rounded-lg p-4 bg-white shadow-sm text-center">
                <p class="text-sm text-gray-500">Bulan</p>
                <p class="text-2xl font-bold text-gray-800 mt-1" id="monthLabel">{{ date('F Y') }}</p>
            </div>
        </div>

        <div class="border border-gray-200 rounded-lg p-6 bg-white shadow-sm">
            <h6 class="font-bold text-gray-700 mb-4 text-center">Top Alasan Downtime (Menit)</h6>
            <div class="h-80 relative">
                <canvas id="downtimeChart"></canvas>
            </div>
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="w-full text-sm" id="detailTable">
                <thead>
                    <tr class="border-b border-gray-200 text-gray-600">
                        <th class="text-left py-2 px-3">Alasan</th>
                        <th class="text-right py-2 px-3">Total (Menit)</th>
                        <th class="text-right py-2 px-3">Jumlah Kejadian</th>
                        <th class="text-right py-2 px-3">Rata-rata (Menit)</th>
                    </tr>
                </thead>
                <tbody id="detailTableBody"></tbody>
            </table>
        </div>
    </div>
</div>

{{-- CARD BARU: ANALISA KEJADIAN BERULANG PER LINE & ITEM + AI COUNTERMEASURE --}}
<div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
    <div class="p-5 border-b border-gray-200 bg-gray-50 rounded-t-lg flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h5 class="text-lg font-bold text-gray-800">Analisa Kejadian Paling Sering &amp; Referensi Countermeasure (AI)</h5>
            <p class="text-xs text-gray-500 mt-0.5">Deteksi masalah berulang per Line (misal PRESS A), pola Item Sama vs Item Berbeda, dan saran Countermeasure.</p>
        </div>
        <div id="lineFilterPills" class="flex flex-wrap gap-1.5"></div>
    </div>

    <div class="p-5 overflow-x-auto">
        <table class="w-full text-sm">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50 text-xs text-gray-600 uppercase">
                    <th class="text-left py-2.5 px-3">Problem / Alasan</th>
                    <th class="text-center py-2.5 px-3 w-28">Frekuensi</th>
                    <th class="text-left py-2.5 px-3">Distribusi Line (Berulang)</th>
                    <th class="text-left py-2.5 px-3">Pola &amp; Daftar Item</th>
                    <th class="text-center py-2.5 px-3 w-40">AI Countermeasure</th>
                </tr>
            </thead>
            <tbody id="recurringTableBody" class="divide-y divide-gray-100">
                <tr><td colspan="5" class="py-8 text-center text-gray-400 text-xs">Memuat analisa...</td></tr>
            </tbody>
        </table>
    </div>
</div>

{{-- MODAL AI COUNTERMEASURE --}}
<div id="aiCmModal" style="display: none; z-index: 9999;" onclick="if(event.target === this) closeAiCmModal()" class="fixed inset-0 bg-slate-900/60 items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl border border-gray-200 max-w-2xl w-full overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 flex items-center justify-between bg-slate-50">
            <div>
                <span id="aiCmSourceBadge" class="inline-block px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 text-[10px] font-bold uppercase">AI Reference</span>
                <h3 id="aiCmTitle" class="text-sm font-extrabold text-gray-800 mt-1">Rekomendasi Countermeasure</h3>
            </div>
            <button type="button" onclick="closeAiCmModal()" class="text-gray-400 hover:text-gray-700 text-xl leading-none font-bold">&times;</button>
        </div>
        <div class="p-5 max-h-[70vh] overflow-y-auto">
            <div id="aiCmBody" class="space-y-3 text-xs text-gray-700 leading-relaxed"></div>
        </div>
        <div class="px-5 py-3 border-t border-gray-100 bg-gray-50 flex justify-end gap-2 text-xs">
            <button type="button" id="aiCmCopyBtn" onclick="copyAiCm()" class="px-3.5 py-2 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold">Copy Teks</button>
            <button type="button" onclick="closeAiCmModal()" class="px-3.5 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold">Tutup</button>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
let chart = null;

async function loadData() {
    const month = document.getElementById('monthFilter').value;
    const params = new URLSearchParams({ month, limit: 10 });

    const res = await fetch("{{ route('supervisor.api.grafik.downtime_item') }}?" + params);
    const data = await res.json();

    document.getElementById('monthLabel').textContent = new Date(month + '-01').toLocaleDateString('id-ID', { year: 'numeric', month: 'long' });

    const totalMin = data.datasets[0].data.reduce((a, b) => a + b, 0);
    const totalCnt = data.counts.reduce((a, b) => a + b, 0);
    document.getElementById('totalMinutes').textContent = totalMin.toFixed(0);
    document.getElementById('totalEvents').textContent = totalCnt;
    document.getElementById('avgMinutes').textContent = totalCnt > 0 ? (totalMin / totalCnt).toFixed(1) : '0';

    if (chart) chart.destroy();

    const ctx = document.getElementById('downtimeChart').getContext('2d');
    chart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: data.labels,
            datasets: data.datasets.map(ds => ({ ...ds, borderRadius: 4 })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            scales: {
                x: { beginAtZero: true, title: { display: true, text: 'Menit' } },
            },
            plugins: {
                legend: { display: false },
            },
        },
    });

    const tbody = document.getElementById('detailTableBody');
    tbody.innerHTML = '';
    data.labels.forEach((label, i) => {
        const minutes = data.datasets[0].data[i];
        const count = data.counts[i];
        const avg = count > 0 ? (minutes / count).toFixed(1) : '0';
        tbody.innerHTML += `
            <tr class="border-b border-gray-100 hover:bg-gray-50">
                <td class="py-2 px-3 font-medium">${label}</td>
                <td class="py-2 px-3 text-right">${minutes.toFixed(0)}</td>
                <td class="py-2 px-3 text-right">${count}</td>
                <td class="py-2 px-3 text-right">${avg}</td>
            </tr>`;
    });

    window._recurringData = data.recurring || [];
    window._selectedRecurringLine = 'ALL';
    renderLineFilterPills(data.available_lines || []);
    renderRecurringTable();
}

function renderLineFilterPills(lines) {
    const wrap = document.getElementById('lineFilterPills');
    if (!wrap) return;
    const allBtn = `<button type="button" onclick="setRecurringLine('ALL')" class="px-2.5 py-1 rounded-lg text-xs font-bold ${window._selectedRecurringLine === 'ALL' ? 'bg-red-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-100'}">Semua Line</button>`;
    const lineBtns = lines.map(l => `<button type="button" onclick="setRecurringLine('${l.replace(/'/g, "\\'")}')" class="px-2.5 py-1 rounded-lg text-xs font-bold ${window._selectedRecurringLine === l ? 'bg-red-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-100'}">${l}</button>`).join('');
    wrap.innerHTML = allBtn + lineBtns;
}

function setRecurringLine(line) {
    window._selectedRecurringLine = line;
    const allLines = Array.from(new Set((window._recurringData || []).flatMap(r => (r.lines || []).map(l => l.line)))).sort();
    renderLineFilterPills(allLines);
    renderRecurringTable();
}

function renderRecurringTable() {
    const tbody = document.getElementById('recurringTableBody');
    if (!tbody) return;
    const sel = window._selectedRecurringLine || 'ALL';
    const list = (window._recurringData || []).filter(r => {
        if (sel === 'ALL') return true;
        return (r.lines || []).some(l => l.line === sel);
    });

    if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-gray-400 text-xs">Tidak ada kejadian downtime untuk filter ini.</td></tr>';
        return;
    }

    tbody.innerHTML = list.map((r, idx) => {
        const lineBadges = (r.lines || []).map(l => {
            const cls = l.is_recurring
                ? 'bg-red-100 text-red-700 border border-red-200'
                : 'bg-gray-100 text-gray-600';
            const tag = l.is_recurring ? ' • Berulang' : '';
            return `<span class="inline-block px-2 py-0.5 rounded-md text-[11px] font-bold mr-1 mb-1 ${cls}">${l.line}: ${l.count}x (${l.minutes}m)${tag}</span>`;
        }).join('');

        const patternBadge = r.item_pattern === 'same'
            ? `<span class="inline-block px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold mb-1">Item Sama</span>`
            : `<span class="inline-block px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-extrabold mb-1">Item Berbeda (${r.unique_item_count} item)</span>`;

        const itemBadges = (r.items || []).map(it =>
            `<span class="inline-block px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-semibold mr-1 mb-1">${it.item} (${it.count}x)</span>`
        ).join('') || '<span class="text-xs text-gray-400">-</span>';

        const realIdx = (window._recurringData || []).indexOf(r);
        return `
            <tr class="hover:bg-gray-50 align-top">
                <td class="py-3 px-3">
                    <div class="font-bold text-gray-800">${r.problem}</div>
                    <div class="text-[11px] text-gray-400 mt-0.5">${r.jenis_downtime}</div>
                </td>
                <td class="py-3 px-3 text-center">
                    <div class="font-extrabold text-red-600">${r.total_count}x</div>
                    <div class="text-[11px] text-gray-500">${r.total_minutes} mnt</div>
                </td>
                <td class="py-3 px-3">${lineBadges}</td>
                <td class="py-3 px-3">
                    <div>${patternBadge}</div>
                    <div>${itemBadges}</div>
                </td>
                <td class="py-3 px-3 text-center">
                    <button type="button" onclick="askAiCountermeasure(${realIdx})"
                            class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm transition">
                        ✨ Saran AI
                    </button>
                </td>
            </tr>`;
    }).join('');
}

function formatAiCountermeasureHtml(rawText) {
    const esc = (s) => String(s)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\*\*(.+?)\*\*/g, '<strong class="font-bold text-slate-900">$1</strong>');

    const lines = String(rawText || '').split(/\r?\n/).map(l => l.trim()).filter(Boolean);
    const sections = [];
    let current = null;

    lines.forEach(line => {
        if (/^\d+\.\s+/.test(line)) {
            if (current) sections.push(current);
            current = { title: line, bullets: [] };
        } else {
            if (!current) current = { title: 'Rekomendasi', bullets: [] };
            current.bullets.push(line.replace(/^[-•*]\s*/, ''));
        }
    });
    if (current) sections.push(current);

    const styles = [
        { bg: 'bg-indigo-50/70', border: 'border-indigo-200', title: 'text-indigo-800' },
        { bg: 'bg-amber-50/70', border: 'border-amber-200', title: 'text-amber-800' },
        { bg: 'bg-emerald-50/70', border: 'border-emerald-200', title: 'text-emerald-800' },
    ];

    return sections.map((sec, idx) => {
        const st = styles[idx % styles.length];
        const itemsHtml = sec.bullets.map(b => `<li class="ml-4 list-disc">${esc(b)}</li>`).join('');
        return `
            <div class="rounded-xl border ${st.border} ${st.bg} p-3.5">
                <div class="font-extrabold text-xs ${st.title} mb-1.5">${esc(sec.title)}</div>
                <ul class="space-y-1 text-xs text-slate-700">${itemsHtml}</ul>
            </div>`;
    }).join('');
}

async function askAiCountermeasure(idx) {
    const item = (window._recurringData || [])[idx];
    if (!item) return;

    window._lastAiCmText = '';
    document.getElementById('aiCmTitle').textContent = 'Countermeasure: ' + item.problem;
    document.getElementById('aiCmSourceBadge').textContent = 'Menganalisa...';
    document.getElementById('aiCmBody').innerHTML = '<div class="py-6 text-center text-gray-400">Sedang menyusun referensi countermeasure...</div>';
    document.getElementById('aiCmModal').style.display = 'flex';

    try {
        const res = await fetch("{{ route('supervisor.api.grafik.downtime_countermeasure') }}", {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: JSON.stringify(item)
        });
        const json = await res.json();
        const raw = json.recommendation || 'Tidak ada rekomendasi.';
        window._lastAiCmText = raw.replace(/\*\*/g, '');
        document.getElementById('aiCmSourceBadge').textContent = json.source === 'gemini' ? 'Gemini AI Reference' : 'Smart Countermeasure Engine';
        document.getElementById('aiCmBody').innerHTML = formatAiCountermeasureHtml(raw);
    } catch (e) {
        document.getElementById('aiCmBody').innerHTML = '<div class="text-red-600">Gagal memuat saran AI: ' + e.message + '</div>';
    }
}

function closeAiCmModal() {
    document.getElementById('aiCmModal').style.display = 'none';
}

function copyAiCm() {
    const text = window._lastAiCmText || document.getElementById('aiCmBody').innerText || '';
    navigator.clipboard?.writeText(text);
    const btn = document.getElementById('aiCmCopyBtn');
    if (btn) {
        btn.textContent = 'Tersalin ✓';
        setTimeout(() => { btn.textContent = 'Copy Teks'; }, 1500);
    }
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAiCmModal();
});

document.addEventListener('DOMContentLoaded', loadData);
</script>
@endsection
