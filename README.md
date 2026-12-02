# stijnhau/push-bundle

Web Push (browser notifications) for Symfony apps, shared by CityWars,
Crime-Life and F1Manager. It stores which browsers each user subscribed,
sends with VAPID through [minishlink/web-push](https://github.com/web-push-libs/web-push-php),
forgets browsers the push service says are gone, and can send from a
Messenger worker. What triggers a notification, and whether a user wants
it, stays in the app.

| Piece | What it does |
| --- | --- |
| `Model\AbstractPushSubscription` | Doctrine mapped superclass: user, endpoint (unique), p256dh key, auth token, created at. `renew()` when a browser subscribes again. |
| `Service\PushSubscriptions` | `subscribe()` (validates the endpoint: https, a known push service), `unsubscribe()`, `forget()`, `forUser()`, `subscribedUserIds()`. |
| `Service\PushSender` | `send()` to every browser of a user now, `queue()` through Messenger (or now, without it). Best-effort: never throws because of a push service. |
| `PushMessage` | `title`, `body`, `url`, `tag`: the JSON payload, already translated. |
| `Transport\WebPushTransport` | Off while a VAPID setting is empty. Refuses private/loopback addresses (`NoPrivateNetworkHttpClient`). |
| `Test\InMemoryPushTransport` | For app tests: records instead of sending. `InMemoryPushTransport::install(static::getContainer())`. |
| Endpoint | `POST` the browser's `PushSubscription.toJSON()`, `DELETE {"endpoint"}`; logged-in user, CSRF token in a header. |
| `/sw.js` | The service worker: shows the notification, a click focuses or opens the page (same site only). |
| `@stijnhau/push-bundle/push.js` | Client module (AssetMapper): `sync()`, `enable()`, `disable()`, `current()`, `configFrom()`. No UI. |
| `stijnhau:push:generate-vapid-keys` | Prints a fresh key pair. |
| Twig | `push_public_key()` (`''` when off), `push_enabled()`. |

## Install

```sh
composer require stijnhau/push-bundle
bin/console stijnhau:push:generate-vapid-keys   # into .env.local / secrets
```

```php
class User implements PushRecipientInterface { /* getId(): ?int */ }

#[ORM\Entity]
class PushSubscription extends AbstractPushSubscription {}
```

```yaml
stijnhau_push:
    user_class: App\Entity\User
    subscription_class: App\Entity\PushSubscription
    vapid:                                  # these are the defaults
        public_key: '%env(VAPID_PUBLIC_KEY)%'
        private_key: '%env(VAPID_PRIVATE_KEY)%'
        subject: '%env(VAPID_SUBJECT)%'     # mailto: or https:
    ttl: 86400
    allowed_endpoints: <the browsers' push services>   # null: any https URL
    block_private_networks: true
    messenger_transport: async              # optional: send from a worker
    csrf_token_id: stijnhau_push
    csrf_header: X-CSRF-Token
    service_worker_title: My App
```

Then run `bin/console make:migration`. With `messenger_transport` set the bundle
routes `Stijnhau\PushBundle\Messenger\SendPush` to that transport.

Routes:

```yaml
stijnhau_push:
    resource: '@StijnhauPushBundle/config/routes.php'
    prefix: /push/subscription
    trailing_slash_on_root: false
stijnhau_push_service_worker:
    resource: '@StijnhauPushBundle/config/routes_service_worker.php'   # /sw.js, no prefix
```

## Sending

```php
if ($user->wantsPush('race_starting')) {     // the app's own preference
    $pushSender->queue($user, new PushMessage(
        $translator->trans('push.race_starting', locale: $user->getLocale()),
        $race->getName(),
        $urlGenerator->generate('race_show', ['id' => $race->getId()]),
        tag: 'race-'.$race->getId(),
    ));
}
```

## Browser

```twig
<button data-push-toggle
    data-push-public-key="{{ push_public_key() }}"
    data-push-url="{{ path('stijnhau_push_subscribe') }}"
    data-push-csrf-token="{{ csrf_token('stijnhau_push') }}">Notifications</button>
```

```js
import { configFrom, sync, enable, disable } from '@stijnhau/push-bundle/push.js';

const button = document.querySelector('[data-push-toggle]');
const config = configFrom(button);
let subscription = await sync(config);       // every page load
button.addEventListener('click', async () => {
    subscription = subscription ? (await disable(config), null) : await enable(config);
});
```

Add it to `importmap.php` as `'@stijnhau/push-bundle/push.js' => ['path' => '@stijnhau/push-bundle/push.js']`.
An app with its own API can pass `save: (method, body) => ...` instead of `url`.

## License

MIT, see [LICENSE](LICENSE).
