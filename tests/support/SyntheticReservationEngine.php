<?php
declare(strict_types=1);

final class ReservationRejected extends RuntimeException {}

/**
 * Transaction prototype restricted to CI fixture tables. It is not a live ERP endpoint
 * and must not be wired into POS, Flutter/Android, or Firebase until the migration gate.
 */
final class SyntheticReservationEngine {
    private const MAX_MINOR = 9007199254740991;
    public function __construct(private PDO $pdo) {
        if (getenv('JIC_SYNTHETIC_CI_DB') !== '1' || $pdo->query('SELECT DATABASE()')->fetchColumn() !== 'jic_phase2_ci')
            throw new LogicException('Reservation prototype is restricted to the synthetic CI database.');
    }
    private function tx(callable $operation): mixed {
        if ($this->pdo->inTransaction()) throw new LogicException('Unexpected outer transaction.');
        $this->pdo->beginTransaction();
        try { $result=$operation(); $this->pdo->commit(); return $result; }
        catch(Throwable $e) { if($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }
    private static function fixtureId(mixed $value): string {
        if(!is_string($value) || !preg_match('/^TEST-[A-Za-z0-9_-]{1,75}$/D',$value)) throw new InvalidArgumentException('Only fixture identifiers permitted.');
        return $value;
    }
    private static function lines(array $raw): array {
        if(!array_is_list($raw)||!count($raw)||count($raw)>50) throw new InvalidArgumentException('Invalid basket.');
        $indexed=[];
        foreach($raw as $line){
            if(!is_array($line)||count($line)!==3) throw new InvalidArgumentException('Invalid basket line.');
            $sku=self::fixtureId($line['sku']??null); $location=self::fixtureId($line['locationId']??null);
            $qty=$line['quantity']??null;
            if(!is_int($qty)||$qty<1||$qty>50) throw new InvalidArgumentException('Quantity outside permitted fixture range.');
            $key=$sku.'|'.$location;
            $total=($indexed[$key]['quantity']??0)+$qty;
            if($total>50) throw new InvalidArgumentException('Aggregate quantity exceeds limit.');
            $indexed[$key]=['sku'=>$sku,'locationId'=>$location,'quantity'=>$total];
        }
        ksort($indexed,SORT_STRING);
        return array_values($indexed);
    }
    private function lockHeader(int $id): array {
        $st=$this->pdo->prepare('SELECT * FROM jic_p4_reservations WHERE id=? FOR UPDATE');
        $st->execute([$id]); $row=$st->fetch(PDO::FETCH_ASSOC);
        if(!$row) throw new ReservationRejected('Reservation does not exist.');
        return $row;
    }
    private function snapshot(array $row): array {
        return ['reservationId'=>(int)$row['id'],'state'=>$row['state'],'expiresAt'=>(int)$row['expires_at'],'subtotalMinor'=>(int)$row['subtotal_minor'],'currency'=>'LKR'];
    }
    private function event(int $id,string $action,int $now): void {
        $this->pdo->prepare('INSERT INTO jic_p4_events(reservation_id,action,occurred_at) VALUES(?,?,?)')->execute([$id,$action,$now]);
    }
    private function stock(string $sku,string $location): array {
        $st=$this->pdo->prepare('SELECT * FROM jic_p4_stock WHERE sku=? AND location_id=? FOR UPDATE');
        $st->execute([$sku,$location]); $row=$st->fetch(PDO::FETCH_ASSOC);
        if(!$row) throw new ReservationRejected('Mapped location stock is unavailable.');
        return $row;
    }
    public function reserve(string $channel,string $customer,string $request,array $raw,int $now): array {
        if(!in_array($channel,['website','android'],true)) throw new InvalidArgumentException('Unsupported channel.');
        self::fixtureId($customer);
        if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/iD',$request)||$now<1) throw new InvalidArgumentException('Invalid request.');
        $request=strtolower($request);$lines=self::lines($raw);
        $digest=hash('sha256',json_encode($lines,JSON_THROW_ON_ERROR));
        return $this->tx(function()use($channel,$customer,$request,$lines,$digest,$now){
            $this->pdo->prepare("INSERT INTO jic_p4_reservations(channel,customer_ref,request_key,fingerprint,state,expires_at) VALUES(?,?,?,?,'initializing',?) ON DUPLICATE KEY UPDATE request_key=request_key")
                ->execute([$channel,$customer,$request,$digest,$now+900]);
            $st=$this->pdo->prepare('SELECT * FROM jic_p4_reservations WHERE channel=? AND customer_ref=? AND request_key=? FOR UPDATE');
            $st->execute([$channel,$customer,$request]);$header=$st->fetch(PDO::FETCH_ASSOC);
            if(!$header||!hash_equals($header['fingerprint'],$digest)) throw new ReservationRejected('Request ID is already assigned to different intent.');
            if($header['state']!=='initializing') return $this->snapshot($header);
            $id=(int)$header['id'];$subtotal=0;
            foreach($lines as $line){
                $stock=$this->stock($line['sku'],$line['locationId']);$qty=$line['quantity'];
                if((int)$stock['active']!==1 || (int)$stock['on_hand']-(int)$stock['held']<$qty) throw new ReservationRejected('Insufficient available stock.');
                $unit=(int)$stock['unit_minor'];
                if($unit<0||$unit>intdiv(self::MAX_MINOR,$qty)||$subtotal>self::MAX_MINOR-$unit*$qty) throw new ReservationRejected('Amount exceeds range.');
                $subtotal+=$unit*$qty;
                $this->pdo->prepare('UPDATE jic_p4_stock SET held=held+? WHERE sku=? AND location_id=?')->execute([$qty,$line['sku'],$line['locationId']]);
                $this->pdo->prepare('INSERT INTO jic_p4_lines(reservation_id,sku,location_id,quantity,unit_minor) VALUES(?,?,?,?,?)')->execute([$id,$line['sku'],$line['locationId'],$qty,$unit]);
            }
            $this->pdo->prepare("UPDATE jic_p4_reservations SET state='held',subtotal_minor=? WHERE id=?")->execute([$subtotal,$id]);
            $this->event($id,'held',$now);
            return $this->snapshot($this->lockHeader($id));
        });
    }
    private function moveHeld(int $id,bool $consume): void {
        $st=$this->pdo->prepare('SELECT * FROM jic_p4_lines WHERE reservation_id=? ORDER BY sku,location_id');
        $st->execute([$id]);$lines=$st->fetchAll(PDO::FETCH_ASSOC);
        if(!$lines) throw new LogicException('Reservation lines missing.');
        foreach($lines as $line){
            $stock=$this->stock($line['sku'],$line['location_id']);$qty=(int)$line['quantity'];
            if((int)$stock['held']<$qty||(int)$stock['on_hand']<$qty) throw new LogicException('Held balance requires reconciliation.');
            if($consume) $this->pdo->prepare('UPDATE jic_p4_stock SET held=held-?,on_hand=on_hand-? WHERE sku=? AND location_id=?')->execute([$qty,$qty,$line['sku'],$line['location_id']]);
            else $this->pdo->prepare('UPDATE jic_p4_stock SET held=held-? WHERE sku=? AND location_id=?')->execute([$qty,$line['sku'],$line['location_id']]);
        }
    }
    public function release(int $id,int $now,bool $expired=false): array {
        return $this->tx(function()use($id,$now,$expired){
            $h=$this->lockHeader($id);
            if(in_array($h['state'],['released','expired'],true)) return $this->snapshot($h);
            if($h['state']!=='held') throw new ReservationRejected('Paid or fulfilled reservations require reconciliation; no automatic release.');
            if($expired && $now<(int)$h['expires_at']) throw new ReservationRejected('Hold is not expired.');
            $this->moveHeld($id,false);$state=$expired?'expired':'released';
            $this->pdo->prepare('UPDATE jic_p4_reservations SET state=? WHERE id=?')->execute([$state,$id]);
            $this->event($id,$state,$now);
            return $this->snapshot($this->lockHeader($id));
        });
    }
    /** Simulated staff-recorded bank credit, NOT automated bank authentication. */
    public function recordCredit(int $id,string $reference,int $amount,string $actor,int $now): array {
        self::fixtureId($actor);
        $normalized=strtoupper(preg_replace('/[ -]+/','',trim($reference))??'');
        if(!preg_match('/^TEST[A-Z0-9]{6,100}$/D',$normalized)||$amount<=0) throw new InvalidArgumentException('Use a synthetic bank reference and exact amount.');
        $digest=hash('sha256',$normalized);
        return $this->tx(function()use($id,$digest,$amount,$actor,$now){
            $h=$this->lockHeader($id);
            if(in_array($h['state'],['paid','fulfilled'],true)){
                $st=$this->pdo->prepare('SELECT reference_hash,amount_minor FROM jic_p4_credits WHERE reservation_id=?');
                $st->execute([$id]);$credit=$st->fetch(PDO::FETCH_ASSOC);
                if($credit && hash_equals($credit['reference_hash'],$digest) && (int)$credit['amount_minor']===$amount) return $this->snapshot($h);
                throw new ReservationRejected('Existing reconciled credit differs.');
            }
            if($h['state']!=='held'||$now>=(int)$h['expires_at']) throw new ReservationRejected('Late credit requires owner reconciliation.');
            if((int)$h['subtotal_minor']!==$amount) throw new ReservationRejected('Credit does not match exact recorded subtotal.');
            try{$this->pdo->prepare('INSERT INTO jic_p4_credits(reservation_id,reference_hash,amount_minor,actor_ref) VALUES(?,?,?,?)')->execute([$id,$digest,$amount,$actor]);}
            catch(PDOException $e){if($e->getCode()==='23000') throw new ReservationRejected('Bank reference already reconciled.');throw $e;}
            $this->pdo->prepare("UPDATE jic_p4_reservations SET state='paid' WHERE id=?")->execute([$id]);
            $this->event($id,'credit_recorded',$now);
            return $this->snapshot($this->lockHeader($id));
        });
    }
    public function fulfil(int $id,int $now): array {
        return $this->tx(function()use($id,$now){
            $h=$this->lockHeader($id);
            if($h['state']==='fulfilled') return $this->snapshot($h);
            if($h['state']!=='paid') throw new ReservationRejected('Only reconciled paid holds can be fulfilled.');
            $this->moveHeld($id,true);
            $this->pdo->prepare("UPDATE jic_p4_reservations SET state='fulfilled' WHERE id=?")->execute([$id]);
            $this->event($id,'fulfilled',$now);
            return $this->snapshot($this->lockHeader($id));
        });
    }
}
