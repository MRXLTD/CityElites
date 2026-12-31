<?php

use App\Domain\Words\Words;
use Illuminate\Database\Migrations\Migration;

/** What was written for the only place of a text counted before what an admin wrote later, and could not be seen. */
return new class extends Migration
{
    public function up(): void
    {
        Words::tidy();
    }
};
