<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: remembers what was installed from the plugin & modpack store so it
     * can be listed, updated and removed again.
     */
    public function up(): void
    {
        Schema::create('server_store_installs', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('server_id');
            // modrinth | spigot
            $table->string('source', 16);
            // plugin | mod | datapack | modpack
            $table->string('type', 16);
            $table->string('project_id', 64);
            $table->string('version_id', 64)->nullable();
            $table->string('title', 191);
            $table->string('version_name', 191)->nullable();
            $table->string('icon_url', 255)->nullable();
            $table->string('project_url', 255)->nullable();
            // directory (relative to the server root) and file name of a single-file install
            $table->string('directory', 191)->nullable();
            $table->string('filename', 191)->nullable();
            // modpacks: every file written, so that removing the pack removes exactly these
            $table->json('files')->nullable();
            // pending | running | done | failed
            $table->string('status', 16)->default('done');
            $table->unsignedTinyInteger('progress')->default(100);
            $table->text('message')->nullable();
            $table->timestamps();

            $table->unique(['server_id', 'source', 'project_id']);
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('server_store_installs');
    }
};
