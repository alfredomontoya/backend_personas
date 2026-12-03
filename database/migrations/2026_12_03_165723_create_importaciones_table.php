<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('importaciones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('archivo_nombre', 255);
            $table->string('archivo_hash', 64);
            $table->unsignedInteger('total_filas')->default(0);
            $table->unsignedInteger('insertadas')->default(0);
            $table->unsignedInteger('actualizadas')->default(0);
            $table->unsignedInteger('con_error')->default(0);
            $table->enum('estado', ['pendiente', 'procesando', 'completada', 'fallida'])->default('pendiente');
            $table->json('resumen')->nullable();
            $table->timestamps();
            $table->index(['archivo_hash', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('importaciones');
    }
};
