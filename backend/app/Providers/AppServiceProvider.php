<?php

namespace App\Providers;

use App\Enums\RequestType;
use App\Models\ApprovalFlow;
use App\Models\Area;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Department;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Policies\ApprovalFlowPolicy;
use App\Policies\LeaveBalancePolicy;
use App\Policies\MasterDataPolicy;
use App\Policies\RequestPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::before(fn (mixed $user): ?bool => $user instanceof User && $user->is_active && $user->hasRole(User::ROLE_SUPERADMIN) ? true : null);

        foreach ([Area::class, Branch::class, Client::class, Department::class, Holiday::class, LeaveType::class, Position::class, Shift::class] as $masterDataModel) {
            Gate::policy($masterDataModel, MasterDataPolicy::class);
        }

        Relation::morphMap(RequestType::morphMap());

        foreach (RequestType::cases() as $requestType) {
            Gate::policy($requestType->modelClass(), RequestPolicy::class);
        }
        Gate::policy(ApprovalFlow::class, ApprovalFlowPolicy::class);
        Gate::policy(LeaveBalance::class, LeaveBalancePolicy::class);

        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(tenant('id').'|'.$request->input('nip').'|'.$request->ip())
            ->response(fn () => response()->json(['message' => 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.'], 429)));

        RateLimiter::for('attendance', fn (Request $request): Limit => Limit::perMinute(10)->by(tenant('id').'|'.$request->user()?->id));

        RateLimiter::for('requests', fn (Request $request): Limit => Limit::perMinute(20)->by(tenant('id').'|'.$request->user()?->id));
    }
}
