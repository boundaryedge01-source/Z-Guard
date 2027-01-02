<?php

namespace App\Console\Commands;

use App\Domain\Audit\AuditLogger;
use App\Domain\Employees\EmployeeAccountService;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

#[Signature('zguard:akun-uji
    {tenant : Kode perusahaan yang berisi data contoh}
    {--nama= : Nama tamu}
    {--nip= : NIP untuk login aplikasi (sebagai satpam)}
    {--email= : Email untuk login web admin (sebagai Admin HR)}
    {--password= : Password kedua akun (minimal 12 karakter)}')]
#[Description('Buat akun uji untuk tamu/partner: aplikasi sebagai satpam dan web admin sebagai Admin HR')]
class DemoGuestAccountCommand extends Command
{
    /**
     * Pegawai contoh yang penempatannya (area, atasan, jabatan) disalin ke akun tamu.
     */
    private const TEMPLATE_NIP = 'A0225';

    public function handle(EmployeeAccountService $accounts, AuditLogger $audit): int
    {
        $tenant = Tenant::query()->find($this->argument('tenant'));
        if ($tenant === null) {
            $this->components->error("Perusahaan '{$this->argument('tenant')}' tidak ditemukan.");

            return self::FAILURE;
        }

        $input = [
            'nama' => (string) $this->option('nama'),
            'nip' => (string) $this->option('nip'),
            'email' => (string) $this->option('email'),
            'password' => (string) $this->option('password'),
        ];
        $validator = Validator::make($input, [
            'nama' => ['required', 'max:255'],
            'nip' => ['required', 'max:30', 'alpha_dash'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'min:12'],
        ]);
        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }

        try {
            $result = $tenant->run(function () use ($input, $accounts, $audit): array {
                $template = Employee::query()->where('nip', self::TEMPLATE_NIP)->first()
                    ?? throw new RuntimeException('Pegawai contoh '.self::TEMPLATE_NIP.' tidak ada: akun uji hanya untuk perusahaan peragaan.');

                $employee = Employee::query()->where('nip', $input['nip'])->first();
                $created = $employee === null;
                $employee ??= Employee::query()->create([
                    'nip' => $input['nip'],
                    'name' => $input['nama'],
                    'nickname' => $input['nama'],
                    'department_id' => $template->department_id,
                    'position_id' => $template->position_id,
                    'branch_id' => $template->branch_id,
                    'area_id' => $template->area_id,
                    'supervisor_id' => $template->supervisor_id,
                    'employment_status' => $template->employment_status,
                    'join_date' => now()->toDateString(),
                    'contract_start' => now()->toDateString(),
                    'contract_end' => now()->addYear()->toDateString(),
                ]);
                $appUser = $accounts->sync($employee, $input['password'])['user'];

                $webUser = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($input['email'])])->first();
                if ($webUser === null) {
                    $created = true;
                    $webUser = User::query()->create([
                        'name' => $input['nama'],
                        'email' => $input['email'],
                        'password' => $input['password'],
                        'is_active' => true,
                    ]);
                    $webUser->assignRole(User::ROLE_ADMIN_HR);
                }

                $changed = 0;
                foreach ([$appUser, $webUser] as $user) {
                    if (Hash::check($input['password'], $user->password)) {
                        continue;
                    }
                    $user->forceFill(['password' => $input['password']])->save();
                    $user->tokens()->delete();
                    $audit->record('user.password_reset', $user, ['by' => 'console', 'reason' => 'akun uji']);
                    $changed++;
                }

                return ['created' => $created, 'changed' => $changed];
            });
        } catch (RuntimeException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Akun uji %s: %s, %d password diganti.',
            $input['nama'],
            $result['created'] ? 'dibuat' : 'sudah ada',
            $result['changed'],
        ));

        return self::SUCCESS;
    }
}
