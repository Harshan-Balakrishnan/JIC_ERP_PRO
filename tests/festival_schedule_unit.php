<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/helpers/festival_schedule.php';
function festival_check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException('FAIL: '.$message); }
function festival_rejects(array $settings): void {
    try { festival_validate_settings($settings); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException('FAIL: invalid festival settings accepted');
}
function at(string $time): DateTimeImmutable { return new DateTimeImmutable($time); }
$base = ['festivalMode'=>'scheduled','festivalAutoFixed'=>'','festivalTheme'=>'pongal','festivalStartDate'=>'2027-01-14','festivalEndDate'=>'2027-01-15'];
festival_check(festival_active_theme($base, at('2027-01-06T18:29:59Z')) === null, 'before Colombo midnight');
festival_check(festival_active_theme($base, at('2027-01-06T18:30:00Z')) === 'pongal', 'Colombo start');
festival_check(festival_active_theme($base, at('2027-01-15T18:29:59Z')) === 'pongal', 'inclusive last day');
festival_check(festival_active_theme($base, at('2027-01-15T18:30:00Z')) === null, 'after Colombo end');
$auto = ['festivalMode'=>'off','festivalAutoFixed'=>'on','festivalTheme'=>'','festivalStartDate'=>'','festivalEndDate'=>''];
festival_check(festival_active_theme($auto, at('2027-10-23T18:29:59Z')) === null, 'before recurring Halloween');
festival_check(festival_active_theme($auto, at('2027-10-23T18:30:00Z')) === 'halloween', 'recurring Halloween lead-in');
festival_check(festival_active_theme($auto, at('2027-12-17T18:30:00Z')) === 'christmas', 'recurring Christmas lead-in');
festival_check(festival_active_theme($auto, at('2027-10-30T18:30:00Z')) === 'halloween', 'recurring Halloween');
festival_check(festival_active_theme($auto, at('2027-12-24T18:30:00Z')) === 'christmas', 'recurring Christmas');
festival_check(festival_active_theme($auto, at('2027-12-25T18:30:00Z')) === null, 'recurring ends at midnight');
$custom = ['festivalMode'=>'scheduled','festivalAutoFixed'=>'on','festivalTheme'=>'deepavali','festivalStartDate'=>'2027-10-31','festivalEndDate'=>'2027-10-31'];
festival_check(festival_active_theme($custom, at('2027-10-23T18:30:00Z')) === 'deepavali', 'custom lead-in takes priority');
festival_check(festival_active_theme($custom, at('2027-10-30T18:30:00Z')) === 'deepavali', 'custom takes priority');
foreach ([
    array_merge($base, ['festivalStartDate'=>'2027-02-29']),
    array_merge($base, ['festivalStartDate'=>'2027-01-16']),
    array_merge($base, ['festivalEndDate'=>'2027-03-01']),
    array_merge($base, ['festivalTheme'=>'unknown']),
    array_merge($base, ['festivalAutoFixed'=>true]),
    array_merge($base, ['unexpected'=>'field']),
] as $bad) festival_rejects($bad);
echo "Festival scheduling validation and Colombo date boundaries passed\n";
