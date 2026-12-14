<?php declare(strict_types=1);

namespace Hardal\Analytics\Storefront;

use Hardal\Analytics\Storefront\Controller\IdentifyController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class HardalRouteLoader extends Loader
{
    private bool $loaded = false;

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        if ($this->loaded) {
            throw new \RuntimeException('Hardal routes are already loaded.');
        }
        $this->loaded = true;

        $routes = new RouteCollection();
        $routes->add('frontend.hardal.identify', new Route(
            '/hardal/identify',
            [
                '_controller' => IdentifyController::class . '::identify',
                '_routeScope' => ['storefront'],
                'XmlHttpRequest' => true,
            ],
            [],
            [],
            '',
            [],
            ['GET']
        ));

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === 'hardal_analytics';
    }
}
