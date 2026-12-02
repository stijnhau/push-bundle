<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle;

use Stijnhau\PushBundle\Command\GenerateVapidKeysCommand;
use Stijnhau\PushBundle\Controller\PushSubscriptionController;
use Stijnhau\PushBundle\Controller\ServiceWorkerController;
use Stijnhau\PushBundle\Messenger\SendPush;
use Stijnhau\PushBundle\Messenger\SendPushHandler;
use Stijnhau\PushBundle\Model\AbstractPushSubscription;
use Stijnhau\PushBundle\Model\PushRecipientInterface;
use Stijnhau\PushBundle\Service\PushSender;
use Stijnhau\PushBundle\Service\PushSubscriptions;
use Stijnhau\PushBundle\Transport\PushTransportInterface;
use Stijnhau\PushBundle\Transport\WebPushTransport;
use Stijnhau\PushBundle\Twig\PushExtension;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\MessageBusInterface;
use Twig\Environment;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_push:
 *     user_class: App\Entity\User                    # implements PushRecipientInterface
 *     subscription_class: App\Entity\PushSubscription # extends AbstractPushSubscription
 *     vapid:
 *         public_key: '%env(VAPID_PUBLIC_KEY)%'      # empty: push is off
 *         private_key: '%env(VAPID_PRIVATE_KEY)%'
 *         subject: '%env(VAPID_SUBJECT)%'            # mailto: or https:
 *     ttl: 86400                                     # how long push services keep an undelivered message
 *     allowed_endpoints: '<regex>'                   # default: the browsers' push services; null: any https URL
 *     block_private_networks: true                   # never POST to private/loopback addresses
 *     messenger_transport: ~                         # e.g. async: PushSender::queue() sends from a worker
 *     csrf_token_id: stijnhau_push                   # for the subscribe endpoint
 *     csrf_header: X-CSRF-Token
 *     service_worker_title: ~                        # the notification title when a message has none
 */
final class StijnhauPushBundle extends AbstractBundle
{
    /**
     * The push services browsers use: Chrome/Edge/Opera/Samsung FCM, Firefox Mozilla's autopush,
     * Safari Apple's, legacy Edge WNS. Any other host (an internal service, a cloud metadata address)
     * would let a user aim the server's requests at it.
     */
    public const string KNOWN_PUSH_SERVICES = '~^https://([a-z0-9-]+\.)*(fcm\.googleapis\.com|android\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)/~i';

    protected string $extensionAlias = 'stijnhau_push';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('subscription_class')->isRequired()->cannotBeEmpty()->end()
                ->arrayNode('vapid')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('public_key')->defaultValue('%env(VAPID_PUBLIC_KEY)%')->end()
                        ->scalarNode('private_key')->defaultValue('%env(VAPID_PRIVATE_KEY)%')->end()
                        ->scalarNode('subject')->defaultValue('%env(VAPID_SUBJECT)%')->end()
                    ->end()
                ->end()
                ->integerNode('ttl')->defaultValue(86400)->min(0)->end()
                ->scalarNode('allowed_endpoints')->defaultValue(self::KNOWN_PUSH_SERVICES)->end()
                ->booleanNode('block_private_networks')->defaultTrue()->end()
                ->scalarNode('messenger_transport')->defaultNull()->end()
                ->scalarNode('csrf_token_id')->defaultValue('stijnhau_push')->cannotBeEmpty()->end()
                ->scalarNode('csrf_header')->defaultValue('X-CSRF-Token')->cannotBeEmpty()->end()
                ->scalarNode('service_worker_title')->defaultNull()->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        $messengerTransport = null;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[PushRecipientInterface::class] = $config['user_class'];
            }
            if (\array_key_exists('messenger_transport', $config)) {
                $messengerTransport = $config['messenger_transport'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauPushBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\PushBundle\Model',
                ],
            ],
        ]]);

        if (null !== $messengerTransport && interface_exists(MessageBusInterface::class)) {
            $builder->prependExtensionConfig('framework', ['messenger' => ['routing' => [SendPush::class => $messengerTransport]]]);
        }
        if (interface_exists(AssetMapperInterface::class)) {
            $builder->prependExtensionConfig('framework', ['asset_mapper' => ['paths' => [__DIR__.'/../assets' => '@stijnhau/push-bundle']]]);
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (class_exists($config['subscription_class']) && !is_subclass_of($config['subscription_class'], AbstractPushSubscription::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_push.subscription_class (%s) must extend %s.', $config['subscription_class'], AbstractPushSubscription::class));
        }
        if (null !== $config['allowed_endpoints'] && false === @preg_match($config['allowed_endpoints'], '')) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_push.allowed_endpoints (%s) is not a valid regular expression.', $config['allowed_endpoints']));
        }

        $services = $container->services()->defaults()->private();

        $services->set(WebPushTransport::class)
            ->args([
                $config['vapid']['public_key'],
                $config['vapid']['private_key'],
                $config['vapid']['subject'],
                $config['ttl'],
                $config['block_private_networks'],
                service('http_client')->nullOnInvalid(),
                service('logger')->nullOnInvalid(),
            ])
            ->tag('monolog.logger', ['channel' => 'push'])
            // Public so a test can swap in Test\InMemoryPushTransport.
            ->public();
        $services->alias(PushTransportInterface::class, WebPushTransport::class)->public();

        $services->set(PushSubscriptions::class)
            ->args([service('doctrine.orm.entity_manager'), service('clock'), $config['subscription_class'], $config['allowed_endpoints']])
            ->public();

        $async = null !== $config['messenger_transport'] && interface_exists(MessageBusInterface::class);
        $services->set(PushSender::class)
            ->args([
                service(PushTransportInterface::class),
                service(PushSubscriptions::class),
                service('doctrine.orm.entity_manager'),
                $async ? service('messenger.default_bus') : null,
                service('logger')->nullOnInvalid(),
            ])
            ->tag('monolog.logger', ['channel' => 'push'])
            ->public();

        if ($async) {
            $services->set(SendPushHandler::class)
                ->args([service('doctrine.orm.entity_manager'), service(PushSender::class), $config['user_class']])
                ->tag('messenger.message_handler', ['handles' => SendPush::class]);
        }

        if (class_exists(Security::class)) {
            // Not autoconfigured: that would tag them `routing.controller` and put them on an
            // app's `routing.controllers` import.
            $services->set(PushSubscriptionController::class)
                ->args([
                    service(PushSubscriptions::class),
                    service(PushTransportInterface::class),
                    service('security.helper'),
                    service('security.csrf.token_manager'),
                    $config['csrf_token_id'],
                    $config['csrf_header'],
                ])
                ->tag('controller.service_arguments');
        }
        $services->set(ServiceWorkerController::class)
            ->args([$config['service_worker_title'] ?? 'Notification'])
            ->tag('controller.service_arguments');

        if (class_exists(Command::class)) {
            $services->set(GenerateVapidKeysCommand::class)->tag('console.command');
        }
        if (class_exists(Environment::class)) {
            $services->set(PushExtension::class)
                ->args([service(PushTransportInterface::class)])
                ->tag('twig.extension');
        }

        $container->parameters()
            ->set('stijnhau_push.csrf_token_id', $config['csrf_token_id'])
            ->set('stijnhau_push.csrf_header', $config['csrf_header']);
    }
}
