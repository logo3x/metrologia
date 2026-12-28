<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: hojas de cálculo por magnitud, enlaces cortos y sincronización del
 * modo campo.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Cada magnitud define su hoja: cómo se toman las lecturas, cuántas
        // por punto, el procedimiento y si está en el alcance acreditado.
        Schema::table('magnitudes', function (Blueprint $table) {
            $table->string('tipo_hoja', 20)->default('comparacion')->after('unidad');
            $table->unsignedTinyInteger('lecturas_por_punto')->default(3)->after('tipo_hoja');
            $table->string('procedimiento', 150)->nullable()->after('lecturas_por_punto');
            $table->boolean('acreditada')->default(false)->after('procedimiento');
        });

        // Datos de entrada del presupuesto de incertidumbre. La hoja se copia
        // de la magnitud al iniciar: cambiarla después no altera calibraciones.
        Schema::table('calibraciones', function (Blueprint $table) {
            $table->string('tipo_hoja', 20)->default('comparacion')->after('unidad');
            $table->decimal('resolucion', 20, 10)->nullable()->after('tipo_hoja');
            $table->decimal('incertidumbre_patron', 20, 10)->nullable()->after('resolucion');
            $table->decimal('k_patron', 5, 2)->default(2)->after('incertidumbre_patron');
            $table->decimal('factor_cobertura', 5, 2)->default(2)->after('k_patron');
            $table->decimal('emp', 20, 10)->nullable()->after('factor_cobertura');
            $table->json('contribuciones')->nullable()->after('emp');
            $table->boolean('sincronizada_campo')->default(false)->after('motivo_devolucion');
        });

        // Enlaces cortos propios: /e/{codigo} redirige al destino y cuenta las visitas.
        Schema::create('enlaces_cortos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->text('destino');
            $table->string('titulo', 150)->nullable();
            $table->nullableMorphs('enlazable');
            $table->unsignedInteger('visitas')->default(0);
            $table->timestamp('ultima_visita_at')->nullable();
            $table->timestamp('vence_at')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Capturas del modo campo ya aplicadas: reenviar la misma no la repite.
        Schema::create('sincronizaciones_campo', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('item_orden_id')->constrained('items_orden')->restrictOnDelete();
            $table->foreignId('calibracion_id')->constrained('calibraciones')->restrictOnDelete();
            $table->timestamp('capturado_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sincronizaciones_campo');
        Schema::dropIfExists('enlaces_cortos');

        Schema::table('calibraciones', function (Blueprint $table) {
            $table->dropColumn(['tipo_hoja', 'resolucion', 'incertidumbre_patron', 'k_patron', 'factor_cobertura', 'emp', 'contribuciones', 'sincronizada_campo']);
        });

        Schema::table('magnitudes', function (Blueprint $table) {
            $table->dropColumn(['tipo_hoja', 'lecturas_por_punto', 'procedimiento', 'acreditada']);
        });
    }
};
