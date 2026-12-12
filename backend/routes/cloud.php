<?php

use App\Http\Controllers\Cloud\CloudBranchController;
use App\Http\Controllers\Cloud\CloudCompanyController;
use App\Http\Controllers\Cloud\CloudCompanyOverviewController;
use App\Http\Controllers\Cloud\CloudCompanyProfileController;
use App\Http\Controllers\Cloud\CloudIdentityController;
use App\Http\Controllers\Cloud\CloudLicenseExceptionController;
use App\Http\Controllers\Cloud\CloudPlanController;
use App\Http\Controllers\Cloud\CloudSubscriptionController;
use App\Http\Middleware\CloudRequestForgery;
use App\Http\Middleware\ConfigureCloudSession;
use App\Http\Middleware\RequireCloudUser;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1/cloud')->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])->middleware([ConfigureCloudSession::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, CloudRequestForgery::class])->group(function () {
    Route::get('csrf', fn () => response()->noContent());
    Route::post('login', [CloudIdentityController::class, 'login'])->middleware('throttle:cloud-login');
    Route::middleware(RequireCloudUser::class)->group(function () {
        Route::get('plans/modules', [CloudPlanController::class, 'modules'])->middleware(RequireCloudUser::class.':cloud.plans.view');
        Route::get('plans', [CloudPlanController::class, 'index'])->middleware(RequireCloudUser::class.':cloud.plans.view');
        Route::get('plans/{plan}/versions', [CloudPlanController::class, 'versions'])->whereNumber('plan')->middleware(RequireCloudUser::class.':cloud.plans.view');
        Route::post('plans', [CloudPlanController::class, 'store'])->middleware(RequireCloudUser::class.':cloud.plans.manage');
        Route::post('plans/{plan}/state', [CloudPlanController::class, 'state'])->whereNumber('plan')->middleware(RequireCloudUser::class.':cloud.plans.publish');
        Route::put('plans/{plan}', [CloudPlanController::class, 'update'])->whereNumber('plan')->middleware(RequireCloudUser::class.':cloud.plans.manage');
        Route::get('me', [CloudIdentityController::class, 'me']);
        Route::post('companies', [CloudCompanyController::class, 'store'])->middleware(RequireCloudUser::class.':cloud.companies.manage');
        Route::get('companies', [CloudCompanyController::class, 'index'])->middleware(RequireCloudUser::class.':cloud.companies.view');
        Route::put('companies/{company}/profile', [CloudCompanyProfileController::class, 'update'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.companies.manage');
        Route::post('companies/{company}/access', [CloudCompanyController::class, 'access'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.companies.access');
        Route::get('companies/{company}/history', [CloudCompanyController::class, 'history'])->whereNumber('company')->middleware([RequireCloudUser::class.':cloud.companies.view', RequireCloudUser::class.':cloud.audit.view']);
        Route::patch('companies/{company}', [CloudCompanyController::class, 'update'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.companies.manage');
        Route::post('companies/{company}/branches', [CloudBranchController::class, 'store'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.branches.manage');
        Route::post('companies/{company}/branches/{cloudBranch}/state', [CloudBranchController::class, 'state'])->whereNumber('company')->whereNumber('cloudBranch')->middleware(RequireCloudUser::class.':cloud.branches.manage');
        Route::patch('companies/{company}/branches/{cloudBranch}', [CloudBranchController::class, 'update'])->whereNumber('company')->whereNumber('cloudBranch')->middleware(RequireCloudUser::class.':cloud.branches.manage');
        Route::post('companies/{company}/subscription/graces', [CloudSubscriptionController::class, 'grantGrace'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::get('companies/{company}/subscription/graces', [CloudSubscriptionController::class, 'graces'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::post('companies/{company}/subscription/state', [CloudSubscriptionController::class, 'state'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::get('companies/{company}/subscription/transitions', [CloudSubscriptionController::class, 'transitions'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::get('companies/{company}/license/exceptions', [CloudLicenseExceptionController::class, 'index'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::post('companies/{company}/license/exceptions', [CloudLicenseExceptionController::class, 'store'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::get('companies/{company}/license', [CloudSubscriptionController::class, 'license'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::get('companies/{company}/subscription/history', [CloudSubscriptionController::class, 'history'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::get('companies/{company}/subscription', [CloudSubscriptionController::class, 'show'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.view');
        Route::post('companies/{company}/subscription/change-plan', [CloudSubscriptionController::class, 'changePlan'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::post('companies/{company}/subscription/renew', [CloudSubscriptionController::class, 'renew'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::post('companies/{company}/subscription', [CloudSubscriptionController::class, 'store'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.subscriptions.manage');
        Route::get('companies/{company}/overview', CloudCompanyOverviewController::class)->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.companies.activity');
        Route::get('companies/{company}', [CloudCompanyController::class, 'show'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.companies.view');
        Route::post('logout', [CloudIdentityController::class, 'logout']);
        Route::get('sessions', [CloudIdentityController::class, 'sessions'])->middleware(RequireCloudUser::class.':cloud.sessions.view');
        Route::delete('sessions', [CloudIdentityController::class, 'revoke'])->middleware(RequireCloudUser::class.':cloud.sessions.revoke');
        Route::get('audit', [CloudIdentityController::class, 'auditLog'])->middleware(RequireCloudUser::class.':cloud.audit.view');
    });
});
