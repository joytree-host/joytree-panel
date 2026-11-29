<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: only eggs an admin has switched on can be picked by users when they create their own server.
     * Off by default, so installing this never exposes an egg by surprise.
     */
    public function up(): void
    {
        Schema::table('eggs', function (Blueprint $table) {
            $table->boolean('user_deployable')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('eggs', function (Blueprint $table) {
            $table->dropColumn('user_deployable');
        });
    }
};
