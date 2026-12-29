<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AccessSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $new = array_diff(Permissions::all(), Permission::pluck('name')->all());
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::findOrCreate(Permissions::ADMINISTRATION, 'web')->syncPermissions(Permissions::all());

        foreach (Permissions::presets() as $name => $permissions) {
            // Each preset permission is granted once, when it first exists.
            // Later changes made by the institution are kept.
            $role = Role::where('name', $name)->first();
            $role
                ? $role->givePermissionTo(array_intersect($permissions, $new))
                : Role::create(['name' => $name, 'guard_name' => 'web'])->syncPermissions($permissions);
        }
    }
}
