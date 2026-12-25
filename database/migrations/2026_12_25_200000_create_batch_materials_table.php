<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Videos and documents for the students of a batch, uploaded by its
     * teacher or an admin. The files are on the private disk, never public.
     */
    public function up(): void
    {
        Schema::create('batch_materials', function (Blueprint $table) {
            $table->id();
            $this->idColumnLike($table, 'batch_id', 'batches');
            $table->foreign('batch_id')->references('id')->on('batches')->cascadeOnDelete();
            $this->idColumnLike($table, 'uploaded_by', 'users')->nullable();
            $table->foreign('uploaded_by')->references('id')->on('users')->nullOnDelete();
            $table->string('type', 20); // video, document
            $table->string('title');
            $table->string('original_filename');
            $table->string('path');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->string('status', 20)->default('uploading'); // uploading, ready
            $table->timestamps();

            $table->index(['batch_id', 'status']);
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
        Schema::dropIfExists('batch_materials');
    }
};
