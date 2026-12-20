<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

beforeEach(function () {
    Route::aliasMiddleware('permission', PermissionMiddleware::class);

    $this->views = base_path('pm-scan-views-'.uniqid());
    mkdir($this->views, 0777, true);
    config()->set('permission-manifest.scan.views', [$this->views]);
    config()->set('permission-manifest.permissions', []);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->views);
});

function runScan(): array
{
    $code = Artisan::call('permission-manifest:scan');

    return [$code, str_replace("\r\n", "\n", Artisan::output())];
}

it('reports names used but not in the manifest, and manifest names not found, then exits with 2', function () {
    config()->set('permission-manifest.permissions', ['posts-view', 'posts-archive']);
    Route::get('posts', fn () => '')->middleware('permission:posts-view');
    Route::get('reports/export', fn () => '')->middleware('permission:reports-export');
    file_put_contents($this->views.'/reports.blade.php', "\n@can('reports-export')\n@endcan");

    [$code, $output] = runScan();

    $file = str_replace(DIRECTORY_SEPARATOR, '/', ltrim(str_replace(base_path(), '', $this->views), '\\/')).'/reports.blade.php';

    expect($code)->toBe(2)
        ->and($output)->toBe(<<<TXT
        Used but not in the manifest
          reports-export
            GET /reports/export
            {$file}:2

        In the manifest but not found in routes or Blade
          posts-archive

        Scan: 1 used but not in the manifest, 1 not found.

        TXT);
});

it('exits with 0 when every name used is in the manifest', function () {
    config()->set('permission-manifest.permissions', ['posts-view']);
    Route::get('posts', fn () => '')->middleware('permission:posts-view');

    [$code, $output] = runScan();

    expect($code)->toBe(0)
        ->and($output)->toBe("Every permission used in routes and Blade is in the manifest.\n");
});

it('exits with 0 when the only finding is unused manifest permissions', function () {
    config()->set('permission-manifest.permissions', ['posts-view', 'posts-archive']);
    Route::get('posts', fn () => '')->middleware('permission:posts-view');

    [$code, $output] = runScan();

    expect($code)->toBe(0)
        ->and($output)->toContain("In the manifest but not found in routes or Blade\n  posts-archive")
        ->and($output)->toContain('Every permission used in routes and Blade is in the manifest.');
});

it('does not report abilities defined with Gate::define or listed in scan.ignore', function () {
    Gate::define('view-horizon', fn () => true);
    config()->set('permission-manifest.scan.ignore', ['view-pulse']);
    Route::get('horizon', fn () => '')->middleware('can:view-horizon');
    Route::get('pulse', fn () => '')->middleware('can:view-pulse');

    [$code] = runScan();

    expect($code)->toBe(0);
});

it('lists dynamic checks it could not read', function () {
    file_put_contents($this->views.'/dynamic.blade.php', '@can($permission) @endcan');

    [$code, $output] = runScan();

    expect($code)->toBe(0)
        ->and($output)->toContain('Skipped 1 check with a name that is not a string:')
        ->and($output)->toContain('dynamic.blade.php:1');
});

it('exits with 1 when the manifest is invalid', function () {
    config()->set('permission-manifest.permissions', ['posts-view']);
    config()->set('permission-manifest.roles', ['editor' => ['posts-publish']]);

    [$code, $output] = runScan();

    expect($code)->toBe(1)
        ->and($output)->toContain('Role [editor] grants [posts-publish], which is not in the permissions list.');
});
