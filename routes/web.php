<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Placeholder: users without any workspace land here (no `workspace`
    // middleware, so it cannot redirect to itself).
    Route::inertia('workspaces/create', 'workspaces/create')->name('workspaces.create');

    // Everything that needs a tenant goes inside the `workspace` group.
    Route::middleware('workspace')->group(function () {
        Route::inertia('dashboard', 'dashboard')->name('dashboard');
    });
});

require __DIR__.'/settings.php';
