<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../app/core.php';
function ask(string $prompt,string $default=''):string{echo $prompt.($default!==''?" [$default]":'').': ';$v=trim((string)fgets(STDIN));return $v===''?$default:$v;}
$root=dirname(__DIR__);
if(is_file($root.'/app/config.php')){fwrite(STDERR,"Existing config detected. Installer will not overwrite an installation.\n");exit(1);}
$host=ask('MySQL host','127.0.0.1');$port=ask('MySQL port','3306');
$name=ask('New database name','tneb_mapping');$admin=ask('MySQL installer username','root');
$password=ask('MySQL installer password (input visible; blank for local XAMPP root)');
$demo=ask('Seed 100 fictional accounts? Type yes for local demo','yes')==='yes';
$demoPassword=ask($demo?'Choose a shared LOCAL DEMO password (12–72 characters; visible)':'Choose initial admin password (12–72 characters; visible)');
if(!preg_match('/^[a-zA-Z0-9_]{1,48}$/D',$name)||!preg_match('/^[a-zA-Z0-9.:-]+$/D',$host)||!ctype_digit($port)||!valid_password($demoPassword)){fwrite(STDERR,"Invalid configuration or password.\n");exit(1);}
try{
    $rootDb=connect(['dsn'=>"mysql:host=$host;port=$port;charset=utf8mb4",'db_user'=>$admin,'db_password'=>$password]);
    $rootDb->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $rootDb->exec("USE `$name`");
    if(one($rootDb,"SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=?",[$name])['n']>0)throw new RuntimeException('Database is not empty; choose a new name.');
    $schema=file_get_contents($root.'/database/schema.sql');
    foreach(explode(';',$schema) as $statement)if(trim($statement)!=='')$rootDb->exec($statement);
    $dbUser='eems_'.bin2hex(random_bytes(4));$dbPassword=bin2hex(random_bytes(24));
    $dbAccount="'$dbUser'@'localhost'";
    $rootDb->exec("CREATE USER $dbAccount IDENTIFIED BY ".$rootDb->quote($dbPassword));
    $rootDb->exec("GRANT SELECT, INSERT, UPDATE, DELETE ON `$name`.* TO $dbAccount");
    // Audit and outbox records are written by application; root owns all DDL.
    $cfg=['dsn'=>"mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",'db_user'=>$dbUser,'db_password'=>$dbPassword,'demo_mode'=>$demo,'email_enabled'=>false,'mail_from'=>'no-reply@example.invalid','timezone'=>'Asia/Kolkata'];
    $db=connect($cfg);
    require __DIR__.'/seed.php';
    seed_database($db,$demo,$demoPassword);
    $target=$root.'/app/config.php';
    $contents="<?php\nreturn ".var_export($cfg,true).";\n";
    if(file_put_contents($target,$contents,LOCK_EX)===false)throw new RuntimeException('Could not save config file.');
    @chmod($target,0600);
    echo "Installed successfully. Open http://localhost/tneb-email-mapping/\nAdmin ID EMP0001\n";
    if($demo)echo "Manager ID EMP0003 | End User ID EMP0007\nShared demo password: the one you selected. All emails end in .invalid.\n";
    else echo "Change the initial administrator password after first login.\n";
}catch(Throwable $e){fwrite(STDERR,"Setup failed: ".$e->getMessage()."\nIf a partial database was created, use a fresh database name or inspect it in phpMyAdmin.\n");exit(1);}
