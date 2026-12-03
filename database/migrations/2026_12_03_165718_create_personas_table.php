<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table): void {
            $table->id();
            $table->string('ci', 30);
            $table->string('ci_complemento', 10)->default('');
            $table->string('nombre', 180);
            $table->string('nombre_normalizado', 180)->index();
            $table->date('fecha_nacimiento')->nullable();
            $table->foreignId('edificio_id')->nullable()->constrained('edificios')->nullOnDelete();
            $table->enum('tipo', ['ITEM', 'CONTRATO']);
            $table->string('puesto', 180)->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['ci', 'ci_complemento'], 'personas_ci_complemento_unique');
            $table->index('activo');
            $table->index('tipo');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personas');
    }
};
