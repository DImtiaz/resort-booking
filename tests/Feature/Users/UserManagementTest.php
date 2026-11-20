<?php

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner);
});

test('owner can create a staff user', function () {
    Livewire::test('pages::users.form')
        ->set('form.name', 'Rahim')
        ->set('form.email', 'Rahim@Hotel.local')
        ->set('form.role', 'staff')
        ->set('form.locale', 'bn')
        ->set('form.password', 'secret123')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('users.index'));

    $user = User::query()->where('email', 'rahim@hotel.local')->sole();

    expect($user->role)->toBe(Role::Staff)
        ->and(Hash::check('secret123', $user->password))->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'created')->where('subject_type', 'user')->exists())->toBeTrue();
});

test('new users need a unique email and a password', function () {
    Livewire::test('pages::users.form')
        ->set('form.name', 'X')
        ->set('form.email', $this->owner->email)
        ->set('form.password', '')
        ->call('save')
        ->assertHasErrors(['form.email' => 'unique', 'form.password' => 'required']);
});

test('editing logs only changed fields and keeps the password when left empty', function () {
    $staff = User::factory()->staff()->create(['name' => 'Old', 'locale' => 'bn']);
    $hash = $staff->password;

    Livewire::test('pages::users.form', ['user' => $staff])
        ->set('form.name', 'New')
        ->call('save')
        ->assertHasNoErrors();

    expect($staff->fresh()->password)->toBe($hash)
        ->and(ActivityLog::query()->where('action', 'updated')->sole()->changes)
        ->toBe(['before' => ['name' => 'Old'], 'after' => ['name' => 'New']]);
});

test('owner can promote staff and reset a password', function () {
    $staff = User::factory()->staff()->create();

    Livewire::test('pages::users.form', ['user' => $staff])
        ->set('form.role', 'owner')
        ->set('form.password', 'newpass99')
        ->call('save')
        ->assertHasNoErrors();

    $staff->refresh();
    expect($staff->isOwner())->toBeTrue()
        ->and(Hash::check('newpass99', $staff->password))->toBeTrue()
        ->and(ActivityLog::query()->sole()->changes['after']['password'])->toBe('(changed)');
});

test('owner cannot demote or deactivate themselves', function (array $change) {
    $component = Livewire::test('pages::users.form', ['user' => $this->owner]);
    foreach ($change as $field => $value) {
        $component->set("form.{$field}", $value);
    }
    $component->call('save')->assertHasErrors(['form.role']);

    expect($this->owner->fresh()->isOwner())->toBeTrue()
        ->and($this->owner->fresh()->is_active)->toBeTrue();
})->with([
    'demote' => [['role' => 'staff']],
    'deactivate' => [['is_active' => false]],
]);

test('owner can deactivate staff from the list but not themselves', function () {
    $staff = User::factory()->staff()->create();

    Livewire::test('pages::users.index')->call('toggleActive', $staff->id);
    expect($staff->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::users.index')->call('toggleActive', $this->owner->id);
    expect($this->owner->fresh()->is_active)->toBeTrue();
});

test('staff cannot use the user components directly', function () {
    $this->actingAs(User::factory()->staff()->create());

    Livewire::test('pages::users.form')->assertForbidden();
});
