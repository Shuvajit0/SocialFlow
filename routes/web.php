<?php

use App\Http\Controllers\ChannelController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Placeholder: users without any workspace land here (no `workspace`
    // middleware, so it cannot redirect to itself).
    Route::inertia('workspaces/create', 'workspaces/create')->name('workspaces.create');

    // Everything that needs a tenant goes inside the `workspace` group.
    Route::middleware('workspace')->group(function () {
        Route::inertia('dashboard', 'dashboard')->name('dashboard');

        Route::get('channels', [ChannelController::class, 'index'])->name('channels.index');
        Route::post('channels/connect/{provider}', [ChannelController::class, 'connect'])->name('channels.connect');
        Route::get('channels/callback/{provider}', [ChannelController::class, 'callback'])->name('channels.callback');
    });
});

require __DIR__.'/settings.php';
