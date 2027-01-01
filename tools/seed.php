<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
function seed_database(PDO $db,bool $demo,string $password):void{
    tx($db,function()use($db,$demo,$password){
        $departments=['Administration','Distribution','Transmission','Operations','Finance','Information Technology','Human Resources','Maintenance'];
        $units=['Chennai North','Chennai South','Chengalpattu','Coimbatore','Madurai','Tiruchirappalli'];
        foreach($departments as $d)q($db,'INSERT INTO departments(name) VALUES(?)',[$d]);
        foreach($units as $unit)q($db,'INSERT INTO business_units(name) VALUES(?)',[$unit]);
        // Entirely fabricated combinations, reserved email domain and non-dialable placeholder numbers.
        $first=['Aadhavan','Nila','Kavin','Ananya','Vetri','Meera','Arun','Divya','Raghav','Janani','Suriya','Priya','Karthik','Yazhini','Vignesh','Harini','Naveen','Deepa','Akilan','Lavanya'];
        $last=['Demo','Sample','Example','Training','Fictional'];
        $jobs=['Assistant Engineer','Junior Engineer','Executive Assistant','Technical Assistant','Systems Analyst','Accounts Assistant','Office Assistant','Maintenance Technician'];
        $cities=['Chennai','Chennai','Chengalpattu','Coimbatore','Madurai','Tiruchirappalli'];
        $total=$demo?100:1;
        $managerIds=[];
        for($i=1;$i<=$total;$i++){
            $code=sprintf('EMP%04d',$i);$role=$i===1?'admin':($i<=6?'manager':'employee');
            $manager=$i===1||$i===2?null:($i<=6?$managerIds[0]:$managerIds[1+(($i-7)%4)]);
            $data=['employee_code'=>$code,'position_code'=>sprintf('POS%04d',$i),
                'full_name'=>$i===1?'Portfolio Administrator':$first[($i-2)%20].' '.$last[intdiv($i-2,20)],
                'designation'=>$i===1?'System Administrator':($i<=6?'Section Manager':$jobs[($i-7)%count($jobs)]),
                'department_id'=>$i===1?1:1+(($i-2)%8),'unit_id'=>$i===1?1:1+(($i-2)%6),
                'city'=>$cities[$i===1?0:($i-2)%6],'country'=>'India','hire_date'=>sprintf('%04d-%02d-%02d',2014+($i%12),1+($i%12),1+($i%27)),
                'official_email'=>$demo&&($i<=6||$i%5!==0)?strtolower($code).'@example.invalid':null,
                'personal_email'=>$demo&&$i%3===0?strtolower($code).'.personal@example.invalid':null,
                'mobile'=>$demo?sprintf('000000%04d',$i):null,'manager_id'=>$manager,'role'=>$role];
            $id=add_employee($db,$data,$password);
            if($role==='manager')$managerIds[]=$id;
            if($demo)q($db,'UPDATE employees SET must_change=0 WHERE id=?',[$id]);
        }
        audit($db,null,'installation.seeded',null,['fictional_records'=>$total,'demo'=>$demo]);
    });
}
