<?php

namespace App\Providers;

use App\Auth\ImedxUserProvider;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\BudgetRoleService;
use App\Services\UserManualService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(UserManualService::class, fn () => new UserManualService(
            config('manual.sections', []),
            resource_path('manual'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $isLocalHost = in_array(request()->getHost(), ['127.0.0.1', 'localhost', '::1'], true)
            || str_starts_with(request()->getHost(), '192.168.')
            || str_starts_with(request()->getHost(), '10.');
        $isCliServer = php_sapi_name() === 'cli-server';

        if ($isLocalHost || $isCliServer) {
            // When accessing via local dev server (e.g. php artisan serve), ensure URLs and assets stay on plain HTTP
            config(['app.asset_url' => null]);
        } elseif (str_starts_with((string) config('app.url'), 'https://') || app()->environment('production', 'uat')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        Auth::provider('imedx', function ($app, array $config) {
            return new ImedxUserProvider();
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->last_login = now()->format('Y-m-d H:i:s');
                $event->user->saveQuietly();
            }
        });

        View::composer('*', function ($view) {
            $request = request();
            $user = Auth::user();

            $isViewOnly = BudgetRoleService::isViewOnlyUser($request);
            $isExecutive = BudgetRoleService::isExecutiveViewOnlyUser($request);
            $isDistrict = BudgetRoleService::isDistrictViewOnlyUser($request);
            $isPrivileged = BudgetRoleService::isPrivilegedUser($request);

            $settings = SystemSetting::loadSetting();
            $currentYear = (int) date('Y');
            $isFrozenExempt = ! $isViewOnly && BudgetRoleService::isFrozenExemptUser($user, $request);
            $canMutateWhenFrozen = $isPrivileged || $isFrozenExempt || ! (bool) $settings->is_frozen;
            $isAuthWritable = Auth::check() && ! $isViewOnly;

            $canEditOwnDocuments = $isAuthWritable && $canMutateWhenFrozen;
            $canAddBudget = $isAuthWritable && $canMutateWhenFrozen;

            $view->with([
                'session_idle_timeout_seconds' => config('session.lifetime', 60) * 60,
                'system_frozen' => (int) $settings->is_frozen,
                'frozen_message' => $settings->frozen_message,
                'active_budget_year' => (int) $settings->active_budget_year,
                'is_privileged_user' => $isPrivileged,
                'is_frozen_exempt_user' => $isFrozenExempt,
                'is_executive_view_only' => $isExecutive,
                'is_district_view_only' => $isDistrict,
                'is_view_only' => $isViewOnly,
                'can_edit_own_documents' => $canEditOwnDocuments,
                'can_add_budget' => $canAddBudget,
                'can_access_dashboard' => BudgetRoleService::canAccessDashboard($request),
                'can_access_gl_actual_template' => BudgetRoleService::canAccessGlActualTemplate($request),
                'budget_year_options' => range($currentYear - 1, $currentYear + 4),
            ]);
        });

        // Navbar "คู่มือ" button: the manual, opened at the section for the current page.
        // Only the layout needs it, so it is worked out once per page rather than once per view.
        View::composer('layouts.app', function ($view) {
            $view->with('manual_url', $this->app->make(UserManualService::class)->urlFor(request()));
        });
    }
}
