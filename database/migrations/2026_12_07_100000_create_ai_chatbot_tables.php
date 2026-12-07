<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('title', 160)->default('New Study Chat');
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('ai_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('ai_chat_conversations')->cascadeOnDelete();
            $table->string('role', 20); // user | assistant
            $table->longText('content');
            $table->string('source', 32)->default('local_feature'); // external_api | local_feature
            $table->string('provider', 40)->nullable();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('tokens_used')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });

        Schema::create('ai_chatbot_settings', function (Blueprint $table) {
            $table->id();
            $table->string('bot_name', 80)->default('LMS Study Assistant');
            $table->text('welcome_message')->nullable();
            $table->text('system_prompt')->nullable();
            $table->text('guardrails')->nullable();
            $table->json('suggested_prompts')->nullable();
            $table->string('provider', 40)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('base_url', 255)->nullable();
            $table->text('api_key')->nullable(); // encrypted via Eloquent cast
            $table->decimal('temperature', 3, 2)->default(0.40);
            $table->unsignedInteger('max_tokens')->default(900);
            $table->unsignedTinyInteger('history_turns')->default(10);
            $table->boolean('use_lms_lessons')->default(true);
            $table->boolean('use_student_notes')->default(true);
            $table->boolean('is_enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ai_chatbot_knowledge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->string('category', 60)->default('general');
            $table->string('title', 160);
            $table->longText('content');
            $table->string('keywords', 255)->nullable();
            $table->unsignedSmallInteger('priority')->default(50);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hit_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'course_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chatbot_knowledge');
        Schema::dropIfExists('ai_chatbot_settings');
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_chat_conversations');
    }
};
