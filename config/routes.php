<?php

declare(strict_types=1);

use Stijnhau\PushBundle\Controller\PushSubscriptionController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The subscribe/unsubscribe endpoint, e.g.
 *
 * stijnhau_push:
 *     resource: '@StijnhauPushBundle/config/routes.php'
 *     prefix: /push/subscription
 *     trailing_slash_on_root: false
 */
return static function (RoutingConfigurator $routes): void {
    $routes->add('stijnhau_push_subscribe', '')
        ->controller([PushSubscriptionController::class, 'subscribe'])
        ->methods(['POST'])
        ->format('json');
    $routes->add('stijnhau_push_unsubscribe', '')
        ->controller([PushSubscriptionController::class, 'unsubscribe'])
        ->methods(['DELETE'])
        ->format('json');
};
