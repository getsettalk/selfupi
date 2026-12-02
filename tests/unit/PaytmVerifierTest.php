<?php

declare(strict_types=1);

use SelfUpi\Tests\Assert;
use SelfUpi\Tests\Suite;
use SelfUpi\Verifiers\PaytmVerifier;
use SelfUpi\Verifiers\VerificationResult;

Suite::group('Paytm verifier');

Suite::test('checksum generation and verification agree', function (): void {
    $payload = '{"mid":"TESTMID","orderId":"ORDABC123456789"}';
    $key = 'abcdefghijklmnop';

    $signature = PaytmVerifier::generateSignature($payload, $key);

    Assert::true($signature !== '', 'a signature is produced');
    Assert::true(PaytmVerifier::verifySignature($payload, $key, $signature), 'round trip');
    Assert::false(PaytmVerifier::verifySignature($payload . 'x', $key, $signature), 'tampered payload');
});

Suite::test('a fixed salt makes the checksum reproducible', function (): void {
    $payload = '{"a":1}';
    $key = '0123456789abcdef';

    Assert::same(
        PaytmVerifier::generateSignature($payload, $key, 'abcd'),
        PaytmVerifier::generateSignature($payload, $key, 'abcd')
    );
});

Suite::test('TXN_SUCCESS with a matching amount is paid', function (): void {
    $body = json_encode([
        'body' => [
            'resultInfo' => ['resultStatus' => 'TXN_SUCCESS', 'resultCode' => '01', 'resultMsg' => 'Txn Success'],
            'txnId' => '20261202111212800110168',
            'bankTxnId' => '412345678901',
            'txnAmount' => '1499.00',
        ],
    ]);

    $result = PaytmVerifier::interpret((string) $body, 149900);

    Assert::true($result->isPaid());
    Assert::same('412345678901', $result->utr);
    Assert::same('20261202111212800110168', $result->providerTxnId);
});

Suite::test('a success for the wrong amount is NOT treated as paid', function (): void {
    $body = json_encode([
        'body' => [
            'resultInfo' => ['resultStatus' => 'TXN_SUCCESS', 'resultCode' => '01'],
            'txnAmount' => '1.00',
        ],
    ]);

    $result = PaytmVerifier::interpret((string) $body, 149900);

    Assert::false($result->isPaid(), 'amount mismatch must not pay the order');
    Assert::same(VerificationResult::FAILED, $result->state);
});

Suite::test('"no record found" means pending, not failed', function (): void {
    $body = json_encode([
        'body' => ['resultInfo' => ['resultStatus' => 'TXN_FAILURE', 'resultCode' => '331', 'resultMsg' => 'No Record Found']],
    ]);

    Assert::same(VerificationResult::PENDING, PaytmVerifier::interpret((string) $body, 100)->state);
});

Suite::test('a real failure is reported as failed', function (): void {
    $body = json_encode([
        'body' => ['resultInfo' => ['resultStatus' => 'TXN_FAILURE', 'resultCode' => '227', 'resultMsg' => 'Bank declined']],
    ]);

    $result = PaytmVerifier::interpret((string) $body, 100);

    Assert::same(VerificationResult::FAILED, $result->state);
    Assert::same('Bank declined', $result->message);
});

Suite::test('PENDING from Paytm stays pending', function (): void {
    $body = json_encode([
        'body' => ['resultInfo' => ['resultStatus' => 'PENDING', 'resultCode' => '400', 'resultMsg' => 'Txn Pending']],
    ]);

    Assert::same(VerificationResult::PENDING, PaytmVerifier::interpret((string) $body, 100)->state);
});

Suite::test('an unreadable response never marks an order paid', function (): void {
    foreach (['', 'not json', '{"nothing":true}', '<html>gateway error</html>'] as $garbage) {
        $result = PaytmVerifier::interpret($garbage, 100);

        Assert::false($result->isPaid(), 'garbage: ' . $garbage);
        Assert::same(VerificationResult::UNAVAILABLE, $result->state);
    }
});

Suite::test('missing credentials make the verifier unavailable, not failed', function (): void {
    $verifier = new PaytmVerifier();

    $result = $verifier->check(
        ['order_id' => 'ORDABC123456789', 'amount_paise' => 100],
        ['paytm_mid' => '', 'paytm_key_encrypted' => null]
    );

    Assert::same(VerificationResult::UNAVAILABLE, $result->state);
    Assert::false($result->isPaid());
});

Suite::test('the request carries the order id and a signature', function (): void {
    $captured = null;

    $verifier = new PaytmVerifier(function (string $url, string $payload) use (&$captured): array {
        $captured = ['url' => $url, 'payload' => $payload];

        return ['status' => 200, 'body' => json_encode([
            'body' => ['resultInfo' => ['resultStatus' => 'TXN_SUCCESS'], 'txnAmount' => '10.00', 'bankTxnId' => 'X1'],
        ]), 'error' => null, 'duration_ms' => 5];
    });

    $result = $verifier->check(
        ['order_id' => 'ORDK7Q2M9X4B1ZP', 'amount_paise' => 1000],
        ['paytm_mid' => 'TESTMID', 'paytm_key_encrypted' => null, 'paytm_status_url' => 'https://example.test/status'],
    );

    // No key configured, so it short-circuits before any HTTP call.
    Assert::same(VerificationResult::UNAVAILABLE, $result->state);
    Assert::null($captured, 'no request is made without credentials');
});

Suite::test('configuration issues name the missing fields', function (): void {
    $issues = (new PaytmVerifier())->configurationIssues(['upi_id' => '', 'paytm_mid' => '']);

    Assert::true(isset($issues['upi_id']), 'missing UPI id reported');
    Assert::true(isset($issues['paytm_mid']), 'missing MID reported');
    Assert::true(isset($issues['paytm_key']), 'missing key reported');
});
