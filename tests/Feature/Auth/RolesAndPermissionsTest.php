<?php

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('guests are sent to login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/dashboard', '/users', '/users/create']);

test('staff cannot open user management', function (string $url) {
    $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
})->with(['/users', '/users/create']);

test('staff cannot open edit page of another user', function () {
    $other = User::factory()->create();

    $this->actingAs(User::factory()->staff()->create())->get("/users/{$other->id}/edit")->assertForbidden();
});

test('owner can open user management', function () {
    $this->actingAs(User::factory()->owner()->create())->get('/users')->assertOk();
});

test('owner-only gates', function (string $ability) {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->staff()->create();

    expect(Gate::forUser($owner)->allows($ability))->toBeTrue()
        ->and(Gate::forUser($staff)->allows($ability))->toBeFalse();
})->with(['view-money', 'manage-users', 'manage-rooms', 'manage-settings', 'view-activity-log', 'manage-backups']);

test('booking policy: both roles create, edit and cancel; only owner deletes', function () {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->staff()->create();
    $booking = Booking::factory()->create();

    foreach (['view', 'update', 'cancel'] as $ability) {
        expect($staff->can($ability, $booking))->toBeTrue()
            ->and($owner->can($ability, $booking))->toBeTrue();
    }
    expect($staff->can('create', Booking::class))->toBeTrue()
        ->and($staff->can('delete', $booking))->toBeFalse()
        ->and($owner->can('delete', $booking))->toBeTrue();
});

test('a cancelled booking cannot be cancelled again', function () {
    expect(User::factory()->owner()->create()->can('cancel', Booking::factory()->cancelled()->create()))->toBeFalse();
});

test('payment policy: both record; only owner edits or deletes', function () {
    $owner = User::factory()->owner()->create();
    $staff = User::factory()->staff()->create();
    $payment = Payment::factory()->create();

    expect($staff->can('create', Payment::class))->toBeTrue()
        ->and($staff->can('update', $payment))->toBeFalse()
        ->and($staff->can('delete', $payment))->toBeFalse()
        ->and($owner->can('update', $payment))->toBeTrue()
        ->and($owner->can('delete', $payment))->toBeTrue();
});

test('room policy: only owner sets up rooms', function () {
    $room = Room::factory()->create();

    expect(User::factory()->staff()->create()->can('update', $room))->toBeFalse()
        ->and(User::factory()->staff()->create()->can('create', Room::class))->toBeFalse()
        ->and(User::factory()->owner()->create()->can('update', $room))->toBeTrue();
});

test('owner sees the management menu, staff does not', function () {
    $this->actingAs(User::factory()->owner()->create())->get('/dashboard')
        ->assertSee('data-test="owner-nav"', false)
        ->assertSee(route('users.index'));

    $this->actingAs(User::factory()->staff()->create())->get('/dashboard')
        ->assertDontSee('data-test="owner-nav"', false)
        ->assertDontSee(route('users.index'));
});

test('dashboard has the mobile bottom navigation', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')
        ->assertSee('data-test="mobile-bottom-nav"', false);
});

test('a deactivated user cannot log in', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('app.account_inactive')]);

    $this->assertGuest();
});

test('an active user can log in', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
});

test('a user deactivated while logged in is logged out on the next request', function () {
    $user = User::factory()->create();
    $this->actingAs($user);
    $user->update(['is_active' => false]);

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});
