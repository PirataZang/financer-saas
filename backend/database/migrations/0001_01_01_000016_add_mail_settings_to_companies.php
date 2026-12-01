<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail da empresa (Configurações › Portal do cliente › E-mail): responder-para e SMTP próprio. Coluna à parte e
 * criptografada, fora de companies.settings, que vai para a sessão de todo usuário e para o portal do cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->text('mail_settings')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('mail_settings');
        });
    }
};
