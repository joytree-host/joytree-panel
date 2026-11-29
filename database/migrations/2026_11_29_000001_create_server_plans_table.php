<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: the sizes users can pick when they create a server themselves. A plan is a fixed set of limits and
     * a price in coins, so a user can never ask for custom (or unlimited) resources.
     */
    public function up(): void
    {
        Schema::create('server_plans', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 40);
            $table->string('description', 191)->nullable();
            $table->unsignedInteger('memory');
            $table->unsignedInteger('swap')->default(0);
            $table->unsignedInteger('disk');
            $table->unsignedSmallInteger('io')->default(500);
            $table->unsignedInteger('cpu');
            $table->unsignedSmallInteger('database_limit')->default(0);
            $table->unsignedSmallInteger('backup_limit')->default(0);
            $table->unsignedSmallInteger('allocation_limit')->default(0);
            $table->unsignedBigInteger('price')->default(0);
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['enabled', 'sort_order']);
        });

        $now = now();
        DB::table('server_plans')->insert([
            ['name' => 'Starter', 'description' => 'Small bots and tiny sites', 'memory' => 512, 'disk' => 1024, 'cpu' => 50, 'price' => 10, 'sort_order' => 1],
            ['name' => 'Standard', 'description' => 'Most bots and game servers', 'memory' => 1024, 'disk' => 3072, 'cpu' => 100, 'price' => 25, 'sort_order' => 2],
            ['name' => 'Plus', 'description' => 'Busy bots and larger servers', 'memory' => 2048, 'disk' => 5120, 'cpu' => 150, 'price' => 50, 'sort_order' => 3],
        ]);
        DB::table('server_plans')->update(['created_at' => $now, 'updated_at' => $now]);
    }

    public function down(): void
    {
        Schema::dropIfExists('server_plans');
    }
};
