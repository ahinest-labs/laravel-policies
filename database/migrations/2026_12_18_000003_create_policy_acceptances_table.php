<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de acciones por versión y sujeto polimórfico.
 *
 * - up() crea la tabla y sus restricciones.
 * - down() revierte la creación de la tabla.
 */
return new class () extends Migration {
    /**
     * Define el esquema de policy_acceptances.
     */
    public function up(): void
    {
        Schema::create('policy_acceptances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('policy_version_id')->constrained()->restrictOnDelete();
            // Una clave textual permite mezclar identificadores numéricos, UUID y ULID.
            $table->string('acceptable_type', 255);
            $table->string('acceptable_id', 64);
            $table->string('action', 20);
            $table->timestamp('recorded_at');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');

            // Las acciones repetidas son entradas independientes del historial.
            $table->index(['acceptable_type', 'acceptable_id', 'recorded_at'], 'policy_acceptances_subject');
            $table->index(['policy_version_id', 'action', 'recorded_at'], 'policy_acceptances_version');
            $table->index(['action', 'recorded_at']);
        });
    }

    /**
     * Elimina policy_acceptances y sus datos al revertir la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('policy_acceptances');
    }
};
