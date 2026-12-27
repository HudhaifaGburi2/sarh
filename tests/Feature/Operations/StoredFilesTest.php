<?php

use App\Enums\DriverDocument;
use App\Health\MissingFilesCheck;
use App\Health\StorageVolumeCheck;
use App\Models\Driver;
use App\Support\MissingFiles;
use App\Support\StorageVolume;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Spatie\Health\Enums\Status;

/*
| Uploaded files outlive a release only on a volume (ADR 0008).
*/

afterEach(function () {
    StorageVolume::$mounts = '/proc/mounts';
});

it('warns the owner and admin on every admin page, and by e-mail, while there is no volume', function () {
    withoutVolume();

    $this->actingAs(operator('admin'))->get('/admin/backups')->assertOk()->assertSee(__('admin.no_volume.title'));
    $this->actingAs(operator('sales'))->get('/admin')->assertOk()->assertDontSee(__('admin.no_volume.title'));

    $result = (new StorageVolumeCheck)->run();
    expect($result->status)->toEqual(Status::failed())->and($result->getNotificationMessage())->toContain('not a volume');
});

it('shows no warning once the volume is there', function () {
    withoutVolume();
    file_put_contents(StorageVolume::$mounts, '/dev/sda1 '.realpath(storage_path('app')).' ext4 rw 0 0');

    $this->actingAs(operator('admin'))->get('/admin/backups')->assertOk()->assertDontSee(__('admin.no_volume.title'));
});

it('knows a volume from the container\'s own disk', function (string $mounts, bool $volume) {
    expect(StorageVolume::holds("overlay / overlay rw 0 0\nproc /proc proc rw 0 0\n{$mounts}\n", '/var/www/html/storage/app'))->toBe($volume);
})->with([
    'none' => ['', false],
    'another folder' => ['/dev/sda1 /var/www/html/storage/app-old ext4 rw 0 0', false],
    'only the media in it' => ['/dev/sda1 /var/www/html/storage/app/public ext4 rw 0 0', false],
    'the volume' => ['/dev/sda1 /var/www/html/storage/app ext4 rw 0 0', true],
    'a folder above it' => ['/dev/sda1 /var/www/html/storage ext4 rw 0 0', true],
]);

it('says nothing about the volume outside production, or when it is meant so', function () {
    expect(StorageVolume::isMissing())->toBeFalse()
        ->and((new StorageVolumeCheck)->run()->status)->toEqual(Status::ok());

    withoutVolume();
    config(['sarh.storage_volume' => false]);
    expect(StorageVolume::isMissing())->toBeFalse();
});

it('stops the container in production before anything is written, not elsewhere', function () {
    $entrypoint = file_get_contents(base_path('docker/entrypoint.sh'));

    expect(strpos($entrypoint, 'is not a volume'))->toBeLessThan(strpos($entrypoint, 'mkdir -p storage/app'))
        ->and($entrypoint)->toContain('SARH_STORAGE_VOLUME');
});

it('counts the files that are missing without naming anyone', function () {
    Storage::fake(Driver::DISK);
    $kept = Driver::factory()->create();
    $lost = Driver::factory()->create();
    $document = DriverDocument::cases()[0]->value;

    foreach ([$kept, $lost] as $driver) {
        $driver->addMedia(UploadedFile::fake()->image('ali-hassan.jpg', 40, 40))->toMediaCollection($document);
    }

    expect(MissingFiles::check()->where('missing', true))->toBeEmpty()
        ->and((new MissingFilesCheck)->run()->status)->toEqual(Status::ok());

    $file = $lost->getFirstMedia($document);
    Storage::disk(Driver::DISK)->delete($file->getPathRelativeToRoot());

    expect(MissingFiles::check()->where('missing', true)->values()->all())->toBe([['kind' => "Driver: {$document}", 'id' => $lost->id, 'missing' => true]]);

    $result = (new MissingFilesCheck)->run();
    expect($result->status)->toEqual(Status::warning())
        // Without a message it is not mailed every hour.
        ->and($result->getNotificationMessage())->toBeEmpty();

    expect(Artisan::call('sarh:files', ['--list' => true]))->toBe(1);
    expect(Artisan::output())->toContain("Driver: {$document}: {$lost->id}")->toContain('1 of 2 files are missing')->not->toContain('ali-hassan');
});
