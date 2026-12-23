<?php

namespace App\Certificates\Sheet;

use DomainException;
use Illuminate\Contracts\Debug\ShouldntReport;

/** The file as a whole is of no use. One bad row never is a reason for this. */
final class SheetNotRead extends DomainException implements ShouldntReport
{
    public function __construct(string $reason, int $count = 0)
    {
        parent::__construct(__("certificates.sheet.errors.{$reason}", ['count' => $count]));
    }
}
