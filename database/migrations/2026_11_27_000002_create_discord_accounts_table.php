<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: a panel user linked to a Discord account. Only the public Discord profile is stored (the OAuth
     * access token is thrown away right after the link), so nothing in this table can be used to act as the user.
     */
    public function up(): void
    {
        Schema::create('discord_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->unique();
            $table->string('discord_id', 32)->unique();
            $table->string('username', 64);
            $table->string('avatar', 64)->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discord_accounts');
    }
};
