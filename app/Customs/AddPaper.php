<?php

namespace App\Customs;

use App\Enums\CustomsPaperKind;
use App\Enums\Refusal;
use App\Models\CustomsClearance;
use App\Models\CustomsPaper;
use App\Models\Shipment;
use App\Support\Digits;
use App\Support\Origin;
use App\Support\PaperPhoto;
use App\Support\Refused;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Puts a file, a PDF or a photo, into a truck's customs file, or into those of all trucks of its order. */
final class AddPaper
{
    private const MAX_BYTES = 15 * 1024 * 1024;

    /**
     * @throws ValidationException for a file we do not take
     * @throws Refused when it is meant for an order and the truck has none
     */
    public function __invoke(CustomsClearance $clearance, CustomsPaperKind $kind, UploadedFile $file, Origin $by, ?string $number = null, bool $forOrder = false): CustomsPaper
    {
        if (! in_array($kind, CustomsPaperKind::uploaded(), true)) {
            throw new LogicException("{$kind->value} comes from the trip or the driver's file.");
        }

        $orderId = $forOrder ? Shipment::query()->whereKey($clearance->shipment_id)->value('order_id') : null;

        if ($forOrder && ! $orderId) {
            throw new Refused(Refusal::NoOrder);
        }

        $path = $this->clean($file);

        try {
            return DB::transaction(function () use ($clearance, $orderId, $kind, $path, $by, $number): CustomsPaper {
                $paper = CustomsPaper::query()->create([
                    'customs_clearance_id' => $orderId ? null : $clearance->id, 'order_id' => $orderId, 'kind' => $kind,
                    'number' => Digits::latin(trim((string) $number)) ?: null, 'source' => $by->source, 'created_by' => $by->user?->id,
                ]);
                $paper->keepFile($path);

                return $paper;
            });
        } finally {
            @unlink($path);
        }
    }

    /** @return string the path of a copy: photos cleaned as everywhere, a PDF as it came */
    private function clean(UploadedFile $file): string
    {
        $wrong = ValidationException::withMessages(['file' => __('customs.wrong_file')]);

        if ($file->getMimeType() !== 'application/pdf') {
            try {
                return PaperPhoto::clean($file);
            } catch (ValidationException) {
                throw $wrong;
            }
        }
        // What it says it is and what it is.
        if ($file->getSize() > self::MAX_BYTES || ! str_contains((string) file_get_contents($file->getRealPath(), length: 1024), '%PDF-')) {
            throw $wrong;
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'customs');
        rename($path, $path .= '.pdf');
        copy($file->getRealPath(), $path);

        return $path;
    }
}
