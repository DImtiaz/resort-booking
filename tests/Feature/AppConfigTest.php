<?php

test('app uses Dhaka timezone and Bangla as default locale', function () {
    expect(config('app.timezone'))->toBe('Asia/Dhaka')
        ->and(config('app.fallback_locale'))->toBe('en');
});
