<?php

declare(strict_types=1);

use SelfUpi\Core\Validator;
use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;

Suite::group('Validator');

Suite::test('required rejects empty values but keeps a literal zero', function (): void {
    Assert::true(Validator::make(['a' => '0'], ['a' => 'required|string'])->passes(), 'string zero is a value');
    Assert::true(Validator::make(['a' => 0], ['a' => 'required|int'])->passes(), 'integer zero is a value');
    Assert::false(Validator::make(['a' => ''], ['a' => 'required'])->passes());
    Assert::false(Validator::make([], ['a' => 'required'])->passes());
    Assert::false(Validator::make(['a' => null], ['a' => 'required'])->passes());
});

Suite::test('nullable fields pass through as null', function (): void {
    $validator = Validator::make(['note' => ''], ['note' => 'nullable|string|maxlen:10']);

    Assert::true($validator->passes());
    Assert::null($validator->value('note'));
});

Suite::test('amounts are validated and converted to paise', function (): void {
    $validator = Validator::make(['amount' => '1499.50'], ['amount' => 'required|amount']);

    Assert::true($validator->passes());
    Assert::same(149950, $validator->value('amount'));

    foreach (['0.001', '-1', 'abc', '1.234', '1e5'] as $bad) {
        Assert::false(Validator::make(['amount' => $bad], ['amount' => 'required|amount'])->passes(), 'rejects ' . $bad);
    }
});

Suite::test('emails are normalised to lowercase', function (): void {
    $validator = Validator::make(['email' => '  Person@Example.COM '], ['email' => 'required|trim|lower|email']);

    Assert::true($validator->passes());
    Assert::same('person@example.com', $validator->value('email'));

    foreach (['not-an-email', 'a@', '@b.com', 'a b@c.com'] as $bad) {
        Assert::false(Validator::make(['email' => $bad], ['email' => 'required|email'])->passes(), 'rejects ' . $bad);
    }
});

Suite::test('https_url rejects http and non-URLs', function (): void {
    Assert::true(Validator::make(['u' => 'https://example.com/hook'], ['u' => 'required|https_url'])->passes());
    Assert::false(Validator::make(['u' => 'http://example.com/hook'], ['u' => 'required|https_url'])->passes());
    Assert::false(Validator::make(['u' => 'javascript:alert(1)'], ['u' => 'required|https_url'])->passes());
    Assert::false(Validator::make(['u' => 'ftp://example.com'], ['u' => 'required|url'])->passes());
});

Suite::test('UTR values are normalised and bounded', function (): void {
    $validator = Validator::make(['utr' => ' 4123 4567 8901 '], ['utr' => 'required|trim|utr']);

    Assert::true($validator->passes());
    Assert::same('412345678901', $validator->value('utr'));

    foreach (['short', '1234567', str_repeat('A', 25), 'ABC-123-XYZ'] as $bad) {
        Assert::false(Validator::make(['utr' => $bad], ['utr' => 'required|utr'])->passes(), 'rejects ' . $bad);
    }
});

Suite::test('order ids must match the public format', function (): void {
    Assert::true(Validator::make(['id' => 'ORDK7Q2M9X4B1ZP'], ['id' => 'required|order_id'])->passes());
    Assert::false(Validator::make(['id' => 'ordk7q2m9x4b1zp'], ['id' => 'required|order_id'])->passes(), 'case matters');
    Assert::false(Validator::make(['id' => 'ORD123'], ['id' => 'required|order_id'])->passes(), 'length matters');
});

Suite::test('confirmed compares against the _confirmation field', function (): void {
    Assert::true(Validator::make(
        ['password' => 'correct horse', 'password_confirmation' => 'correct horse'],
        ['password' => 'required|confirmed']
    )->passes());

    Assert::false(Validator::make(
        ['password' => 'correct horse', 'password_confirmation' => 'wrong horse'],
        ['password' => 'required|confirmed']
    )->passes());
});

Suite::test('control characters are refused', function (): void {
    Assert::false(Validator::make(['name' => "Rahul\x00Sharma"], ['name' => 'required|no_control'])->passes());
    Assert::false(Validator::make(['name' => "line\x07bell"], ['name' => 'required|no_control'])->passes());
    Assert::true(Validator::make(['name' => 'Rahul Sharma'], ['name' => 'required|no_control'])->passes());
});

Suite::test('in, between and length rules behave', function (): void {
    Assert::true(Validator::make(['s' => 'paid'], ['s' => 'required|in:pending,paid,expired'])->passes());
    Assert::false(Validator::make(['s' => 'refunded'], ['s' => 'required|in:pending,paid,expired'])->passes());
    Assert::true(Validator::make(['n' => '300'], ['n' => 'required|int|between:60,3600'])->passes());
    Assert::false(Validator::make(['n' => '30'], ['n' => 'required|int|between:60,3600'])->passes());
    Assert::false(Validator::make(['s' => 'abc'], ['s' => 'required|minlen:5'])->passes());
    Assert::false(Validator::make(['s' => 'abcdef'], ['s' => 'required|maxlen:5'])->passes());
});

Suite::test('only the first failure per field is reported', function (): void {
    $validator = Validator::make(['email' => 'nope'], ['email' => 'required|email|maxlen:3']);

    Assert::false($validator->passes());
    Assert::same(1, count($validator->errors()['email']));
    Assert::notNull($validator->firstError());
});

Suite::test('custom messages override the defaults', function (): void {
    $validator = Validator::make([], ['upi_id' => 'required'], ['upi_id.required' => 'A UPI ID is needed.']);

    Assert::same('A UPI ID is needed.', $validator->firstErrors()['upi_id']);
});

Suite::test('an unknown rule is a programming error, not a silent pass', function (): void {
    Assert::throws(InvalidArgumentException::class, static fn () => Validator::make(['a' => 'b'], ['a' => 'required|nonsense']));
});
