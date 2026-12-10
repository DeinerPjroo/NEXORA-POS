<?php

namespace App\Console\Commands;

use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Rules\PasswordByteLength;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

final class CreateCloudOwner extends Command
{
    protected $signature = 'cloud:create-owner {email} {--name=}';

    protected $description = 'Crea un propietario de plataforma independiente; nunca eleva un usuario empresarial.';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $name = $this->option('name') ?: $this->ask('Nombre del propietario de plataforma');
        $password = $this->secret('Contrasena nueva de plataforma', false);
        $confirmation = $this->secret('Repite la contrasena', false);
        $validator = Validator::make(['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation], ['email' => ['required', 'email', 'max:254', 'unique:cloud_users,email'], 'name' => ['required', 'string', 'max:120'], 'password' => ['required', 'string', 'max:72', new PasswordByteLength, 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        DB::transaction(function () use ($email, $name, $password) {
            $user = CloudUser::create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'owner', 'is_active' => true]);
            CloudAuditLog::create(['cloud_user_id' => $user->id, 'action' => 'cloud.owner.bootstrapped', 'context' => ['source' => 'console'], 'created_at' => now()]);
        });
        $this->info('Propietario de plataforma creado. Sus credenciales no pertenecen a un restaurante.');

        return self::SUCCESS;
    }
}
