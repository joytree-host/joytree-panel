<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: bots and games that people publish in the store themselves. A listing is shown to everybody only
     * once an admin has approved it. The images live in storage/app/store/<id>/ and are served by the panel.
     */
    public function up(): void
    {
        Schema::create('store_listings', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->string('type', 8);
            $table->string('name', 60);
            $table->string('tagline', 100);
            $table->text('description');
            $table->string('category', 40);
            $table->string('icon', 64)->nullable();
            // JSON list of file names inside the listing's folder
            $table->text('screenshots')->nullable();
            $table->string('video_url', 255)->nullable();
            // "owner/name" of the GitHub repository, when the listing is a bot people can deploy
            $table->string('repo', 140)->nullable();
            $table->string('website_url', 255)->nullable();
            $table->string('status', 10)->default('pending');
            $table->string('reject_reason', 255)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']);
            $table->index('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_listings');
    }
};
