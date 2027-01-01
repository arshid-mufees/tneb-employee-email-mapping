<?php
declare(strict_types=1);
require __DIR__.'/app/core.php';
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; img-src 'self'; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Cache-Control: no-store');
try{$cfg=config();$db=connect($cfg);}catch(Throwable $e){http_response_code(503);exit('<h1>Setup required</h1><p>Complete the installation in README.md, then refresh.</p>');}
session_name('TNEB_PORTFOLIO');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Strict']);
ini_set('session.use_strict_mode','1');session_start();
function post(string $key,string $default=''): string {return is_string($_POST[$key]??null)?$_POST[$key]:$default;}
function get(string $key,string $default=''): string {return is_string($_GET[$key]??null)?$_GET[$key]:$default;}
function csrf(): string {return '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">';}
function form_start(string $action,string $extra=''): string {return '<form method="post" '.$extra.'>'.csrf().'<input type="hidden" name="action" value="'.h($action).'">';}
function go(string $page='dashboard',array $extra=[]): never {header('Location: ?'.http_build_query(['page'=>$page]+$extra));exit;}
function flash(string $msg,string $type='success'):void{$_SESSION['flash']=['msg'=>$msg,'type'=>$type];}
function err(string $msg):never{http_response_code(403);exit('<h1>Access denied</h1><p>'.h($msg).'</p><a href="?">Return to dashboard</a>');}
function status_tag(string $s):string{return '<span class="tag '.h($s).'">'.h(ucwords(str_replace('_',' ',$s))).'</span>';}
function opts(array $rows,mixed $selected=null):string{$out='';foreach($rows as $r)$out.='<option value="'.h($r['id']).'" '.((string)$selected===(string)$r['id']?'selected':'').'>'.h($r['name']).'</option>';return $out;}
function form_field(string $f,string $name,mixed $v,array $deps,array $units,bool $required=true):string{
    if($f==='department_id'||$f==='unit_id')return '<label>'.h($name).'<select name="'.h($f).'" required>'.opts($f==='department_id'?$deps:$units,$v).'</select></label>';
    $type=match($f){'official_email','personal_email'=>'email','hire_date'=>'date',default=>'text'};
    return '<label>'.h($name).'<input name="'.h($f).'" type="'.$type.'" value="'.h($v).'" '.($required?'required':'').' maxlength="191"></label>';
}
function field_text(string $f,mixed $value,array $deps,array $units):string{
    if($f==='department_id'||$f==='unit_id')foreach($f==='department_id'?$deps:$units as $row)if((string)$row['id']===(string)$value)return $row['name'];
    return $value===null||$value===''?'—':(string)$value;
}
function scoped_records(PDO $db,array $u):array{
    [$where,$params]=scope($u);
    return all($db,"SELECT e.id,e.employee_code,e.position_code,e.full_name,e.designation,e.official_email,e.personal_email,e.mobile,e.city,e.country,e.hire_date,e.role,e.active,d.name AS department,b.name AS business_unit,m.full_name AS manager FROM employees e JOIN departments d ON d.id=e.department_id JOIN business_units b ON b.id=e.unit_id LEFT JOIN employees m ON m.id=e.manager_id WHERE $where ORDER BY e.employee_code",$params);
}
$_SESSION['csrf']??=bin2hex(random_bytes(32));
$u=null;
if(isset($_SESSION['uid'])&&time()-(int)($_SESSION['last']??0)<1800){
    $possible=get_employee($db,(int)$_SESSION['uid']);
    if($possible&&$possible['active']&&(int)$possible['auth_version']===(int)($_SESSION['version']??0)){$u=$possible;$_SESSION['last']=time();}
}
if(!$u&&isset($_SESSION['uid'])){session_unset();session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}
$page=get('page','dashboard');
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!hash_equals($_SESSION['csrf'],post('csrf')))err('Invalid or expired request token.');
    $action=post('action');
    try{
        if($action==='login'){
            require_ok(!$u,'Already signed in.');
            $user=attempt_login($db,post('identifier'),post('password'),$_SERVER['REMOTE_ADDR']??'unknown');
            require_ok($user!==null,'Invalid login or too many attempts. Please retry later.');
            session_regenerate_id(true);$_SESSION=['uid'=>$user['id'],'version'=>$user['auth_version'],'last'=>time(),'csrf'=>bin2hex(random_bytes(32))];go($user['must_change']?'password':'dashboard');
        }
        require_ok($u!==null,'Sign in first.');
        if($action==='logout'){session_unset();session_destroy();go();}
        if($action==='password'){
            $new=post('new_password');require_ok(password_verify(post('current_password'),$u['password_hash']),'Current password is incorrect.');
            require_ok(valid_password($new)&&$new===post('confirm_password')&&!password_verify($new,$u['password_hash']),'Use a different 12–72 character password and confirm it.');
            tx($db,function()use($db,$u,$new){q($db,'UPDATE employees SET password_hash=?,must_change=0,auth_version=auth_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$u['id']]);audit($db,(int)$u['id'],'auth.password_changed',(int)$u['id']);});
            session_regenerate_id(true);$_SESSION['version']=(int)$u['auth_version']+1;flash('Password updated.');go();
        }
        require_ok(!$u['must_change'],'Change your temporary password first.');
        switch($action){
            case 'request':
                $raw=[];foreach(EDITABLE as $field=>$label)if(isset($_POST[$field])&&is_string($_POST[$field]))$raw[$field]=$_POST[$field];
                $id=create_request($db,$u,(int)post('employee_id'),$raw,post('reason'));
                flash("Request #$id submitted.");go('requests');
            case 'review':
                review_request($db,$u,(int)post('request_id'),post('decision'),post('note'));flash('Review recorded.');go('requests');
            case 'read_notifications':
                q($db,'UPDATE notifications SET read_at=NOW() WHERE employee_id=? AND read_at IS NULL',[$u['id']]);go('notifications');
            case 'add_employee':
                require_ok($u['role']==='admin');
                tx($db,fn()=>add_employee($db,$_POST,post('temporary_password'),(int)$u['id']));
                flash('Employee account created.');go('employees');
            case 'account':
                require_ok($u['role']==='admin');
                change_account($db,$u,(int)post('employee_id'),post('role'),post('manager_id')===''?null:(int)post('manager_id'),post('active')==='1');
                flash('Account permissions updated.');go('employees');
            case 'reset_password':
                require_ok($u['role']==='admin');
                $id=(int)post('employee_id');$p=post('temporary_password');
                require_ok($id!==(int)$u['id']&&valid_password($p),'Use a temporary password of 12–72 characters for another account.');
                require_ok(get_employee($db,$id)!==null,'Employee not found.');
                tx($db,function()use($db,$u,$id,$p){q($db,'UPDATE employees SET password_hash=?,must_change=1,auth_version=auth_version+1 WHERE id=?',[password_hash($p,PASSWORD_DEFAULT),$id]);audit($db,(int)$u['id'],'auth.password_reset',$id);});
                flash('Temporary password set.');go('employee',['id'=>$id]);
            case 'org':
                require_ok($u['role']==='admin');
                $kind=post('kind');require_ok(in_array($kind,['departments','business_units'],true),'Invalid type.');
                $name=trim(post('name'));require_ok(length_ok($name,2,100),'Enter a name between 2 and 100 characters.');
                tx($db,function()use($db,$u,$kind,$name){q($db,"INSERT INTO $kind(name) VALUES(?)",[$name]);audit($db,(int)$u['id'],'organization.created',null,['type'=>$kind,'name'=>$name]);});
                flash('Organization entry added.');go('organization');
            case 'import':
                require_ok($u['role']==='admin');
                $file=$_FILES['csv']??null;$p=post('temporary_password');
                require_ok($file&&$file['error']===UPLOAD_ERR_OK&&$file['size']<=524288&&is_uploaded_file($file['tmp_name']),'Choose a CSV file up to 512 KB.');
                require_ok(valid_password($p),'Set a 12–72 character temporary password.');
                $expected=['employee_code','position_code','full_name','designation','department_id','unit_id','city','country','hire_date','official_email','personal_email','mobile','manager_id'];
                $handle=fopen($file['tmp_name'],'rb');require_ok($handle!==false,'Cannot read CSV.');
                $head=fgetcsv($handle,0,',','"',''); if(is_array($head))$head[0]=preg_replace('/^\xEF\xBB\xBF/','',$head[0]);
                require_ok($head===$expected,'CSV columns must match the supplied import template.');
                $rows=[];while(($row=fgetcsv($handle,0,',','"',''))!==false){if($row===[null])continue;require_ok(count($row)===count($expected)&&count($rows)<500,'Invalid columns or over 500 rows.');$rows[]=array_combine($expected,$row);}
                fclose($handle);require_ok(count($rows)>0,'No employee rows.');
                tx($db,function()use($db,$rows,$p,$u){foreach($rows as $row)add_employee($db,$row+['role'=>'employee'],$p,(int)$u['id']);audit($db,(int)$u['id'],'employee.import',null,['count'=>count($rows)]);});
                flash(count($rows).' employee accounts imported.');go('employees');
            default:throw new DomainException('Unknown action.');
        }
    }catch(DomainException $e){flash($e->getMessage(),'error');go($u?($u['must_change']?'password':(in_array($page,['employees','employee','requests','organization','import','password'],true)?$page:'dashboard')):'dashboard',$page==='employee'?['id'=>get('id')]:[]);}
    catch(Throwable $e){error_log($e->getMessage());flash('Unable to complete the operation. Check the input and database constraints.','error');go($u?($u['must_change']?'password':'dashboard'):'dashboard');}
}
$flash=$_SESSION['flash']??null;unset($_SESSION['flash']);
if($u&&$u['must_change'])$page='password';
if($u&&in_array($page,['audit','organization','import','outbox','add'],true)&&$u['role']!=='admin')err('Admin access required.');
if($u&&$page==='employee'){
    $target=get_employee($db,(int)get('id'));
    if(!$target||!can_view($u,$target))err('Employee record outside your access scope.');
}
if($page==='export'){
    if(!$u||$u['must_change'])err('Sign in and change your password.');
    audit($db,(int)$u['id'],'employee.export',null,['scope'=>$u['role']]);
    $rows=scoped_records($db,$u);header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="employee-mapping.csv"');
    $out=fopen('php://output','w');
    $headers=['employee_code','position_code','full_name','designation','department','business_unit','official_email','personal_email','mobile','city','country','hire_date','role','active','manager'];
    fputcsv($out,$headers,',','"','');foreach($rows as $r)fputcsv($out,array_map(fn($k)=>safe_csv_cell($r[$k]),$headers),',','"','');fclose($out);exit;
}
$deps=$u?all($db,'SELECT * FROM departments ORDER BY name'):[];$units=$u?all($db,'SELECT * FROM business_units ORDER BY name'):[];
$managers=$u&&$u['role']==='admin'?all($db,"SELECT id,CONCAT(employee_code,' · ',full_name) AS name FROM employees WHERE role='manager' AND active=1 ORDER BY employee_code"):[];
function nav_link(string $id,string $label,string $symbol,string $active):void{echo '<a href="?page='.h($id).'" class="navitem '.($id===$active?'selected':'').'"><span class="navsymbol">'.h($symbol).'</span>'.h($label).'</a>';}
function logo():void{
    if(is_file(__DIR__.'/assets/tnpdcl-logo.webp'))echo '<img class="brandmark" src="assets/tnpdcl-logo.webp" alt="TNPDCL emblem">';
    elseif(is_file(__DIR__.'/assets/tnpdcl-logo.php'))echo '<img class="brandmark" src="assets/tnpdcl-logo.php" alt="TNPDCL emblem">';
    elseif(is_file(__DIR__.'/assets/tneb-logo.png'))echo '<img class="brandmark" src="assets/tneb-logo.png" alt="Corporation emblem">';
    else echo '<span class="brandmark fallback" aria-label="Electricity services">ϟ</span>';
}
function masthead():void{ ?>
<header class="masthead">
    <a class="masthead-brand" href="?" aria-label="Employee Email Mapping home">
        <?php logo(); ?>
        <span class="masthead-copy"><strong>Tamil Nadu Power Distribution Corporation Limited</strong><span>TNPDCL <span class="masthead-separator">|</span> Data Centre</span></span>
    </a>
    <div class="masthead-context"><strong>Employee Services</strong><span>Employee Email Mapping System</span></div>
</header>
<?php }
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Employee Email Mapping System | TNPDCL Data Centre</title><link rel="stylesheet" href="assets/style.css?v=1.1"><script src="assets/app.js?v=1.1" defer></script></head>
<body>
<?php masthead(); ?>
<?php if(!$u): ?>
<div class="portal-band"><span>Employee Email Mapping System</span><span class="portal-band-right">Data Centre</span></div>
<main class="login-shell">
    <section class="login-hero">
        <p class="kicker">EMPLOYEE SERVICES</p>
        <h1>Employee Email<br>Mapping System</h1>
        <p class="hero-copy">Manage official email mappings, employee information and correction requests through a centralized employee services portal.</p>
        <div class="hero-line"></div>
        <div class="service-list">
            <div class="service-row"><span class="service-icon">✉</span><div><strong>Email mapping</strong><small>View and maintain official employee email details.</small></div></div>
            <div class="service-row"><span class="service-icon">▤</span><div><strong>Employee information</strong><small>Access records according to your assigned role.</small></div></div>
            <div class="service-row"><span class="service-icon">⇄</span><div><strong>Approval workflow</strong><small>Submit and track changes through manager and admin review.</small></div></div>
        </div>
    </section>
    <section class="login-content"><div class="login-card">
        <div class="login-card-bar"><span>Employee login</span><button class="iconbutton" id="theme-toggle" type="button" aria-label="Toggle light or dark mode">◐</button></div>
        <div class="login-card-body"><h2>Welcome back</h2><p class="muted">Sign in with your employee ID or official email.</p>
<?php if($flash):?><div class="alert <?=h($flash['type'])?>"><?=h($flash['msg'])?></div><?php endif;?>
<?=form_start('login')?><label>Employee ID or official email<input name="identifier" autocomplete="username" required maxlength="191" placeholder="EMP0001"></label><label>Password<input type="password" name="password" autocomplete="current-password" required maxlength="72"></label><button class="primary full">Sign in</button></form>
<div class="login-footer">Access is restricted to registered employee accounts.</div></div></div></section></main>
<footer class="portal-footer">Employee Email Mapping System <span>·</span> Data Centre</footer>
<?php else:
$unread=one($db,'SELECT COUNT(*) AS n FROM notifications WHERE employee_id=? AND read_at IS NULL',[$u['id']])['n'];
?>
<div class="portal-band"><span>Employee Email Mapping System</span><span class="portal-band-right">Data Centre <span class="band-divider">|</span> <?=h(label_role($u['role']))?></span></div>
<div class="app"><aside class="sidebar" id="portal-sidebar"><div class="navheading">Navigation</div><p class="navlabel">EMPLOYEE SERVICES</p>
<?php nav_link('dashboard','Overview','⌂',$page); nav_link('employees',$u['role']==='employee'?'My record':'Employee directory','▤',$page);nav_link('requests','Change requests','⇄',$page);nav_link('notifications','Notifications'.($unread?" ($unread)":''),'◉',$page);?>
<?php if($u['role']==='admin'):?><p class="navlabel">ADMINISTRATION</p><?php nav_link('organization','Organization','▦',$page);nav_link('import','CSV import','↑',$page);nav_link('audit','Audit log','≡',$page);nav_link('outbox','Email queue','✉',$page);endif;?>
<p class="navlabel">ACCOUNT</p><?php nav_link('password','Change password','⚿',$page);?><div class="sidebottom"><span class="dot"></span> Signed in <small><?=h($u['employee_code'])?> · <?=h(label_role($u['role']))?></small></div></aside>
<div class="workspace"><header class="topbar"><button type="button" class="secondary menu-toggle" id="menu-toggle" aria-controls="portal-sidebar" aria-expanded="false">☰ Menu</button><div class="crumb">Employee information services <span>/ <?=h(ucwords(str_replace('_',' ',$page)))?></span></div><div class="topactions"><button class="iconbutton" id="theme-toggle" type="button" aria-label="Toggle light or dark mode">◐</button><div class="avatar"><?=h(strtoupper(substr($u['full_name'],0,1)))?></div><div class="identity"><strong><?=h($u['full_name'])?></strong><small><?=h(label_role($u['role']))?></small></div><?=form_start('logout')?><button class="secondary">Sign out</button></form></div></header><main class="main">
<?php if($flash):?><div class="alert <?=h($flash['type'])?>" role="status"><?=h($flash['msg'])?></div><?php endif;?>
<?php if($page==='dashboard'):
$records=scoped_records($db,$u);$active=array_values(array_filter($records,fn($e)=>$e['active']));$mapped=count(array_filter($active,fn($e)=>$e['official_email']!==null));
$reqWhere=match($u['role']){'admin'=>"status='pending_admin'",'manager'=>"manager_id=? AND status='pending_manager'",default=>"employee_id=? AND status IN ('pending_manager','pending_admin')"};
$params=$u['role']==='admin'?[]:[$u['id']];$pending=(int)one($db,"SELECT COUNT(*) AS n FROM change_requests WHERE $reqWhere",$params)['n'];
?>
<div class="heading"><div><p class="kicker">EMPLOYEE SERVICES</p><h1>Overview</h1><p class="muted">Welcome, <?=h(explode(' ',$u['full_name'])[0])?>. Manage information securely.</p></div><a class="primary" href="?page=employees"><?= $u['role']==='employee'?'My employee record':'View employee directory'?> →</a></div>
<div class="stats"><div class="stat"><span>Active records</span><strong><?=count($active)?></strong><small><?=h(label_role($u['role']))?> access scope</small></div><div class="stat"><span>Emails mapped</span><strong><?=$mapped?></strong><small>Official email assigned</small></div><div class="stat"><span>Unmapped</span><strong><?=count($active)-$mapped?></strong><small>Awaiting email mapping</small></div><div class="stat"><span>Pending requests</span><strong><?=$pending?></strong><small>Within your workflow</small></div></div>
<div class="dashboard-grid"><section class="panel"><div class="panelhead"><h2>Mapping coverage</h2><span class="tag approved"><?=count($active)?round($mapped/count($active)*100):0?>%</span></div><p class="muted">Active employee records with an official email.</p><progress max="<?=max(1,count($active))?>" value="<?=$mapped?>"></progress><div class="split"><span><?=$mapped?> Mapped</span><span><?=count($active)-$mapped?> Unmapped</span></div><div class="rule"></div><h3>Departments in scope</h3><?php $groups=array_count_values(array_column($active,'department'));arsort($groups);foreach($groups as $name=>$n):?><div class="department-row"><span><?=h($name)?></span><b><?=$n?></b></div><?php endforeach;?></section><section class="panel"><div class="panelhead"><h2>Approval workflow</h2><a href="?page=requests">View requests</a></div><div class="timeline"><div><b>01</b><span><strong>Submit correction</strong><small>Employee or assigned manager proposes changes.</small></span></div><div><b>02</b><span><strong>Manager review</strong><small>Assigned manager verifies the request.</small></span></div><div><b>03</b><span><strong>Admin decision</strong><small>Final approval updates the database.</small></span></div></div><p class="muted">Every decision is recorded in the audit trail.</p></section></div>
<section class="panel"><div class="panelhead"><h2><?= $u['role']==='employee'?'My employee record':'Employee directory preview'?></h2><a href="?page=employees">View directory</a></div><div class="tablewrap"><table><thead><tr><th>Employee</th><th>Position ID</th><th>Designation</th><th>Mapping</th></tr></thead><tbody><?php foreach(array_slice($records,0,6) as $e):?><tr><td><a class="employee-name" href="?page=employee&id=<?=$e['id']?>"><?=h($e['full_name'])?></a><small><?=h($e['employee_code'])?></small></td><td><?=h($e['position_code'])?></td><td><?=h($e['designation'])?></td><td><?=status_tag($e['official_email']?'mapped':'unmapped')?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($page==='employees'):
$records=scoped_records($db,$u);$search=trim(get('search'));$dep=get('department');$mapping=get('mapping');$sort=get('sort','employee_code');
$records=array_values(array_filter($records,function($e)use($search,$dep,$mapping){$str=implode(' ',array_map(fn($v)=>(string)$v,$e));return ($search===''||stripos($str,$search)!==false)&&($dep===''||$e['department']===$dep)&&($mapping===''||($mapping==='mapped'?(bool)$e['official_email']:($mapping==='unmapped'?!$e['official_email']:!$e['active'])));}));
if(in_array($sort,['employee_code','full_name','designation','department'],true))usort($records,fn($a,$b)=>strnatcasecmp($a[$sort],$b[$sort]));
?>
<div class="heading"><div><p class="kicker">DIRECTORY</p><h1><?=$u['role']==='employee'?'My employee record':'Employee directory'?></h1><p class="muted"><?=count($records)?> matching records · <?=h(label_role($u['role']))?> scope</p></div><div class="buttonrow"><a class="secondary" href="?page=export">Export my scope CSV</a><?php if($u['role']==='admin'):?><a class="primary" href="?page=add">+ Add employee</a><?php endif;?></div></div>
<section class="panel"><form method="get" class="filters"><input type="hidden" name="page" value="employees"><label>Search<input name="search" value="<?=h($search)?>" placeholder="Name, ID, email…"></label><label>Department<select name="department"><option value="">All departments</option><?php foreach($deps as $d):?><option <?= $dep===$d['name']?'selected':''?>><?=h($d['name'])?></option><?php endforeach;?></select></label><label>Mapping<select name="mapping"><option value="">All</option><?php foreach(['mapped','unmapped','inactive'] as $m):?><option value="<?=$m?>" <?=$mapping===$m?'selected':''?>><?=ucfirst($m)?></option><?php endforeach;?></select></label><label>Sort<select name="sort"><?php foreach(['employee_code'=>'Employee ID','full_name'=>'Name','designation'=>'Designation','department'=>'Department'] as $f=>$label):?><option value="<?=$f?>" <?=$sort===$f?'selected':''?>><?=$label?></option><?php endforeach;?></select></label><button class="primary">Apply</button><a href="?page=employees" class="secondary">Reset</a></form>
<div class="rule"></div><div class="tablewrap"><table><thead><tr><th>Employee / ID</th><th>Position ID</th><th>Department & role</th><th>Official email</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($records as $e):?><tr><td><strong><?=h($e['full_name'])?></strong><small><?=h($e['employee_code'])?></small></td><td><?=h($e['position_code'])?></td><td><?=h($e['department'])?><small><?=h($e['designation'])?></small></td><td><?=h($e['official_email']??'Not mapped')?></td><td><?=status_tag(!$e['active']?'inactive':($e['official_email']?'mapped':'unmapped'))?></td><td><a href="?page=employee&id=<?=$e['id']?>">Open →</a></td></tr><?php endforeach;?></tbody></table><?php if(!$records):?><p class="empty">No matching records.</p><?php endif;?></div></section>
<?php elseif($page==='employee'):
$e=get_employee($db,(int)get('id'));if(!$e||!can_view($u,$e))err('Employee record outside your access scope.');
?>
<div class="heading"><div><a href="?page=employees" class="muted">← Directory</a><h1><?=h($e['full_name'])?></h1><p class="muted"><?=h($e['employee_code'])?> · <?=h($e['designation'])?></p></div><?=status_tag($e['active']?'active':'inactive')?></div>
<section class="panel"><div class="panelhead"><h2>Employee details</h2><?=status_tag($e['official_email']?'mapped':'unmapped')?></div><div class="detail-grid"><div><small>Employee ID</small><strong><?=h($e['employee_code'])?></strong></div><?php foreach(EDITABLE as $f=>$label):?><div><small><?=h($label)?></small><strong><?=h(field_text($f,$e[$f],$deps,$units))?></strong></div><?php endforeach;?><div><small>Access level</small><strong><?=h(label_role($e['role']))?></strong></div><div><small>Reporting manager</small><strong><?=h(get_employee($db,(int)$e['manager_id'])['full_name']??'Not assigned')?></strong></div></div></section>
<?php if($u['role']!=='admin'&&$e['active']):?><section class="panel"><h2>Request a correction</h2><p class="muted">Edit only the necessary fields. Existing values remain unchanged until final approval.</p><?=form_start('request')?><input type="hidden" name="employee_id" value="<?=$e['id']?>"><div class="formgrid"><?php foreach(EDITABLE as $f=>$label):?><?=form_field($f,$label,$e[$f],$deps,$units,!in_array($f,['official_email','personal_email','mobile'],true))?><?php endforeach;?></div><label>Reason<textarea name="reason" required minlength="5" maxlength="500" placeholder="Explain why these details should be changed."></textarea></label><button class="primary">Submit correction</button></form></section><?php endif;?>
<?php if($u['role']==='admin'&&(int)$e['id']!==(int)$u['id']):?><section class="panel"><h2>Account administration</h2><p class="muted">Access changes and account activation are audited. Employee details use the approval workflow.</p><?=form_start('account')?><input type="hidden" name="employee_id" value="<?=$e['id']?>"><div class="formgrid"><label>Role<select name="role"><?php foreach(ROLES as $r):?><option value="<?=$r?>" <?=$e['role']===$r?'selected':''?>><?=h(label_role($r))?></option><?php endforeach;?></select></label><label>Manager<select name="manager_id"><option value="">None</option><?=opts($managers,$e['manager_id'])?></select></label><label>Account status<select name="active"><option value="1" <?=$e['active']?'selected':''?>>Active</option><option value="0" <?=!$e['active']?'selected':''?>>Archived / inactive</option></select></label></div><button class="primary">Update account</button></form><div class="rule"></div><?=form_start('reset_password')?><input type="hidden" name="employee_id" value="<?=$e['id']?>"><label>Temporary password<input type="password" name="temporary_password" minlength="12" maxlength="72" required autocomplete="new-password"></label><button class="secondary">Set temporary password</button></form></section><?php endif;?>
<?php elseif($page==='add'):
if($u['role']!=='admin')err('Admin access required.');?>
<div class="heading"><div><h1>Add employee</h1><p class="muted">Create a new account and a unique identity mapping.</p></div><a class="secondary" href="?page=employees">Cancel</a></div><section class="panel"><?=form_start('add_employee')?><div class="formgrid"><?=form_field('employee_code','Employee ID','',$deps,$units)?><?php foreach(EDITABLE as $f=>$label):?><?=form_field($f,$label,$f==='country'?'India':'',$deps,$units,!in_array($f,['official_email','personal_email','mobile'],true))?><?php endforeach;?><label>Role<select name="role"><?php foreach(ROLES as $r):?><option value="<?=$r?>"><?=h(label_role($r))?></option><?php endforeach;?></select></label><label>Reporting manager<select name="manager_id"><option value="">None</option><?=opts($managers)?></select></label><label>Temporary password<input type="password" name="temporary_password" required minlength="12" maxlength="72" autocomplete="new-password"></label></div><button class="primary">Create account</button></form></section>
<?php elseif($page==='requests'):
$where=match($u['role']){'admin'=>'1=1','manager'=>'(r.manager_id=? OR r.employee_id=? OR r.requester_id=?)',default=>'r.employee_id=?'};
$args=match($u['role']){'admin'=>[],'manager'=>[$u['id'],$u['id'],$u['id']],default=>[$u['id']]};
$items=all($db,"SELECT r.*,e.full_name,e.employee_code,e.active,m.full_name AS manager_name FROM change_requests r JOIN employees e ON e.id=r.employee_id JOIN employees m ON m.id=r.manager_id WHERE $where ORDER BY r.id DESC LIMIT 200",$args);
?>
<div class="heading"><div><h1>Change requests</h1><p class="muted">Review proposed changes and track approval status.</p></div><a class="secondary" href="?page=employees">Employee directory</a></div>
<?php if(!$items):?><section class="panel empty"><h2>No requests yet</h2><p>Submit a correction from an employee record.</p></section><?php endif;?>
<?php foreach($items as $r):$old=json_decode($r['old_values'],true);$new=json_decode($r['new_values'],true);$review=($u['role']==='manager'&&$r['status']==='pending_manager'&&(int)$r['manager_id']===(int)$u['id'])||($u['role']==='admin'&&$r['status']==='pending_admin'&&(int)$r['manager_id']!==(int)$u['id']);?>
<section class="panel request"><div class="panelhead"><div><h2>#<?=$r['id']?> · <?=h($r['full_name'])?></h2><small><?=h($r['employee_code'])?> · <?=h($r['created_at'])?> · Manager: <?=h($r['manager_name'])?></small></div><?=status_tag($r['status'])?></div><p><?=h($r['reason'])?></p><div class="tablewrap"><table><thead><tr><th>Field</th><th>Current at submission</th><th>Proposed value</th></tr></thead><tbody><?php foreach($new as $f=>$v):?><tr><td><?=h(EDITABLE[$f]??$f)?></td><td><?=h(field_text($f,$old[$f]??null,$deps,$units))?></td><td class="proposed"><?=h(field_text($f,$v,$deps,$units))?></td></tr><?php endforeach;?></tbody></table></div>
<?php if($r['manager_note']!==null):?><p class="muted"><b>Manager:</b> <?=h($r['manager_note']?:'Approved without note')?> · <?=h($r['manager_reviewed_at'])?></p><?php endif;if($r['admin_note']!==null):?><p class="muted"><b>Admin:</b> <?=h($r['admin_note']?:'Reviewed without note')?> · <?=h($r['admin_reviewed_at'])?></p><?php endif;?>
<?php if($review&&$r['active']&&(int)$r['employee_id']!==(int)$u['id']&&(int)$r['requester_id']!==(int)$u['id']):?><?=form_start('review')?><input type="hidden" name="request_id" value="<?=$r['id']?>"><label>Decision note (required for rejection)<textarea name="note" maxlength="500"></textarea></label><div class="buttonrow"><button name="decision" value="approve" class="primary">Approve</button><button name="decision" value="reject" class="danger">Reject</button></div></form><?php endif;?></section><?php endforeach;?>
<?php elseif($page==='notifications'):
$items=all($db,'SELECT * FROM notifications WHERE employee_id=? ORDER BY id DESC LIMIT 200',[$u['id']]);?>
<div class="heading"><div><h1>Notifications</h1><p class="muted"><?=$unread?> unread messages</p></div><?=form_start('read_notifications')?><button class="secondary">Mark all read</button></form></div><section class="panel"><?php foreach($items as $n):?><div class="notice <?=!$n['read_at']?'unread':''?>"><span class="dot"></span><div><b><?=h($n['message'])?></b><small><?=h($n['created_at'])?></small></div></div><?php endforeach;if(!$items):?><p class="empty">No notifications.</p><?php endif;?></section>
<?php elseif($page==='organization'):?>
<div class="heading"><div><h1>Organization</h1><p class="muted">Manage department and business-unit reference data.</p></div></div><div class="dashboard-grid"><?php foreach(['departments'=>['Departments',$deps],'business_units'=>['Business units',$units]] as $kind=>[$label,$list]):?><section class="panel"><h2><?=$label?></h2><?php foreach($list as $d):?><div class="department-row"><span><?=h($d['name'])?></span><small>ID <?=$d['id']?></small></div><?php endforeach;?><?=form_start('org')?><input type="hidden" name="kind" value="<?=$kind?>"><label>New name<input name="name" maxlength="100" required></label><button class="primary">Add</button></form></section><?php endforeach;?></div>
<?php elseif($page==='import'):?>
<div class="heading"><div><h1>CSV import</h1><p class="muted">Create up to 500 new employee accounts in one transaction.</p></div><a class="secondary" href="assets/import-template.csv" download>Download template</a></div><section class="panel"><h2>Upload employee records</h2><p>Use exact template headers. Department and unit IDs must exist, and the manager ID must identify an active manager. Duplicate employee, position or official email IDs will reject the whole file.</p><?=form_start('import','enctype="multipart/form-data"')?><label>CSV file<input type="file" name="csv" accept=".csv,text/csv" required></label><label>Temporary password for new accounts<input type="password" name="temporary_password" minlength="12" maxlength="72" autocomplete="new-password" required></label><button class="primary">Validate and import</button></form><div class="rule"></div><h3>Reference IDs</h3><p>Departments: <?php foreach($deps as $d):?><?=h($d['id'].': '.$d['name'])?> · <?php endforeach;?></p><p>Business units: <?php foreach($units as $d):?><?=h($d['id'].': '.$d['name'])?> · <?php endforeach;?></p><p>Managers: <?php foreach($managers as $m):?><?=h($m['id'].': '.$m['name'])?> · <?php endforeach;?></p></section>
<?php elseif($page==='audit'):
$logs=all($db,'SELECT a.*,e.employee_code AS actor_code FROM audit_log a LEFT JOIN employees e ON e.id=a.actor_id ORDER BY a.id DESC LIMIT 250');?>
<div class="heading"><div><h1>Audit log</h1><p class="muted">Latest 250 security and data-management events.</p></div></div><section class="panel tablewrap"><table><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Subject ID</th><th>Details</th></tr></thead><tbody><?php foreach($logs as $log):?><tr><td><?=h($log['created_at'])?></td><td><?=h($log['actor_code']??'Installer')?></td><td><?=h($log['action'])?></td><td><?=h($log['subject_id'])?></td><td><code><?=h($log['detail'])?></code></td></tr><?php endforeach;?></tbody></table></section>
<?php elseif($page==='outbox'):
$items=all($db,'SELECT n.id,n.status,n.attempts,n.created_at,n.last_error,e.employee_code,n.message FROM email_outbox n JOIN employees e ON e.id=n.employee_id ORDER BY n.id DESC LIMIT 200');?>
<div class="heading"><div><h1>Email queue</h1><p class="muted">Delivery worker progress and errors.</p></div><?=status_tag(($cfg['email_enabled']??false)?'enabled':'disabled')?></div><section class="panel"><p>Notifications always appear in the web application. Email is disabled by default; configure an authorized SMTP transport and run the CLI worker as explained in the documentation.</p><div class="tablewrap"><table><thead><tr><th>Recipient</th><th>Message</th><th>Status</th><th>Attempts</th><th>Last error</th></tr></thead><tbody><?php foreach($items as $n):?><tr><td><?=h($n['employee_code'])?></td><td><?=h($n['message'])?></td><td><?=status_tag($n['status'])?></td><td><?=h($n['attempts'])?></td><td><?=h($n['last_error'])?></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($page==='password'):?>
<div class="heading"><div><h1>Change password</h1><p class="muted">Use a unique password of 12–72 characters.</p></div></div><section class="panel narrow"><?php if($u['must_change']):?><div class="alert error">Change your temporary password before continuing.</div><?php endif;?><?=form_start('password')?><label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>New password<input type="password" name="new_password" required minlength="12" maxlength="72" autocomplete="new-password"></label><label>Confirm password<input type="password" name="confirm_password" required minlength="12" maxlength="72" autocomplete="new-password"></label><button class="primary">Update password</button></form></section>
<?php else: ?><section class="panel"><h1>Page not found</h1><a href="?">Return to dashboard</a></section><?php endif;?>
<footer class="workspace-footer">Employee Email Mapping System <span>·</span> Data Centre</footer></main></div></div>
<?php endif;?></body></html>
