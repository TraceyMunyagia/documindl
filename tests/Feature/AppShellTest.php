<?php

use App\Models\Business;
use App\Models\User;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

test('guests are redirected to the login page', function () {
    get(route('dashboard'))->assertRedirect(route('login'));
});

test('unverified users must verify their email first', function () {
    $user = User::factory()->unverified()->create();

    actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});

test('verified users see the DocuMind app shell', function () {
    $user = Business::factory()
        ->for(User::factory()->state(['name' => 'Amina Otieno']), 'owner')
        ->create()
        ->owner;

    actingAs($user->refresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('DocuMind')
        ->assertSee('Documents')
        ->assertSee('Amina Otieno')
        ->assertSee('KES 0.00');
});

test('sections without routes yet are shown as coming soon', function () {
    $user = User::factory()->create();
    Business::factory()->for($user, 'owner')->create();

    config()->set('documind.navigation', [
        ...config('documind.navigation'),
        ['label' => 'Future section', 'icon' => 'insights', 'route' => 'not-built-yet.index', 'active' => 'not-built-yet.*', 'week' => 99],
    ]);

    actingAs($user->refresh())
        ->get(route('dashboard'))
        ->assertSee('Wk 99')
        ->assertDontSee('Wk 14');
});

test('the landing page offers login and registration', function () {
    get('/')
        ->assertOk()
        ->assertSee('Turn invoices, receipts and contracts into answers')
        ->assertSee(route('login'), false);
});
