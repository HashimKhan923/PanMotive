<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shop address that answered "page not found", counted (Admin → SEO → Redirects). */
class NotFoundLog extends Model
{
    protected $fillable = ['path', 'hits', 'referrer', 'ignored', 'last_seen_at'];

    protected $casts = ['ignored' => 'boolean', 'last_seen_at' => 'datetime'];

    /** Scanner noise that never was a real page: not worth anyone's time. */
    public static function isJunk(string $path): bool
    {
        return (bool) preg_match('#(\.(php\d?|asp|aspx|jsp|cgi|env|ini|sql|bak|old|log|git|yml|yaml|xml|txt|js|css|map|png|jpe?g|gif|svg|ico|webp|woff2?|ttf|zip|gz|rar)$)|(^/(wp-|wordpress|\.|cgi-bin|vendor|phpmyadmin|pma|admin|administrator|boaform|actuator|autodiscover|owa|ecp|remote|xmlrpc|api|livewire|_ignition|telescope|horizon|storage|build))#i', $path);
    }
}
