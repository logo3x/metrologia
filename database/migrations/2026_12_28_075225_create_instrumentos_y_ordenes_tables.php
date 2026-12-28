<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lo que calibra el laboratorio (presión, temperatura, masa...).
        Schema::create('magnitudes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->string('unidad', 30)->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
        });

        // Puntos del checklist de recepción (golpes, pantalla, cables...).
        Schema::create('puntos_inspeccion', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 100)->unique();
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
        });

        // Registro maestro del instrumento del cliente (RF-02): se reutiliza
        // en cada OT y guarda su historia de calibraciones.
        Schema::create('instrumentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('contrato_id')->nullable()->constrained('contratos')->nullOnDelete();
            $table->foreignId('campo_id')->nullable()->constrained('campos')->nullOnDelete();
            $table->foreignId('magnitud_id')->constrained('magnitudes')->restrictOnDelete();
            $table->string('descripcion', 150);
            $table->string('marca', 100)->nullable();
            $table->string('modelo', 100)->nullable();
            $table->string('numero_serie', 100)->nullable();
            $table->string('tag', 100)->nullable()->index();
            $table->string('rango', 100)->nullable();
            $table->string('resolucion', 50)->nullable();
            $table->unsignedSmallInteger('intervalo_calibracion_meses')->nullable();
            $table->text('observaciones')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            // Un mismo número de serie no se repite dentro de un cliente.
            $table->unique(['cliente_id', 'numero_serie']);
        });

        // Consecutivos por serie y año (MET-2026-00001). Se toman con bloqueo
        // de fila para que dos recepciones simultáneas no repitan número.
        Schema::create('consecutivos', function (Blueprint $table) {
            $table->id();
            $table->string('serie', 20);
            $table->unsignedSmallInteger('anio');
            $table->unsignedInteger('ultimo')->default(0);
            $table->timestamps();

            $table->unique(['serie', 'anio']);
        });

        // Orden de trabajo (RF-04): una entrega con uno o varios instrumentos.
        Schema::create('ordenes_trabajo', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('contacto_id')->nullable()->constrained('contactos_cliente')->nullOnDelete();
            $table->foreignId('contrato_id')->nullable()->constrained('contratos')->nullOnDelete();
            $table->foreignId('campo_id')->nullable()->constrained('campos')->nullOnDelete();
            $table->string('estado', 30)->index();
            $table->boolean('en_sitio')->default(false);
            $table->foreignId('recibido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recibido_at');
            $table->string('entregado_por', 150)->nullable();
            $table->string('documento_entregado_por', 20)->nullable();
            $table->text('observaciones')->nullable();
            $table->string('estado_cotizacion', 20)->default('pendiente');
            $table->string('archivo_cotizacion')->nullable();
            $table->string('estado_facturacion', 20)->default('pendiente');
            $table->string('archivo_factura')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Cada instrumento dentro de la OT, con su estado y su recepción (RF-03).
        Schema::create('items_orden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_trabajo_id')->constrained('ordenes_trabajo')->cascadeOnDelete();
            $table->foreignId('instrumento_id')->constrained('instrumentos')->restrictOnDelete();
            $table->foreignId('metrologo_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 30)->index();
            $table->json('checklist')->nullable();
            $table->text('accesorios')->nullable();
            $table->text('observaciones_recepcion')->nullable();
            $table->json('fotos')->nullable();
            $table->timestamps();

            $table->unique(['orden_trabajo_id', 'instrumento_id']);
        });

        // Línea de tiempo (RF-06): cada cambio, con quién, cuándo y por qué.
        Schema::create('historial_estados_orden', function (Blueprint $table) {
            $table->id();
            $table->foreignId('orden_trabajo_id')->constrained('ordenes_trabajo')->cascadeOnDelete();
            $table->foreignId('item_orden_id')->nullable()->constrained('items_orden')->cascadeOnDelete();
            $table->string('estado', 30);
            $table->text('comentario')->nullable();
            $table->boolean('publico')->default(true);
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_estados_orden');
        Schema::dropIfExists('items_orden');
        Schema::dropIfExists('ordenes_trabajo');
        Schema::dropIfExists('consecutivos');
        Schema::dropIfExists('instrumentos');
        Schema::dropIfExists('puntos_inspeccion');
        Schema::dropIfExists('magnitudes');
    }
};
