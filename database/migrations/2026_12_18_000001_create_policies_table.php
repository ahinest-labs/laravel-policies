<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo abierto de tipos de política.
 *
 * - up() crea la tabla y sus restricciones.
 * - down() revierte la creación de la tabla.
 */
return new class () extends Migration {
    /**
     * Define el esquema de policies.
     */
    public function up(): void
    {
        Schema::create('policies', function (Blueprint $table): void {
            $table->id();
            // El borrado lógico no libera el código para otra política.
            $table->string('code', 100)->unique();
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_acceptance')->default(false);
            $table->boolean('requires_reacceptance')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Elimina policies y sus datos al revertir la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('policies');
    }
};
