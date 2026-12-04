<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/firebase_identity.php';

function identity_test(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
}
function identity_rejects(callable $operation, string $message): void {
    try { $operation(); }
    catch (RuntimeException $e) { return; }
    throw new RuntimeException('FAIL: expected rejection: ' . $message);
}
function jwt_b64url(string $value): string {
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}
function make_test_token(OpenSSLAsymmetricKey $key, array $claims, string $alg = 'RS256', string $kid = 'jic-test-key'): string {
    $header = jwt_b64url(json_encode(['alg'=>$alg,'kid'=>$kid], JSON_THROW_ON_ERROR));
    $payload = jwt_b64url(json_encode($claims, JSON_THROW_ON_ERROR));
    $input = $header . '.' . $payload;
    openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256);
    return $input . '.' . jwt_b64url($signature);
}

$private = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
if (!$private) throw new RuntimeException('OpenSSL RSA key generation is unavailable.');
$csr = openssl_csr_new(['commonName'=>'JIC Synthetic Test'], $private, ['digest_alg'=>'sha256']);
$certificate = $csr ? openssl_csr_sign($csr, null, $private, 3600, ['digest_alg'=>'sha256']) : false;
if ($certificate === false) throw new RuntimeException('OpenSSL test certificate generation failed.');
$pem = '';
openssl_x509_export($certificate, $pem);

$now = 1796300000;
$claims = [
    'iss'=>'https://securetoken.google.com/test-jic-website',
    'aud'=>'test-jic-website',
    'sub'=>'customer.uid:123',
    'iat'=>$now-60,
    'exp'=>$now+3000,
    'auth_time'=>$now-120,
];
$certificates = ['jic-test-key'=>$pem];
$token = make_test_token($private, $claims);
$identity = firebase_verify_identity_token($token, ['test-jic-website','test-jic-android'], $certificates, $now);
identity_test($identity['project_id']==='test-jic-website', 'approved Firebase project is accepted');
identity_test($identity['uid']==='customer.uid:123', 'Firebase UID is preserved');

$wrongAudience = $claims; $wrongAudience['aud']='untrusted-project';
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$wrongAudience),['test-jic-website'],$certificates,$now), 'wrong audience');
$wrongIssuer = $claims; $wrongIssuer['iss']='https://securetoken.google.com/other-project';
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$wrongIssuer),['test-jic-website'],$certificates,$now), 'wrong issuer');
$expired = $claims; $expired['exp']=$now-1;
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$expired),['test-jic-website'],$certificates,$now), 'expired token');
$future = $claims; $future['iat']=$now+120;
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$future),['test-jic-website'],$certificates,$now), 'future issued token');
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$claims,'HS256'),['test-jic-website'],$certificates,$now), 'unsupported signing algorithm');
identity_rejects(static fn()=>firebase_verify_identity_token(make_test_token($private,$claims,'RS256','unknown-kid'),['test-jic-website'],$certificates,$now), 'unknown signing key');

$otherKey = openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);
$badSignatureToken = make_test_token($otherKey, $claims);
identity_rejects(static fn()=>firebase_verify_identity_token($badSignatureToken,['test-jic-website'],$certificates,$now), 'invalid signature');

identity_test(
    firebase_channel_project_id(['test-jic-website','test-jic-android'], 'test-jic-website', 'test-jic-android', 'website') === 'test-jic-website',
    'website channel accepts only its configured Firebase project'
);
identity_test(
    firebase_channel_project_id(['test-jic-website','test-jic-android'], 'test-jic-website', 'test-jic-android', 'android') === 'test-jic-android',
    'Android channel accepts only its configured Firebase project'
);
identity_rejects(
    static fn()=>firebase_channel_project_id(['test-jic-website'], 'test-jic-website', 'test-jic-website', 'website'),
    'website and Android cannot share one Firebase project'
);
identity_rejects(
    static fn()=>firebase_channel_project_id(['test-jic-website'], 'test-jic-website', 'test-jic-android', 'android'),
    'both channel projects must be allowlisted'
);
identity_rejects(
    static fn()=>firebase_channel_project_id(['test-jic-website','test-jic-android'], 'test-jic-website', 'test-jic-android', 'unknown'),
    'unknown client channel'
);

echo "Firebase identity verification tests passed\n";
