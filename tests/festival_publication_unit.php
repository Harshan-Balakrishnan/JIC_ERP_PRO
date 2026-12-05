<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/festival_publication.php';
function check_festival_publication(bool $value, string $message): void {
    if (!$value) throw new RuntimeException('FAIL: '.$message);
}
$settings = ['festivalMode'=>'scheduled','festivalAutoFixed'=>'','festivalTheme'=>'pongal',
    'festivalStartDate'=>'2027-01-14','festivalEndDate'=>'2027-01-15'];
$now = new DateTimeImmutable('2027-01-06T18:30:00Z');
$snapshot = festival_public_snapshot($settings, $now);
check_festival_publication(array_keys($snapshot) === ['schemaVersion','theme','generatedAt','expiresAt'], 'exact public fields');
check_festival_publication($snapshot['schemaVersion'] === 1 && $snapshot['theme'] === 'pongal', 'active theme');
check_festival_publication($snapshot['generatedAt'] === '2027-01-06T18:30:00Z' && $snapshot['expiresAt'] === '2027-01-06T18:35:00Z', 'five minute expiry');
$nearMidnight = festival_public_snapshot($settings, new DateTimeImmutable('2027-01-15T18:29:30Z'));
check_festival_publication($nearMidnight['theme'] === 'pongal' && $nearMidnight['expiresAt'] === '2027-01-15T18:30:00Z', 'expiry at local midnight');
$after = festival_public_snapshot($settings, new DateTimeImmutable('2027-01-15T18:30:00Z'));
check_festival_publication($after['theme'] === null, 'expired theme removed');
try {
    festival_public_snapshot(array_merge($settings,['festivalStartDate'=>'2027-02-29']), $now);
    throw new RuntimeException('FAIL: invalid settings published');
} catch (InvalidArgumentException $e) {}
echo "Festival public snapshot, expiry and boundary tests passed\n";
