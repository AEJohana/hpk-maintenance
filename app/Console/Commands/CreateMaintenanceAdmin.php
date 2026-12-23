<?php

namespace App\Console\Commands;

use App\Models\AccessRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class CreateMaintenanceAdmin extends Command
{
    protected $signature = 'maintenance:admin {username} {--name=Administrator} {--email=}';

    protected $description = 'Buat akun administrator maintenance pertama';

    public function handle(): int
    {
        $username = mb_strtolower(trim((string) $this->argument('username')));
        if ($username === '' || strlen($username) > 100 || ! preg_match('/^[a-z0-9._-]+$/', $username)) {
            $this->error('Username tidak valid. Gunakan huruf kecil, angka, titik (.), garis bawah (_), atau tanda hubung (-).');

            return 1;
        }
        if (User::where('username', $username)->exists()) {
            $this->error('Username sudah terdaftar.');

            return 1;
        }

        $email = $this->option('email');
        $email = $email !== null ? mb_strtolower(trim((string) $email)) : null;
        if ($email === '') {
            $email = null;
        }
        if ($email !== null) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->error('Email tidak valid.');

                return 1;
            }
            if (User::where('email', $email)->exists()) {
                $this->error('Email sudah terdaftar.');

                return 1;
            }
        }

        $password = $this->secret('Kata sandi (minimal 10 karakter)');
        if (strlen($password ?? '') < 10) {
            $this->error('Kata sandi terlalu pendek.');

            return 1;
        }
        User::create([
            'name' => $this->option('name'),
            'username' => $username,
            'email' => $email,
            'password' => Hash::make($password),
            'is_admin' => true,
            'role' => 'admin',
            'role_id' => AccessRole::where('type', 'admin')->firstOrFail()->id,
            'active' => true,
        ]);
        $this->info('Administrator berhasil dibuat.');

        return 0;
    }
}
