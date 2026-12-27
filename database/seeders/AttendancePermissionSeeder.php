<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class AttendancePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'attendance.viewAny',
            'attendance.view',
            'attendance.create',
            'attendance.update',
            'employee.list',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
