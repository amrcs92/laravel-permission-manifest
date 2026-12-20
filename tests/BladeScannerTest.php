<?php

use Amrcs92\PermissionManifest\Scanning\BladeScanner;
use Amrcs92\PermissionManifest\Scanning\Usage;
use Illuminate\Filesystem\Filesystem;

beforeEach(function () {
    $this->views = sys_get_temp_dir().'/pm-views-'.uniqid();
    mkdir($this->views.'/posts', 0777, true);
});

afterEach(function () {
    (new Filesystem)->deleteDirectory($this->views);
});

function view_file(string $dir, string $name, string $blade): void
{
    file_put_contents("{$dir}/{$name}", $blade);
}

/** @return list<string> "name @ file:line" for readable assertions */
function found(array $usages, string $dir): array
{
    $dir = str_replace('\\', '/', $dir).'/';

    return array_map(
        fn (Usage $usage) => $usage->name.' @ '.str_replace($dir, '', $usage->location),
        $usages,
    );
}

it('finds @can, @cannot, @elsecan and @elsecannot with a permission name', function () {
    view_file($this->views, 'posts/index.blade.php', <<<'BLADE'
        @can('posts-edit')
            edit
        @elsecan("posts-view")
            view
        @endcan
        @cannot( 'posts-delete' )
        @elsecannot('posts-archive')
        @endcannot
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect(found($result->usages, $this->views))->toBe([
        'posts-edit @ posts/index.blade.php:1',
        'posts-view @ posts/index.blade.php:3',
        'posts-delete @ posts/index.blade.php:6',
        'posts-archive @ posts/index.blade.php:7',
    ])->and($result->skipped)->toBe([]);
});

it('finds every name in @canany and in @can with a list', function () {
    view_file($this->views, 'menu.blade.php', <<<'BLADE'
        @canany(['posts-view', "reports-view"])
        @endcanany
        @can(['users-view', 'users-edit'])
        @endcan
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect(array_map(fn ($u) => $u->name, $result->usages))
        ->toBe(['posts-view', 'reports-view', 'users-view', 'users-edit']);
});

it('ignores policy checks that pass a model', function () {
    view_file($this->views, 'show.blade.php', <<<'BLADE'
        @can('update', $post)
        @endcan
        @canany(['update', 'delete'], $post)
        @endcanany
        @can('update', [App\Models\Post::class, $team])
        @endcan
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect($result->usages)->toBe([])->and($result->skipped)->toBe([]);
});

it('skips checks whose name is not a string literal and says where', function () {
    view_file($this->views, 'dynamic.blade.php', <<<'BLADE'
        <div>
        @can($permission)
        @endcan
        @canany([$a, 'posts-view'])
        @endcanany
        @can('posts-' . $action)
        @endcan
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect($result->usages)->toBe([])
        ->and(array_map(fn ($l) => basename($l), $result->skipped))
        ->toBe(['dynamic.blade.php:2', 'dynamic.blade.php:4', 'dynamic.blade.php:6']);
});

it('handles parentheses, commas and escaped quotes inside the arguments', function () {
    view_file($this->views, 'tricky.blade.php', <<<'BLADE'
        @can('it\'s-(odd), really')
        @endcan
        @can('update', fn() => ($post))
        @endcan
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect(array_map(fn ($u) => $u->name, $result->usages))->toBe(["it's-(odd), really"]);
});

it('does not match other directives or escaped @can', function () {
    view_file($this->views, 'other.blade.php', <<<'BLADE'
        @candy('posts-view')
        @@can('posts-edit')
        email@can('posts-delete')
        BLADE);

    $result = app(BladeScanner::class)->scan([$this->views]);

    expect($result->usages)->toBe([]);
});

it('only reads .blade.php files and skips missing directories', function () {
    view_file($this->views, 'notes.txt', "@can('posts-view')");
    view_file($this->views, 'posts/edit.blade.php', "@can('posts-edit')");

    $result = app(BladeScanner::class)->scan([$this->views, $this->views.'/missing']);

    expect(array_map(fn ($u) => $u->name, $result->usages))->toBe(['posts-edit']);
});
