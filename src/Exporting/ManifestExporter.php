<?php

namespace Amrcs92\PermissionManifest\Exporting;

use Illuminate\Contracts\Config\Repository as Config;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Renders config/permission-manifest.php from the database. The package's
 * own config file is the template, so its comments stay in the output.
 */
class ManifestExporter
{
    private const string TEMPLATE = __DIR__.'/../../config/permission-manifest.php';

    public function __construct(
        private readonly PermissionRegistrar $registrar,
        private readonly Config $config,
    ) {}

    /**
     * The permissions and roles (name => sorted grants) of the configured guard.
     *
     * @return array{permissions: list<string>, roles: array<string, list<string>>}
     */
    public function read(): array
    {
        $guard = $this->config->get('permission-manifest.guard', 'web');

        $permissions = $this->registrar->getPermissionClass()::query()
            ->where('guard_name', $guard)
            ->pluck('name')
            ->sort(SORT_STRING)
            ->values()
            ->all();

        $roles = $this->registrar->getRoleClass()::query()
            ->where('guard_name', $guard)
            ->with('permissions')
            ->get()
            ->sortBy('name', SORT_STRING)
            ->mapWithKeys(fn ($role) => [$role->name => $role->permissions->pluck('name')->sort(SORT_STRING)->values()->all()])
            ->all();

        return ['permissions' => $permissions, 'roles' => $roles];
    }

    /**
     * @param  array{permissions: list<string>, roles: array<string, list<string>>}  $data
     */
    public function render(array $data): string
    {
        $config = $this->config->get('permission-manifest', []);
        $php = file_get_contents(self::TEMPLATE);

        $replacements = [
            "/'guard' => '[^']*',/" => "'guard' => ".self::string($config['guard'] ?? 'web').',',
            "/'permissions' => \\[.*?\\n    \\],/s" => "'permissions' => ".self::list($data['permissions'], 1).',',
            "/'roles' => \\[.*?\\n    \\],/s" => "'roles' => ".self::roles($data['roles']).',',
            "/'lock_manifest_permissions' => (?:true|false),/" => "'lock_manifest_permissions' => ".(($config['lock_manifest_permissions'] ?? true) ? 'true' : 'false').',',
            "/'drift' => '[^']*',/" => "'drift' => ".self::string($config['drift'] ?? 'report').',',
            "/'table' => '[^']*',/" => "'table' => ".self::string($config['table'] ?? 'permission_manifest_state').',',
            "/'views' => null,/" => "'views' => ".(isset($config['scan']['views'])
                ? self::list(array_values((array) $config['scan']['views']), 2)
                : 'null').',',
            "/'ignore' => \\[\\],/" => "'ignore' => ".self::list(array_values((array) ($config['scan']['ignore'] ?? [])), 2).',',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $php = preg_replace_callback($pattern, fn () => $replacement, $php, -1, $count);

            if ($count !== 1) {
                throw new RuntimeException("The config template no longer matches {$pattern}.");
            }
        }

        return $php;
    }

    private static function string(string $value): string
    {
        return "'".addcslashes($value, "'\\")."'";
    }

    /**
     * @param  list<string>  $names
     */
    private static function list(array $names, int $depth): string
    {
        if ($names === []) {
            return '[]';
        }

        $indent = str_repeat('    ', $depth + 1);
        $lines = array_map(fn (string $name) => $indent.self::string($name).",\n", $names);

        return "[\n".implode('', $lines).str_repeat('    ', $depth).']';
    }

    /**
     * @param  array<string, list<string>>  $roles
     */
    private static function roles(array $roles): string
    {
        if ($roles === []) {
            return '[]';
        }

        $lines = [];

        foreach ($roles as $role => $grants) {
            $lines[] = '        '.self::string($role).' => '.self::list($grants, 2).",\n";
        }

        return "[\n".implode('', $lines).'    ]';
    }
}
