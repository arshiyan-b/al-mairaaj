<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Student/teacher chat. Each teacher has one public room that every
     * student can read and post in, plus a private conversation per student.
     */
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // public | private
            // "public:{teacher}" or "private:{teacher}:{student}". A plain
            // unique index over the ids wouldn't stop duplicate public rooms,
            // because their student_id is NULL.
            $table->string('room_key', 60)->unique();
            $this->idColumnLike($table, 'teacher_id', 'teachers');
            $table->foreign('teacher_id')->references('id')->on('teachers')->cascadeOnDelete();
            $this->idColumnLike($table, 'student_id', 'students')->nullable();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->index(['teacher_id', 'type', 'last_message_at']);
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $this->idColumnLike($table, 'user_id', 'users');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['conversation_id', 'id']);
        });

        // How far each person has read, for unread counts.
        Schema::create('chat_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $this->idColumnLike($table, 'user_id', 'users');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->timestamps();

            $table->unique(['conversation_id', 'user_id']);
        });
    }

    /**
     * Older tables were created by hand, and their id type differs between
     * environments (INT locally, BIGINT UNSIGNED in production) - declare the
     * foreign key column to match whatever the referenced id really is.
     */
    private function idColumnLike(Blueprint $table, string $column, string $referencedTable)
    {
        $id = collect(Schema::getColumns($referencedTable))->firstWhere('name', 'id');
        $unsigned = str_contains($id['type'], 'unsigned');

        return $id['type_name'] === 'bigint'
            ? $table->bigInteger($column, false, $unsigned)
            : $table->integer($column, false, $unsigned);
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_reads');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
    }
};
