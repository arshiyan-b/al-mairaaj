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
        Schema::create('teacher_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->unique()->constrained('teachers')->cascadeOnDelete();

            $table->string('name', 50);
            $table->string('cnic', 15)->unique();
            $table->string('gender', 10);
            $table->string('city', 50);
            $table->string('phone_number', 15);
            $table->string('whatsapp_number', 15);
            $table->string('email', 60)->unique();
            $table->string('address', 120);
            $table->string('highest_degree', 45);
            $table->string('field_of_study', 65);
            $table->string('university', 75);
            $table->string('experience', 45);

            // Paths on the `public` disk, same convention as teacher_docs.file_path.
            $table->string('resume')->nullable();
            $table->string('picture')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('teacher_profiles');
    }
};
