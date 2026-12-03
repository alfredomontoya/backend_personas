<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('importaciones', function (Blueprint $table): void {
            $table->string('archivo_path', 255)->nullable()->after('archivo_hash');
            $table->unsignedInteger('duracion_ms')->nullable()->after('con_error');
            $table->string('mensaje_error', 255)->nullable()->after('duracion_ms');
        });
    }

    public function down(): void
    {
        Schema::table('importaciones', function (Blueprint $table): void {
            $table->dropColumn(['archivo_path', 'duracion_ms', 'mensaje_error']);
        });
    }
};
