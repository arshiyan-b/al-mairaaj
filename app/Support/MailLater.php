<?php

namespace App\Support;

use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends an email once everything is saved and the visitor has their page, so
 * nobody waits for the mail server and a fault there can't undo their action.
 * Tries twice, then logs the error. Needs no queue worker.
 */
class MailLater
{
    public static function to(string $address, Mailable $mail): void
    {
        DB::afterCommit(fn () => defer(fn () => rescue(
            fn () => retry(2, fn () => Mail::to($address)->send($mail), 2000)
        ), always: true));
    }
}
