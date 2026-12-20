<?php

use Symfony\Component\Finder\Finder;

/*
 * Acceptance criterion: no raw hex colour outside resources/css/tokens.css.
 * Scans source CSS, JS, Blade views and PHP. Brand logo SVGs are assets, not source.
 */
it('keeps raw hex colours inside tokens.css', function () {
    $files = Finder::create()->files()
        ->in([resource_path('css'), resource_path('js'), resource_path('views'), app_path(), config_path()])
        ->name(['*.css', '*.js', '*.php'])
        ->notName('tokens.css');

    $offenders = [];
    foreach ($files as $file) {
        foreach (preg_split('/\R/', $file->getContents()) as $n => $line) {
            if (preg_match('/(?<![&\w])#(?:[0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})\b(?![\w-])/', $line, $m)) {
                $offenders[] = str_replace(base_path().'/', '', $file->getRealPath()).':'.($n + 1).'  '.$m[0];
            }
        }
    }

    expect($offenders)->toBe([]);
});
