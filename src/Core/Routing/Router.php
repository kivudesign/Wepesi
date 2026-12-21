<?php
/*
 * Copyright (c) 2023. wepesi dev framework
 */

namespace Wepesi\Core\Routing;

use Closure;
use Wepesi\Core\Application;
use Wepesi\Core\Escape;
use Wepesi\Core\Exceptions\RoutingException;
use Wepesi\Core\Http\Response;
use Wepesi\Core\Routing\Providers\Contracts\RouteContract;
use Wepesi\Core\Routing\Providers\Contracts\RouterContract;
use Wepesi\Core\Routing\Traits\routeBuilder;

/**
 * @template T
 * @template-implements RouterContract<T>
 * @link https://github.com/kivudesign/Wepesi/tree/master/app/Routes
 */
class  Router implements RouterContract
{
    /**
     * @var array
     */
    protected array $baseMiddleware;
    /**
     * @var string
     */
    private string $url;
    /**
     * @var array
     */
    private array $routes;
    /**
     * @var array
     */
    private array $_nameRoute;
    /**
     * @var string
     */
    private string $baseRoute;
    /**
     * @var callable|object|string
     */
    private $notFoundCallback;

    use routeBuilder;

    /**
     *
     */
    public function __construct()
    {
        $this->baseRoute = '';
        $this->url = self::resolveRequestPath(
            $_SERVER['REQUEST_URI'] ?? '/',
            $_SERVER['SCRIPT_NAME'] ?? ''
        );
        $this->routes = [];
        $this->_nameRoute = [];
        $this->notFoundCallback = null;
        $this->baseMiddleware = [];
    }

    /**
     * Extract the path to match against routes from the request URI.
     *
     * The query string is removed (`/users?page=2` => `/users`) and, when the
     * application lives in a subdirectory (`/my-app/index.php`), that base
     * directory is stripped (`/my-app/users` => `/users`).
     *
     * @param string $request_uri raw request URI, usually $_SERVER['REQUEST_URI']
     * @param string $script_name front controller path, usually $_SERVER['SCRIPT_NAME']
     * @return string
     */
    public static function resolveRequestPath(string $request_uri, string $script_name = ''): string
    {
        $path = parse_url($request_uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = '/';
        }

        $base = rtrim(str_replace('\\', '/', dirname($script_name)), '/');
        if ($base !== '' && $base !== '.') {
            if ($path === $base) {
                $path = '/';
            } elseif (str_starts_with($path, $base . '/')) {
                $path = substr($path, strlen($base));
            }
        }

        return $path;
    }

    /**
     * @param string $path
     * @param $callable
     * @param null $name
     * @return Route
     */
    public function get(string $path, $callable, $name = null): Route
    {
        return $this->add($path, $callable, $name, 'GET');
    }

    /**
     * @param string $pattern
     * @param $callable
     * @param string|null $name
     * @param string $methode
     * @return Route
     */
    private function add(string $pattern, $callable, ?string $name, string $methode): RouteContract
    {
        $pattern = $this->baseRoute . Escape::addSlashes($pattern);
        $pattern = $this->baseRoute ? rtrim($pattern, '/') : $pattern;
        $route = Application::make(Route::class, [
            $pattern,
            $callable,
            $this->baseMiddleware
        ]);

        $this->routes[$methode][] = $route;

        if ($name == null && is_string($callable)) {
            $name = $callable;
        }

        if ($name) {
            $this->_nameRoute[$name] = $route;
        }
        return $route;
    }

    /**
     * @param string $path
     * @param $callable
     * @param null $name
     * @return Route
     */
    public function post(string $path, $callable, $name = null): Route
    {
        return $this->add($path, $callable, $name, 'POST');
    }

    /**
     *
     */
    public function put(string $path, $callable, $name = null): Route
    {
        return $this->add($path, $callable, $name, 'PUT');
    }

    /**
     *
     */
    public function delete(string $path, $callable, $name = null): Route
    {
        return $this->add($path, $callable, $name, 'DELETE');
    }

    /**
     * Group a collection of routes in to a sub-route pattern.
     * The sub-route pattern is prefixed into all following routes defined in the scope.
     * @param array|string $base_route can be a string or an array to defined middleware for the group routing
     * @param string|Closure $callable a callable method can be a controller method or an anonymous callable method
     * @link https://github.com/kivudesign/Wepesi/tree/master/app/Routes#subroutine--group-routing
     * @return void
     */
    public function group(array|string $base_route, string|Closure $callable): void
    {
        $pattern = $base_route;
        if (is_array($base_route)) {
            $pattern = $base_route['pattern'] ?? '';
            if (isset($base_route['middleware'])) {
                $this->validateMiddleware($base_route['middleware']);
            }
        }
        $cur_base_route = $this->baseRoute;
        $this->baseRoute .= $pattern;

        if ($callable instanceof Closure) {
            Application::container()->call($callable, [$this]);
        } else {
            Application::make(RouteFileRegistrar::class, [$this])->register($callable);
        }

        $this->baseRoute = $cur_base_route;
    }

    /**
     * @param Closure|string $callable
     * @link https://github.com/kivudesign/Wepesi/tree/master/app/Routes#api-groupe-routing
     * @return void
     */
    public function api(Closure|string $callable): void
    {
        if (isset($_SERVER['HTTP_ORIGIN'])) {
            // Decide if the origin in $_SERVER['HTTP_ORIGIN'] is one
            // you want to allow, and if so:
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Max-Age: 86400');    // cache for 1 day
        }
        header('Access-Control-Allow-Methods: GET, POST,PUT, PATCH, HEAD, OPTIONS');
        // Access-Control headers are received during OPTIONS requests
        if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
            // may also be using PUT, PATCH, HEAD etc.
            if (isset($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']))
                header("Access-Control-Allow-Headers: {$_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS']}");

            exit(0);
        }
        $this->group('/api', $callable);
    }
    /**
     * validate middleware data structure
     * @param $middleware
     * @return callable[]
     */
    private function validateMiddleware($middleware): array
    {
        $valid_middleware = $middleware;
        if ((is_array($middleware) && count($middleware) == 2 && is_string($middleware[0]) && is_string($middleware[1])) || is_callable($middleware)) {
            $valid_middleware = [$middleware];
        }
        return $valid_middleware;
    }

    /**
     * @param string $name
     * @param array $params
     * @return Mixed
     * @throws RoutingException
     */
    public function url(string $name, array $params = []): mixed
    {
        if (!isset($this->_nameRoute[$name])) {
            throw new RoutingException('No route match');
        }
        return $this->_nameRoute[$name]->geturl($params);
    }

    /**
     * @return mixed
     */
    protected function getUrl(): mixed
    {
        return $this->url;
    }

    /**
     * Set the 404 handling functions.
     *
     * @param callable|object|string $match_fn The function to be executed
     * @link https://github.com/kivudesign/Wepesi/tree/master/app/Routes#custom-404
     * @param $callable
     */
    public function set404(callable|object|string $match_fn, $callable = null): void
    {
        if (!$callable) {
            $this->notFoundCallback = $match_fn;
        } else {
            $this->notFoundCallback = $callable;
        }
    }

    /**
     * list all routes elements
     * @return array
     */
    public function getRoutes(): array
    {
        return $this->routes;
    }
    /**
     * Execute the route request
     * @link https://github.com/kivudesign/Wepesi/tree/master/app/Routes
     * @return mixed
     */
    public function run()
    {
        try {
            if (!isset($this->routes[$_SERVER['REQUEST_METHOD']])) {
                throw new RoutingException('Request method is not defined ', 501);
            }
            $routesRequestMethod = $this->routes[$_SERVER['REQUEST_METHOD']];
            $i = 0;
            foreach ($routesRequestMethod as $route) {
                if ($route->match($this->url)) {
                    return $route->call();
                } else {
                    $i++;
                }
            }
            if (count($routesRequestMethod) === $i) {
                $this->trigger404($this->notFoundCallback);
            }
        } catch (RoutingException $ex) {
            error_log(
                sprintf(
                    'RoutingException: %s in %s:%d%s%s',
                    $ex->getMessage(),
                    $ex->getFile(),
                    $ex->getLine(),
                    PHP_EOL,
                    $ex->getTraceAsString()
                )
            );
            Response::setStatusCode(500);
            Response::send([
                'status' => '500',
                'message' => 'Internal Server Error'
            ], 500);
        }
    }

    /**
     * trigger 404 error while no route match
     */
    protected function trigger404($match = null): void
    {
        if ($match) {
            $this->routeFunctionCall($match);
        } else {
            header('HTTP/1.1 404 Not Found');
            header('Content-Type: application/json');
            $result = [
                'status' => '404',
                'message' => 'route not defined'
            ];
            Response::send($result, 404);
        }
    }

    /**
     * @return mixed
     */
    protected function getMethodeUrl(): mixed
    {
        return $_SERVER['REQUEST_URI'];
    }
}