A simple package to help integrate ALTCHA on Symfony Form.
======================

![Packagist Version](https://img.shields.io/packagist/v/tito10047/altcha-bundle)
![Packagist License](https://img.shields.io/packagist/l/tito10047/altcha-bundle)
![Packagist Downloads](https://img.shields.io/packagist/dt/tito10047/altcha-bundle)
[![Tests](https://github.com/Tito10047/altcha-bundle/actions/workflows/ci.yml/badge.svg)](https://github.com/Tito10047/altcha-bundle/actions/workflows/ci.yml)

This packages integrates [ALTCHA](https://altcha.org/), a privacy-friendly Captcha alternative, with Symfony forms.
Simply add an `AltchaType` field to your form and this package will automatically check the challenge issue. 

> ALTCHA uses a proof-of-work mechanism to protect your website, APIs, and online services from spam and unwanted content.
> 
>Unlike other solutions, ALTCHA is free, open-source and self-hosted, does not use cookies nor fingerprinting, does not track users, and is fully compliant with GDPR.
>
> Say goodbye to tedious puzzle-solving and improve your website's UX by integrating a fully automated proof-of-work mechanism.

## Support

- Symfony 6.4 | 7.4 | 8.0+
- PHP 8.2+
- Webpack | Asset Mapper | Twig

## Installation

You can install the package via Composer:

```bash
composer require tito10047/altcha-bundle
```

Add bundle into config/bundles.php file:

```php
Tito10047\AltchaBundle\AltchaBundle::class => ['all' => true]
```

Add a config file:

### YML

`config/packages/altcha.yaml`

```yml
altcha:
    enable: true
    hmacSignature: '%env(APP_SECRET)%' # Replaces deprecated hmacKey
    hmacAlgorithm: 'SHA-256'
    hmacKeySignature: ~ # Optional signature key
    cost: 5000
    counter_min: 5000
    counter_max: 10000
    timeout: 30.0
    floating: true
    overlay: false
    use_stimulus: false
    include_script: true
    hide_logo: false
    hide_footer: false

when@test:
    altcha:
        enable: false
```

Import bundle routes:

### YML

```yml
altcha:
    resource: '@AltchaBundle/config/routes.yml'
    type: yaml
```

⚠️ **Important – Security Configuration**

If your application restricts access globally using a rule like:

```yaml
access_control:
    - { path: ^/, roles: ROLE_USER }
```

Then the Altcha challenge endpoint (`/altcha/challenge`) will also be protected by default.

To allow it to be publicly accessible (as intended for the challenge mechanism to work), **you must explicitly add the following rule before the global one**:

```yaml
access_control:
    - { path: ^/altcha/challenge, roles: PUBLIC_ACCESS }
    - { path: ^/, roles: ROLE_USER }
```

This ensures that the challenge endpoint is reachable by unauthenticated users, while keeping the rest of your app secure.

### Use with your Symfony Form

Create a form type and insert an AltchaType to add the captcha: 

```php
<?php

namespace App\Form;

use App\Entity\Contact;
use Tito10047\AltchaBundle\Type\AltchaType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => false, 'attr' => ['placeholder' => 'name']])
            ->add('message', TextareaType::class, ['label' => false, 'attr' => ['placeholder' => 'message']])
            ->add('security', AltchaType::class, [
                'label' => false,
                'floating' => true,
                'hide_logo' => false,
                'hide_footer' => false,
                // Optional: override global config
                // 'cost' => 5000,
                // 'timeout' => 30.0,
                // 'counter_min' => 5000,
                // 'counter_max' => 10000,
            ])
            ->add('submit', SubmitType::class)
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contact::class,
        ]);
    }
}
```

### Use with Webpack Encore

```js
//webpack.config.js
module.exports = Encore.getWebpackConfig();
module.exports.resolve.alias["altcha/dist/i18n/all.js"]='altcha/i18n';
```
```yaml
#config/packages/altcha.yaml
altcha:
    use_stimulus: true
    include_script: false
```

### Optional: usage with  UX Live components

There is only one option need to be changed to work with or UX Live component.

```yml
altcha:
    use_stimulus: true
    floating: false
    include_script: false
```

### Optional: usage with Sentinel

Configure the package by providing your sentinel instance endpoint and your API key:

```yml
altcha:
    sentinel:
        base_url: 'http://localhost:8080'
        api_key: 'key_xxxxxxxxxxxx'
```

Activating this configuration will have the effect to use the sentinel server to generate a new challenge and for it's verification. 
If the sentinel instance is not reachable by the client or by the server, we will fallback on our local configuration.

### Replay protection (cache)

A solved challenge is accepted only once. After a successful verification the validator
remembers the challenge in a PSR-6 cache pool until the challenge expires (`expires`,
`+15 minute` by default); submitting the same `altcha` value again fails validation.
This applies to the local verification and to the local fallback of the Sentinel mode
(Sentinel itself refuses reused payloads).

By default the bundle uses Symfony's `cache.app` pool, so there is nothing to configure.
Keep in mind:

- **Multiple servers:** `cache.app` is a filesystem cache by default, which is local to
  each server. Behind a load balancer, point it (or the guard, see below) to a shared
  backend such as Redis or Memcached, otherwise a payload can be replayed once per server.
- **No cache available:** without FrameworkBundle's `cache.app` the guard is a no-op and
  replay protection is disabled.
- **Clearing the cache** (`cache:pool:clear cache.app`) forgets the used challenges; they
  can be replayed again until they expire.
- **Parallel requests:** the check is not atomic, so a few requests sent at exactly the
  same moment may still pass. Combine with a rate limiter on sensitive forms.

To use a dedicated pool, define it and override the guard service:

```yaml
# config/packages/cache.yaml
framework:
    cache:
        pools:
            cache.altcha:
                adapter: cache.adapter.redis
```

```yaml
# config/services.yaml
services:
    Tito10047\AltchaBundle\Service\ChallengeReplayGuardInterface:
        class: Tito10047\AltchaBundle\Service\CacheChallengeReplayGuard
        arguments: ['@cache.altcha']
```

You can also provide your own implementation of `ChallengeReplayGuardInterface`
(e.g. backed by a database or `symfony/lock`).

## Need stronger protection?

ALTCHA is invisible to the user, but proof-of-work alone only makes submitting a form
*expensive* — it cannot tell a patient bot from a human. If your forms are being hit by
targeted spam that is willing to pay that cost, add a challenge the visitor has to solve.

For that case I recommend [`tito10047/iconcaptcha-bundle`](https://github.com/tito10047/icon-captcha-bundle),
a Symfony integration of [IconCaptcha](https://github.com/fabianwennink/IconCaptcha-PHP):
the visitor picks the least-common icon out of five to eight. It is self-hosted as well —
no third-party service, no tracking, no API key — and it integrates exactly the same way
as this bundle: install it, import its route, and add a single field to your form type.

```bash
composer require tito10047/iconcaptcha-bundle
```

```php
->add('security', \Tito10047\IconcaptchaBundle\Type\IconCaptchaType::class, [
    'label' => false,
])
```

Both bundles can live side by side — use ALTCHA where UX matters most and IconCaptcha on
the few endpoints that need a real challenge.

## License

The MIT License (MIT). Please see [License File](LICENSE) for more information.