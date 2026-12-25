<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chats now belong to a batch: one group chat, and one private chat per
     * student with the batch's teacher. Older chats keep batch_id NULL and
     * stay readable for their teacher.
     */
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $this->idColumnLike($table, 'batch_id', 'batches')->nullable();
            $table->foreign('batch_id')->references('id')->on('batches')->nullOnDelete();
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
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropForeign(['batch_id']);
            $table->dropColumn('batch_id');
        });
    }
};
