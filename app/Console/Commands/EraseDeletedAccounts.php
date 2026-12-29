<?php

namespace App\Console\Commands;

use App\Services\AccountDeletion;
use Illuminate\Console\Command;

class EraseDeletedAccounts extends Command
{
    protected $signature = 'accounts:erase-deleted';
    protected $description = 'Erase the contact details of accounts their owners deleted ' . AccountDeletion::WAIT_DAYS . ' or more days ago';

    public function handle(AccountDeletion $deletion)
    {
        $this->info($deletion->eraseDue() . ' account(s) erased.');
        return 0;
    }
}
