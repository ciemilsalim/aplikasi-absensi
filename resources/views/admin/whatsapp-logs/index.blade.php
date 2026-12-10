<x-app-layout>
    <x-slot name="header">
        <x-breadcrumb :breadcrumbs="[
            ['title' => 'Pengaturan WhatsApp', 'url' => route('admin.settings.whatsapp')],
            ['title' => 'Log Notifikasi WhatsApp', 'url' => route('admin.whatsapp-logs.index')]
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Monitoring & Riwayat Notifikasi WhatsApp Orang Tua
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.whatsapp-logs.import-phones.form') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold shadow-sm transition">
                    <span class="material-icons text-sm">upload_file</span>
                    <span>Import Excel No. WA</span>
                </a>
                <a href="{{ route('admin.settings.whatsapp') }}"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-700 transition">
                    <span class="material-icons text-sm">settings</span>
                    <span>Pengaturan Gateway</span>
                </a>
                <form action="{{ route('admin.whatsapp-logs.send-daily-now') }}" method="POST"
                    onsubmit="return confirm('Kirim notifikasi rekap absensi harian hari ini ke seluruh orang tua siswa aktif?');">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition">
                        <span class="material-icons text-sm">send</span>
                        <span>Kirim Rekap Harian Sekarang</span>
                    </button>
                </form>
            </div>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium flex items-center gap-2">
                    <span class="material-icons text-base">check_circle</span>
                    <span>{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-sm font-medium flex items-center gap-2">
                    <span class="material-icons text-base">error</span>
                    <span>{{ session('error') }}</span>
                </div>
            @endif

            {{-- ===== KARTU STATISTIK HARI INI ===== --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 flex items-center gap-4 border border-slate-200 dark:border-slate-700">
                    <div class="flex-shrink-0 w-11 h-11 rounded-full bg-sky-100 dark:bg-sky-900/40 flex items-center justify-center">
                        <span class="material-icons text-sky-600 dark:text-sky-400">forum</span>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-gray-800 dark:text-white">{{ number_format($summary['today_total']) }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Total WA Hari Ini</div>
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 flex items-center gap-4 border border-slate-200 dark:border-slate-700">
                    <div class="flex-shrink-0 w-11 h-11 rounded-full bg-emerald-100 dark:bg-emerald-900/40 flex items-center justify-center">
                        <span class="material-icons text-emerald-600 dark:text-emerald-400">done_all</span>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($summary['today_sent']) }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Terkirim (Gateway)</div>
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 flex items-center gap-4 border border-slate-200 dark:border-slate-700">
                    <div class="flex-shrink-0 w-11 h-11 rounded-full bg-amber-100 dark:bg-amber-900/40 flex items-center justify-center">
                        <span class="material-icons text-amber-600 dark:text-amber-400">science</span>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-amber-600 dark:text-amber-400">{{ number_format($summary['today_simulated']) }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Mode Simulasi</div>
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 flex items-center gap-4 border border-slate-200 dark:border-slate-700">
                    <div class="flex-shrink-0 w-11 h-11 rounded-full bg-rose-100 dark:bg-rose-900/40 flex items-center justify-center">
                        <span class="material-icons text-rose-600 dark:text-rose-400">sms_failed</span>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-rose-600 dark:text-rose-400">{{ number_format($summary['today_failed']) }}</div>
                        <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Gagal Terkirim</div>
                    </div>
                </div>
            </div>

            {{-- ===== FILTER ===== --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 p-5">
                <form method="GET" action="{{ route('admin.whatsapp-logs.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Dari Tanggal</label>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Sampai Tanggal</label>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Status</label>
                        <select name="status" class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs">
                            <option value="">Semua Status</option>
                            <option value="sent" {{ ($filters['status'] ?? '') === 'sent' ? 'selected' : '' }}>Terkirim</option>
                            <option value="simulated" {{ ($filters['status'] ?? '') === 'simulated' ? 'selected' : '' }}>Simulasi</option>
                            <option value="failed" {{ ($filters['status'] ?? '') === 'failed' ? 'selected' : '' }}>Gagal</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Notifikasi</label>
                        <select name="type" class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs">
                            <option value="">Semua Jenis</option>
                            <option value="clock_in" {{ ($filters['type'] ?? '') === 'clock_in' ? 'selected' : '' }}>Absen Masuk</option>
                            <option value="clock_out" {{ ($filters['type'] ?? '') === 'clock_out' ? 'selected' : '' }}>Absen Pulang</option>
                            <option value="absent" {{ ($filters['type'] ?? '') === 'absent' ? 'selected' : '' }}>Siswa Alpa</option>
                            <option value="daily_summary" {{ ($filters['type'] ?? '') === 'daily_summary' ? 'selected' : '' }}>Rekap Harian</option>
                            <option value="leave_approved" {{ ($filters['type'] ?? '') === 'leave_approved' ? 'selected' : '' }}>Izin Disetujui</option>
                            <option value="leave_rejected" {{ ($filters['type'] ?? '') === 'leave_rejected' ? 'selected' : '' }}>Izin Ditolak</option>
                            <option value="announcement" {{ ($filters['type'] ?? '') === 'announcement' ? 'selected' : '' }}>Pengumuman</option>
                            <option value="test" {{ ($filters['type'] ?? '') === 'test' ? 'selected' : '' }}>Uji Coba</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1">Cari Siswa / No. WA</label>
                        <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nama, NIS, atau 628..."
                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 text-xs">
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="flex-1 px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold transition">
                            Filter
                        </button>
                        <a href="{{ route('admin.whatsapp-logs.index') }}" class="px-3 py-2 rounded-lg bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold hover:bg-slate-200 dark:hover:bg-slate-600 transition">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            {{-- ===== TABEL LOG PENGIRIMAN ===== --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-900/60">
                            <tr>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Waktu</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Siswa</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Penerima (Ortu)</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Jenis</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Status</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Isi Pesan / Catatan</th>
                                <th class="px-4 py-3 text-right font-bold text-slate-600 dark:text-slate-300 uppercase">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @forelse ($logs as $log)
                                <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-700/30 transition">
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-600 dark:text-slate-300">
                                        <div class="font-semibold">{{ $log->created_at->format('d/m/Y') }}</div>
                                        <div class="text-[11px] text-slate-400">{{ $log->created_at->format('H:i:s') }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($log->student)
                                            <div class="font-bold text-slate-800 dark:text-white">{{ $log->student->name }}</div>
                                            <div class="text-[11px] text-slate-500">NIS: {{ $log->student->nis }} {{ $log->student->schoolClass ? '• ' . $log->student->schoolClass->name : '' }}</div>
                                        @else
                                            <span class="text-slate-400 italic">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $log->recipient_name ?? 'Orang Tua / Uji Coba' }}</div>
                                        <div class="text-[11px] font-mono text-slate-500">{{ $log->recipient_phone }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @php
                                            $typeLabels = [
                                                'clock_in' => 'Absen Masuk',
                                                'clock_out' => 'Absen Pulang',
                                                'absent' => 'Siswa Alpa',
                                                'daily_summary' => 'Rekap Harian',
                                                'leave_approved' => 'Izin Disetujui',
                                                'leave_rejected' => 'Izin Ditolak',
                                                'announcement' => 'Pengumuman',
                                                'test' => 'Uji Coba',
                                            ];
                                        @endphp
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 font-semibold">
                                            {{ $typeLabels[$log->type] ?? $log->type }}
                                        </span>
                                        <div class="text-[10px] text-slate-400 mt-0.5 uppercase">{{ $log->provider }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @if ($log->status === 'sent')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 font-bold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Terkirim
                                            </span>
                                        @elseif ($log->status === 'simulated')
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-100 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 font-bold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Simulasi
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-rose-100 dark:bg-rose-900/40 text-rose-700 dark:text-rose-300 font-bold">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Gagal
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 max-w-xs">
                                        <p class="text-slate-700 dark:text-slate-300 line-clamp-2 whitespace-pre-line">{{ Str::limit($log->message, 120) }}</p>
                                        @if ($log->error_message)
                                            <p class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium">{{ Str::limit($log->error_message, 100) }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        @if ($log->status === 'failed')
                                            <form action="{{ route('admin.whatsapp-logs.retry', $log) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-[11px] transition">
                                                    <span class="material-icons text-xs">refresh</span>
                                                    <span>Kirim Ulang</span>
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-slate-400 text-[11px]">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">
                                        Belum ada riwayat pengiriman notifikasi WhatsApp yang tercatat.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($logs->hasPages())
                    <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700">
                        {{ $logs->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
