<!-- File: resources/views/admin/announcements/index.blade.php -->
<x-app-layout>
    <x-slot name="header">
        <x-breadcrumb :breadcrumbs="[
            ['title' => 'Pengumuman', 'url' => route('admin.announcements.index')]
        ]" />
        <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-200 leading-tight">
            {{ __('Manajemen Pengumuman') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-slate-800 overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900 dark:text-gray-100">
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 mb-6">
                        <div>
                            <h3 class="text-lg font-medium">Daftar Pengumuman</h3>
                            @if(isset($validWaParentsCount))
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                    Kesiapan Broadcast WA: <strong class="text-emerald-600 dark:text-emerald-400">{{ $validWaParentsCount }}</strong> nomor ortu valid
                                    @if(($invalidWaParentsCount ?? 0) > 0)
                                        &bull; <strong class="text-rose-600 dark:text-rose-400">{{ $invalidWaParentsCount }}</strong> nomor kosong/tidak valid
                                    @endif
                                </p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ route('admin.whatsapp-logs.import-phones.form') }}" class="inline-flex items-center px-3.5 py-2 bg-emerald-600 text-white rounded-md hover:bg-emerald-700 text-xs sm:text-sm font-medium">
                                <span class="material-icons text-base mr-1.5">upload_file</span>
                                Import Excel No. WA
                            </a>
                            <a href="{{ route('admin.announcements.create') }}" class="inline-flex items-center px-4 py-2 bg-sky-600 text-white rounded-md hover:bg-sky-700 text-xs sm:text-sm font-medium">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 mr-2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                Buat Pengumuman Baru
                            </a>
                        </div>
                    </div>

                    @if (session('success'))
                        <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-4" role="alert"><p>{{ session('success') }}</p></div>
                    @endif
                    @if (session('error'))
                        <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-4" role="alert"><p>{{ session('error') }}</p></div>
                    @endif

                    <div class="relative overflow-x-auto shadow-md sm:rounded-lg">
                        <table class="w-full text-sm text-left text-gray-500 dark:text-gray-400">
                            <thead class="text-xs text-gray-700 uppercase bg-gray-50 dark:bg-slate-700 dark:text-gray-400">
                                <tr>
                                    <th scope="col" class="px-6 py-3">Banner</th>
                                    <th scope="col" class="px-6 py-3">Judul</th>
                                    <th scope="col" class="px-6 py-3">Status</th>
                                    <th scope="col" class="px-6 py-3">Tanggal Publikasi</th>
                                    <th scope="col" class="px-6 py-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($announcements as $announcement)
                                <tr class="bg-white border-b dark:bg-slate-800 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-600">
                                    <td class="px-6 py-4">
                                        @if($announcement->banner)
                                            <img src="{{ asset('storage/' . $announcement->banner) }}" alt="Banner" class="w-16 h-10 object-cover rounded shadow-sm">
                                        @else
                                            <div class="w-16 h-10 bg-gray-100 dark:bg-slate-700 rounded flex items-center justify-center">
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-5 h-5 text-gray-400"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" /></svg>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 font-medium text-gray-900 dark:text-white">{{ $announcement->title }}</td>
                                    <td class="px-6 py-4">
                                        @if ($announcement->published_at && $announcement->published_at->isPast())
                                            <span class="bg-green-100 text-green-800 text-xs font-semibold px-2.5 py-0.5 rounded-full dark:bg-green-900 dark:text-green-300">Published</span>
                                        @else
                                            <span class="bg-yellow-100 text-yellow-800 text-xs font-semibold px-2.5 py-0.5 rounded-full dark:bg-yellow-900 dark:text-yellow-300">Draft</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">{{ $announcement->published_at ? $announcement->published_at->translatedFormat('d F Y, H:i') : '-' }}</td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center justify-center gap-3">
                                            @if ($announcement->published_at && $announcement->published_at->isPast())
                                                <form action="{{ route('admin.announcements.broadcast-whatsapp', $announcement) }}" method="POST" onsubmit="return confirm('Kirim broadcast pengumuman ini ke seluruh nomor WhatsApp orang tua yang valid?');">
                                                    @csrf
                                                    <button type="submit" class="font-medium text-emerald-600 dark:text-emerald-400 hover:underline">Broadcast WA</button>
                                                </form>
                                            @endif
                                            <a href="{{ route('admin.announcements.edit', $announcement) }}" class="font-medium text-blue-600 dark:text-blue-500 hover:underline">Edit</a>
                                            <form action="{{ route('admin.announcements.destroy', $announcement) }}" method="POST" onsubmit="return confirm('Anda yakin ingin menghapus pengumuman ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="font-medium text-red-600 dark:text-red-500 hover:underline">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="4" class="px-6 py-4 text-center">Belum ada pengumuman yang dibuat.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $announcements->links() }}</div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>

<!-- File: resources/views/admin/announcements/create.blade.php -->
{{-- Halaman ini berisi form untuk admin membuat pengumuman baru --}}

<!-- File: resources/views/admin/announcements/edit.blade.php -->
{{-- Halaman ini berisi form untuk admin mengedit pengumuman yang sudah ada --}}
