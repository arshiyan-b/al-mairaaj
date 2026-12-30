<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Online meetings an admin calls, and the teachers invited to each. */
    public function up(): void
    {
        Schema::create('teacher_meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('starts_at')->index(); // UTC
            $table->dateTime('ends_at');
            $table->string('room')->unique();
            $table->string('status', 20)->default('scheduled'); // scheduled, canceled
            $table->timestamps();
        });

        Schema::create('teacher_meeting_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_meeting_id')->constrained()->cascadeOnDelete();
            $this->idColumnLike($table, 'teacher_id', 'teachers');
            $table->foreign('teacher_id')->references('id')->on('teachers')->cascadeOnDelete();
            $table->dateTime('joined_at')->nullable(); // first time they opened the meeting
            $table->timestamps();
            $table->unique(['teacher_meeting_id', 'teacher_id']);
        });
    }

    /** The core tables' id type differs between environments; match whatever it is. */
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
        Schema::dropIfExists('teacher_meeting_invites');
        Schema::dropIfExists('teacher_meetings');
    }
};
