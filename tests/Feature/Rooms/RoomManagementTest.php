<?php

use App\Models\ActivityLog;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->owner()->create();
    $this->type = RoomType::factory()->create(['name' => 'Deluxe']);
    $this->actingAs($this->owner);
});

test('staff cannot open room setup pages', function (string $url) {
    $this->actingAs(User::factory()->staff()->create())->get($url)->assertForbidden();
})->with(['/rooms', '/rooms/create', '/room-types', '/hotel-settings']);

test('staff cannot use the room components directly', function () {
    $this->actingAs(User::factory()->staff()->create());

    Livewire::test('pages::rooms.form')->assertForbidden();
});

test('owner sees rooms grouped by type with rents', function () {
    Room::factory()->for($this->type)->create(['number' => '201', 'general_rent' => 3000, 'weekend_rent' => 3800]);
    $this->owner->update(['locale' => 'en']);

    $this->get('/rooms')->assertOk()->assertSee('Deluxe')->assertSee('201')->assertSee('৳ 3,800');
});

test('owner can add a room and it is logged', function () {
    Livewire::test('pages::rooms.form')
        ->set('form.number', ' 501 ')
        ->set('form.room_type_id', $this->type->id)
        ->set('form.capacity', 3)
        ->set('form.general_rent', 2500)
        ->set('form.weekend_rent', 3200)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('rooms.index'));

    $room = Room::query()->where('number', '501')->sole();

    expect($room->weekend_rent)->toBe(3200)
        ->and($room->is_active)->toBeTrue()
        ->and(ActivityLog::query()->where(['action' => 'created', 'subject_type' => 'room', 'subject_id' => $room->id])->exists())->toBeTrue();
});

test('room validation', function (string $field, mixed $value, string $rule) {
    Room::factory()->create(['number' => '101']);

    Livewire::test('pages::rooms.form')
        ->set('form.number', '999')
        ->set('form.room_type_id', $this->type->id)
        ->set('form.general_rent', 1000)
        ->set('form.weekend_rent', 1000)
        ->set("form.{$field}", $value)
        ->call('save')
        ->assertHasErrors(["form.{$field}" => $rule]);
})->with([
    'duplicate number' => ['number', '101', 'unique'],
    'missing number' => ['number', '', 'required'],
    'negative rent' => ['general_rent', -5, 'min'],
    'decimal rent' => ['weekend_rent', 1500.5, 'integer'],
    'zero capacity' => ['capacity', 0, 'min'],
    'unknown type' => ['room_type_id', 9999, 'exists'],
]);

test('editing a room logs only changed fields', function () {
    $room = Room::factory()->for($this->type)->create(['general_rent' => 2000, 'weekend_rent' => 2500]);

    Livewire::test('pages::rooms.form', ['room' => $room])
        ->set('form.weekend_rent', 2800)
        ->call('save')
        ->assertHasNoErrors();

    expect($room->fresh()->weekend_rent)->toBe(2800)
        ->and(ActivityLog::query()->sole()->changes)->toBe(['before' => ['weekend_rent' => 2500], 'after' => ['weekend_rent' => 2800]]);
});

test('owner can disable and re-enable a room from the list', function () {
    $room = Room::factory()->for($this->type)->create();

    Livewire::test('pages::rooms.index')->call('toggleActive', $room->id);
    expect($room->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::rooms.index')->call('toggleActive', $room->id);
    expect($room->fresh()->is_active)->toBeTrue();
});

test('owner can add and edit room types inline', function () {
    Livewire::test('pages::room-types.index')
        ->set('name', 'Cottage')
        ->call('save')
        ->assertHasNoErrors();

    $cottage = RoomType::query()->where('name', 'Cottage')->sole();

    Livewire::test('pages::room-types.index')
        ->call('edit', $cottage->id)
        ->assertSet('name', 'Cottage')
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('editingId', null);

    expect($cottage->fresh()->is_active)->toBeFalse();
});

test('room type names are unique', function () {
    Livewire::test('pages::room-types.index')->set('name', 'Deluxe')->call('save')->assertHasErrors(['name' => 'unique']);
});

test('a disabled room type still shows for rooms that use it', function () {
    $room = Room::factory()->for($this->type)->create();
    $this->type->update(['is_active' => false]);
    RoomType::factory()->create(['name' => 'Standard']);

    $types = Livewire::test('pages::rooms.form', ['room' => $room])->instance()->types->pluck('name')->all();

    expect($types)->toContain('Deluxe', 'Standard');
});
