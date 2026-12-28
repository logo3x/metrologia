<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fecha sugerida de la próxima calibración (opcional): la propone el
        // metrólogo y pasa al certificado como vigencia.
        Schema::table('calibraciones', function (Blueprint $table) {
            $table->date('proxima_calibracion')->nullable()->after('fecha_calibracion');
        });

        // Imagen de la firma de quien aprueba (disco privado).
        Schema::table('users', function (Blueprint $table) {
            $table->string('firma')->nullable()->after('recibe_copia_semanal');
        });

        // Certificados (RF-10). Nunca se modifican ni se borran: un error se
        // corrige anulando y emitiendo otro que referencia al anterior.
        Schema::create('certificados', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 20)->unique();
            $table->string('codigo_verificacion', 12)->unique();
            $table->foreignId('calibracion_id')->constrained('calibraciones')->restrictOnDelete();
            $table->foreignId('instrumento_id')->constrained('instrumentos')->restrictOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('firmado_por')->constrained('users')->restrictOnDelete();
            $table->date('fecha_calibracion');
            $table->date('vigente_hasta')->nullable()->index();
            $table->timestamp('emitido_at');
            $table->string('archivo');
            $table->char('hash_sha256', 64);
            $table->string('estado', 20)->index();
            $table->text('motivo_anulacion')->nullable();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('anulado_at')->nullable();
            $table->foreignId('reemplaza_a_id')->nullable()->constrained('certificados')->restrictOnDelete();
            $table->timestamps();
        });

        // Avisos de vencimiento enviados (RF-13): uno por certificado y umbral
        // de días, para no repetirlos.
        Schema::create('avisos_vencimiento', function (Blueprint $table) {
            $table->id();
            $table->foreignId('certificado_id')->constrained('certificados')->cascadeOnDelete();
            $table->smallInteger('dias');
            $table->json('destinatarios')->nullable();
            $table->timestamp('enviado_at');
            $table->timestamps();

            $table->unique(['certificado_id', 'dias']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos_vencimiento');
        Schema::dropIfExists('certificados');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('firma');
        });

        Schema::table('calibraciones', function (Blueprint $table) {
            $table->dropColumn('proxima_calibracion');
        });
    }
};
