<?php
declare(strict_types=1);
require_once __DIR__ . '/support/SyntheticReservationEngine.php';
if(getenv('JIC_SYNTHETIC_CI_DB')!=='1'){fwrite(STDERR,"Synthetic fixture required.\n");exit(2);}
$pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=jic_phase2_ci;charset=utf8mb4','root','jic_ci_only',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false
]);
$svc=new SyntheticReservationEngine($pdo);
$now=1796300000;
function check_p4(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function rejected(callable $fn):void {try{$fn();}catch(ReservationRejected $e){return;}throw new RuntimeException('Expected reservation rejection.');}
function line(string $sku,string $location,int $qty):array{return ['sku'=>$sku,'locationId'=>$location,'quantity'=>$qty];}
function request_key(int $n):string{return '12345678-1234-1234-1234-'.str_pad((string)$n,12,'0',STR_PAD_LEFT);}
function stock_p4(PDO $pdo,string $sku,string $loc):array{$st=$pdo->prepare('SELECT on_hand,held FROM jic_p4_stock WHERE sku=? AND location_id=?');$st->execute([$sku,$loc]);$r=$st->fetch();return [(int)$r['on_hand'],(int)$r['held']];}

if(($argv[1]??'')==='--race'){
    try{$svc->reserve('website','TEST-RACE-CUSTOMER',request_key((int)$argv[2]),[line('TEST-RACE','TEST-SHOP',4)],$now);echo "held\n";}
    catch(ReservationRejected $e){echo "rejected\n";}
    exit(0);
}
// Ephemeral CI database only. Do not import these fixture tables into production.
foreach(explode(';',file_get_contents(__DIR__.'/fixtures/reservation_preview.sql')) as $sql){if(trim($sql)!=='')$pdo->exec($sql);}
$pdo->exec("INSERT INTO jic_p4_stock (sku,location_id,on_hand,held,unit_minor) VALUES
 ('TEST-CUP','TEST-SHOP',10,0,12525),('TEST-CUP','TEST-VAN',2,0,12525),
 ('TEST-CONE','TEST-SHOP',1,0,10000),('TEST-RACE','TEST-SHOP',5,0,5000)");
$r=$svc->reserve('website','TEST-CUSTOMER',request_key(1),[line('TEST-CUP','TEST-SHOP',2),line('TEST-CUP','TEST-SHOP',1)],$now);
$id=$r['reservationId'];
check_p4($r['state']==='held' && $r['subtotalMinor']===37575,'Exact LKR minor units and held status');
check_p4(stock_p4($pdo,'TEST-CUP','TEST-SHOP')===[10,3],'Hold does not consume physical stock');
check_p4(stock_p4($pdo,'TEST-CUP','TEST-VAN')===[2,0],'Location isolation');
$retry=$svc->reserve('website','TEST-CUSTOMER',request_key(1),[line('TEST-CUP','TEST-SHOP',3)],$now+5);
check_p4($retry===$r,'Retry returns original hold and expiry');
rejected(fn()=>$svc->reserve('website','TEST-CUSTOMER',request_key(1),[line('TEST-CUP','TEST-SHOP',2)],$now));
rejected(fn()=>$svc->reserve('android','TEST-CUSTOMER',request_key(2),[line('TEST-CONE','TEST-SHOP',1),line('TEST-CUP','TEST-SHOP',50)],$now));
check_p4(stock_p4($pdo,'TEST-CONE','TEST-SHOP')===[1,0],'Failed multi-line hold rolls back earlier stock hold');
rejected(fn()=>$svc->reserve('website','TEST-CUSTOMER',request_key(3),[line('TEST-CUP','TEST-MISSING',1)],$now));
rejected(fn()=>$svc->fulfil($id,$now+1));
rejected(fn()=>$svc->recordCredit($id,'TEST-BANK-000001',37574,'TEST-STAFF',$now+1));
$paid=$svc->recordCredit($id,'TEST-BANK-000001',37575,'TEST-STAFF',$now+2);
check_p4($paid['state']==='paid','Trusted fixture credit records exact amount');
check_p4($svc->recordCredit($id,'test bank 000001',37575,'TEST-STAFF',$now+1000)===$paid,'Paid replay remains idempotent');
rejected(fn()=>$svc->release($id,$now+1000,true));
check_p4($svc->fulfil($id,$now+1001)['state']==='fulfilled','Paid hold fulfils');
check_p4($svc->fulfil($id,$now+1002)['state']==='fulfilled','Fulfilment replay');
check_p4(stock_p4($pdo,'TEST-CUP','TEST-SHOP')===[7,0],'Physical stock deducted exactly once');
$other=$svc->reserve('android','TEST-CUSTOMER',request_key(4),[line('TEST-CUP','TEST-SHOP',1)],$now);
$otherId=$other['reservationId'];
rejected(fn()=>$svc->recordCredit($otherId,'TEST-BANK-000001',12525,'TEST-STAFF',$now+1));
rejected(fn()=>$svc->release($otherId,$now+10,true));
rejected(fn()=>$svc->recordCredit($otherId,'TEST-BANK-000002',12525,'TEST-STAFF',$now+900));
check_p4($svc->release($otherId,$now+900,true)['state']==='expired','Unpaid expiry releases hold');
check_p4($svc->release($otherId,$now+901,true)['state']==='expired','Expiry replay');
check_p4(stock_p4($pdo,'TEST-CUP','TEST-SHOP')===[7,0],'Expired hold releases only reserved stock');
check_p4($svc->reserve('android','TEST-CUSTOMER',request_key(4),[line('TEST-CUP','TEST-SHOP',1)],$now+901)['state']==='expired','No resurrection of expired request');
$count=$pdo->prepare('SELECT COUNT(*) FROM jic_p4_events WHERE reservation_id=?');$count->execute([$id]);
check_p4((int)$count->fetchColumn()===3,'Exactly three committed lifecycle events');

// Two independent processes compete for five synthetic items, each requests four.
// This verifies mutual exclusion using actual MySQL row locks, not a mocked race.
$children=[];
foreach([101,102] as $n) {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'--race',(string)$n],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))throw new RuntimeException('Unable to launch CI race worker.');
    fclose($pipes[0]);$children[]=[$process,$pipes];
}
$outcomes=[];
foreach($children as [$process,$pipes]){
    $outcomes[]=trim(stream_get_contents($pipes[1]));$err=stream_get_contents($pipes[2]);
    fclose($pipes[1]);fclose($pipes[2]);
    check_p4(proc_close($process)===0,'CI race worker failed: '.$err);
}
sort($outcomes);
check_p4($outcomes===['held','rejected'],'Only one competing reservation succeeds');
check_p4(stock_p4($pdo,'TEST-RACE','TEST-SHOP')===[5,4],'Competing holds cannot exceed available stock');
echo "Phase 4 synthetic reservation, reconciliation, expiry and concurrency checks passed\n";
