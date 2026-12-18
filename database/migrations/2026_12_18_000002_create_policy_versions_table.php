<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Versiones diferenciadas por política e idioma.
 *
 * - up() crea la tabla y sus restricciones.
 * - down() revierte la creación de la tabla.
 */
return new class () extends Migration {
    /**
     * Define el esquema de policy_versions.
     */
    public function up(): void
    {
        Schema::create('policy_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('policy_id')->constrained()->restrictOnDelete();
            $table->string('title', 255);
            $table->string('version', 50);
            $table->string('locale', 10);
            $table->string('disk', 100);
            $table->string('file_path', 1024);
            $table->unsignedBigInteger('file_size');
            $table->char('checksum', 64);
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->timestamps();

            $table->unique(['policy_id', 'version', 'locale']);
            $table->index(['policy_id', 'locale', 'status', 'effective_at'], 'policy_versions_lookup');
            $table->index(['status', 'effective_at']);
        });
    }

    /**
     * Elimina policy_versions y sus datos al revertir la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('policy_versions');
    }
};
