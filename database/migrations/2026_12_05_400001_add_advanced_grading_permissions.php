<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = [
            'grading_scales.view', 'grading_scales.create', 'grading_scales.update', 'grading_scales.delete',
            'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update',
            'grade_sheets.view', 'grade_sheets.compute', 'grade_sheets.submit',
            'grade_sheets.review', 'grade_sheets.approve', 'grade_sheets.return',
            'grade_sheets.publish', 'grade_sheets.lock', 'grade_sheets.adjust',
            'home_assessments.view', 'home_assessments.create', 'home_assessments.submit', 'home_assessments.evaluate',
        ];

        $ids = [];

        foreach ($permissions as $name) {
            $group = str_contains($name, '.') ? strtok($name, '.') : 'grading';
            $permission = Permission::updateOrCreate(
                ['name' => $name],
                ['group' => $group, 'description' => ucfirst(str_replace(['.', '_'], ' ', $name))]
            );
            $ids[$name] = $permission->id;
        }

        $grants = [
            Role::ADMIN => $permissions,
            Role::INSTRUCTOR => [
                'grading_scales.view',
                'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update',
                'grade_sheets.view', 'grade_sheets.compute', 'grade_sheets.submit',
                'home_assessments.view', 'home_assessments.create', 'home_assessments.evaluate',
            ],
            Role::AA_STAFF => [
                'grading_scales.view',
                'grading_schemes.view',
                'grade_sheets.view', 'grade_sheets.review', 'grade_sheets.approve',
                'grade_sheets.return', 'grade_sheets.publish', 'grade_sheets.lock', 'grade_sheets.adjust',
                'home_assessments.view',
            ],
            Role::STUDENT => [
                'home_assessments.view', 'home_assessments.submit',
            ],
        ];

        foreach ($grants as $slug => $names) {
            $role = Role::where('slug', $slug)->first();

            if (! $role) {
                continue;
            }

            $role->permissions()->syncWithoutDetaching(
                array_values(array_intersect_key($ids, array_flip($names)))
            );
        }
    }

    public function down(): void
    {
        $permissions = Permission::whereIn('name', [
            'grading_scales.view', 'grading_scales.create', 'grading_scales.update', 'grading_scales.delete',
            'grading_schemes.view', 'grading_schemes.create', 'grading_schemes.update',
            'grade_sheets.view', 'grade_sheets.compute', 'grade_sheets.submit',
            'grade_sheets.review', 'grade_sheets.approve', 'grade_sheets.return',
            'grade_sheets.publish', 'grade_sheets.lock', 'grade_sheets.adjust',
            'home_assessments.view', 'home_assessments.create', 'home_assessments.submit', 'home_assessments.evaluate',
        ])->get();

        foreach (Role::all() as $role) {
            $role->permissions()->detach($permissions->pluck('id')->all());
        }

        foreach ($permissions as $permission) {
            $permission->delete();
        }
    }
};
