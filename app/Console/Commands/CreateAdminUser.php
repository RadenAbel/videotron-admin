<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdminUser extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Membuat akun admin web videotron (registrasi publik dinonaktifkan)';

    public function handle(): int
    {
        $name = text('Nama', required: true, validate: ['name' => 'max:255']);

        $email = text('Email', required: true, validate: ['email' => 'email|max:255|unique:users,email']);

        $plain = password('Kata sandi', required: true);
        $confirm = password('Ulangi kata sandi', required: true);

        $validator = Validator::make(
            ['password' => $plain, 'password_confirmation' => $confirm],
            ['password' => ['required', 'confirmed', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $plain]);
        $user->forceFill([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
            'email_verified_at' => now(),
        ])->save();

        $this->components->info("Admin {$user->email} berhasil dibuat. Silakan login di ".url('/login'));

        return self::SUCCESS;
    }
}