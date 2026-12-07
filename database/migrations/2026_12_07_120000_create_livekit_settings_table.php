<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livekit_settings', function (Blueprint $table) {
            $table->id();
            $table->string('url', 255)->nullable();
            $table->string('api_key', 255)->nullable();
            $table->text('api_secret')->nullable(); // encrypted via Eloquent cast
            $table->boolean('verify_token')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('livekit_settings');
    }
};
