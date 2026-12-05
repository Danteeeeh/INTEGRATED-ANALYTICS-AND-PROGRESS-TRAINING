<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $view = Permission::updateOrCreate(
            ['name' => 'learning_modality.view'],
            ['group' => 'learning_modality', 'description' => 'View F2F vs Online learning modality analytics']
        );

        $export = Permission::updateOrCreate(
            ['name' => 'learning_modality.export'],
            ['group' => 'learning_modality', 'description' => 'Export F2F vs Online learning modality reports']
        );

        $grants = [
            Role::ADMIN => [$view->id, $export->id],
            Role::INSTRUCTOR => [$view->id, $export->id],
            Role::STUDENT => [$view->id],
        ];

        foreach ($grants as $slug => $permissionIds) {
            $role = Role::where('slug', $slug)->first();

            if ($role) {
                $role->permissions()->syncWithoutDetaching($permissionIds);
            }
        }
    }

    public function down(): void
    {
        $permissions = Permission::where('group', 'learning_modality')->get();

        foreach (Role::all() as $role) {
            $role->permissions()->detach($permissions->pluck('id')->all());
        }

        $permissions->each->delete();
    }
};
