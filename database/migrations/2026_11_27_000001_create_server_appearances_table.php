<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: per-server look (icon, accent colour, banner image).
     */
    public function up(): void
    {
        Schema::create('server_appearances', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('server_id')->unique();
            $table->string('icon', 32)->nullable();
            $table->char('accent', 7)->nullable();
            // file name inside storage/app/private/server-banners, never a path
            $table->string('banner', 80)->nullable();
            $table->timestamps();

            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('server_appearances');
    }
};
