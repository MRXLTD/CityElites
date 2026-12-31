<?php

namespace App\Mail\Concerns;

use App\Domain\Words\Words;

/** An email whose words were put together before anybody knew who reads it. */
trait InTheirLanguage
{
    private function inTheirs(string $said): string
    {
        return Words::again($said, app()->getLocale());
    }
}
