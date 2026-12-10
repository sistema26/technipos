<?php

use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests from home to login and renders Login via Inertia with shared TechNiPos context', function () {
    $this->get('/')
        ->assertRedirect(route('login'));

    $response = $this->get('/login');

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Login')
            ->has('app.name')
            ->has('auth.user')
            ->has('auth.roles')
            ->has('auth.permissions')
            ->has('business.name')
            ->has('branch.name')
            ->where('currency.code', config('technipos.currency.code'))
            ->has('appearance.theme')
            ->has('flash')
        );
});

it('exposes the API health check endpoint', function () {
    $this->getJson('/api/health')
        ->assertOk()
        ->assertJsonStructure(['status', 'service', 'timestamp'])
        ->assertJson(['status' => 'ok']);
});

it('wires Supabase configuration in services config', function () {
    expect(config('services.supabase'))
        ->toBeArray()
        ->toHaveKeys(['url', 'publishable_key', 'service_role_key', 'storage_bucket'])
        ->and(config('services.supabase.storage_bucket'))->toBe('products');
});
