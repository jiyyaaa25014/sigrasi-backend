# SIGRASI Backend

Backend API aplikasi SIGRASI PT Tirta Asasta Depok, dibangun dengan Laravel dan PostgreSQL.

## Kebutuhan

- PHP dan ekstensi PostgreSQL yang didukung versi Laravel pada proyek ini
- Composer
- PostgreSQL
- Node.js dan npm untuk aset frontend yang dikelola proyek

## Instalasi

1. Salin `.env.example` menjadi `.env`, lalu isi konfigurasi database lokal.
2. Pasang dependensi dan siapkan aplikasi:

   ```bash
   composer install
   php artisan key:generate
   php artisan migrate --seed
   ```

3. Jika perlu membangun aset proyek:

   ```bash
   npm install
   npm run build
   ```

Akun uji coba tersedia di `database/seeders/DatabaseSeeder.php`.

## Menjalankan server

```bash
php artisan serve --port=8001
```
