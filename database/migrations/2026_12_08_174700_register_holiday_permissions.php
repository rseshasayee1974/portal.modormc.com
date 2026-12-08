<?php

/*
Author: ragul-onemodo
Created: 2026-12-08 17:46:58 Asia/Calcutta (UTC+05:30)
*/

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ACTIONS = ['VIEW', 'CREATE', 'UPDATE', 'DELETE'];

    public function up(): void
    {
        foreach (self::ACTIONS as $action) {
            Permission::firstOrCreate(
                ['name' => "HOLIDAY.{$action}", 'guard_name' => 'web'],
                ['module' => 'HOLIDAY', 'is_system' => true, 'description' => ucfirst(strtolower($action)).' Holiday']
            );
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::ACTIONS as $action) {
            Permission::where('name', "HOLIDAY.{$action}")->where('guard_name', 'web')->delete();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
