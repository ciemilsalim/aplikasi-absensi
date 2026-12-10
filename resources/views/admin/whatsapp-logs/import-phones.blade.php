<x-app-layout>
    <x-slot name="header">
        <x-breadcrumb :breadcrumbs="[
            ['title' => 'Log Notifikasi WhatsApp', 'url' => route('admin.whatsapp-logs.index')],
            ['title' => 'Import Excel Nomor WA Orang Tua', 'url' => route('admin.whatsapp-logs.import-phones.form')]
        ]" />
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
                Import & Validasi Nomor WhatsApp Orang Tua
            </h2>
            <a href="{{ route('admin.whatsapp-logs.index') }}"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-700 transition">
                <span class="material-icons text-sm">arrow_back</span>
                <span>Kembali ke Log WA</span>
            </a>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-5xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if (session('success'))
                <div class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-sm font-medium flex items-center gap-2">
                    <span class="material-icons text-base">check_circle</span>
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if (session('import_row_errors') && count(session('import_row_errors')) > 0)
                <div class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs space-y-1">
                    <p class="font-bold">Catatan Baris yang Dilewati:</p>
                    <ul class="list-disc list-inside space-y-0.5 max-h-40 overflow-y-auto">
                        @foreach (session('import_row_errors') as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Ringkasan Validitas Nomor --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 border border-slate-200 dark:border-slate-700">
                    <div class="text-xs text-slate-500 dark:text-slate-400">Total Akun Orang Tua</div>
                    <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ number_format($totalParents) }}</div>
                </div>
                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 border border-slate-200 dark:border-slate-700">
                    <div class="text-xs text-slate-500 dark:text-slate-400">Nomor WA Valid (Siap Broadcast)</div>
                    <div class="text-2xl font-bold text-emerald-600 dark:text-emerald-400 mt-1">{{ number_format($validCount) }}</div>
                </div>
                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm p-5 border border-slate-200 dark:border-slate-700">
                    <div class="text-xs text-slate-500 dark:text-slate-400">Nomor Kosong / Tidak Valid</div>
                    <div class="text-2xl font-bold text-rose-600 dark:text-rose-400 mt-1">{{ number_format($invalidParents->count()) }}</div>
                </div>
            </div>

            {{-- Form Upload Excel/CSV --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <form action="{{ route('admin.whatsapp-logs.import-phones') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="p-6 space-y-5">
                        <div class="bg-sky-50 dark:bg-sky-900/40 border-l-4 border-sky-500 text-sky-900 dark:text-sky-200 p-4 rounded-r-xl text-xs space-y-1.5">
                            <p class="font-bold text-sm">Format Kolom File Excel / CSV</p>
                            <ul class="list-disc list-inside space-y-1">
                                <li>Gunakan header kolom: <strong>email</strong> (atau <strong>nama</strong> / <strong>parent_id</strong>) dan <strong>nomor_hp</strong>.</li>
                                <li>Format <strong>nomor_hp</strong> harus nomor seluler Indonesia aktif, contoh: <code class="font-mono">081234567890</code> atau <code class="font-mono">6281234567890</code>.</li>
                                <li>Sistem akan otomatis menormalisasi nomor ke format internasional <code class="font-mono">628...</code> dan melewati baris yang formatnya tidak valid.</li>
                            </ul>
                        </div>

                        <div>
                            <x-input-label for="file" :value="__('Pilih File Excel / CSV (.xlsx, .xls, .csv)')" />
                            <input id="file" name="file" type="file" accept=".xlsx,.xls,.csv" required
                                class="block mt-1.5 w-full text-sm text-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-700 rounded-xl cursor-pointer bg-slate-50 dark:bg-slate-900 p-2">
                            <x-input-error :messages="$errors->get('file')" class="mt-2" />
                        </div>
                    </div>
                    <div class="bg-slate-50 dark:bg-slate-850/60 px-6 py-4 flex justify-end border-t border-slate-200 dark:border-slate-700">
                        <button type="submit"
                            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition">
                            <span class="material-icons text-sm">upload_file</span>
                            <span>Proses Import Nomor WA</span>
                        </button>
                    </div>
                </form>
            </div>

            {{-- Daftar Orang Tua dengan Nomor WA Kosong / Tidak Valid --}}
            <div class="bg-white dark:bg-slate-800 rounded-xl shadow-sm border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Orang Tua dengan Nomor WA Kosong / Tidak Valid ({{ $invalidParents->count() }})</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-900/60">
                            <tr>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">ID</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Nama Orang Tua</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Email Akun</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Siswa Terhubung</th>
                                <th class="px-4 py-3 text-left font-bold text-slate-600 dark:text-slate-300 uppercase">Nomor Saat Ini</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                            @forelse ($invalidParents as $p)
                                <tr>
                                    <td class="px-4 py-3 font-mono text-slate-500">{{ $p->id }}</td>
                                    <td class="px-4 py-3 font-bold text-slate-800 dark:text-white">{{ $p->name }}</td>
                                    <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $p->user?->email ?? '-' }}</td>
                                    <td class="px-4 py-3 text-slate-600 dark:text-slate-300">
                                        {{ $p->students->pluck('name')->implode(', ') ?: '-' }}
                                    </td>
                                    <td class="px-4 py-3 font-mono text-rose-600 dark:text-rose-400">
                                        {{ $p->phone_number ?: '(Kosong)' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-emerald-600 dark:text-emerald-400 font-semibold">
                                        Semua akun orang tua sudah memiliki nomor WhatsApp yang valid!
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
