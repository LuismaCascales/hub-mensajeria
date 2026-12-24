<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Configuración del bot de cada cuenta. Sin fila (o con is_enabled a
        // false) el bot no contesta y todo sigue como en la fase 1.
        Schema::create('bot_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('ai_enabled')->default(true);
            $table->string('active_when', 20)->default('always'); // always | open | closed
            $table->json('hours')->nullable();
            $table->json('menu')->nullable();
            $table->json('keywords')->nullable();
            $table->text('clinic_info')->nullable();
            $table->string('tone', 500)->nullable();
            $table->string('handoff_message', 1000)->nullable();
            $table->unsignedSmallInteger('resume_after_hours')->nullable()->default(12); // null = no vuelve solo
            $table->timestamps();
        });

        // Una fila por llamada a la IA: solo números, nunca contenido.
        Schema::create('ai_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 100);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->timestamps();
            $table->index(['account_id', 'created_at']);
        });

        // Desde ahora "human" significa que una persona ha tomado la
        // conversación. En la fase 1 era solo el valor por defecto.
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('mode', 10)->default('bot')->change();
            $table->timestamp('bot_resumes_at')->nullable()->after('mode');
            $table->unsignedBigInteger('bot_last_message_id')->default(0)->after('bot_resumes_at');
        });
        DB::table('conversations')->update(['mode' => 'bot']);
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['bot_resumes_at', 'bot_last_message_id']);
            $table->string('mode', 10)->default('human')->change();
        });
        Schema::dropIfExists('ai_usages');
        Schema::dropIfExists('bot_settings');
    }
};
