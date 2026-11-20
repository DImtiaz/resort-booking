<?php

use Illuminate\Support\Facades\DB;

/** @return array<string, string> column => DATA_TYPE */
function columnTypes(string $table): array
{
    return collect(DB::select(
        'SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    ))->mapWithKeys(fn ($c) => [$c->COLUMN_NAME => $c->COLUMN_TYPE])->all();
}

test('all money columns are unsigned integers (whole taka)', function (string $table, string $column) {
    expect(columnTypes($table)[$column])->toBe('int(10) unsigned');
})->with([
    ['rooms', 'general_rent'],
    ['rooms', 'weekend_rent'],
    ['booking_nights', 'rent'],
    ['payments', 'amount'],
]);

test('no float or decimal columns exist anywhere', function () {
    $bad = DB::select(
        "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE IN ('float', 'double', 'decimal')"
    );

    expect($bad)->toBe([]);
});

/** @return list<list<string>> column lists of each index on the table */
function indexColumns(string $table): array
{
    return collect(DB::select("SHOW INDEX FROM `{$table}`"))
        ->groupBy('Key_name')
        ->map(fn ($rows) => $rows->sortBy('Seq_in_index')->pluck('Column_name')->values()->all())
        ->values()->all();
}

test('required indexes exist', function (string $table, array $columns) {
    expect(indexColumns($table))->toContain($columns);
})->with([
    'bookings(check_in, check_out, status)' => ['bookings', ['check_in', 'check_out', 'status']],
    'payments(paid_on)' => ['payments', ['paid_on']],
    'guests(phone)' => ['guests', ['phone']],
    'booking_nights(room_id, night_date, active_flag) unique' => ['booking_nights', ['room_id', 'night_date', 'active_flag']],
]);

test('date-only columns are DATE type', function (string $table, string $column) {
    expect(columnTypes($table)[$column])->toBe('date');
})->with([['bookings', 'check_in'], ['bookings', 'check_out'], ['booking_nights', 'night_date'], ['payments', 'paid_on']]);
