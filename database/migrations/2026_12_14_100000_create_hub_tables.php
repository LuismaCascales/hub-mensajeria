<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cada CRM que usa el hub (FisioCRM, CRM Reformas...). Se autentica
        // contra la API con un token (guardado solo como hash) y recibe los
        // avisos del hub en webhook_url, firmados con webhook_secret.
        Schema::create('crm_apps', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 80)->unique();
            $table->string('api_token_hash', 64)->unique();
            $table->string('webhook_url')->nullable();
            $table->text('webhook_secret');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Una cuenta = un cliente final dentro de un CRM (p. ej. una clínica
        // de FisioCRM). external_id es el id de ese cliente en el CRM.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_app_id')->constrained()->restrictOnDelete();
            $table->string('external_id', 100);
            $table->string('name');
            $table->string('timezone', 64)->default('Europe/Madrid');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['crm_app_id', 'external_id']);
        });

        // Número de WhatsApp o cuenta de Instagram conectada a una cuenta.
        // provider_id = phone_number_id (WhatsApp) o id de usuario de IG.
        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('provider_id', 64);
            $table->string('waba_id', 64)->nullable();
            $table->string('display_name')->nullable();
            $table->string('display_phone', 32)->nullable();
            $table->text('access_token');
            $table->string('onboarding', 20)->default('manual');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['type', 'provider_id']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->string('channel_type', 20);
            $table->string('external_id', 64); // wa_id (teléfono) o id de IG
            $table->text('name')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'channel_type', 'external_id']);
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10)->default('human'); // bot | human
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['channel_id', 'contact_id']);
            $table->index(['account_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3); // in | out
            $table->string('type', 30);
            $table->text('body')->nullable();
            $table->longText('payload')->nullable();
            $table->string('provider_message_id')->nullable()->unique();
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->string('sent_by', 10)->nullable(); // api | bot | agent
            $table->string('reference', 100)->nullable(); // id libre del CRM
            $table->timestamps();
            $table->index(['conversation_id', 'id']);
        });

        // Copia cruda de cada webhook de Meta: permite reprocesar y depurar.
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->longText('payload');
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('channels');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('crm_apps');
    }
};
