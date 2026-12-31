import fs from 'node:fs';import{resolve}from 'node:path';import{createHash}from 'node:crypto';
import{ROOT}from './contract.mjs';import{artifact}from './code-artifact.mjs';
export function activateCodeState(root){
 const a=artifact();fs.mkdirSync(resolve(root,'backend/public'),{recursive:true});fs.mkdirSync(resolve(root,'backend/bootstrap/cache'),{recursive:true});
 for(const dir of ['framework/cache/data','framework/sessions','framework/views','logs','app/private/payment-evidence','app/private/support','app/catalog','tmp'])fs.mkdirSync(resolve(root,'backend/storage',dir),{recursive:true});
 const helper=JSON.stringify(resolve(ROOT,'local-server/application.php').replaceAll('\\','/'));
 const files={
 'backend/artisan':`<?php require ${helper}; $app=nexoraApplication(dirname(__DIR__));exit($app->handleCommand(new Symfony\\Component\\Console\\Input\\ArgvInput));`,
 'backend/public/index.php':`<?php define('LARAVEL_START',microtime(true));require ${helper};$app=nexoraApplication(dirname(__DIR__,2));$app->handleRequest(Illuminate\\Http\\Request::capture());`,
 };
 const hashes={};for(const [name,body]of Object.entries(files)){fs.writeFileSync(resolve(root,name),body,{flag:'wx'});hashes[name]=createHash('sha256').update(body).digest('hex');}
 return {reference:{root:a.root,manifest:a.manifest,sha:a.sha},files:hashes};
}
