<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('es_superadmin')->default(false)->after('rol');
            $table->timestamp('suspendido_en')->nullable()->after('es_superadmin');
            $table->string('motivo_suspension', 500)->nullable()->after('suspendido_en');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['es_superadmin', 'suspendido_en', 'motivo_suspension']);
        });
    }
};
