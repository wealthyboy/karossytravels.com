<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Role;
use App\Models\Permission;
use App\Models\CallCenterExtension;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ProvisionCrmStaff extends Command
{
    protected $signature = 'crm:provision-staff {email} {name} {extension}';
    protected $description = 'Create a customer-service test staff account and a private SIP extension';
    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $extension = $this->argument('extension');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! preg_match('/^[0-9]{4,6}$/D', $extension)
            || User::where('email', $email)->exists() || CallCenterExtension::where('extension', $extension)->exists()) {
            $this->error('Invalid details or account/extension already exists. No existing account was changed.');
            return self::FAILURE;
        }
        $password = $this->secret('Temporary account password');
        if (! is_string($password) || strlen($password) < 8) return self::FAILURE;
        DB::transaction(function () use ($email, $extension, $password) {
            $role = Role::firstOrCreate(['name' => 'customer-agent'], ['label' => 'Customer service']);
            $role->permissions()->syncWithoutDetaching(Permission::whereIn('name', ['dashboard.view', 'bookings.view', 'bookings.manage', 'customers.view', 'customers.manage'])->pluck('id'));
            $user = User::create(['name' => $this->argument('name'), 'email' => $email, 'account_type' => 'admin', 'status' => 'active', 'currency_code' => 'NGN', 'password' => $password]);
            $user->roles()->attach($role);
            CallCenterExtension::create(['user_id' => $user->id, 'extension' => $extension, 'status' => 'offline',
                'can_receive_calls' => true, 'sip_password' => bin2hex(random_bytes(24))]);
        });
        $this->info('Staff account created with customer-service access. Set Available in Calls when ready.');
        return self::SUCCESS;
    }
}
