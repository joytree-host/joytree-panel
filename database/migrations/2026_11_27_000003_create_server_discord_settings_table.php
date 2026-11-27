<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: per-server Discord webhook, live status embed and crash alert settings.
     */
    public function up(): void
    {
        Schema::create('server_discord_settings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('server_id')->unique();
            // the webhook URL is a secret (anyone holding it can post to the channel), so it is stored encrypted
            $table->text('webhook_url')->nullable();
            $table->boolean('status_enabled')->default(false);
            $table->boolean('alerts_enabled')->default(false);
            $table->boolean('show_address')->default(false);
            $table->boolean('mention_owner')->default(false);
            $table->string('mention_role_id', 32)->nullable();
            // runtime state used by the sync job
            // true while a crash / unreachable alert is open, so a "back online" message can follow it
            $table->boolean('incident_open')->default(false);
            $table->string('status_message_id', 32)->nullable();
            $table->string('last_state', 32)->nullable();
            $table->unsignedBigInteger('last_uptime')->nullable();
            $table->timestamp('last_alert_at')->nullable();
            $table->timestamp('synced_at')->nullable()->index();
            $table->unsignedTinyInteger('failure_count')->default(0);
            $table->string('last_error', 191)->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_discord_settings');
    }
};
