<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class () extends Migration {
    /**
     * Joytree: the coin ledger. One row per change of a user's balance. Rows are never edited or deleted (except
     * when the user is deleted), "amount" is signed, and "balance_after" is the balance right after the change.
     */
    public function up(): void
    {
        Schema::create('coin_transactions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('user_id');
            // The admin who made the change, if there was one. Kept when that admin is deleted.
            $table->unsignedInteger('actor_id')->nullable();
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('type', 32);
            $table->string('description', 191)->nullable();
            // Makes a change idempotent, e.g. "signup:12" or a payment id. A second change with the same reference
            // is ignored, so a retried payment webhook can never credit twice.
            $table->string('reference', 120)->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'id']);
            $table->index('type');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coin_transactions');
    }
};
