<?php

use App\Http\Controllers\Cloud\CloudBillingController;
use App\Http\Controllers\Cloud\CloudBranchController;
use App\Http\Controllers\Cloud\CloudCompanyController;
use App\Http\Controllers\Cloud\CloudCompanyOverviewController;
use App\Http\Controllers\Cloud\CloudCompanyProfileController;
use App\Http\Controllers\Cloud\CloudDashboardController;
use App\Http\Controllers\Cloud\CloudDashboardPortfolioController;
use App\Http\Controllers\Cloud\CloudIdentityController;
use App\Http\Controllers\Cloud\CloudLicenseExceptionController;
use App\Http\Controllers\Cloud\CloudMfaController;
use App\Http\Controllers\Cloud\CloudOfflineController;
use App\Http\Controllers\Cloud\CloudPlanController;
use App\Http\Controllers\Cloud\CloudSubscriptionController;
use App\Http\Controllers\Cloud\CommercialLeadController;
use App\Http\Controllers\Cloud\CommercialWebsiteController;
use App\Http\Controllers\SupportAuthorizationController;
use App\Http\Controllers\SupportController;
use App\Http\Middleware\CloudRequestForgery;
use App\Http\Middleware\ConfigureCloudSession;
use App\Http\Middleware\RequireCloudUser;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

Route::prefix('v1/cloud')->withoutMiddleware([EnsureFrontendRequestsAreStateful::class])->middleware([ConfigureCloudSession::class, EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, CloudRequestForgery::class])->group(function () {
    Route::get('csrf', function (Request $request) {
        // Expired anonymous sessions may be collected between read and save.
        // Use a fresh ID so the database handler inserts the CSRF session reliably.
        if (! Auth::guard('cloud')->check()) {
            $request->session()->migrate(true);
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    });
    Route::post('login', [CloudIdentityController::class, 'login'])->middleware('throttle:cloud-login');
    Route::post('mfa/challenge', [CloudIdentityController::class, 'challenge'])->middleware('throttle:6,1');
    Route::middleware(RequireCloudUser::class)->group(function () {
        Route::get('offline/keys', [CloudOfflineController::class, 'keys'])->middleware(RequireCloudUser::class.':cloud.offline.view');
        Route::post('offline/keys/{action}', [CloudOfflineController::class, 'keyAction'])->whereIn('action', ['bootstrap', 'rotate', 'revoke'])->middleware([RequireCloudUser::class.':cloud.offline.keys.manage', 'throttle:6,1']);
        Route::get('companies/{company}/offline', [CloudOfflineController::class, 'index'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.offline.view');
        Route::get('companies/{company}/offline/{installation}/history', [CloudOfflineController::class, 'history'])->whereNumber('company')->whereUuid('installation')->middleware(RequireCloudUser::class.':cloud.offline.view');
        Route::get('companies/{company}/offline/{installation}/manifests/{revision}', [CloudOfflineController::class, 'manifest'])->whereNumber(['company', 'revision'])->whereUuid('installation')->middleware(RequireCloudUser::class.':cloud.offline.view');
        Route::post('companies/{company}/offline/actions/{action}', [CloudOfflineController::class, 'action'])->whereNumber('company')->whereIn('action', ['policy.configure', 'installation.register', 'allocation.configure', 'manifest.issue', 'manifest.revoke', 'revocation.receive', 'allocation.release', 'enrollment.prepare', 'enrollment.confirm'])->middleware([RequireCloudUser::class.':cloud.offline.manage', 'throttle:30,1']);
        Route::get('support/tickets', [SupportController::class, 'cloudIndex'])->middleware(RequireCloudUser::class.':cloud.support.view');
        Route::get('support/tickets/{ticket}/authorizations', [SupportAuthorizationController::class, 'cloudIndex'])->whereNumber('ticket')->middleware(RequireCloudUser::class.':cloud.support.view');
        Route::get('support/tickets/{ticket}/authorizations/{authorization}/diagnostics', [SupportAuthorizationController::class, 'diagnostics'])->whereNumber(['ticket', 'authorization'])->middleware([RequireCloudUser::class.':cloud.support.manage', 'throttle:15,1']);
        Route::get('support/notices', [SupportController::class, 'cloudNotices'])->middleware(RequireCloudUser::class.':cloud.support.view');
        Route::post('support/tickets/{ticket}/read', [SupportController::class, 'cloudRead'])->whereNumber('ticket')->middleware([RequireCloudUser::class.':cloud.support.view', 'throttle:60,1']);
        Route::get('support/tickets/{ticket}/attachments/{attachment}', [SupportController::class, 'cloudAttachment'])->whereNumber(['ticket', 'attachment'])->middleware([RequireCloudUser::class.':cloud.support.view', 'throttle:30,1']);
        Route::get('support/tickets/{ticket}', [SupportController::class, 'cloudShow'])->whereNumber('ticket')->middleware(RequireCloudUser::class.':cloud.support.view');
        Route::post('support/tickets/{ticket}', [SupportController::class, 'cloudUpdate'])->whereNumber('ticket')->middleware([RequireCloudUser::class.':cloud.support.manage', 'throttle:30,1']);
        Route::get('dashboard/portfolio', CloudDashboardPortfolioController::class)->middleware([RequireCloudUser::class.':cloud.dashboard.view', RequireCloudUser::class.':cloud.companies.activity', RequireCloudUser::class.':cloud.subscriptions.view']);
        Route::get('dashboard/financial', CloudDashboardController::class)->middleware([RequireCloudUser::class.':cloud.dashboard.view', RequireCloudUser::class.':cloud.billing.view']);
        Route::get('website', [CommercialWebsiteController::class, 'show'])->middleware(RequireCloudUser::class.':cloud.website.view');
        Route::get('website/history', [CommercialWebsiteController::class, 'history'])->middleware(RequireCloudUser::class.':cloud.website.view');
        Route::get('website/preview', [CommercialWebsiteController::class, 'preview'])->middleware(RequireCloudUser::class.':cloud.website.view');
        Route::post('website', [CommercialWebsiteController::class, 'save'])->middleware([RequireCloudUser::class.':cloud.website.edit', 'throttle:30,1']);
        Route::get('leads', [CommercialLeadController::class, 'index'])->middleware(RequireCloudUser::class.':cloud.leads.view');
        Route::get('leads/{lead}/history', [CommercialLeadController::class, 'history'])->whereNumber('lead')->middleware(RequireCloudUser::class.':cloud.leads.view');
        Route::post('leads/{lead}', [CommercialLeadController::class, 'update'])->whereNumber('lead')->middleware(RequireCloudUser::class.':cloud.leads.manage');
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
        Route::get('companies/{company}/billing', [CloudBillingController::class, 'index'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.billing.view');
        Route::get('companies/{company}/billing/report', [CloudBillingController::class, 'report'])->whereNumber('company')->middleware([RequireCloudUser::class.':cloud.billing.view', RequireCloudUser::class.':cloud.billing.export']);
        Route::post('companies/{company}/billing', [CloudBillingController::class, 'issue'])->whereNumber('company')->middleware(RequireCloudUser::class.':cloud.billing.issue');
        Route::get('companies/{company}/billing/{document}', [CloudBillingController::class, 'show'])->whereNumber('company')->whereNumber('document')->middleware(RequireCloudUser::class.':cloud.billing.view');
        Route::post('companies/{company}/billing/{document}/entries', [CloudBillingController::class, 'entry'])->whereNumber('company')->whereNumber('document')->middleware(RequireCloudUser::class.':cloud.billing.view');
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
        Route::get('mfa', [CloudMfaController::class, 'state']);
        Route::post('mfa/{action}', [CloudMfaController::class, 'change'])->whereIn('action', ['begin', 'enable', 'renew', 'disable'])->middleware('throttle:6,1');
        Route::post('logout', [CloudIdentityController::class, 'logout']);
        Route::get('sessions', [CloudIdentityController::class, 'sessions'])->middleware(RequireCloudUser::class.':cloud.sessions.view');
        Route::delete('sessions', [CloudIdentityController::class, 'revoke'])->middleware(RequireCloudUser::class.':cloud.sessions.revoke');
        Route::get('audit', [CloudIdentityController::class, 'auditLog'])->middleware(RequireCloudUser::class.':cloud.audit.view');
    });
});
