<?php

/*
 * Removes students' enrollments in live classes and batches that no longer
 * exist, with their payment lines. Shows the list and asks before changing
 * anything. Run from the app folder: php /tmp/remove-old-enrollments.php
 */
require getcwd().'/vendor/autoload.php';
(require getcwd().'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

function findOld(): array
{
    $titles = DB::table('live_classes')->pluck('title', 'id');
    $batches = DB::table('batches')->pluck('title', 'id');
    $inBatch = DB::table('batch_live_class')->whereIn('batch_id', $batches->keys())->pluck('live_class_id')->flip();
    $students = DB::table('students')->get()->keyBy('id');
    $classRows = DB::table('live_class_enrollments')->get()->keyBy('id');
    $batchRows = DB::table('batch_enrollments')->get()->keyBy('id');

    $why = fn ($row) => ! $titles->has($row->live_class_id) ? 'class was deleted' : (! $inBatch->has($row->live_class_id) ? 'its batch was deleted' : null);
    $oldClasses = $classRows->filter($why);
    $oldBatches = $batchRows->reject(fn ($row) => $batches->has($row->batch_id));

    $wallets = DB::table('student_wallets')->get()->keyBy('id');
    $payments = [];
    $keep = [];
    foreach (DB::table('student_wallet_transactions')->orderBy('id')->get()->groupBy('wallet_id') as $walletId => $all) {
        $studentId = $wallets[$walletId]->student_id ?? null;
        $old = $all->filter(function ($t) use ($classRows, $batchRows, $oldClasses, $oldBatches, $titles, $batches, $studentId) {
            if ($t->transaction_type !== 'debit' || ! in_array($t->type, ['live_class_enrollment', 'batch_enrollment'], true)) {
                return false;
            }
            [$rows, $gone, $names] = $t->type === 'batch_enrollment' ? [$batchRows, $oldBatches, $batches] : [$classRows, $oldClasses, $titles];
            $row = $rows[$t->enrollment_id] ?? null;
            if ($row && $row->student_id == $studentId) {
                return $gone->has($row->id);
            }

            // The enrollment itself is gone: old only if nothing has that name any more.
            $name = trim(explode(':', (string) $t->description, 2)[1] ?? '');

            return $name !== '' && ! $names->contains(fn ($title) => trim((string) $title) === $name);
        });
        if ($old->isEmpty()) {
            continue;
        }
        // The history that stays has to explain the balance.
        $sum = $all->diffKeys($old)->sum(fn ($t) => ($t->transaction_type === 'credit' ? 1 : -1) * $t->amount);
        foreach ($old as $t) {
            if (abs($sum - (float) $wallets[$walletId]->balance) < 0.01) {
                $payments[$t->id] = $t;
            } else {
                $keep[$t->id] = $t;
            }
        }
    }

    return compact('titles', 'students', 'oldClasses', 'oldBatches', 'payments', 'keep', 'wallets', 'why');
}

$found = findOld();
$name = fn ($id) => trim(($found['students'][$id]->first_name ?? "Student $id").' '.($found['students'][$id]->last_name ?? ''));
$money = fn ($t) => '  '.$name($found['wallets'][$t->wallet_id]->student_id ?? '?').": {$t->description}, Rs. ".number_format($t->amount).', '.substr($t->created_at, 0, 10)."\n";

echo "\nClass enrollments to remove: {$found['oldClasses']->count()}\n";
foreach ($found['oldClasses'] as $row) {
    echo '  '.$name($row->student_id).': '.($found['titles'][$row->live_class_id] ?? "class #{$row->live_class_id}").' ('.$found['why']($row).")\n";
}
echo "\nBatch enrollments to remove: {$found['oldBatches']->count()}\n";
foreach ($found['oldBatches'] as $row) {
    echo '  '.$name($row->student_id).": batch #{$row->batch_id} (batch was deleted)\n";
}
echo "\nPayment lines to remove from wallet histories: ".count($found['payments'])."\n";
foreach ($found['payments'] as $t) {
    echo $money($t);
}
if ($found['keep']) {
    echo "\nPayment lines that stay, because without them the history would not match the balance: ".count($found['keep'])."\n";
    foreach ($found['keep'] as $t) {
        echo $money($t);
    }
}
if ($found['oldClasses']->isEmpty() && $found['oldBatches']->isEmpty() && ! $found['payments']) {
    exit("\nNothing to remove.\n");
}

echo "\nWallet balances will not change. Nobody is refunded.\nType yes to remove these, or press Enter to cancel: ";
if (strtolower(trim((string) fgets(STDIN))) !== 'yes') {
    exit("\nCanceled. Nothing was changed.\n");
}

DB::transaction(function () use ($found) {
    DB::table('student_wallets')->lockForUpdate()->get();
    $now = findOld();
    foreach (['oldClasses', 'oldBatches', 'payments'] as $key) {
        if (collect($now[$key])->keys()->all() !== collect($found[$key])->keys()->all()) {
            exit("\nThe list changed while you were reading it. Nothing was changed. Please run this again.\n");
        }
    }
    $file = getcwd().'/storage/app/private/removed-enrollments-'.date('Ymd-His').'.json';
    @mkdir(dirname($file), 0775, true);
    $copy = json_encode(['live_class_enrollments' => $now['oldClasses']->values(), 'batch_enrollments' => $now['oldBatches']->values(), 'student_wallet_transactions' => array_values($now['payments'])]);
    if (! $copy || ! file_put_contents($file, $copy)) {
        exit("\nCould not save a copy. Nothing was changed.\n");
    }
    echo "\nCopy saved: $file\n";
    DB::table('student_wallet_transactions')->whereIn('id', array_keys($now['payments']))->delete();
    DB::table('live_class_enrollments')->whereIn('id', $now['oldClasses']->keys())->delete();
    DB::table('batch_enrollments')->whereIn('id', $now['oldBatches']->keys())->delete();
});
echo "Done.\n";
