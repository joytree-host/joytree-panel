<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: more to say about a listing. A list of key features, a "how to use / how to join" text, and links
     * to where the community lives (Discord, Telegram, WhatsApp, YouTube...).
     */
    public function up(): void
    {
        Schema::table('store_listings', function (Blueprint $table) {
            // JSON list of short strings
            $table->text('features')->nullable()->after('description');
            $table->text('how_to')->nullable()->after('features');
            // JSON list of {type, url}
            $table->text('links')->nullable()->after('website_url');
        });
    }

    public function down(): void
    {
        Schema::table('store_listings', function (Blueprint $table) {
            $table->dropColumn(['features', 'how_to', 'links']);
        });
    }
};
