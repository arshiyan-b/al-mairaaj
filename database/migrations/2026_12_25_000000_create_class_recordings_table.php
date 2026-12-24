<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recordings of a live class, uploaded afterwards by its teacher or an
     * admin. The file itself is on the private disk, never public.
     */
    public function up(): void
    {
        Schema::create('class_recordings', function (Blueprint $table) {
            $table->id();
            $this->idColumnLike($table, 'live_class_id', 'live_classes');
            $table->foreign('live_class_id')->references('id')->on('live_classes')->cascadeOnDelete();
            $this->idColumnLike($table, 'uploaded_by', 'users')->nullable();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            $table->string('title');
            $table->string('original_filename');
            $table->string('path');
            $table->string('mime_type', 50)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->string('status', 20)->default('uploading'); // uploading, ready
            $table->timestamps();

            $table->index(['live_class_id', 'status']);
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
        Schema::dropIfExists('class_recordings');
    }
};
