<?php

use App\Services\ReferralService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every student gets a personal referral code to share, and records who
     * referred them. referral_code_used keeps the code exactly as accepted at
     * registration, so sign-ups through an academy code (which has no
     * referring student) can still be told apart.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (! Schema::hasColumn('students', 'referral_code')) {
                $table->string('referral_code', 20)->nullable()->unique();
            }
            if (! Schema::hasColumn('students', 'referral_code_used')) {
                $table->string('referral_code_used', 20)->nullable();
            }
            if (! Schema::hasColumn('students', 'referred_by_id')) {
                $this->idColumnLike($table, 'referred_by_id', 'students')->nullable();
                $table->foreign('referred_by_id')->references('id')->on('students')->nullOnDelete();
            }
        });

        // Students who registered before this feature need a code to share too.
        DB::table('students')->whereNull('referral_code')->orderBy('id')->pluck('id')
            ->each(fn ($id) => DB::table('students')->where('id', $id)
                ->update(['referral_code' => ReferralService::generateCode()]));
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
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['referred_by_id']);
            $table->dropUnique(['referral_code']);
            $table->dropColumn(['referral_code', 'referral_code_used', 'referred_by_id']);
        });
    }
};
