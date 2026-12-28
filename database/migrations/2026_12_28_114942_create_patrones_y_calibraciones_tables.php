<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Equipos patrón del laboratorio (RF-07): con su certificado y fecha
        // de vencimiento. Uno vencido no se puede usar en una calibración.
        Schema::create('patrones', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 150);
            $table->foreignId('magnitud_id')->constrained('magnitudes')->restrictOnDelete();
            $table->string('marca', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('numero_serie', 100)->nullable();
            $table->string('rango', 100)->nullable();
            $table->string('incertidumbre', 100)->nullable();
            $table->string('numero_certificado', 100)->nullable();
            $table->string('laboratorio_calibrador', 150)->nullable();
            $table->date('fecha_calibracion')->nullable();
            $table->date('fecha_vencimiento')->index();
            $table->string('archivo_certificado')->nullable();
            $table->boolean('en_mantenimiento')->default(false);
            $table->boolean('activo')->default(true)->index();
            $table->text('observaciones')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Registro de calibración de un instrumento de una OT (RF-08/RF-09).
        Schema::create('calibraciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_orden_id')->unique()->constrained('items_orden')->restrictOnDelete();
            $table->foreignId('metrologo_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('aprobador_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->index();
            $table->string('procedimiento', 150)->nullable();
            $table->decimal('temperatura_ambiente', 5, 2)->nullable();
            $table->decimal('humedad_relativa', 5, 2)->nullable();
            $table->string('unidad', 30)->nullable();
            $table->json('puntos')->nullable();
            $table->string('resultado', 20)->nullable();
            $table->string('hoja_calculo')->nullable();
            $table->text('observaciones')->nullable();
            $table->date('fecha_calibracion')->nullable();
            $table->timestamp('enviada_revision_at')->nullable();
            $table->timestamp('aprobada_at')->nullable();
            $table->text('motivo_devolucion')->nullable();
            $table->timestamps();
        });

        // Patrones usados, con la fecha de vencimiento que tenían ese día:
        // la trazabilidad no cambia si luego se recalibra el patrón.
        Schema::create('calibracion_patron', function (Blueprint $table) {
            $table->id();
            $table->foreignId('calibracion_id')->constrained('calibraciones')->cascadeOnDelete();
            $table->foreignId('patron_id')->constrained('patrones')->restrictOnDelete();
            $table->string('numero_certificado', 100)->nullable();
            $table->date('vencimiento_al_usarlo')->nullable();

            $table->unique(['calibracion_id', 'patron_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calibracion_patron');
        Schema::dropIfExists('calibraciones');
        Schema::dropIfExists('patrones');
    }
};
