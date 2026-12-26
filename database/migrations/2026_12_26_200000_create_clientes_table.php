<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quien trae instrumentos al laboratorio: Confipetrol (interno), una
        // empresa (NIT) o una persona natural (cédula, CE o pasaporte).
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20)->index();
            $table->string('nombre');
            $table->string('tipo_documento', 10)->nullable();
            $table->string('numero_documento', 20)->nullable();
            $table->unsignedTinyInteger('digito_verificacion')->nullable();
            $table->string('email')->nullable();
            $table->string('telefono', 50)->nullable();
            $table->string('direccion')->nullable();
            $table->string('ciudad', 100)->nullable();
            $table->text('observaciones')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tipo_documento', 'numero_documento']);
        });

        // Varias personas por cliente: quien solicita, quien ve calidad y
        // quien recibe la facturación (puede ser la misma).
        Schema::create('contactos_cliente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('nombre');
            $table->string('cargo', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('telefono', 50)->nullable();
            $table->boolean('es_solicitante')->default(false);
            $table->boolean('es_calidad')->default(false);
            $table->boolean('es_facturacion')->default(false);
            $table->timestamps();
        });

        // Contratos de Confipetrol y contratos propios con clientes.
        Schema::create('contratos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->string('codigo', 50)->unique();
            $table->string('nombre');
            $table->string('zona', 100)->nullable()->index();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        // Ubicaciones físicas (campo, planta, estación) dentro de un contrato.
        Schema::create('campos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contrato_id')->constrained('contratos')->cascadeOnDelete();
            $table->string('codigo', 50)->nullable();
            $table->string('nombre');
            $table->string('ubicacion')->nullable();
            $table->boolean('activo')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['contrato_id', 'nombre']);
        });

        // Las cuentas del portal pertenecen a un cliente; el personal del
        // laboratorio no tiene cliente.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable()->after('documento_identidad')
                ->constrained('clientes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cliente_id');
        });
        Schema::dropIfExists('campos');
        Schema::dropIfExists('contratos');
        Schema::dropIfExists('contactos_cliente');
        Schema::dropIfExists('clientes');
    }
};
