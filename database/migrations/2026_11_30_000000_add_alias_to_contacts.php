<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Alias interno del cliente (cómo lo llama Deryan): solo para buscarlo; nunca sale en la factura. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->string('alias', 200)->nullable()->after('nombre'));
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn('alias'));
    }
};
