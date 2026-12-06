<?php

use App\Support\PhoneNumber;

it('normalizes an Indonesian mobile number to +62', function (string $input) {
    expect(PhoneNumber::normalize($input))->toBe('+6281234567890');
})->with([
    'local' => ['081234567890'],
    'country code without plus' => ['6281234567890'],
    'country code with plus' => ['+6281234567890'],
    'dashes' => ['0812-3456-7890'],
    'spaces' => ['0812 3456 7890'],
    'dots' => ['0812.3456.7890'],
    'parentheses' => ['(0812) 3456 7890'],
    'mixed separators with plus' => ['+62 812-3456.7890'],
]);

it('leaves a number that is not an Indonesian mobile number unchanged apart from separators', function (string $input, string $output) {
    expect(PhoneNumber::normalize($input))->toBe($output);
})->with([
    'landline' => ['(021) 555-1234', '0215551234'],
    'other country' => ['+1 555 123 4567', '+15551234567'],
]);

it('shows a +62 number in local form', function (string $e164, string $display) {
    expect(PhoneNumber::display($e164))->toBe($display);
})->with([
    '11 digits' => ['+628123456789', '0812-3456-789'],
    '12 digits' => ['+6281234567890', '0812-3456-7890'],
]);
