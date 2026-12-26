<?php

namespace App\Console\Commands;

use App\Services\VoucherService;
use Illuminate\Console\Command;

class ClearVoucherRedemptions extends Command
{
    protected $signature = 'vouchers:clear-redemptions {--force : Make the change instead of only showing it}';

    protected $description = 'Remove every voucher redemption and take the money back out of student wallets';

    public function handle(VoucherService $vouchers): int
    {
        $force = (bool) $this->option('force');
        $result = $vouchers->clearRedemptions($force);

        $this->table(['Student', 'From vouchers', 'Taken back', 'New balance'], $result['students']);
        $this->line("Redemptions: {$result['redemptions']}");
        $this->line('Taken back: Rs. '.number_format($result['taken'], 2));
        if ($result['kept'] > 0) {
            $this->line('Already spent, so not recovered: Rs. '.number_format($result['kept'], 2));
        }

        if ($force) {
            $this->info("Done. Copy of the old records: {$result['backup']}");
        } else {
            $this->warn('Preview only, nothing changed. Run again with --force to do it.');
        }

        return self::SUCCESS;
    }
}
