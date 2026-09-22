<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('model_has_roles')->delete();
        DB::table('roles')->delete();
        DB::table('users')->delete();
    }
};
