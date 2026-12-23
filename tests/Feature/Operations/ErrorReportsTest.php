<?php

use App\Models\Driver;
use App\PhoneLogin\OtpChannel;
use App\PhoneLogin\OtpNotSent;
use Sentry\Event;
use Sentry\Laravel\ServiceProvider;

/*
| What leaves the server when something breaks: an error, never a person's numbers (ADR 0009).
*/

afterEach(fn () => ini_restore('zend.exception_ignore_args'));

/** @return Closure(): string everything Sentry would have been sent */
function sentryReports(): Closure
{
    $sent = '';
    ini_set('zend.exception_ignore_args', parse_ini_file(base_path('docker/php.ini'))['zend.exception_ignore_args'] ?? '0');
    // Without the lines of code around an error: here they are this test's own.
    config(['sentry.dsn' => 'https://key@sentry.invalid/1', 'sentry.context_lines' => null, 'sentry.before_send' => function (Event $event) use (&$sent): null {
        $sent .= serialize($event->getRequest()).serialize($event->getBreadcrumbs()).serialize($event->getExceptions());

        return null;
    }]);
    app()->register(new ServiceProvider(app()), force: true);

    return function () use (&$sent): string {
        return $sent;
    };
}

it('sends Sentry an error without what the driver typed', function () {
    openPhoneLogin();
    $sent = sentryReports();
    $driver = Driver::factory()->create();
    Driver::saving(fn () => throw new RuntimeException('Something broke.'));

    $this->actingAs($driver->user)->putJson('/api/v1/me/driver/personal', [
        'full_name' => 'سائق تجريبي أول', 'birth_date' => '1985-05-05', 'governorate' => 'baghdad', 'address' => 'عنوان تجريبي', 'national_id' => '100000000001',
    ])->assertServerError();

    expect($sent())->toContain('Something broke.')->not->toContain('100000000001')->not->toContain('تجريبي');
});

it('sends Sentry no phone number and no code when a sign-in code cannot be sent', function () {
    openPhoneLogin();
    $this->mock(OtpChannel::class, function ($channel) {
        $channel->allows(['name' => 'test', 'isReady' => true]);
        $channel->allows('send')->andThrow(new OtpNotSent('Refused.'));
    });
    $sent = sentryReports();

    $this->postJson('/api/v1/auth/otp', ['phone' => '07700000001'])->assertUnprocessable();

    expect($sent())->toContain('Refused.')->not->toContain('7700000001');
});

it('keeps the values a function was called with out of the server\'s logs', function () {
    // A trace otherwise shows them: a sign-in code or an ID number fits whole.
    expect((bool) (parse_ini_file(base_path('docker/php.ini'))['zend.exception_ignore_args'] ?? false))->toBeTrue();
});
