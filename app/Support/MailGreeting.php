<?php

namespace App\Support;

/** "Hi Name," for mail notifications, falling back to a plain "Hi there,". */
class MailGreeting
{
    public static function for(mixed $notifiable): string
    {
        $name = trim((string) ($notifiable->name ?? ''));
        $first = $name !== '' ? explode(' ', $name)[0] : '';

        return $first !== '' ? "Hi {$first}," : 'Hi there,';
    }
}
