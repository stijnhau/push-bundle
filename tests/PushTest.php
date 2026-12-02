<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Stijnhau\PushBundle\Exception\InvalidSubscriptionException;
use Stijnhau\PushBundle\Messenger\SendPush;
use Stijnhau\PushBundle\PushMessage;
use Stijnhau\PushBundle\Service\PushSender;
use Stijnhau\PushBundle\Service\PushSubscriptions;
use Stijnhau\PushBundle\Test\InMemoryPushTransport;
use Stijnhau\PushBundle\Tests\App\Entity\PushSubscription;
use Stijnhau\PushBundle\Tests\App\Entity\User;
use Stijnhau\PushBundle\Tests\App\TestKernel;
use Stijnhau\PushBundle\Transport\PushDelivery;
use Stijnhau\PushBundle\Transport\WebPushTransport;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

final class PushTest extends WebTestCase
{
    private const string FCM = 'https://fcm.googleapis.com/fcm/send/';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get('doctrine.orm.entity_manager');
        $this->em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    public function testSubscribingTheSameBrowserAgainRenewsItForWhoeverIsLoggedIn(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');

        $first = $this->subscriptions()->subscribe($alice, self::FCM.'one', 'key-1', 'auth-1');
        self::assertSame($alice, $first->getUser());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00'), $first->getCreatedAt());

        $again = $this->subscriptions()->subscribe($bob, self::FCM.'one', 'key-2', 'auth-2');

        self::assertSame($first, $again);
        self::assertSame($bob, $again->getUser());
        self::assertSame('key-2', $again->getP256dhKey());
        self::assertSame('auth-2', $again->getAuthToken());
        self::assertSame([], $this->subscriptions()->forUser($alice));
        self::assertSame([$again], $this->subscriptions()->forUser($bob));
        self::assertSame([$bob->getId()], $this->subscriptions()->subscribedUserIds());
    }

    public function testOnlyTheOwnerCanUnsubscribeAndForgetRemovesEveryBrowser(): void
    {
        [$alice, $bob] = $this->users('alice', 'bob');
        $this->subscriptions()->subscribe($alice, self::FCM.'one', 'k', 'a');
        $this->subscriptions()->subscribe($alice, self::FCM.'two', 'k', 'a');

        self::assertFalse($this->subscriptions()->unsubscribe($bob, self::FCM.'one'));
        self::assertTrue($this->subscriptions()->unsubscribe($alice, self::FCM.'one'));
        self::assertCount(1, $this->subscriptions()->forUser($alice));

        self::assertSame(1, $this->subscriptions()->forget($alice));
        self::assertSame([], $this->subscriptions()->forUser($alice));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function badSubscriptions(): iterable
    {
        yield 'no endpoint' => ['', 'k', 'a'];
        yield 'no key' => [self::FCM.'x', '', 'a'];
        yield 'no auth' => [self::FCM.'x', 'k', ''];
        yield 'plain http' => ['http://fcm.googleapis.com/fcm/send/x', 'k', 'a'];
        yield 'unknown host' => ['https://push.example.com/x', 'k', 'a'];
        yield 'lookalike host' => ['https://fcm.googleapis.com.evil.example/x', 'k', 'a'];
        yield 'lookalike subdomain' => ['https://evilfcm.googleapis.com.example/x', 'k', 'a'];
        yield 'userinfo' => ['https://fcm.googleapis.com@evil.example/x', 'k', 'a'];
        yield 'other port' => ['https://fcm.googleapis.com:8443/x', 'k', 'a'];
        yield 'metadata address' => ['https://169.254.169.254/latest/meta-data/', 'k', 'a'];
        yield 'too long' => [self::FCM.str_repeat('x', 512), 'k', 'a'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badSubscriptions')]
    public function testBadSubscriptionsAreRefused(string $endpoint, string $key, string $auth): void
    {
        [$alice] = $this->users('alice');

        $this->expectException(InvalidSubscriptionException::class);
        $this->subscriptions()->subscribe($alice, $endpoint, $key, $auth);
    }

    public function testSendingReachesEveryBrowserAndForgetsExpiredOnes(): void
    {
        $transport = InMemoryPushTransport::install(self::getContainer());
        [$alice, $bob] = $this->users('alice', 'bob');
        $this->subscriptions()->subscribe($alice, self::FCM.'phone', 'k', 'a');
        $this->subscriptions()->subscribe($alice, self::FCM.'laptop', 'k', 'a');
        $this->subscriptions()->subscribe($alice, self::FCM.'old', 'k', 'a');
        $this->subscriptions()->subscribe($bob, self::FCM.'bob', 'k', 'a');
        $transport->outcomes[self::FCM.'laptop'] = PushDelivery::Failed;
        $transport->outcomes[self::FCM.'old'] = PushDelivery::Expired;

        $message = new PushMessage('Race', 'It starts in 5 minutes', '/race/1', 'race-1');
        $delivered = $this->sender()->send($alice, $message);

        self::assertSame(1, $delivered);
        self::assertSame([self::FCM.'phone', self::FCM.'laptop', self::FCM.'old'], array_column($transport->sent, 'endpoint'));
        self::assertSame([$message], $transport->messagesTo(self::FCM.'phone'));
        $this->em->clear();
        self::assertNull($this->subscriptions()->findByEndpoint(self::FCM.'old'));
        self::assertNotNull($this->subscriptions()->findByEndpoint(self::FCM.'laptop'));
    }

    public function testNothingIsSentOrQueuedWhilePushIsOff(): void
    {
        $transport = InMemoryPushTransport::install(self::getContainer(), enabled: false);
        [$alice] = $this->users('alice');
        $this->subscriptions()->subscribe($alice, self::FCM.'phone', 'k', 'a');

        self::assertSame(0, $this->sender()->send($alice, new PushMessage('T', 'B')));
        $this->sender()->queue($alice, new PushMessage('T', 'B'));

        self::assertSame([], $transport->sent);
        self::assertSame([], $this->asyncTransport()->getSent());
    }

    public function testQueuedPushesAreSentByTheWorker(): void
    {
        $transport = InMemoryPushTransport::install(self::getContainer());
        [$alice] = $this->users('alice');
        $this->subscriptions()->subscribe($alice, self::FCM.'phone', 'k', 'a');

        $this->sender()->queue($alice, new PushMessage('Message', 'From Bob', '/inbox'));

        self::assertSame([], $transport->sent);
        $envelopes = $this->asyncTransport()->getSent();
        self::assertCount(1, $envelopes);
        self::assertInstanceOf(SendPush::class, $envelopes[0]->getMessage());

        // What the worker does with it.
        self::getContainer()->get('messenger.default_bus')->dispatch($envelopes[0]->with(new ReceivedStamp('async')));

        self::assertSame([self::FCM.'phone'], array_column($transport->sent, 'endpoint'));
        self::assertSame('From Bob', $transport->sent[0]['message']->body);
    }

    public function testTheEndpointSavesAndRemovesTheBrowserOfTheLoggedInUser(): void
    {
        InMemoryPushTransport::install(self::getContainer());
        [$alice] = $this->users('alice');
        $this->client->loginUser($alice);

        $this->json('POST', ['endpoint' => self::FCM.'phone', 'keys' => ['p256dh' => 'k', 'auth' => 'a'], 'expirationTime' => null]);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->subscriptions()->forUser($alice));

        $this->json('DELETE', ['endpoint' => self::FCM.'phone']);
        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->subscriptions()->forUser($alice));
    }

    public function testTheEndpointRefusesBadRequests(): void
    {
        InMemoryPushTransport::install(self::getContainer());
        [$alice] = $this->users('alice');

        $this->json('POST', ['endpoint' => self::FCM.'phone', 'keys' => ['p256dh' => 'k', 'auth' => 'a']]);
        self::assertResponseStatusCodeSame(401);

        $this->client->loginUser($alice);
        $this->json('POST', ['endpoint' => self::FCM.'phone', 'keys' => ['p256dh' => 'k', 'auth' => 'a']], csrfToken: 'wrong');
        self::assertResponseStatusCodeSame(403);

        $this->json('POST', ['endpoint' => 'https://169.254.169.254/latest', 'keys' => ['p256dh' => 'k', 'auth' => 'a']]);
        self::assertResponseStatusCodeSame(400);

        $this->json('POST', ['endpoint' => self::FCM.'phone']);
        self::assertResponseStatusCodeSame(400);

        self::assertSame([], $this->subscriptions()->forUser($alice));
    }

    public function testTheEndpointIsGoneWhilePushIsOff(): void
    {
        InMemoryPushTransport::install(self::getContainer(), enabled: false);
        [$alice] = $this->users('alice');
        $this->client->loginUser($alice);

        $this->json('POST', ['endpoint' => self::FCM.'phone', 'keys' => ['p256dh' => 'k', 'auth' => 'a']]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheServiceWorkerIsServedFromTheRoot(): void
    {
        $this->client->request('GET', '/sw.js');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Service-Worker-Allowed', '/');
        self::assertStringStartsWith('text/javascript', (string) $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('const DEFAULT_TITLE = "Test \"App\"";', (string) $this->client->getResponse()->getContent());
    }

    public function testTwigKnowsThePublicKey(): void
    {
        self::assertSame('BTestPublicKey', self::getContainer()->get('twig')->render('key.html.twig'));
    }

    public function testWebPushIsOffWithoutVapidKeys(): void
    {
        $transport = new WebPushTransport('', '', 'mailto:admin@example.com');

        self::assertFalse($transport->isEnabled());
        self::assertSame('', $transport->getPublicKey());
        self::assertSame(PushDelivery::Failed, $transport->send($this->subscription(self::FCM.'x'), new PushMessage('T', 'B')));
    }

    public function testWebPushNeverCallsAPrivateAddress(): void
    {
        $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $errors = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->errors[] = (string) ($context['reason'] ?? $context['error'] ?? $message);
            }
        };
        $transport = new WebPushTransport($keys['publicKey'], $keys['privateKey'], 'mailto:admin@example.com', logger: $logger);

        // A valid browser key pair, so only the address can make it fail.
        $browser = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => \OPENSSL_KEYTYPE_EC]);
        $details = openssl_pkey_get_details($browser);
        $p256dh = rtrim(strtr(base64_encode("\x04".str_pad($details['ec']['x'], 32, "\0", \STR_PAD_LEFT).str_pad($details['ec']['y'], 32, "\0", \STR_PAD_LEFT)), '+/', '-_'), '=');
        $auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        self::assertTrue($transport->isEnabled());
        self::assertSame(PushDelivery::Failed, $transport->send($this->subscription('https://127.0.0.1/push', $p256dh, $auth), new PushMessage('T', 'B')));
        self::assertStringContainsString('Host "127.0.0.1" is blocked', implode("\n", $logger->errors));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(string $method, array $body, ?string $csrfToken = null): void
    {
        if (null === $csrfToken) {
            $this->client->request('GET', '/token');
            $csrfToken = (string) $this->client->getResponse()->getContent();
        }
        $this->client->request($method, '/push/subscription', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $csrfToken], content: json_encode($body, \JSON_THROW_ON_ERROR));
    }

    private function subscription(string $endpoint, string $p256dh = 'k', string $auth = 'a'): PushSubscription
    {
        return new PushSubscription(new User('x'), $endpoint, $p256dh, $auth, new \DateTimeImmutable());
    }

    /**
     * @return list<User>
     */
    private function users(string ...$names): array
    {
        $users = array_map(static fn (string $name): User => new User($name), $names);
        array_walk($users, $this->em->persist(...));
        $this->em->flush();

        return $users;
    }

    private function subscriptions(): PushSubscriptions
    {
        return self::getContainer()->get(PushSubscriptions::class);
    }

    private function sender(): PushSender
    {
        return self::getContainer()->get(PushSender::class);
    }

    private function asyncTransport(): InMemoryTransport
    {
        return self::getContainer()->get('messenger.transport.async');
    }
}
