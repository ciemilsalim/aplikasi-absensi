<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\BroadcastAnnouncementWhatsAppJob;
use App\Models\Announcement;
use App\Models\ParentModel;
use App\Services\Notification\WhatsAppNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnnouncementController extends Controller
{
    /**
     * Menampilkan daftar semua pengumuman.
     */
    public function index(WhatsAppNotificationService $waService)
    {
        $announcements = Announcement::latest('published_at')->paginate(10);

        $allParents = ParentModel::select('id', 'phone_number')->get();
        $validWaParentsCount = $allParents->filter(fn ($p) => $waService->isValidWhatsAppPhone($p->phone_number))->count();
        $invalidWaParentsCount = $allParents->count() - $validWaParentsCount;

        return view('admin.announcements.index', compact('announcements', 'validWaParentsCount', 'invalidWaParentsCount'));
    }

    /**
     * Menampilkan form untuk membuat pengumuman baru.
     */
    public function create()
    {
        return view('admin.announcements.create');
    }

    /**
     * Menyimpan pengumuman baru ke database.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'publish_now' => 'nullable|boolean',
        ]);

        $bannerPath = null;
        if ($request->hasFile('banner')) {
            $bannerPath = $request->file('banner')->store('announcements', 'public');
        }

        $announcement = Announcement::create([
            'user_id' => Auth::id(),
            'title' => $request->title,
            'content' => $request->content,
            'banner' => $bannerPath,
            'published_at' => $request->has('publish_now') ? now() : null,
        ]);

        if ($request->boolean('broadcast_whatsapp') && $announcement->published_at) {
            BroadcastAnnouncementWhatsAppJob::dispatch($announcement->id);
            return redirect()->route('admin.announcements.index')
                ->with('success', 'Pengumuman berhasil dibuat dan broadcast WhatsApp ke orang tua telah dijadwalkan.');
        }

        if ($request->boolean('broadcast_whatsapp') && !$announcement->published_at) {
            return redirect()->route('admin.announcements.index')
                ->with('success', 'Pengumuman berhasil dibuat sebagai Draft.')
                ->with('error', 'Broadcast WhatsApp belum dikirim karena pengumuman masih berstatus Draft. Publikasikan terlebih dahulu.');
        }

        return redirect()->route('admin.announcements.index')->with('success', 'Pengumuman berhasil dibuat.');
    }

    /**
     * Menampilkan form untuk mengedit pengumuman.
     */
    public function edit(Announcement $announcement)
    {
        return view('admin.announcements.edit', compact('announcement'));
    }

    /**
     * Memperbarui pengumuman yang sudah ada di database.
     */
    public function update(Request $request, Announcement $announcement)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'banner' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'publish_now' => 'nullable|boolean',
        ]);

        $data = [
            'title' => $request->title,
            'content' => $request->content,
            'published_at' => $request->has('publish_now') ? ($announcement->published_at ?? now()) : null,
        ];

        if ($request->hasFile('banner')) {
            // Hapus banner lama jika ada
            if ($announcement->banner) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete($announcement->banner);
            }
            $data['banner'] = $request->file('banner')->store('announcements', 'public');
        }

        $announcement->update($data);

        if ($request->boolean('broadcast_whatsapp') && $announcement->published_at) {
            BroadcastAnnouncementWhatsAppJob::dispatch($announcement->id);
            return redirect()->route('admin.announcements.index')
                ->with('success', 'Pengumuman berhasil diperbarui dan broadcast WhatsApp ke orang tua telah dijadwalkan.');
        }

        if ($request->boolean('broadcast_whatsapp') && !$announcement->published_at) {
            return redirect()->route('admin.announcements.index')
                ->with('success', 'Pengumuman berhasil diperbarui sebagai Draft.')
                ->with('error', 'Broadcast WhatsApp belum dikirim karena pengumuman masih berstatus Draft. Publikasikan terlebih dahulu.');
        }

        return redirect()->route('admin.announcements.index')->with('success', 'Pengumuman berhasil diperbarui.');
    }

    /**
     * Mengirim broadcast pengumuman ke seluruh nomor WhatsApp orang tua yang valid.
     */
    public function broadcastWhatsApp(Announcement $announcement, WhatsAppNotificationService $waService)
    {
        if (!$announcement->published_at || $announcement->published_at->isFuture()) {
            return redirect()->back()->with('error', 'Pengumuman masih berstatus Draft. Publikasikan terlebih dahulu sebelum broadcast ke WhatsApp.');
        }

        $validCount = ParentModel::whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->get()
            ->filter(fn ($p) => $waService->isValidWhatsAppPhone($p->phone_number))
            ->count();

        if ($validCount === 0) {
            return redirect()->back()->with('error', 'Tidak ada orang tua dengan nomor WhatsApp valid yang ditemukan. Gunakan menu Import Excel No. WA atau minta orang tua memperbarui nomornya.');
        }

        BroadcastAnnouncementWhatsAppJob::dispatch($announcement->id);

        return redirect()->back()->with('success', "Broadcast WhatsApp untuk pengumuman \"{$announcement->title}\" telah dijadwalkan ke {$validCount} nomor orang tua valid.");
    }

    /**
     * Menghapus pengumuman dari database.
     */
    public function destroy(Announcement $announcement)
    {
        if ($announcement->banner) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($announcement->banner);
        }
        $announcement->delete();
        return redirect()->route('admin.announcements.index')->with('success', 'Pengumuman berhasil dihapus.');
    }
}
