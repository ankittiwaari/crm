<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('kind');
            $table->string('external_id');
            $table->string('name');
            $table->string('handle')->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->text('access_token')->nullable()->comment('Encrypted');
            $table->text('refresh_token')->nullable()->comment('Encrypted');
            $table->timestamp('token_expires_at')->nullable();
            $table->json('meta')->nullable()->comment('Provider details, e.g. the Facebook Page behind an Instagram account');
            $table->string('status');
            $table->text('last_error')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
