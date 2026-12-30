<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Videos of teacher meetings. The files are on the private disk, never public. */
    public function up(): void
    {
        Schema::create('teacher_meeting_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_meeting_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('original_filename');
            $table->string('path');
            $table->string('mime_type', 50)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->string('status', 20)->default('ready');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_meeting_recordings');
    }
};
