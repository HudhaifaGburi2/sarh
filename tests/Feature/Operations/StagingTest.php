<?php

/** The names and values of an env file, without its comments. */
function envFile(string $path): array
{
    preg_match_all('/^([A-Z][A-Z0-9_]*)=(.*)$/m', (string) file_get_contents(base_path($path)), $lines);

    return array_combine($lines[1], array_map(fn (string $value): string => trim($value, '"'), $lines[2]));
}

it('runs every queue on production, on the test site and on a developer\'s machine', function (string $environment) {
    // Horizon starts nothing for an environment it does not know: photos, e-mails and the bot would wait forever.
    expect(array_keys(config("horizon.environments.{$environment}", [])))
        ->toEqualCanonicalizing(array_keys(config('horizon.defaults')));
})->with(['production', 'staging', 'local']);

it('has settings for the test site that open the bot and the sign-in codes without WhatsApp', function () {
    $staging = envFile('docker/coolify.staging.env.example');

    expect($staging)->toMatchArray([
        'APP_ENV' => 'staging',
        'APP_DEBUG' => 'false',
        'SARH_INDEXABLE' => 'false',
        'SARH_WHATSAPP_GATEWAY' => 'simulator',
        'SARH_OTP_CHANNEL' => 'log',
        // The codes are written at this level: a higher one hides them.
        'LOG_LEVEL' => 'info',
    ])
        ->and($staging['REDIS_PREFIX'])->not->toBe(envFile('docker/coolify.env.example')['REDIS_PREFIX'])
        ->and($staging['HORIZON_PREFIX'])->not->toBe(envFile('docker/coolify.env.example')['HORIZON_PREFIX'])
        ->and(array_diff_key($staging, envFile('docker/coolify.env.example'), envFile('.env.example')))->toBe([]);
});

it('leaves passwords and keys empty in the settings files of this public repository', function (string $path) {
    $secrets = array_filter(envFile($path), fn (string $value, string $name): bool => $value !== ''
        && preg_match('/(PASSWORD|SECRET|TOKEN|API_KEY|APP_KEY|_KEY|DSN)$/', $name) === 1, ARRAY_FILTER_USE_BOTH);

    expect($secrets)->toBe([]);
})->with(['docker/coolify.env.example', 'docker/coolify.staging.env.example']);
