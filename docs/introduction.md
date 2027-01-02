# PHPStan Extension for Event Sourcing

A [PHPStan](https://phpstan.org/) extension for the [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing) library.
It teaches PHPStan how aggregates work so that static analysis stays accurate on event sourced code,
and it catches common mistakes before they ever reach runtime.

## Features

* [Property initialization](getting-started.md#property-initialization) for aggregate roots and child aggregates, so PHPStan does not report false uninitialized property errors.
* [Unused properties](getting-started.md#unused-properties) are reported when no apply method writes them, because such a property can never receive state from an event.
* [Write only properties](getting-started.md#write-only-properties) are reported when apply methods store state that is never read, because state that is not used to check invariants belongs in a projection.
* [Recording in apply methods](getting-started.md#recording-in-apply-methods) is reported as an error, because recording events while replaying them leads to duplicated events.
* [Writing state outside apply methods](getting-started.md#writing-state-outside-apply-methods) is reported as an error, because state that is not derived from an event is lost when the aggregate is reloaded.
* [Used apply methods](getting-started.md#used-apply-methods) are known to PHPStan, so a private apply method is not reported as unused.
* [Invalid apply methods](getting-started.md#invalid-apply-methods) are reported, because the library refuses to load an aggregate whose apply methods it cannot map to events.
* [Missing apply methods](getting-started.md#missing-apply-methods) are reported when an aggregate records an event it cannot apply, because the library throws in that case.
* [Typed messages](getting-started.md#typed-messages) tell PHPStan which event a `Message` in a subscriber contains.
* [Invalid handlers](getting-started.md#invalid-handlers) are reported when the command bus or the query bus cannot call a `#[Handle]` or `#[Answer]` method.
* [Invalid subscribers](getting-started.md#invalid-subscribers) are reported when the library cannot use the methods of a subscriber, projector or processor.

## Installation

```bash
composer require --dev patchlevel/event-sourcing-phpstan-extension
```
If you use [phpstan/extension-installer](https://github.com/phpstan/extension-installer), the extension is registered automatically and you are done. Otherwise register it in your `phpstan.neon`:

```neon
includes:
    - vendor/patchlevel/event-sourcing-phpstan-extension/extension.neon
```
That is all the configuration the extension needs. All checks are active as soon as the extension is registered,
and single rules can be deactivated through the [configuration parameters](getting-started.md#configuration).

## Integration

* [patchlevel/event-sourcing](https://github.com/patchlevel/event-sourcing) is the library this extension analyses.

:::tip
New to the extension? The [getting started](getting-started.md) guide walks you through enabling it and seeing both rules in action.
:::
