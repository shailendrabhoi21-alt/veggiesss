<?php
/**
 * Configurable Payment Gateway & UPI Settings for Shantilal & Son's.
 *
 * IMPORTANT:
 * - Default mode is 'test'. Do not switch to 'live' until real merchant
 *   credentials (e.g., Razorpay Live Key ID & Secret) are configured.
 * - Online payments are NEVER marked as paid without cryptographic signature
 *   verification (HMAC-SHA256) or explicit admin UTR verification.
 */

define('PAYMENT_DEFAULT_MODE', 'test'); // 'test' or 'live'
define('PAYMENT_CURRENCY', 'INR');

// Internal HMAC secret for Test Mode sandbox signature verification.
// In production, replace with an environment variable or strong random key.
define('TEST_GATEWAY_SECRET', 'fv_test_sandbox_secret_9a8b7c6d5e4f3a2b1c0d');

// Razorpay API configuration (leave empty to use built-in Test UPI/Gateway simulator;
// populate with Razorpay Test or Live keys to enable live Razorpay Checkout API).
define('RAZORPAY_KEY_ID', '');
define('RAZORPAY_KEY_SECRET', '');

/**
 * Resolve effective payment settings from database + config defaults.
 */
function getPaymentConfig(array $settings): array
{
    $mode = ($settings['payment_gateway_mode'] ?? PAYMENT_DEFAULT_MODE) === 'live' ? 'live' : 'test';
    $keyId = trim((string)($settings['razorpay_key_id'] ?? ''));
    if ($keyId === '') {
        $keyId = RAZORPAY_KEY_ID;
    }
    $keySecret = trim((string)($settings['razorpay_key_secret'] ?? ''));
    if ($keySecret === '') {
        $keySecret = RAZORPAY_KEY_SECRET;
    }

    $hasRazorpay = ($keyId !== '' && $keySecret !== '');

    return [
        'mode'              => $mode,
        'provider'          => $hasRazorpay ? 'razorpay' : 'sandbox_upi',
        'has_razorpay'      => $hasRazorpay,
        'razorpay_key_id'   => $keyId,
        'razorpay_secret'   => $keySecret,
        'upi_id'            => $settings['upi_id'] ?? 'shantilalsons@upi',
        'upi_merchant_name' => $settings['upi_merchant_name'] ?? "Shantilal & Son's",
        'currency'          => PAYMENT_CURRENCY,
    ];
}

/**
 * Compute HMAC-SHA256 signature for payment verification.
 */
function computePaymentSignature(string $gatewayOrderId, string $gatewayPaymentId, string $secret): string
{
    return hash_hmac('sha256', $gatewayOrderId . '|' . $gatewayPaymentId, $secret);
}

/**
 * Constant-time signature verification.
 */
function verifyPaymentSignature(string $gatewayOrderId, string $gatewayPaymentId, string $signature, string $secret): bool
{
    if ($gatewayOrderId === '' || $gatewayPaymentId === '' || $signature === '') {
        return false;
    }
    $expected = computePaymentSignature($gatewayOrderId, $gatewayPaymentId, $secret);
    return hash_equals($expected, $signature);
}
