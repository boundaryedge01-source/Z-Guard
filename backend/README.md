# Z-Guard — Backend

Laravel 13 + Filament 5. Cara menjalankan, akun demo, dan daftar endpoint ada di [README utama](../README.md).

- Logika absensi: `app/Domain/Attendance/`
- API: `routes/api.php`, `app/Http/Controllers/Api/V1/`
- Web admin: `app/Filament/`
- Hak akses: `database/seeders/RoleSeeder.php` + `app/Policies/`
- Multi-tenant (database per perusahaan): `app/Providers/TenancyServiceProvider.php`, `config/tenancy.php`,
  migrasi tenant di `database/migrations/tenant/`, migrasi pusat di `database/migrations/`
- Panel pemilik SaaS: `app/Filament/Owner/`, pendaftaran perusahaan: `app/Domain/Tenancy/TenantProvisioner.php`
- Deploy: `Dockerfile`, `compose.production.yaml`, `docker/` — panduan di [`docs/Deploy_VPS.md`](../docs/Deploy_VPS.md)
