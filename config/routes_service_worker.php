<?php

declare(strict_types=1);

use Stijnhau\PushBundle\Controller\ServiceWorkerController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The service worker, at /sw.js. Import it without a prefix: a service worker
 * only controls pages under its own path.
 *
 * stijnhau_push_service_worker:
 *     resource: '@StijnhauPushBundle/config/routes_service_worker.php'
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('stijnhau_push_service_worker', '/sw.js')
        ->controller(ServiceWorkerController::class)
        ->methods(['GET', 'HEAD']);
};
