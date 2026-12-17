<?php

use App\Http\Controllers\Admin\AdminAuditLogController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminPostContentController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminWorkspaceController;
use App\Http\Controllers\Admin\ImpersonationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Super-admin panel (docs/PLAN.md, "Super-admin panel")
|--------------------------------------------------------------------------
|
| SocialFlow team only: SUPER_ADMIN_EMAILS + verified + 2FA (+ optional
| ADMIN_IP_ALLOWLIST), checked by `super-admin`, which answers 404 to
| everyone else. Outside the `workspace` middleware: the panel is not a
| tenant. Every action needs a reason and writes an audit row.
|
*/

Route::prefix('admin')->name('admin.')->group(function () {
    // While impersonating (as the customer): leave, or turn on write mode.
    Route::post('impersonate/exit', [ImpersonationController::class, 'destroy'])->middleware('auth')->name('impersonate.exit');
    Route::post('impersonate/write-mode', [ImpersonationController::class, 'writeMode'])->middleware(['auth', 'throttle:10,1'])->name('impersonate.write-mode');

    // No `auth` here: a guest gets the same 404 as everyone else, not a
    // redirect to the login page that would give the panel away.
    Route::middleware(['super-admin', 'throttle:120,1'])->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');

        Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::post('users/{user}/resend-verification', [AdminUserController::class, 'resendVerification'])->whereNumber('user')->name('users.resend-verification');
        Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->whereNumber('user')->name('users.suspend');
        Route::post('users/{user}/unsuspend', [AdminUserController::class, 'unsuspend'])->whereNumber('user')->name('users.unsuspend');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->whereNumber('user')->name('users.destroy');
        Route::post('users/{user}/impersonate', [AdminUserController::class, 'impersonate'])->whereNumber('user')->middleware('throttle:10,1')->name('users.impersonate');

        Route::get('workspaces', [AdminWorkspaceController::class, 'index'])->name('workspaces.index');
        Route::get('workspaces/{workspace}', [AdminWorkspaceController::class, 'show'])->whereNumber('workspace')->name('workspaces.show');
        Route::post('workspaces/{workspace}/plan-override', [AdminWorkspaceController::class, 'overridePlan'])->whereNumber('workspace')->name('workspaces.plan-override');
        Route::delete('workspaces/{workspace}/plan-override', [AdminWorkspaceController::class, 'clearOverride'])->whereNumber('workspace')->name('workspaces.plan-override.clear');
        Route::post('workspaces/{workspace}/trial', [AdminWorkspaceController::class, 'extendTrial'])->whereNumber('workspace')->name('workspaces.trial');
        Route::post('workspaces/{workspace}/ai-credits', [AdminWorkspaceController::class, 'grantCredits'])->whereNumber('workspace')->name('workspaces.ai-credits');
        Route::post('workspaces/{workspace}/agent/pause', [AdminWorkspaceController::class, 'pauseAgent'])->whereNumber('workspace')->name('workspaces.agent.pause');
        Route::post('workspaces/{workspace}/agent/resume', [AdminWorkspaceController::class, 'resumeAgent'])->whereNumber('workspace')->name('workspaces.agent.resume');
        Route::post('workspaces/{workspace}/suspend', [AdminWorkspaceController::class, 'suspend'])->whereNumber('workspace')->name('workspaces.suspend');
        Route::post('workspaces/{workspace}/unsuspend', [AdminWorkspaceController::class, 'unsuspend'])->whereNumber('workspace')->name('workspaces.unsuspend');
        Route::delete('workspaces/{workspace}', [AdminWorkspaceController::class, 'destroy'])->whereNumber('workspace')->name('workspaces.destroy');

        Route::post('posts/{post}/content', AdminPostContentController::class)->whereNumber('post')->middleware('throttle:30,1')->name('posts.content');

        Route::get('audit-log', [AdminAuditLogController::class, 'index'])->name('audit-log');
    });
});
