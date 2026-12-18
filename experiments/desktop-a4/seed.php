<?php
// Synthetic laboratory only. Existing Laravel domains calculate every business operation.
require __DIR__.'/../../backend/vendor/autoload.php';
$root=realpath(__DIR__.'/../../.runtime/a4');$expected=realpath($root.'/data.sqlite');
if(PHP_SAPI!=='cli'||getenv('DB_CONNECTION')!=='sqlite'||getenv('DB_URL')||realpath((string)getenv('DB_DATABASE'))!==$expected)throw new LogicException('A4 SQLite guard');
$app=require __DIR__.'/../../backend/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($app->configurationIsCached()||config('database.default')!=='sqlite'||realpath(config('database.connections.sqlite.database'))!==$expected)throw new LogicException('Effective A4 identity mismatch');
$c=json_decode(file_get_contents($root.'/application.private.json'),true);
$owner=App\Models\User::where('email',$c['email'])->first();
if(!$owner){$owner=app(App\Domains\Identity\RegisterCompany::class)->execute(['company_name'=>'Nexora Desktop · DEMOSTRACIÓN','business_type'=>'restaurant','branch_name'=>'Laboratorio ficticio','name'=>'Operador de demostración','email'=>$c['email'],'password'=>$c['password']]);$owner->markEmailAsVerified();}
file_put_contents($root.'/fixture-identity.private.json',json_encode(['tenant_id'=>$owner->tenant_id,'actor_id'=>$owner->id]));
echo "Synthetic workspace ready; normal authentication, no real restaurant data.\n";
