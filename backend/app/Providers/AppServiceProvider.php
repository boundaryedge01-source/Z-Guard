<?php

namespace App\Providers;

use App\Domain\Audit\AuditableObserver;
use App\Domain\Audit\AuditLogger;
use App\Domain\Audit\AuthEventSubscriber;
use App\Enums\RequestType;
use App\Models\Account;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\Client;
use App\Models\CostCenter;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePayrollProfile;
use App\Models\EmployeeSalaryItem;
use App\Models\Expenditure;
use App\Models\ExpenditureCategory;
use App\Models\FiscalPeriod;
use App\Models\Holiday;
use App\Models\Journal;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\OpeningBalance;
use App\Models\Owner;
use App\Models\PatrolCheckpoint;
use App\Models\PatrolRound;
use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use App\Models\PayrollRateSet;
use App\Models\Payslip;
use App\Models\Position;
use App\Models\PositionSalaryItem;
use App\Models\PostReport;
use App\Models\SalaryComponent;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\TerRate;
use App\Models\User;
use App\Policies\ApprovalFlowPolicy;
use App\Policies\AssetPolicy;
use App\Policies\ExpenditurePolicy;
use App\Policies\FinancePolicy;
use App\Policies\JournalPolicy;
use App\Policies\LeaveBalancePolicy;
use App\Policies\MasterDataPolicy;
use App\Policies\PatrolPolicy;
use App\Policies\PatrolRoundPolicy;
use App\Policies\PayrollPeriodPolicy;
use App\Policies\PayrollPolicy;
use App\Policies\PostReportPolicy;
use App\Policies\RequestPolicy;
use App\Support\Crypto\BlindIndex;
use App\Support\Crypto\DataEncrypter;
use App\Support\Crypto\KeyRing;
use App\Support\Storage\SupabaseDisk;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(KeyRing::class);
        $this->app->singleton(DataEncrypter::class);
        $this->app->singleton(BlindIndex::class);
        $this->app->singleton(AuditLogger::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Penyimpanan S3-compatible (Supabase). Nama driver lain dari "s3": lihat config/filesystems.php.
        Storage::extend('supabase', function ($app, array $config): SupabaseDisk {
            $s3 = Storage::createS3Driver($config);

            return new SupabaseDisk($s3->getDriver(), $s3->getAdapter(), $s3->getConfig(), $s3->getClient());
        });

        // Tabel kosong memakai ikon kotak masuk, bukan tanda silang bawaan yang terbaca seperti pesan error.
        Table::configureUsing(fn (Table $table): Table => $table->emptyStateIcon(Heroicon::OutlinedInbox));

        // Cast "encrypted" Eloquent memakai kunci data per perusahaan (bukan APP_KEY).
        Model::encryptUsing($this->app->make(DataEncrypter::class));

        Gate::before(fn (mixed $user): ?bool => $user instanceof User && $user->is_active && $user->hasRole(User::ROLE_SUPERADMIN) ? true : null);

        foreach ([Area::class, Branch::class, Client::class, Department::class, Holiday::class, LeaveType::class, Position::class, Shift::class] as $masterDataModel) {
            Gate::policy($masterDataModel, MasterDataPolicy::class);
        }

        Relation::morphMap(RequestType::morphMap());

        foreach (RequestType::cases() as $requestType) {
            Gate::policy($requestType->modelClass(), RequestPolicy::class);
        }
        Gate::policy(Journal::class, JournalPolicy::class);
        Gate::policy(Expenditure::class, ExpenditurePolicy::class);
        foreach ([Account::class, FiscalPeriod::class, CostCenter::class, OpeningBalance::class] as $financeModel) {
            Gate::policy($financeModel, FinancePolicy::class);
        }
        foreach ([Asset::class, AssetCategory::class, ExpenditureCategory::class, Budget::class] as $assetModel) {
            Gate::policy($assetModel, AssetPolicy::class);
        }
        Gate::policy(ApprovalFlow::class, ApprovalFlowPolicy::class);
        Gate::policy(PatrolCheckpoint::class, PatrolPolicy::class);
        Gate::policy(PatrolRound::class, PatrolRoundPolicy::class);
        Gate::policy(PostReport::class, PostReportPolicy::class);
        foreach ([SalaryComponent::class, PayrollRateSet::class, TerRate::class, Payslip::class, PayrollAdjustment::class] as $payrollModel) {
            Gate::policy($payrollModel, PayrollPolicy::class);
        }
        Gate::policy(PayrollPeriod::class, PayrollPeriodPolicy::class);
        Gate::policy(LeaveBalance::class, LeaveBalancePolicy::class);

        // Login API: 5/menit per NIP+IP, 20/jam per NIP dari IP mana pun (tebak password terdistribusi),
        // dan 60/menit per IP untuk semua NIP (mencoba banyak NIP dari satu tempat).
        RateLimiter::for('login', function (Request $request): array {
            $nip = mb_strtolower((string) $request->input('nip'));
            $tooMany = fn (string $wait) => fn () => response()->json(['message' => "Terlalu banyak percobaan login. Coba lagi dalam {$wait}."], 429);

            return [
                Limit::perMinute(5)->by('login:nip-ip|'.tenant('id').'|'.$nip.'|'.$request->ip())->response($tooMany('1 menit')),
                Limit::perHour(20)->by('login:nip|'.tenant('id').'|'.$nip)->response($tooMany('1 jam')),
                Limit::perMinute(60)->by('login:ip|'.tenant('id').'|'.$request->ip())->response($tooMany('1 menit')),
            ];
        });

        // Batas umum semua endpoint API yang butuh login.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(120)->by('api|'.tenant('id').'|'.($request->user()?->id ?? $request->ip())));

        // Unggah file (foto profil).
        RateLimiter::for('uploads', fn (Request $request): Limit => Limit::perMinute(10)->by('uploads|'.tenant('id').'|'.$request->user()?->id));

        $this->registerAuditTrail();

        RateLimiter::for('attendance', fn (Request $request): Limit => Limit::perMinute(10)->by(tenant('id').'|'.$request->user()?->id));

        RateLimiter::for('requests', fn (Request $request): Limit => Limit::perMinute(20)->by(tenant('id').'|'.$request->user()?->id));

        RateLimiter::for('downloads', fn (Request $request): Limit => Limit::perMinute(30)->by(tenant('id').'|'.$request->user()?->id));
    }

    /**
     * Log audit berantai: login panel, perubahan data penting, dan perubahan role.
     */
    private function registerAuditTrail(): void
    {
        Event::subscribe(AuthEventSubscriber::class);

        $audited = [
            Employee::class, User::class, ApprovalFlow::class, ApprovalFlowStep::class, LeaveBalance::class, Setting::class,
            Area::class, Branch::class, Client::class, Department::class, Holiday::class, LeaveType::class, Position::class, Shift::class,
            Tenant::class, Owner::class,
            // Penggajian: hanya nama kolom yang berubah dicatat, nominal tidak pernah masuk log.
            SalaryComponent::class, PositionSalaryItem::class, EmployeeSalaryItem::class, EmployeePayrollProfile::class,
            PayrollRateSet::class, TerRate::class,
            // Keuangan & aset: perubahan master pembukuan dan aset ikut tercatat (tanpa nominal).
            Account::class, FiscalPeriod::class, CostCenter::class, AssetCategory::class, ExpenditureCategory::class,
            Budget::class, Asset::class,
        ];
        foreach ($audited as $model) {
            $model::observe(AuditableObserver::class);
        }

        $roleNames = fn (mixed $rolesOrIds): array => collect(is_iterable($rolesOrIds) ? $rolesOrIds : [$rolesOrIds])
            ->map(fn (mixed $role): ?string => $role instanceof Role ? $role->name : Role::query()->find($role)?->name)
            ->filter()->values()->all();

        Event::listen(RoleAttachedEvent::class, fn (RoleAttachedEvent $event) => $this->app->make(AuditLogger::class)
            ->record('user.roles_attached', $event->model, ['roles' => $roleNames($event->rolesOrIds)]));
        Event::listen(RoleDetachedEvent::class, fn (RoleDetachedEvent $event) => $this->app->make(AuditLogger::class)
            ->record('user.roles_detached', $event->model, ['roles' => $roleNames($event->rolesOrIds)]));
    }
}
