<?php

use App\Models\User;
use Illuminate\Support\Facades\Gate;

// The dashboard is open to everyone in `local` (Horizon's own rule), so these
// test the gate under a server environment.
beforeEach(function () {
    $this->app->detectEnvironment(fn () => 'production');
});

it('reads HORIZON_ADMIN_EMAILS as a trimmed, lowercased list', function () {
    $_ENV['HORIZON_ADMIN_EMAILS'] = $_SERVER['HORIZON_ADMIN_EMAILS'] = ' Ops@Example.com, ,dev@example.com ';

    try {
        $config = require config_path('horizon.php');
    } finally {
        unset($_ENV['HORIZON_ADMIN_EMAILS'], $_SERVER['HORIZON_ADMIN_EMAILS']);
    }

    expect($config['admin_emails'])->toBe(['ops@example.com', 'dev@example.com']);
});

it('lets only listed, verified emails open the dashboard', function () {
    config(['horizon.admin_emails' => ['ops@example.com']]);

    $admin = User::factory()->create(['email' => 'OPS@example.com']);
    $other = User::factory()->create(['email' => 'someone@example.com']);
    $unverified = User::factory()->unverified()->create(['email' => 'ops@example.com.evil']);

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($other)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser($unverified)->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::allows('viewHorizon'))->toBeFalse();

    $this->actingAs($admin)->get('/horizon')->assertOk();
    $this->actingAs($other)->get('/horizon')->assertForbidden();
});

it('refuses an unverified user even when listed', function () {
    config(['horizon.admin_emails' => ['ops@example.com']]);
    $user = User::factory()->unverified()->create(['email' => 'ops@example.com']);

    expect(Gate::forUser($user)->allows('viewHorizon'))->toBeFalse();
});

it('lets nobody in while the list is empty', function () {
    config(['horizon.admin_emails' => []]);

    $this->actingAs(User::factory()->create())->get('/horizon')->assertForbidden();
    $this->get('/horizon')->assertForbidden();
});
