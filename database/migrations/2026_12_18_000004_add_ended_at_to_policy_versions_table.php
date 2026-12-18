<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conserva la fecha de la única transición terminal posible por versión.
 *
 * - up() añade el instante de archivo o retirada.
 * - down() elimina la fecha y su información histórica.
 */
return new class () extends Migration {
    /**
     * No deduce fechas antiguas de updated_at, que pudo cambiar por otros motivos.
     */
    public function up(): void
    {
        Schema::table('policy_versions', function (Blueprint $table): void {
            $table->timestamp('ended_at')->nullable();
        });
    }

    /**
     * Revierte exclusivamente la ampliación de la fase de publicación.
     */
    public function down(): void
    {
        Schema::table('policy_versions', function (Blueprint $table): void {
            $table->dropColumn('ended_at');
        });
    }
};
