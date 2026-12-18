<?php
$path=realpath(__DIR__.'/../../.runtime/a4/data.sqlite');
if(PHP_SAPI!=='cli'||!$path||basename(dirname($path))!=='a4')throw new LogicException('A4 only');
$db=new PDO('sqlite:'.$path);$db->exec('PRAGMA query_only=ON');
$result=['integrity'=>$db->query('PRAGMA integrity_check')->fetchColumn(),'foreign_key_violations'=>count($db->query('PRAGMA foreign_key_check')->fetchAll())];
foreach(['orders','sales','payments','products','dining_tables'] as $table){if($db->query("SELECT count(*) FROM sqlite_master WHERE type='table' AND name='$table'")->fetchColumn())$result['counts'][$table]=(int)$db->query('SELECT count(*) FROM '.$table)->fetchColumn();}
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
