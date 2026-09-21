<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Empresa emisora (una sola fila)
        Schema::create('companies', function (Blueprint $t) {
            $t->id();
            $t->string('tipo_persona', 1)->default('2');          // 1 jurídica, 2 natural
            $t->string('tipo_documento', 2)->default('31');
            $t->string('nit', 20);
            $t->string('dv', 1);
            $t->string('razon_social');
            $t->string('nombre_comercial')->nullable();
            $t->string('regimen', 2)->default('49');              // 48 responsable IVA, 49 no responsable
            $t->string('responsabilidades')->default('R-99-PN');  // códigos separados por ;
            $t->string('tributo', 2)->default('ZZ');              // 01 IVA, ZZ no aplica
            $t->string('direccion');
            $t->string('municipio', 5);                           // código DANE
            $t->string('telefono')->nullable();
            $t->string('email');
            $t->string('ciiu', 10)->nullable();
            $t->string('matricula')->nullable();
            $t->timestamps();
        });

        // Clientes y proveedores (documento soporte)
        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->string('tipo_documento', 2)->default('13');
            $t->string('numero', 20);
            $t->string('dv', 1)->nullable();
            $t->string('nombre');
            $t->string('tipo_persona', 1)->default('2');
            $t->string('regimen', 2)->default('49');
            $t->string('responsabilidades')->default('R-99-PN');
            $t->string('direccion')->nullable();
            $t->string('pais', 2)->default('CO');                 // ISO 3166-1 alfa-2
            $t->string('municipio', 5)->nullable();               // código DANE (solo Colombia)
            $t->string('ciudad')->nullable();                     // texto libre (extranjeros)
            $t->string('telefono')->nullable();
            $t->string('email')->nullable();
            $t->timestamps();
            $t->unique(['tipo_documento', 'numero']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('codigo')->nullable();
            $t->string('nombre');
            $t->decimal('precio', 14, 2)->default(0);
            $t->decimal('iva', 5, 2)->nullable();                 // null excluido, 0 exento, 5, 19
            $t->string('unidad', 4)->default('94');
            $t->timestamps();
        });

        // Prefijo + consecutivo por tipo de documento y ambiente (NC/ND no llevan resolución DIAN)
        Schema::create('resolutions', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 2);                                // 01 91 92 05 95
            $t->string('ambiente', 12);                           // habilitacion | produccion
            $t->string('numero', 30)->nullable();
            $t->string('prefijo', 4);
            $t->unsignedBigInteger('desde')->default(1);
            $t->unsignedBigInteger('hasta')->default(999999999);
            $t->date('fecha_desde')->nullable();
            $t->date('fecha_hasta')->nullable();
            $t->string('clave_tecnica')->nullable();
            $t->unsignedBigInteger('consecutivo')->default(1);    // próximo número a usar
            $t->timestamps();
            $t->unique(['tipo', 'ambiente']);
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 2);
            $t->string('ambiente', 12);
            $t->string('origen', 10)->default('propio');          // propio | xubio (histórico importado)
            $t->foreignId('resolution_id')->nullable()->constrained();
            $t->string('prefijo', 4);
            $t->unsignedBigInteger('numero');
            $t->string('numero_completo')->unique();
            $t->date('fecha');
            $t->string('hora', 14);
            $t->date('vencimiento')->nullable();
            $t->foreignId('contact_id')->constrained();
            $t->string('forma_pago', 1)->default('1');            // 1 contado, 2 crédito
            $t->string('medio_pago', 3)->default('10');
            $t->string('moneda', 3)->default('COP');
            $t->decimal('trm', 14, 4)->nullable();                // tasa de cambio a COP si moneda != COP
            $t->decimal('total_moneda', 14, 2)->nullable();       // total en la moneda pactada (informativo; el XML va en COP)
            $t->foreignId('referencia_id')->nullable()->constrained('documents');
            $t->string('concepto', 1)->nullable();                // motivo de la nota
            $t->text('nota')->nullable();
            $t->json('lineas');
            $t->decimal('subtotal', 14, 2);
            $t->decimal('base', 14, 2);
            $t->decimal('iva', 14, 2);
            $t->decimal('total', 14, 2);
            $t->string('estado', 12)->default('firmado');         // firmado | enviado | aceptado | rechazado
            $t->string('cufe', 96)->nullable();
            $t->text('qr')->nullable();
            $t->string('track_id')->nullable();
            $t->string('dian_estado', 4)->nullable();
            $t->text('dian_mensaje')->nullable();
            $t->json('dian_errores')->nullable();
            $t->boolean('tiene_respuesta')->default(false);
            $t->timestamp('email_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['documents', 'resolutions', 'products', 'contacts', 'companies'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
