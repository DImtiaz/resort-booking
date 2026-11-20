<?php

/*
 * Bangla validation messages for the rules this app uses.
 * Any rule missing here falls back to lang/en/validation.php automatically.
 */
return [
    'accepted' => ':attribute গ্রহণ করতে হবে।',
    'after' => ':attribute অবশ্যই :date এর পরের তারিখ হতে হবে।',
    'after_or_equal' => ':attribute অবশ্যই :date বা তার পরের তারিখ হতে হবে।',
    'array' => ':attribute একটি তালিকা হতে হবে।',
    'before' => ':attribute অবশ্যই :date এর আগের তারিখ হতে হবে।',
    'before_or_equal' => ':attribute অবশ্যই :date বা তার আগের তারিখ হতে হবে।',
    'boolean' => ':attribute হ্যাঁ বা না হতে হবে।',
    'confirmed' => ':attribute মিলছে না।',
    'current_password' => 'পাসওয়ার্ড সঠিক নয়।',
    'date' => ':attribute একটি সঠিক তারিখ নয়।',
    'different' => ':attribute এবং :other আলাদা হতে হবে।',
    'digits_between' => ':attribute :min থেকে :max অঙ্কের হতে হবে।',
    'email' => ':attribute একটি সঠিক ইমেইল ঠিকানা হতে হবে।',
    'exists' => 'নির্বাচিত :attribute সঠিক নয়।',
    'file' => ':attribute একটি ফাইল হতে হবে।',
    'image' => ':attribute একটি ছবি হতে হবে।',
    'in' => 'নির্বাচিত :attribute সঠিক নয়।',
    'integer' => ':attribute একটি পূর্ণসংখ্যা হতে হবে।',
    'max' => [
        'array' => ':attribute এ :max টির বেশি থাকতে পারবে না।',
        'file' => ':attribute :max কিলোবাইটের বেশি হতে পারবে না।',
        'numeric' => ':attribute :max এর বেশি হতে পারবে না।',
        'string' => ':attribute :max অক্ষরের বেশি হতে পারবে না।',
    ],
    'min' => [
        'array' => ':attribute এ অন্তত :min টি থাকতে হবে।',
        'file' => ':attribute অন্তত :min কিলোবাইট হতে হবে।',
        'numeric' => ':attribute অন্তত :min হতে হবে।',
        'string' => ':attribute অন্তত :min অক্ষরের হতে হবে।',
    ],
    'numeric' => ':attribute একটি সংখ্যা হতে হবে।',
    'password' => [
        'letters' => ':attribute এ অন্তত একটি অক্ষর থাকতে হবে।',
        'mixed' => ':attribute এ বড় ও ছোট হাতের অক্ষর থাকতে হবে।',
        'numbers' => ':attribute এ অন্তত একটি সংখ্যা থাকতে হবে।',
        'symbols' => ':attribute এ অন্তত একটি চিহ্ন থাকতে হবে।',
        'uncompromised' => 'এই :attribute টি নিরাপদ নয়, অন্যটি দিন।',
    ],
    'required' => ':attribute অবশ্যই দিতে হবে।',
    'string' => ':attribute লেখা হতে হবে।',
    'unique' => 'এই :attribute আগেই ব্যবহৃত হয়েছে।',

    'attributes' => [
        'name' => 'নাম',
        'email' => 'ইমেইল',
        'password' => 'পাসওয়ার্ড',
        'role' => 'ভূমিকা',
        'locale' => 'ভাষা',
        'phone' => 'ফোন নম্বর',
        'address' => 'ঠিকানা',
        'check_in' => 'চেক-ইন তারিখ',
        'check_out' => 'চেক-আউট তারিখ',
        'amount' => 'টাকার পরিমাণ',
    ],
];
