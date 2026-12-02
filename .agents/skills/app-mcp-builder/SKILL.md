---
name: app-mcp-builder
description: Panduan dan workflow pembuatan antarmuka Model Context Protocol (MCP) untuk aplikasi web (khususnya Laravel, Node.js, dan fullstack app) agar dapat diakses dan dioperasikan secara aman oleh asisten AI seperti Antigravity, Claude Desktop, Cursor, dan AI clients lainnya. Aktifkan skill ini ketika pengguna meminta membuat MCP server, menghubungkan aplikasi ke AI, merancang tools/resources MCP, atau mengonfigurasi integrasi AI ke database/API aplikasi.
---

# App MCP Builder Skill

Panduan terstruktur untuk merancang, mengimplementasikan, mengamankan, dan memverifikasi **MCP (Model Context Protocol) Server** pada aplikasi perangkat lunak (khususnya ekosistem Laravel dan fullstack web application).

---

## 1. Filosofi & Prinsip Utama MCP untuk Aplikasi

1. **AI as an Operator, not Database Root**:
   AI tidak boleh diberikan akses sembarangan untuk mengeksekusi SQL mentah (*raw query*) atau memodifikasi database secara bebas. Interaksi wajib melalui **Tools** dan **Resources** terdefinisi dengan validasi ketat.
2. **Reuse Existing Business Logic & Auth**:
   Manfaatkan lapisan servis, controller, dan middleware otentikasi yang sudah ada (misal: Laravel Sanctum, Form Requests, Policies, dan Eloquent).
3. **Pemisahan Jelas Read vs Write**:
   - Operasi *Read* (kueri, pencarian, ringkasan data, laporan) dapat dieksekusi langsung oleh AI.
   - Operasi *Write / Mutasi* (penyetujuan izin, pengubahan data presensi, pembuatan transaksi, pembatalan) harus memerlukan konfirmasi eksplisit (*Human-in-the-Loop*) atau parameter proteksi ketat.
4. **Resilience & Self-Descriptive**:
   Setiap tool harus memiliki deskripsi parameter yang sangat jelas (*self-documenting JSON Schema*), pesan error yang informatif, dan output JSON yang mudah dipahami oleh LLM.

---

## 2. Siklus Kerja Pembuatan MCP (5-Stage Lifecycle)

```
[TAHAP 1: DISCOVERY] -> [TAHAP 2: ARSITEKTUR] -> [TAHAP 3: TOOL DESIGN] -> [TAHAP 4: IMPLEMENTASI] -> [TAHAP 5: VERIFIKASI]
```

### Tahap 1: Analisis Domain & Discovery
Sebelum membuat baris kode apa pun:
1. **Inspeksi Model & Entity**:
   - Periksa folder `app/Models` (atau entitas database).
   - Identifikasi entitas inti (misal pada aplikasi absensi: `Attendance`, `Student`, `Teacher`, `LeaveRequest`, `SchoolClass`).
2. **Inspeksi Route & API yang Sudah Ada**:
   - Periksa `routes/api.php` dan `routes/web.php`.
   - Cek apakah sistem otentikasi API (seperti Sanctum/Passport) sudah tersedia atau perlu dibuatkan Personal Access Token khusus untuk AI.
3. **Klasifikasi Kebutuhan Pengguna**:
   - Apa pertanyaan paling sering yang ingin ditanyakan ke AI? (Misal: "Siapa yang alfa hari ini?", "Rekap presensi bulan ini").
   - Aksi apa yang ingin dieksekusi melalui AI? (Misal: "Setujui izin sakit siswa A").

---

### Tahap 2: Pemilihan Pola Arsitektur

Pilih salah satu dari 2 pola arsitektur berikut berdasarkan kebutuhan lingkungan:

| Kriteria | Pola A: MCP Server Bridge (Node.js/TS ke Laravel API) | Pola B: Native Artisan CLI MCP (PHP Stdio) |
| :--- | :--- | :--- |
| **Implementasi** | Service bridge kecil (`mcp-bridge/`) dengan `@modelcontextprotocol/sdk` memanggil API Laravel. | Command Artisan (`php artisan mcp:serve`) mengeksekusi Eloquent langsung via CLI Stdio. |
| **Kematangan SDK** | **Sangat Tinggi** (SDK resmi TypeScript paling stabil & didukung penuh Anthropic). | **Sedang** (Memakai pustaka PHP komunitas atau wrapper JSON-RPC stdio custom). |
| **Keamanan** | Melewati middleware, rate limiter, dan Sanctum token milik Laravel. | Langsung mengakses database/model dalam konteks lokal mesin. |
| **Rekomendasi** | **Rekomendasi Utama** untuk produksi & kemudahan integrasi dengan Claude/Antigravity. | Pilihan alternatif jika ingin 100% PHP tanpa runtime Node.js. |

---

### Tahap 3: Perancangan Kontrak & Skema Tool (Tool Contracts)

Setiap tool yang diekspos ke AI wajib mengikuti konvensi:
1. **Nama Tool**: `snake_case`, diawali kata kerja (contoh: `get_daily_attendance`, `search_students`, `approve_leave_request`).
2. **Deskripsi**: Menjelaskan fungsi tool, kapan digunakan, dan batasan konteksnya.
3. **Input Schema**: Menggunakan format standar JSON Schema dengan tipe data eksplisit, default value, dan daftar parameter wajib (`required`).

#### Contoh Standar Definisi Tool (JSON Schema):
```json
{
  "name": "get_daily_attendance",
  "description": "Mengambil rekap kehadiran siswa pada tanggal tertentu. Dapat difilter berdasarkan nama kelas.",
  "inputSchema": {
    "type": "object",
    "properties": {
      "date": {
        "type": "string",
        "description": "Tanggal presensi format YYYY-MM-DD. Jika kosong, default adalah hari ini."
      },
      "class_id": {
        "type": "integer",
        "description": "ID kelas spesifik untuk memfilter siswa (opsional)."
      },
      "status": {
        "type": "string",
        "enum": ["all", "present", "late", "permit", "sick", "absent"],
        "description": "Filter status kehadiran (opsional, default: all)."
      }
    },
    "required": []
  }
}
```

---

### Tahap 4: Implementasi & Protokol Keamanan

#### 4.1 Standarisasi Endpoint API Backend (Laravel)
Buat controller API terdedikasi (misal: `App\Http\Controllers\Api\McpController`):
* Gunakan otentikasi Sanctum token dengan kemampuan scope/ability khusus (`abilities: ['mcp:read', 'mcp:write']`).
* Validasi input menggunakan `FormRequest` atau `$request->validate([...])`.
* Kembalikan respons dalam format konsisten:
  ```json
  {
    "success": true,
    "data": [...],
    "summary": "Ringkasan manusia untuk AI (misal: Ditemukan 3 siswa alfa dari 32 siswa)",
    "meta": { "total": 32, "absent_count": 3 }
  }
  ```

#### 4.2 Pembuatan Bridge Server MCP (Jika Memilih Pola A)
* Letakkan bridge di direktori terisolasi (misal: `mcp-bridge/` atau `.agents/mcp-server/`).
* Menggunakan paket `@modelcontextprotocol/sdk`.
* Simpan URL API dan Token Sanctum di file konfigurasi lokal (`.env` milik bridge atau argumen environment), jangan *hardcode* token ke dalam repositori.

#### 4.3 Proteksi Data Sensitif (Data Sanitization)
* Sembunyikan atribut sensitif model: `password`, `remember_token`, token otentikasi, nomor rekening/gaji rahasia, atau data pribadi yang tidak relevan dengan tugas AI.
* Gunakan Eloquent API Resources (`JsonResource`) untuk mengontrol persis kolom apa saja yang dikirim ke AI.

---

### Tahap 5: Konfigurasi AI Client (Antigravity & Claude Desktop)

Daftarkan server MCP pada file konfigurasi client AI:

#### 1. Untuk Claude Desktop (`%APPDATA%\Claude\claude_desktop_config.json` di Windows):
```json
{
  "mcpServers": {
    "aplikasi-absensi": {
      "command": "node",
      "args": ["d:/laragon/www/siasek/aplikasi-absensi/mcp-bridge/dist/index.js"],
      "env": {
        "APP_API_URL": "http://127.0.0.1:8000/api/mcp",
        "APP_API_TOKEN": "your-sanctum-token-here"
      }
    }
  }
}
```

#### 2. Untuk Antigravity / Cursor (`.gemini/antigravity/mcp_config.json` atau workspace config):
```json
{
  "mcpServers": {
    "aplikasi-absensi": {
      "command": "node",
      "args": ["d:/laragon/www/siasek/aplikasi-absensi/mcp-bridge/dist/index.js"],
      "env": {
        "APP_API_URL": "http://127.0.0.1:8000/api/mcp",
        "APP_API_TOKEN": "your-sanctum-token-here"
      }
    }
  }
}
```

---

## 3. Prosedur Audit & Pengujian (Quality Gates)

Sebelum menyatakan integrasi MCP siap digunakan:

1. **Syntax & Protocol Test**:
   Jalankan MCP Inspector untuk memverifikasi handshake protokol:
   ```bash
   npx @modelcontextprotocol/inspector node mcp-bridge/dist/index.js
   ```
2. **Schema Validation**:
   Pastikan setiap tool dapat dipanggil tanpa parameter (jika opsional) dan mengembalikan respons valid tanpa PHP error 500.
3. **Auth Failure Test**:
   Uji ketika token salah atau expired; pastikan server MCP mengembalikan pesan error yang ramah dan tidak mengalami *crash/hang*.
4. **Boundary Verification**:
   Pastikan tool mutasi (write) menolak input yang tidak valid dan mencatat audit trail (misal: user_id pembuat perubahan tercatat).

---

## 4. Checklist Kesiapan Integrasi

- [ ] Route internal API telah terpasang dan dilindungi token otentikasi.
- [ ] Tool definitions memiliki skema JSON dan deskripsi jelas untuk setiap parameter.
- [ ] Output respon menyertakan data terstruktur + pesan ringkasan teks.
- [ ] Data sensitif (hash password, credentials) telah dieliminasi dari output.
- [ ] Server MCP berjalan normal melalui protokol `stdio`.
- [ ] Konfigurasi `mcpServers` telah diuji di Claude Desktop / Antigravity.
