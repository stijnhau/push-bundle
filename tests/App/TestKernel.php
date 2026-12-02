<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\PushBundle\StijnhauPushBundle;
use Stijnhau\PushBundle\Tests\App\Entity\PushSubscription;
use Stijnhau\PushBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StijnhauPushBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_push_bundle_tests/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_push_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'router' => ['utf8' => true],
            'messenger' => ['transports' => ['async' => 'in-memory://']],
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\PushBundle\Tests\App\Entity',
            ]]],
        ]);
        $container->extension('security', [
            'providers' => ['users' => ['entity' => ['class' => User::class, 'property' => 'name']]],
            'firewalls' => ['main' => ['lazy' => true, 'provider' => 'users']],
        ]);
        $container->extension('twig', ['default_path' => __DIR__.'/templates']);
        $container->extension('stijnhau_push', [
            'user_class' => User::class,
            'subscription_class' => PushSubscription::class,
            'vapid' => ['public_key' => 'BTestPublicKey', 'private_key' => 'test-private-key', 'subject' => 'mailto:admin@example.com'],
            'messenger_transport' => 'async',
            'service_worker_title' => 'Test "App"',
        ]);
        $services = $container->services();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
        $services->set(TokenController::class)->autowire()->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@StijnhauPushBundle/config/routes.php')->prefix('/push/subscription', false);
        $routes->import('@StijnhauPushBundle/config/routes_service_worker.php');
        $routes->add('token', '/token')->controller(TokenController::class);
    }
}
