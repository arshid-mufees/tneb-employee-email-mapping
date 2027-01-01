<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/core.php';
$cfg=config();$db=connect($cfg);
if(empty($cfg['email_enabled'])||!empty($cfg['demo_mode'])){echo "Email disabled or local demo mode; no messages sent.\n";exit;}
$from=$cfg['mail_from']??'';
require_ok(filter_var($from,FILTER_VALIDATE_EMAIL)!==false&&!preg_match('/[\r\n]/',$from),'Invalid sender address.');
foreach(all($db,"SELECT id FROM email_outbox WHERE status='pending' ORDER BY id LIMIT 100") as $candidate){
    $job=tx($db,function()use($db,$candidate){
        $r=one($db,"SELECT n.*,e.official_email,e.active FROM email_outbox n JOIN employees e ON e.id=n.employee_id WHERE n.id=? FOR UPDATE",[$candidate['id']]);
        if(!$r||$r['status']!=='pending')return null;
        q($db,"UPDATE email_outbox SET status='sending',attempts=attempts+1 WHERE id=?",[$r['id']]);return $r;
    });
    if(!$job)continue;
    $recipient=(string)$job['official_email'];
    if(!$job['active']||!filter_var($recipient,FILTER_VALIDATE_EMAIL)||str_ends_with(strtolower($recipient),'.invalid')){
        q($db,"UPDATE email_outbox SET status='skipped',last_error='No deliverable official email' WHERE id=?",[$job['id']]);continue;
    }
    $sent=mail($recipient,'Employee mapping notification',$job['message']."\n\nSign in to your authorized employee mapping instance for details.",['From'=>$from,'Content-Type'=>'text/plain; charset=UTF-8']);
    q($db,'UPDATE email_outbox SET status=?,last_error=? WHERE id=?',[$sent?'sent':'failed',$sent?null:'Mail transport rejected the message',$job['id']]);
}
echo "Queue processed. Sent means accepted by PHP mail transport, not inbox delivery confirmation.\n";
