# Changelog

## 2.0.1

Documentation only: no change to the API or behavior.

### 📝 Documentation
- The library is called payment-pool in the README, the CHANGELOG and the docblocks, and the README states that it is
  a library bundled into each plugin, not a plugin.
- Links point to the renamed repositories (`presentkim-pm/payment-pool`, `presentkim-pm/payment-pool_Bridges`).

## 2.0.0

A rewrite for axolotl-pm/PocketMine-MP and PHP 8.4, renamed payment-pool: a Composer library, no longer a plugin.

### ⚠️ Breaking changes
- payment-pool is a library (`presentkim/payment-pool`, namespace `kim\present\paymentpool`), bundled into each plugin
  that uses it. The plugin, its `/payment` command, `links.json` and the provider scripts are gone: the plugin that pays
  lets its operator choose the currency with `PaymentPool::fromConfig()`, `getAvailableIds()` and `isValidId()`.
- `IPaymentProvider` and `PaymentTrait` are replaced by `PaymentProvider`, whose balance operations are await-generator
  coroutines (`balance()`, `give()`, `take()`, `transfer()`) and throw `PaymentException`s. Amounts are integers.
- Economy plugins are connected by drivers found at runtime through the `getPaymentDrivers()` method of a plugin
  (protocol version 1, see `PaymentDriver`), instead of provider scripts loaded by the PaymentPool 1 plugin.
- The license is now MIT (it was LGPL-3.0).

### ✨ Features
- Ids with a currency part (`vaultcore.coin`) for economy plugins with several currencies, resolved by the driver.
- `PaymentAccount` carries the player name and, when known, the XUID.
