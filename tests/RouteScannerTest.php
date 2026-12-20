<?php

use Amrcs92\PermissionManifest\Scanning\RouteScanner;
use Amrcs92\PermissionManifest\Scanning\Usage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

beforeEach(function () {
    Route::aliasMiddleware('permission', PermissionMiddleware::class);
    Route::aliasMiddleware('role_or_permission', RoleOrPermissionMiddleware::class);
});

function routeUsages(): array
{
    return array_map(
        fn (Usage $usage) => "{$usage->name} @ {$usage->location}",
        app(RouteScanner::class)->scan(),
    );
}

it('finds names in permission middleware, including several and a guard', function () {
    Route::get('posts', fn () => '')->middleware('permission:posts-view');
    Route::put('posts/{post}', fn () => '')->middleware('permission:posts-edit|posts-publish,api');

    expect(routeUsages())->toBe([
        'posts-view @ GET /posts',
        'posts-edit @ PUT /posts/{post}',
        'posts-publish @ PUT /posts/{post}',
    ]);
});

it('finds names in PermissionMiddleware::using() and in middleware groups', function () {
    Route::middlewareGroup('reports', ['permission:reports-view']);
    Route::get('export', fn () => '')->middleware(PermissionMiddleware::using('reports-export'));
    Route::get('reports', fn () => '')->middleware('reports');

    expect(routeUsages())->toBe([
        'reports-export @ GET /export',
        'reports-view @ GET /reports',
    ]);
});

it('finds can: abilities but skips policy checks with a model', function () {
    Route::get('users', fn () => '')->middleware('can:users-view');
    Route::put('users/{user}', fn () => '')->middleware('can:update,user');

    expect(routeUsages())->toBe(['users-view @ GET /users']);
});

it('counts role_or_permission names that are not roles', function () {
    roleWith('manager');
    config()->set('permission-manifest.roles', ['editor' => []]);
    Route::get('dashboard', fn () => '')->middleware('role_or_permission:manager|editor|dashboard-view');

    expect(routeUsages())->toBe(['dashboard-view @ GET /dashboard']);
});

it('uses the manifest roles for role_or_permission when there is no database, as in CI', function () {
    config()->set('permission-manifest.roles', ['manager' => []]);
    config()->set('database.connections.testing.database', '/nonexistent/dir/db.sqlite');
    DB::purge('testing');
    Route::get('dashboard', fn () => '')->middleware('role_or_permission:manager|dashboard-view');

    expect(routeUsages())->toBe(['dashboard-view @ GET /dashboard']);
});

it('names the route when it has a name', function () {
    Route::get('posts', fn () => '')->middleware('permission:posts-view')->name('posts.index');

    expect(routeUsages())->toBe(['posts-view @ GET /posts (posts.index)']);
});

it('reports each name once per route', function () {
    Route::get('posts', fn () => '')->middleware(['permission:posts-view', 'can:posts-view']);

    expect(routeUsages())->toBe(['posts-view @ GET /posts']);
});

it('ignores other middleware', function () {
    Route::get('home', fn () => '')->middleware(['auth', 'throttle:60,1']);

    expect(routeUsages())->toBe([]);
});
