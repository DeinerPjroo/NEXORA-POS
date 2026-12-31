<?php

// Code-only laboratory artifact. No SQL query or kernel bootstrap here.
function nexoraCodeRoot(string $root): string {
    $p=json_decode(file_get_contents($root.'/profile.private.json'),true,64,JSON_THROW_ON_ERROR);
    if (!isset($p['codeArtifact'])) return $root;
    $base=dirname(__DIR__);
    $expected=$base.'/.runtime/b4-attempt10-d4b8b72e-a717-4527-aa64-47734f68c08a/payload';
    $manifest=$base.'/.runtime/b4-task-e2a-1f96e8ec-6d96-422d-895c-c670d1e8c33f/readonly-recovery/code-manifest.json';
    $norm=static fn($v)=>strtolower(str_replace('\\','/',$v));
    if ($norm($p['codeArtifact']['root'])!==$norm($expected)||$norm($p['codeArtifact']['manifest'])!==$norm($manifest)||$p['codeArtifact']['sha']!=='61d47757075debe356ee1dd6f6b53c977bc572fd979aa493c39c06f73e71517e'||!hash_equals($p['codeArtifact']['sha'],hash_file('sha256',$manifest))) throw new RuntimeException('Unapproved code artifact');
    if (is_link($expected)||$norm(realpath($expected))!==$norm($expected)) throw new RuntimeException('Aliased code artifact');
    return $expected;
}
function nexoraApplication(string $root) {
    $code=nexoraCodeRoot($root);require_once $code.'/backend/vendor/autoload.php';
    $app=require $code.'/backend/bootstrap/app.php';
    if ($code!==$root) {
        $app->useStoragePath($root.'/backend/storage');$app->useEnvironmentPath($root.'/backend');
        // Laravel's built-in Windows drive handling needs an explicit prefix.
        $app->addAbsoluteCachePathPrefix(substr($root,0,3));
        foreach(['APP_CONFIG_CACHE'=>'config.php','APP_SERVICES_CACHE'=>'services.php','APP_PACKAGES_CACHE'=>'packages.php','APP_ROUTES_CACHE'=>'routes.php','APP_EVENTS_CACHE'=>'events.php'] as $key=>$file){
            $value=$root.'/backend/bootstrap/cache/'.$file;putenv($key.'='.$value);$_ENV[$key]=$value;$_SERVER[$key]=$value;
        }
    }
    return $app;
}
