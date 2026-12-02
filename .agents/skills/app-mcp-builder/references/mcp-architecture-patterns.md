# Pola Arsitektur MCP untuk Aplikasi Web (Laravel / PHP)

Dokumen ini menjelaskan opsi arsitektur teknis saat menghubungkan aplikasi web ke AI Client (Antigravity, Claude, Cursor) menggunakan Model Context Protocol (MCP).

---

## 1. Perbandingan Pola Arsitektur

### Pola A: Dedicated Bridge Service (TypeScript / Node.js)
```
+------------------+         stdio         +--------------------+         HTTP/JSON        +----------------------+
| AI Client        | <===================> | MCP Bridge Server  | <======================> | Laravel Backend API  |
| (Claude/Antigv.) |   (JSON-RPC 2.0)      | (@modelcontext...  |   (Sanctum Bearer)       | (Routes, Controller, |
+------------------+                       +--------------------+                          |  Eloquent, DB)       |
                                                                                           +----------------------+
```
* **Kelebihan**:
  - Menggunakan SDK resmi `@modelcontextprotocol/sdk` dari Anthropic yang paling mutakhir dan terawat.
  - Memisahkan logika transport protokol MCP dari logika bisnis aplikasi.
  - Aman: Bridge berjalan sebagai proses lokal di komputer pengguna dan berbicara dengan backend melalui API internal yang terautentikasi (Laravel Sanctum).
  - Bisa digunakan baik saat Laravel berjalan di `localhost` (Laragon / Artisan Serve) maupun saat backend di-deploy di cloud/VPS remote.
* **Kapan Memilih Pola Ini**:
  - Pilihan **default dan paling direkomendasikan** untuk hampir semua aplikasi Laravel.

---

### Pola B: Native Artisan CLI Server (PHP Stdio)
```
+------------------+         stdio         +--------------------+
| AI Client        | <===================> | php artisan        | ===> Akses Database Langsung
| (Claude/Antigv.) |   (JSON-RPC 2.0)      | mcp:serve          |      via Eloquent ORM
+------------------+                       +--------------------+
```
* **Kelebihan**:
  - 100% PHP, tidak memerlukan runtime Node.js.
  - Tidak perlu membuat endpoint REST API terpisah; logika bisa langsung memanggil model Eloquent.
* **Kekurangan**:
  - Hanya dapat berjalan di mesin yang sama dengan kode dan database Laravel.
  - Ekosistem paket PHP untuk MCP masih berkembang dan belum memiliki SDK resmi bergaransi dari Anthropic.
* **Kapan Memilih Pola Ini**:
  - Jika lingkungan server atau pengembang sama sekali tidak mengizinkan instalasi Node.js/npm.

---

### Pola C: Remote Server-Sent Events (SSE) Endpoint
```
+------------------+          HTTP / SSE (Remote Network)       +----------------------+
| AI Client        | <========================================> | Laravel Server       |
| (Claude/Antigv.) |                                            | (Route: /mcp/sse)    |
+------------------+                                            +----------------------+
```
* **Kelebihan**:
  - Memungkinkan AI Client di laptop Anda mengakses aplikasi yang di-hosting di server cloud tanpa perlu membuka database ke publik.
* **Kekurangan**:
  - Membutuhkan manajemen koneksi streaming/long-polling yang stabil di PHP (misal dengan Laravel Octane / FrankenPHP / Swoole) agar tidak timeout.
* **Kapan Memilih Pola Ini**:
  - Untuk deployment SaaS terpusat di mana banyak pengguna AI mengakses server cloud yang sama.
