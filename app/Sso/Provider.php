<?php

namespace App\Sso;

/** Who can say who somebody is (ADR 0031). Another one is a case here, its keys in config/services.php, a picture and a name in lang. */
enum Provider: string
{
    case Google = 'google';

    /** Its keys are set. */
    public function isReady(): bool
    {
        return filled(config("services.{$this->value}.client_id")) && filled(config("services.{$this->value}.client_secret"));
    }

    /** @return list<self> */
    public static function ready(): array
    {
        return collect(self::cases())->filter(fn (self $one): bool => $one->isReady())->values()->all();
    }
}
