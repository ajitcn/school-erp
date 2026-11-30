<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /** Make student removal available for explicit assignment to tenant roles. */
    public function up(): void
    {
        DB::table('permissions')->insertOrIgnore([
            'name' => 'students.delete',
            'label' => 'Remove students',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Remove the permission and its role assignments. */
    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'students.delete')->value('id');

        if ($permissionId) {
            DB::table('role_permission')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }
    }
};
