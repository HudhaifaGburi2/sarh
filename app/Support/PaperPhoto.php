<?php

namespace App\Support;

use App\Support\Images\ImageSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/** A photo of a paper, from a form or from a file on our disk, checked and cleaned before it is kept. */
final class PaperPhoto
{
    /**
     * @return string the path of a clean copy, which the caller stores or deletes
     *
     * @throws ValidationException
     */
    public static function clean(UploadedFile|string|null $file): string
    {
        // Not an HTTP upload, so PHP cannot vouch for it (the last argument); the rules below still do.
        $file = is_string($file) ? new UploadedFile($file, basename($file), null, null, true) : $file;
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:15360']], [
            'required' => __('driver.errors.required'),
            'file.max' => __('driver.errors.file_size'),
            'uploaded' => __('driver.errors.file_size'),
            'file' => __('driver.errors.file'),
            'mimes' => __('driver.errors.file'),
        ])->validate();

        /** @var UploadedFile $file */
        $path = tempnam(sys_get_temp_dir(), 'paper');
        $source = $path.'.'.strtolower($file->guessExtension() ?: 'jpg');
        copy($file->getRealPath(), $source);

        try {
            return ImageSanitizer::available() ? app(ImageSanitizer::class)->sanitize($source)->path : $source;
        } catch (Throwable $e) {
            @unlink($source);
            report($e);

            throw ValidationException::withMessages(['file' => __('driver.errors.file')]);
        } finally {
            @unlink($path);
        }
    }
}
