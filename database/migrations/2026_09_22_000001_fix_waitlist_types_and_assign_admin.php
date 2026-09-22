<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        // Fix old waitlist type values
        DB::table('waitlist_entries')
            ->where('type', 'job_seeker')
            ->update(['type' => 'candidate']);
        DB::table('waitlist_entries')
            ->where('type', 'jobseeker')
            ->update(['type' => 'candidate']);

        // Assign super_admin to the existing user
        $role = Role::findOrCreate('super_admin', 'web');
        $user = DB::table('users')->first();
        if ($user) {
            DB::table('model_has_roles')->insert([
                'role_id' => $role->id,
                'model_type' => 'App\\Domain\\Identity\\Models\\User',
                'model_id' => $user->id,
            ]);
        }
    }
};
