<?php

use Amrcs92\PermissionManifest\Manifest;
use Amrcs92\PermissionManifest\Planning\Planner;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->path = sys_get_temp_dir().'/permission-manifest-'.uniqid().'.php';
});

afterEach(function () {
    @unlink($this->path);
});

function runExport(array $options = []): array
{
    $code = Artisan::call('permission-manifest:export', $options);

    return [$code, str_replace("\r\n", "\n", Artisan::output())];
}

function exported(string $path): array
{
    return require $path;
}

it('writes every permission and role with its grants', function () {
    roleWith('editor', ['posts-view', 'posts-edit']);
    roleWith('support');
    Permission::findOrCreate('reports-view', 'web');

    [$code, $output] = runExport(['--path' => $this->path]);

    $config = exported($this->path);

    expect($code)->toBe(0)
        ->and($config['guard'])->toBe('web')
        ->and($config['permissions'])->toBe(['posts-edit', 'posts-view', 'reports-view'])
        ->and($config['roles'])->toBe([
            'editor' => ['posts-edit', 'posts-view'],
            'support' => [],
        ])
        ->and($output)->toContain('Wrote 3 permissions and 2 roles to '.str_replace('\\', '/', $this->path).'.');
});

it('writes a manifest that loads and plans no changes', function () {
    roleWith('editor', ['posts-view', 'posts-edit']);
    roleWith('admin', ['posts-view', 'posts-edit', 'users-manage']);
    roleWith('support');

    runExport(['--path' => $this->path]);

    $plan = app(Planner::class)->plan(Manifest::fromConfig(exported($this->path)));

    expect($plan->hasChanges())->toBeFalse()
        ->and($plan->roles)->toBe([]);
});

it('keeps the comments of the published config', function () {
    runExport(['--path' => $this->path]);

    expect(file_get_contents($this->path))
        ->toContain('| Drift strategy')
        ->toContain("Use '*' to give a role every permission.");
});

it('keeps the current guard, locking, drift and table settings', function () {
    config()->set('permission-manifest.guard', 'api');
    config()->set('permission-manifest.lock_manifest_permissions', false);
    config()->set('permission-manifest.drift', 'restore');
    config()->set('permission-manifest.table', 'acl_state');
    roleWith('editor', ['posts-view'], 'api');
    roleWith('web-editor', ['web-only'], 'web');

    runExport(['--path' => $this->path]);

    $config = exported($this->path);

    expect($config['guard'])->toBe('api')
        ->and($config['lock_manifest_permissions'])->toBeFalse()
        ->and($config['drift'])->toBe('restore')
        ->and($config['table'])->toBe('acl_state')
        ->and($config['permissions'])->toBe(['posts-view'])
        ->and($config['roles'])->toBe(['editor' => ['posts-view']]);
});

it('keeps the current scan settings', function () {
    config()->set('permission-manifest.scan.views', ['/app/views', '/app/modules/views']);
    config()->set('permission-manifest.scan.ignore', ['view-horizon']);

    runExport(['--path' => $this->path]);

    expect(exported($this->path)['scan'])->toBe([
        'views' => ['/app/views', '/app/modules/views'],
        'ignore' => ['view-horizon'],
    ]);
});

it('keeps the default scan settings as null and an empty list', function () {
    runExport(['--path' => $this->path]);

    expect(exported($this->path)['scan'])->toBe(['views' => null, 'ignore' => []]);
});

it('writes empty lists when the database has no roles or permissions', function () {
    runExport(['--path' => $this->path]);

    expect(exported($this->path)['permissions'])->toBe([])
        ->and(exported($this->path)['roles'])->toBe([]);
});

it('escapes quotes and backslashes in names', function () {
    roleWith("owner's role", ['reports\\export', 'it\'s-$fine']);

    runExport(['--path' => $this->path]);

    expect(exported($this->path)['roles'])->toBe(["owner's role" => ['it\'s-$fine', 'reports\\export']]);
});

it('refuses to overwrite an existing file without --force', function () {
    file_put_contents($this->path, '<?php return [];');

    [$code, $output] = runExport(['--path' => $this->path]);

    expect($code)->toBe(1)
        ->and($output)->toContain(str_replace('\\', '/', $this->path).' already exists. Use --force to overwrite it.')
        ->and(file_get_contents($this->path))->toBe('<?php return [];');
});

it('overwrites an existing file with --force', function () {
    file_put_contents($this->path, '<?php return [];');
    Permission::findOrCreate('posts-view', 'web');

    [$code] = runExport(['--path' => $this->path, '--force' => true]);

    expect($code)->toBe(0)
        ->and(exported($this->path)['permissions'])->toBe(['posts-view']);
});

it("suggests '*' for roles that have every permission", function () {
    roleWith('admin', ['posts-view', 'posts-edit']);
    roleWith('editor', ['posts-view']);

    [, $output] = runExport(['--path' => $this->path]);

    expect($output)->toContain("Role [admin] has every permission. Change it to '*' if it should also get permissions added later.")
        ->and($output)->not->toContain('Role [editor] has every permission');
});

it('writes to config/permission-manifest.php by default', function () {
    $default = config_path('permission-manifest.php');
    @unlink($default);

    try {
        [$code, $output] = runExport();
        [$again, $refused] = runExport();

        expect($code)->toBe(0)->and(file_exists($default))->toBeTrue()
            ->and($output)->toContain('to config/permission-manifest.php.')
            ->and($again)->toBe(1)
            ->and($refused)->toContain('config/permission-manifest.php already exists.');
    } finally {
        @unlink($default);
    }
});
