[![Latest Stable Version](https://poser.pugx.org/patchlevel/event-sourcing-phpstan-extension/v)](//packagist.org/packages/patchlevel/event-sourcing-phpstan-extension)
[![License](https://poser.pugx.org/patchlevel/event-sourcing-phpstan-extension/license)](//packagist.org/packages/patchlevel/event-sourcing-phpstan-extension)

# event-sourcing-phpstan-extension

"PHPStan that understands your aggregates and catches event sourcing mistakes before runtime."

## Features

* [Property initialization](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#property-initialization) for aggregate roots and child aggregates, so PHPStan does not report false uninitialized property errors.
* [Unused properties](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#unused-properties) are reported when no apply method writes them, because such a property can never receive state from an event.
* [Write only properties](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#write-only-properties) are reported when apply methods store state that is never read, because state that is not used to check invariants belongs in a projection.
* [Recording in apply methods](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#recording-in-apply-methods) is reported as an error, because recording events while replaying them leads to duplicated events.
* [Writing state outside apply methods](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#writing-state-outside-apply-methods) is reported as an error, because state that is not derived from an event is lost when the aggregate is reloaded.
* [Used apply methods](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#used-apply-methods) are known to PHPStan, so a private apply method is not reported as unused.
* [Invalid apply methods](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#invalid-apply-methods) are reported, because the library refuses to load an aggregate whose apply methods it cannot map to events.
* [Missing apply methods](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#missing-apply-methods) are reported when an aggregate records an event it cannot apply, because the library throws in that case.
* [Typed messages](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#typed-messages) tell PHPStan which event a `Message` in a subscriber contains.
* [Invalid handlers](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#invalid-handlers) are reported when the command bus or the query bus cannot call a `#[Handle]` or `#[Answer]` method.
* [Invalid subscribers](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest/getting-started#invalid-subscribers) are reported when the library cannot use the methods of a subscriber, projector or processor.

## Installation

```bash
composer require --dev patchlevel/event-sourcing-phpstan-extension
```

If you use [phpstan/extension-installer](https://github.com/phpstan/extension-installer), the extension is registered automatically. Otherwise register it in your `phpstan.neon`:

```neon
includes:
    - vendor/patchlevel/event-sourcing-phpstan-extension/extension.neon
```

## Documentation

* Latest [Docs](https://patchlevel.dev/docs/event-sourcing-phpstan-extension/latest)
* Related [Blog](https://patchlevel.dev/blog)

## Integration

* [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing)

## Contributing

We are open to contributions as long as they are in line with
our [BC-Policy](https://patchlevel.dev/our-backward-compatibility-promise).

Also note that the `composer.lock` is always generated with the newest supported PHP version as this is the version our tools run in the CI.
