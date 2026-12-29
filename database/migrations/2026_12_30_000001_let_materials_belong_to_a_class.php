<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Videos and documents can now be for one live class instead of a whole
     * batch: a row has either a batch_id or a live_class_id, never both.
     */
    public function up(): void
    {
        Schema::table('batch_materials', function (Blueprint $table) {
            $this->idColumnLike($table, 'batch_id', 'batches')->nullable()->change();
        });
        Schema::table('batch_materials', function (Blueprint $table) {
            $this->idColumnLike($table, 'live_class_id', 'live_classes')->nullable();
            $table->foreign('live_class_id')->references('id')->on('live_classes')->cascadeOnDelete();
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
        DB::table('batch_materials')->whereNull('batch_id')->delete();
        Schema::table('batch_materials', function (Blueprint $table) {
            $table->dropForeign(['live_class_id']);
            $table->dropIndex(['live_class_id', 'status']);
            $table->dropColumn('live_class_id');
        });
        Schema::table('batch_materials', function (Blueprint $table) {
            $this->idColumnLike($table, 'batch_id', 'batches')->nullable(false)->change();
        });
    }
};
