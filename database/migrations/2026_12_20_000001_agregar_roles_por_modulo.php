<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membresias', function (Blueprint $tabla) {
            $tabla->json('roles_modulos')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('membresias', function (Blueprint $tabla) {
            $tabla->dropColumn('roles_modulos');
        });
    }
};
