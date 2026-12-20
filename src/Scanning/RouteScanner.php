<?php

namespace Amrcs92\PermissionManifest\Scanning;

use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PDOException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Spatie\Permission\PermissionRegistrar;

/**
 * Finds permission names in route middleware: Spatie's permission and
 * role_or_permission middleware, and can: without a model. Aliases and
 * middleware groups are resolved by the router.
 */
class RouteScanner
{
    public function __construct(
        private readonly Router $router,
        private readonly PermissionRegistrar $registrar,
        private readonly Config $config,
        private readonly Container $container,
    ) {}

    /**
     * @return list<Usage>
     */
    public function scan(): array
    {
        // The HTTP kernel copies the app's middleware aliases and groups
        // (bootstrap/app.php) to the router when it is constructed, which an
        // artisan command never does on its own.
        if ($this->container->bound(HttpKernel::class)) {
            $this->container->make(HttpKernel::class);
        }

        $usages = [];
        $roles = null;

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            $names = [];

            foreach ($this->router->gatherRouteMiddleware($route) as $middleware) {
                if (! is_string($middleware)) {
                    continue;
                }

                [$class, $parameters] = array_pad(explode(':', $middleware, 2), 2, '');
                $arguments = $parameters === '' ? [] : explode(',', $parameters);

                if (self::is($class, PermissionMiddleware::class)) {
                    array_push($names, ...explode('|', $arguments[0] ?? ''));
                } elseif (self::is($class, RoleOrPermissionMiddleware::class)) {
                    $roles ??= $this->roleNames();
                    array_push($names, ...array_diff(explode('|', $arguments[0] ?? ''), $roles));
                } elseif (self::is($class, Authorize::class) && count($arguments) === 1) {
                    $names[] = $arguments[0];
                }
            }

            foreach (array_unique(array_filter(array_map('trim', $names))) as $name) {
                $usages[] = new Usage($name, $this->describe($route));
            }
        }

        return $usages;
    }

    private static function is(string $class, string $middleware): bool
    {
        return $class === $middleware || (class_exists($class) && is_subclass_of($class, $middleware));
    }

    /**
     * Roles in the manifest, plus those in the database when there is one.
     * CI often runs scan without a database.
     *
     * @return list<string>
     */
    private function roleNames(): array
    {
        try {
            $stored = $this->registrar->getRoleClass()::query()->pluck('name')->all();
        } catch (QueryException|PDOException) {
            $stored = [];
        }

        return array_values(array_unique([
            ...$stored,
            ...array_keys((array) $this->config->get('permission-manifest.roles', [])),
        ]));
    }

    private function describe(Route $route): string
    {
        $methods = implode('|', array_diff($route->methods(), ['HEAD']));
        $name = $route->getName() ? " ({$route->getName()})" : '';

        return "{$methods} /".ltrim($route->uri(), '/').$name;
    }
}
