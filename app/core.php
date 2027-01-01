<?php
declare(strict_types=1);
const EDITABLE = ['official_email'=>'Official email','personal_email'=>'Personal email','mobile'=>'Mobile number','designation'=>'Designation','position_code'=>'Position ID','full_name'=>'Full name','department_id'=>'Department','unit_id'=>'Business unit','city'=>'City','country'=>'Country','hire_date'=>'Hire date'];
const ROLES = ['employee','manager','admin'];
function config(): array {
    $file=__DIR__.'/config.php';
    if (!is_file($file)) throw new RuntimeException('Setup required: see README.md.');
    $cfg=require $file;
    date_default_timezone_set($cfg['timezone'] ?? 'Asia/Kolkata');
    return $cfg;
}
function connect(array $cfg): PDO {
    return new PDO($cfg['dsn'],$cfg['db_user'],$cfg['db_password'],[
       PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
       PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
}
function q(PDO $db,string $sql,array $args=[]): PDOStatement {
    $s=$db->prepare($sql); $s->execute($args); return $s;
}
function one(PDO $db,string $sql,array $args=[]): ?array { $r=q($db,$sql,$args)->fetch(); return $r ?: null; }
function all(PDO $db,string $sql,array $args=[]): array { return q($db,$sql,$args)->fetchAll(); }
function tx(PDO $db,callable $fn): mixed {
    $db->beginTransaction(); try { $r=$fn(); $db->commit(); return $r; }
    catch(Throwable $e){ if($db->inTransaction())$db->rollBack(); throw $e; }
}
function h(mixed $v): string { return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function jsonv(array $v): string {return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
function require_ok(bool $condition,string $message='You do not have permission for this action.'): void {if(!$condition) throw new DomainException($message);}
function length_ok(string $v,int $min,int $max): bool {return strlen($v)>=$min && strlen($v)<=$max;}
function label_role(string $role): string {return ['employee'=>'End User','manager'=>'Manager','admin'=>'Admin'][$role]??$role;}
function get_employee(PDO $db,int $id,bool $lock=false): ?array {return one($db,'SELECT * FROM employees WHERE id=?'.($lock?' FOR UPDATE':''),[$id]);}
function scope(array $u,string $alias='e'): array {
    return match($u['role']){
       'admin'=>['1=1',[]],
       'manager'=>["($alias.id=? OR $alias.manager_id=?)",[$u['id'],$u['id']]],
       default=>["$alias.id=?",[$u['id']]],
    };
}
function can_view(array $u,array $e): bool {
    return $u['role']==='admin'||(int)$u['id']===(int)$e['id']||($u['role']==='manager'&&(int)$u['id']===(int)$e['manager_id']);
}
function audit(PDO $db,?int $actor,string $action,?int $subject,array $details=[]): void {
    q($db,'INSERT INTO audit_log(actor_id,action,subject_id,detail) VALUES(?,?,?,?)',[$actor,$action,$subject,jsonv($details)]);
}
function notify_employee(PDO $db,int $id,string $message): void {
    q($db,'INSERT INTO notifications(employee_id,message) VALUES(?,?)',[$id,$message]);
    q($db,'INSERT INTO email_outbox(employee_id,message) VALUES(?,?)',[$id,$message]);
}
function notify_admins(PDO $db,string $message): void {
    foreach(all($db,"SELECT id FROM employees WHERE role='admin' AND active=1") as $e) notify_employee($db,(int)$e['id'],$message);
}
function valid_code(string $code): bool {return (bool)preg_match('/^[A-Z0-9-]{3,32}$/D',$code);}
function valid_password(string $p): bool {return strlen($p)>=12&&strlen($p)<=72;}
function normalize_field(PDO $db,string $field,mixed $raw): mixed {
    require_ok(is_string($raw)||is_int($raw)||$raw===null,'Invalid field input.');
    $v=trim((string)$raw);
    if(in_array($field,['official_email','personal_email'],true)){
        if($v==='')return null; $v=strtolower($v);
        require_ok(strlen($v)<=191&&filter_var($v,FILTER_VALIDATE_EMAIL)!==false,'Enter a valid email address.');
    }elseif($field==='mobile'){
        if($v==='')return null; require_ok((bool)preg_match('/^\+?[0-9]{7,15}$/D',$v),'Mobile must contain 7–15 digits, optionally prefixed with +.');
    }elseif($field==='position_code'||$field==='employee_code'){
        $v=strtoupper($v); require_ok(valid_code($v),'ID must contain 3–32 uppercase letters, numbers or hyphens.');
    }elseif($field==='department_id'||$field==='unit_id'){
        require_ok(ctype_digit($v)&& (int)$v>0,'Select a valid organizational unit.'); $v=(int)$v;
        $table=$field==='department_id'?'departments':'business_units';
        require_ok(one($db,"SELECT id FROM $table WHERE id=?",[$v])!==null,'Unknown organizational unit.');
    }elseif($field==='hire_date'){
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$v);
        require_ok($date!==false&&$date->format('Y-m-d')===$v&&$v<=date('Y-m-d'),'Enter a valid hire date not in the future.');
    }else{
        $max=match($field){'full_name'=>120,'designation'=>100,'city','country'=>80,default=>0};
        require_ok($max>0&&length_ok($v,1,$max)&&!preg_match('/[\x00-\x1F\x7F]/',$v),'Invalid '.($field).'.');
    }
    return $v;
}
function field_value(array $e,string $f): mixed {return in_array($f,['department_id','unit_id'],true)?(int)$e[$f]:$e[$f];}
function unique_fields(PDO $db,array $fields,int $id=0): void {
    foreach(['employee_code','position_code','official_email'] as $f) if(array_key_exists($f,$fields)&&$fields[$f]!==null){
        require_ok(one($db,"SELECT id FROM employees WHERE $f=? AND id<>?",[$fields[$f],$id])===null,'Duplicate '.str_replace('_',' ',$f).'.');
    }
}
function create_request(PDO $db,array $u,int $employeeId,array $raw,string $reason): int {
    require_ok(length_ok(trim($reason),5,500),'Give a reason (5–500 characters).');
    return tx($db,function()use($db,$u,$employeeId,$raw,$reason){
        $e=get_employee($db,$employeeId,true);
        require_ok($e!==null&&$e['active']&&$u['role']!=='admin'&&can_view($u,$e));
        $manager=get_employee($db,(int)$e['manager_id']);
        require_ok($manager!==null&&$manager['active']&&$manager['role']==='manager'&&(int)$manager['id']!==$employeeId,'No valid reviewing manager assigned.');
        require_ok(!one($db,"SELECT id FROM change_requests WHERE employee_id=? AND status IN ('pending_manager','pending_admin')",[$employeeId]),'An open request already exists for this employee.');
        $old=[];$new=[];
        foreach($raw as $f=>$v){
            require_ok(isset(EDITABLE[$f]),'Invalid change field.');
            $value=normalize_field($db,$f,$v);
            if($value!==field_value($e,$f)){ $old[$f]=field_value($e,$f); $new[$f]=$value; }
        }
        require_ok(count($new)>0,'No changed fields were provided.');
        unique_fields($db,$new,$employeeId);
        $endorsed=$u['role']==='manager'&&(int)$u['id']===(int)$manager['id'];
        $status=$endorsed?'pending_admin':'pending_manager';
        q($db,'INSERT INTO change_requests(employee_id,requester_id,manager_id,old_values,new_values,reason,status,manager_note,manager_reviewed_at) VALUES(?,?,?,?,?,?,?,?,?)',[$employeeId,$u['id'],$manager['id'],jsonv($old),jsonv($new),trim($reason),$status,$endorsed?'Manager submitted and endorsed the team change.':null,$endorsed?date('Y-m-d H:i:s'):null]);
        $id=(int)$db->lastInsertId();
        audit($db,(int)$u['id'],'request.submitted',$employeeId,['request'=>$id,'fields'=>array_keys($new),'manager_endorsed'=>$endorsed]);
        if($endorsed)notify_admins($db,"Request #$id awaits final approval.");
        else notify_employee($db,(int)$manager['id'],"Request #$id awaits your review.");
        notify_employee($db,$employeeId,"Change request #$id submitted.");
        return $id;
    });
}
function review_request(PDO $db,array $u,int $id,string $decision,string $note): void {
    require_ok(in_array($decision,['approve','reject'],true),'Invalid decision.');
    $note=trim($note); require_ok(strlen($note)<=500&&($decision!=='reject'||strlen($note)>=5),'Rejection requires a reason of at least 5 characters.');
    tx($db,function()use($db,$u,$id,$decision,$note){
        $r=one($db,'SELECT * FROM change_requests WHERE id=?',[$id]);
        require_ok($r!==null,'Request not found.');
        // Lock in employee -> request order, matching request creation.
        $employee=get_employee($db,(int)$r['employee_id'],true);
        $r=one($db,'SELECT * FROM change_requests WHERE id=? FOR UPDATE',[$id]);
        require_ok($employee!==null&&$employee['active'],'Employee is inactive.');
        $managerStage=$u['role']==='manager'&&$r['status']==='pending_manager'&&(int)$r['manager_id']===(int)$u['id']&&(int)$employee['manager_id']===(int)$u['id']&&(int)$r['employee_id']!==(int)$u['id']&&(int)$r['requester_id']!==(int)$u['id'];
        $adminStage=$u['role']==='admin'&&$r['status']==='pending_admin'&&(int)$r['employee_id']!==(int)$u['id']&&(int)$r['requester_id']!==(int)$u['id']&&(int)$r['manager_id']!==(int)$u['id'];
        require_ok($managerStage||$adminStage,'Request is not in your approval queue.');
        if($managerStage){
            $status=$decision==='approve'?'pending_admin':'rejected';
            q($db,'UPDATE change_requests SET status=?,manager_note=?,manager_reviewed_at=NOW() WHERE id=?',[$status,$note,$id]);
            if($status==='pending_admin')notify_admins($db,"Request #$id passed manager review.");
        }else{
            $status=$decision==='approve'?'approved':'rejected';
            if($status==='approved'){
                $old=json_decode($r['old_values'],true,512,JSON_THROW_ON_ERROR);
                $new=json_decode($r['new_values'],true,512,JSON_THROW_ON_ERROR);
                require_ok(is_array($new)&&count($new)>0,'Request has no changes.');
                foreach($old as $f=>$v)require_ok(isset(EDITABLE[$f])&&field_value($employee,$f)===$v,'Record changed since submission; reject and resubmit.');
                foreach($new as $f=>$v){require_ok(isset(EDITABLE[$f]),'Invalid saved field.');$new[$f]=normalize_field($db,$f,$v);}
                unique_fields($db,$new,(int)$employee['id']);
                $set=implode(',',array_map(fn($f)=>"$f=?",array_keys($new)));
                q($db,"UPDATE employees SET $set WHERE id=?",[...array_values($new),$employee['id']]);
            }
            q($db,'UPDATE change_requests SET status=?,admin_note=?,admin_id=?,admin_reviewed_at=NOW() WHERE id=?',[$status,$note,$u['id'],$id]);
        }
        audit($db,(int)$u['id'],$managerStage?'request.manager_'.$decision:'request.admin_'.$decision,(int)$employee['id'],['request'=>$id,'status'=>$status]);
        notify_employee($db,(int)$employee['id'],"Request #$id: ".str_replace('_',' ',$status).'.');
        if((int)$r['requester_id']!==(int)$employee['id'])notify_employee($db,(int)$r['requester_id'],"Request #$id: ".str_replace('_',' ',$status).'.');
    });
}
function add_employee(PDO $db,array $raw,string $password,?int $actor=null): int {
    require_ok(valid_password($password),'Temporary password must be 12–72 characters.');
    $data=[];
    foreach(['employee_code',...array_keys(EDITABLE)] as $f)$data[$f]=normalize_field($db,$f,$raw[$f]??'');
    $role=$raw['role']??'employee'; require_ok(in_array($role,ROLES,true),'Invalid role.');
    $managerRaw=trim((string)($raw['manager_id']??'')); require_ok($managerRaw===''||ctype_digit($managerRaw),'Invalid manager.');
    $managerId=$managerRaw===''?null:(int)$managerRaw;
    if($managerId!==null){$m=get_employee($db,$managerId);require_ok($m!==null&&$m['active']&&$m['role']==='manager','Manager must be active.');}
    if($role==='employee')require_ok($managerId!==null,'Assign an active manager.');
    unique_fields($db,$data);
    $data['role']=$role;$data['manager_id']=$managerId;$data['password_hash']=password_hash($password,PASSWORD_DEFAULT);
    $cols=implode(',',array_keys($data));$slots=implode(',',array_fill(0,count($data),'?'));
    q($db,"INSERT INTO employees($cols) VALUES($slots)",array_values($data));
    $id=(int)$db->lastInsertId();audit($db,$actor,'employee.created',$id,['role'=>$role,'manager_id'=>$managerId]);
    return $id;
}
function change_account(PDO $db,array $u,int $id,string $role,?int $managerId,bool $active): void {
    require_ok($u['role']==='admin'&&(int)$u['id']!==$id&&in_array($role,ROLES,true),'You cannot change your own account or role.');
    tx($db,function()use($db,$u,$id,$role,$managerId,$active){
        // Lock the hierarchy so concurrent assignments cannot introduce cycles.
        $records=all($db,'SELECT id,role,manager_id,active FROM employees ORDER BY id FOR UPDATE');
        $by=[];foreach($records as $record)$by[(int)$record['id']]=$record;
        $e=$by[$id]??null; require_ok($e!==null,'Employee not found.');
        if($active&&$role==='employee')require_ok($managerId!==null,'Assign a manager.');
        if($managerId!==null){
            $m=$by[$managerId]??null;require_ok($m!==null&&$m['active']&&$m['role']==='manager'&&$managerId!==$id,'Invalid manager.');
            $seen=[$id=>true];$cursor=$managerId;
            while($cursor!==null){require_ok(!isset($seen[$cursor]),'Reporting cycle is not allowed.');$seen[$cursor]=true;$next=$by[$cursor]['manager_id']??null;$cursor=$next===null?null:(int)$next;}
        }
        if(!$active||$role!=='manager') require_ok(!one($db,'SELECT id FROM employees WHERE manager_id=? AND active=1 LIMIT 1',[$id]),'Reassign active reports first.');
        require_ok(!one($db,"SELECT id FROM change_requests WHERE (employee_id=? OR manager_id=?) AND status IN ('pending_manager','pending_admin') LIMIT 1",[$id,$id]),'Resolve outstanding requests first.');
        q($db,'UPDATE employees SET role=?,manager_id=?,active=?,auth_version=auth_version+1 WHERE id=?',[$role,$managerId,(int)$active,$id]);
        audit($db,(int)$u['id'],'account.updated',$id,['before'=>$e,'after'=>['role'=>$role,'manager_id'=>$managerId,'active'=>$active]]);
    });
}
function safe_csv_cell(mixed $v): string {
    $s=(string)($v??'');return preg_match('/^[\s]*[=+\-@]/',$s)||preg_match('/^[\t\r\n]/',$s)?"'".$s:$s;
}
function login_key(string $s): string {return hash('sha256',strtolower($s));}
function attempt_login(PDO $db,string $identifier,string $password,string $ip): ?array {
    $identifier=trim($identifier);
    $keys=[login_key('ip:'.$ip),login_key('id:'.$identifier)];
    $dummy='$2y$10$N9qo8uLOickgx2ZMRZoMyeIjZAgcfl7p92ldGxad68LJZdL17lhWy';
    return tx($db,function()use($db,$keys,$identifier,$password,$dummy){
        sort($keys);
        foreach($keys as $key){
            q($db,'INSERT IGNORE INTO login_attempts(key_hash,attempts,window_start) VALUES(?,0,NOW())',[$key]);
            q($db,'UPDATE login_attempts SET attempts=0,window_start=NOW() WHERE key_hash=? AND window_start < NOW()-INTERVAL 15 MINUTE',[$key]);
            $r=one($db,'SELECT attempts FROM login_attempts WHERE key_hash=? FOR UPDATE',[$key]);
            if((int)$r['attempts']>=8)return null;
        }
        $e=one($db,'SELECT * FROM employees WHERE employee_code=? OR official_email=? LIMIT 1',[$identifier,strtolower($identifier)]);
        $verified=password_verify($password,$e['password_hash']??$dummy);
        if(!$e||!$e['active']||!$verified){foreach($keys as $key)q($db,'UPDATE login_attempts SET attempts=attempts+1 WHERE key_hash=?',[$key]);return null;}
        q($db,'DELETE FROM login_attempts WHERE key_hash IN (?,?)',$keys);
        audit($db,(int)$e['id'],'auth.login',(int)$e['id']);
        return $e;
    });
}
