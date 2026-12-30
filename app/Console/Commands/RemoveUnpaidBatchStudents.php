<?php

namespace App\Console\Commands;

use App\Services\BatchEnrollmentService;
use Illuminate\Console\Command;

class RemoveUnpaidBatchStudents extends Command
{
    protected $signature = 'batches:remove-unpaid-students {--force : Make the change instead of only showing it}';

    protected $description = "Take students out of pay-per-class batches they joined for free without paying for a class";

    public function handle(BatchEnrollmentService $enrollments): int
    {
        $unpaid = $enrollments->unpaidEnrollments();

        if ($unpaid->isEmpty()) {
            $this->info('Every student in a pay-per-class batch has paid for at least one class.');

            return self::SUCCESS;
        }

        $this->table(['Student', 'Email', 'Batch', 'Joined'], $unpaid->map(fn ($e) => [
            $e->student?->full_name, $e->student?->email, $e->batch->title, $e->created_at?->format('d M Y'),
        ]));

        if (! $this->option('force')) {
            $this->warn("Preview only, nothing changed. Run again with --force to take these {$unpaid->count()} out of the batch.");

            return self::SUCCESS;
        }

        $unpaid->each->delete();
        $this->info("Done. {$unpaid->count()} removed. They are back in as soon as they pay for a class.");

        return self::SUCCESS;
    }
}
