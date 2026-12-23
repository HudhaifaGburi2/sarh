<?php

namespace App\Loads;

use App\Models\Load;

/** Where the text in the drivers' group sends them to take a load: the driver app, or another door that takes its place. */
interface GroupLink
{
    public function to(Load $load, string $locale): string;
}
