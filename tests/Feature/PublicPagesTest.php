<?php

use App\Models\User;

it('serves the landing page with working entry links', function () {
    $this->get('/')->assertOk()->assertSee('casa em dia')->assertSee(route('login'))->assertSee(route('register'))->assertSee('Dados ilustrativos');
});

it('shows the dashboard entry to authenticated visitors', function () {
    $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee('Meu dashboard');
});

it('renders authentication pages with the shared identity and theme control', function ($path) {
    $this->get($path)->assertOk()->assertSee('public-theme')->assertSee('brand-mark.svg')->assertSee('data-theme-toggle', false);
})->with(['/login', '/register']);
