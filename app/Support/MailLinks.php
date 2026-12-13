<?php

namespace App\Support;

use App\Models\User;

/**
 * Where the buttons in an email should lead. Platform staff (anyone holding a
 * role) use the console on this app; everyone else uses the customer site.
 */
class MailLinks
{
    public static function forgotPassword(mixed $notifiable): string
    {
        $site = rtrim((string) config('platform.client_url'), '/');

        return $site !== '' && $notifiable instanceof User && ! $notifiable->roles()->exists()
            ? "{$site}/forgot-password"
            : route('password.request');
    }
}
