# Contoh Definisi Tools MCP untuk Aplikasi Presensi & Sekolah

Berikut adalah kumpulan contoh definisi tool (*tool definitions*) dalam skema JSON yang dapat langsung diadaptasi untuk aplikasi manajemen presensi sekolah (`aplikasi-absensi` / SIASEK).

---

## 1. Tool: Rekap Presensi Harian (`get_daily_attendance_summary`)

```json
{
  "name": "get_daily_attendance_summary",
  "description": "Mengambil rekap total kehadiran siswa (hadir, telat, sakit, izin, alfa) pada tanggal tertentu untuk seluruh sekolah atau kelas spesifik.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "date": {
        "type": "string",
        "description": "Tanggal rekap dalam format YYYY-MM-DD. Kosongkan untuk hari ini."
      },
      "class_id": {
        "type": "integer",
        "description": "ID kelas spesifik (opsional)."
      }
    },
    "required": []
  }
}
```

---

## 2. Tool: Pencarian Siswa Tidak Hadir / Alfa (`list_absent_students`)

```json
{
  "name": "list_absent_students",
  "description": "Menampilkan daftar siswa yang berstatus Alfa (tanpa keterangan) atau Izin/Sakit pada tanggal tertentu lengkap dengan kelas dan nomor kontak orang tua.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "date": {
        "type": "string",
        "description": "Tanggal pencarian YYYY-MM-DD (default: hari ini)."
      },
      "status": {
        "type": "string",
        "enum": ["alfa", "sakit", "izin", "semua_tidak_hadir"],
        "description": "Status ketidakhadiran yang ingin difilter."
      },
      "class_name": {
        "type": "string",
        "description": "Nama kelas (misal: '10-A', '7B') untuk membatasi pencarian."
      }
    },
    "required": ["status"]
  }
}
```

---

## 3. Tool: Cek Pengajuan Izin Menunggu Persetujuan (`get_pending_leave_requests`)

```json
{
  "name": "get_pending_leave_requests",
  "description": "Menampilkan daftar pengajuan izin atau dispensasi (siswa atau guru) yang masih berstatus pending dan butuh tindakan.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "type": {
        "type": "string",
        "enum": ["student", "teacher", "all"],
        "description": "Kategori pemohon izin (default: all)."
      },
      "limit": {
        "type": "integer",
        "description": "Batas jumlah data yang ditampilkan (default: 10)."
      }
    },
    "required": []
  }
}
```

---

## 4. Tool: Persetujuan / Penolakan Izin (`update_leave_request_status`)

> [!WARNING]
> Tool ini bertipe mutasi (*write*). Pastikan AI mengonfirmasi tindakan ini kepada pengguna sebelum memanggil tool.

```json
{
  "name": "update_leave_request_status",
  "description": "Menyetujui (approve) atau menolak (reject) pengajuan izin siswa atau guru. Wajib konfirmasi pengguna sebelum dieksekusi.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "request_id": {
        "type": "integer",
        "description": "ID data pengajuan izin (LeaveRequest / StudentPermit)."
      },
      "action": {
        "type": "string",
        "enum": ["approve", "reject"],
        "description": "Tindakan persetujuan: 'approve' untuk setuju, 'reject' untuk tolak."
      },
      "note": {
        "type": "string",
        "description": "Catatan atau alasan dari pihak yang memverifikasi."
      }
    },
    "required": ["request_id", "action"]
  }
}
```

---

## 5. Tool: Rekap Jurnal Mengajar Guru (`get_teacher_journal_summary`)

```json
{
  "name": "get_teacher_journal_summary",
  "description": "Melihat ringkasan topik pengajaran dan jurnal harian guru pada minggu atau tanggal tertentu.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "teacher_id": {
        "type": "integer",
        "description": "ID Guru (opsional)."
      },
      "start_date": {
        "type": "string",
        "description": "Tanggal awal YYYY-MM-DD."
      },
      "end_date": {
        "type": "string",
        "description": "Tanggal akhir YYYY-MM-DD."
      }
    },
    "required": ["start_date", "end_date"]
  }
}
```
