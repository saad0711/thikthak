<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Class diagram: Conversation 1 --- 0..* Message (composition: no conversation, no messages),
// User 1 --- 0..* Message ("sends").
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();

            // A message has text, a file, or both.
            $table->text('body')->nullable();
            $table->string('attachment_path')->nullable();

            // read_at = "readAt" in the class diagram (empty = not read yet).
            $table->timestamp('read_at')->nullable();

            // created_at = "sentAt" in the class diagram.
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
