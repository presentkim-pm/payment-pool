<!-- PROJECT BADGES -->
<div align="center">

[![Packagist][packagist-badge]][packagist-url]
[![CI][ci-badge]][ci-url]
[![Stars][stars-badge]][stars-url]
[![License][license-badge]][license-url]

</div>


<!-- PROJECT LOGO -->
<br />
<div align="center">
  <img src="https://raw.githubusercontent.com/presentkim-pm/payment-pool/main/assets/icon.png" alt="Logo" width="80" height="80"/>
  <h3>payment-pool</h3>
  <p align="center">
    A library for axolotl-pm/PocketMine-MP: one async payment API for every economy plugin

[Packagist][packagist-url] · [Changelog](CHANGELOG.md) · [Report a bug][issues-url] · [Request a feature][issues-url]

  </p>
</div>

> [!IMPORTANT]
> payment-pool is a **library, not a plugin**. It has no phar for the `plugins` folder: a plugin adds it with Composer
> and bundles it into its own phar. A server only installs the plugin that pays, the economy plugin and the bridge of
> that economy plugin from [payment-pool_Bridges](https://github.com/presentkim-pm/payment-pool_Bridges).

```php
$payment = PaymentPool::fromConfig($this->getConfig()); // payment: "vaultcore.coin"

Await::f2c(function() use ($payment, $player) : \Generator{
    try{
        yield from $payment->take(PaymentAccount::of($player), 500, "Bought a slot");
    }catch(InsufficientFundsException){
        $player->sendMessage("You need " . $payment->format(500));
    }
});
```

-----

## 🌟 Why payment-pool?

A shop, a land plugin or a virtual chest only needs to take and give money, but every economy plugin has its own API,
and the newer ones (VaultCore, BedrockEconomy) answer asynchronously from a database. payment-pool puts one
[await-generator][await-generator-url] API in front of all of them, and lets the server operator pick the currency.

- **Async first** : every balance operation is a coroutine, so plugins that talk to MySQL or other servers are not
  blocked. Take and transfer are atomic: on failure nothing is changed
- **Currencies chosen by id** : `bedrockeconomy`, `vaultcore` (its default asset) or `vaultcore.coin`. The part after the
  dot is passed to the economy plugin as it is, so currencies it adds at runtime work without any change
- **Choice left to your plugin** : payment-pool has no config or command of its own. It gives you `fromConfig()`,
  `getAvailableIds()` and `isValidId()`, and your plugin decides where the operator (or the player) chooses
- **No license leaks** : payment-pool contains no code of any economy plugin. Economy plugins are connected by drivers in
  separate bridge plugins (or in the economy plugin itself), found at runtime through a protocol of plain method names,
  so the license of an economy plugin never ends up in the phar of the plugins that pay with it
- **Single and multi server** : payment-pool keeps no data. Balances, and their sync between servers behind WaterdogPE,
  are the economy plugin's job (VaultCore does it with MySQL)

-----

## 📦 Installation

```sh
composer require presentkim/payment-pool
```

| Requirement | Version                                                           |
|-------------|-------------------------------------------------------------------|
| Server      | [axolotl-pm/PocketMine-MP][axolotl-url] (fork of PocketMine-MP 5) |
| PHP         | **8.4** or newer                                                  |

> Using it in a plugin: plugins built from [presentkim-pm/plugin-template][plugin-template-url] bundle Composer
> libraries into the phar with shaded namespaces at release, so `composer require` is all a plugin needs.

The server also needs the economy plugin and its driver: the bridge plugins for VaultCore and BedrockEconomy are in
[payment-pool_Bridges](https://github.com/presentkim-pm/payment-pool_Bridges). Drivers are looked up on every payment,
so the load order of your plugin, the bridge and the economy plugin does not matter.

-----

## 🚀 Usage

### Choosing the currency

```yaml
# config.yml of your plugin
payment: "vaultcore.gold"
```

```php
$payment = PaymentPool::fromConfig($this->getConfig());           // or PaymentPool::get("vaultcore.gold")
if(!$payment->isAvailable()){
    $this->getLogger()->warning("\"{$payment->getId()}\" is not available, choose one of: "
        . implode(", ", PaymentPool::getAvailableIds()));
}
```

`get()` only parses the id, so it can run in `onLoad()` or `onEnable()` before the economy plugin is ready: the driver
is looked up again on every payment. `getAvailableIds()` lists every id that works now, for a command argument or a
form where the operator or the player picks one.

### Paying

```php
use kim\present\paymentpool\exception\InsufficientFundsException;
use kim\present\paymentpool\exception\PaymentException;
use kim\present\paymentpool\PaymentAccount;

Await::f2c(function() use ($payment, $buyer, $seller) : \Generator{
    $from = PaymentAccount::of($buyer);
    $to = new PaymentAccount("Steve");          // an offline account by name, the XUID is optional

    $balance = yield from $payment->balance($from); // int, or null when there is no account
    try{
        yield from $payment->transfer($from, $to, 1000, "Bought a house");
    }catch(InsufficientFundsException){
        $buyer->sendMessage("Not enough " . $payment->getName());
    }catch(PaymentException $e){
        $buyer->sendMessage("The payment failed: {$e->getMessage()}");
    }
});
```

| Method                                       | Result                                                    |
|----------------------------------------------|-----------------------------------------------------------|
| `balance(PaymentAccount)`                    | the balance, or null when the account does not exist      |
| `give(PaymentAccount, int, ?string reason)`  | adds a positive amount                                    |
| `take(PaymentAccount, int, ?string reason)`  | takes a positive amount, or nothing when it is too much   |
| `transfer(from, to, int, ?string reason)`    | moves a positive amount atomically                        |
| `getName()`, `format(int)`                   | the currency name and an amount as the economy shows it   |

Failures are `PaymentException`s: `InsufficientFundsException`, `AccountNotFoundException`, `AmountLimitException`
(over the currency maximum) and `ProviderUnavailableException` (the economy plugin is missing or has no such currency).
Amounts are integers in the smallest unit of the currency.

Not using await-generator? Wrap a call with `AwaitablePromise::g2p()` of
[presentkim/await-utils](https://github.com/presentkim-pm/await-utils) and use `then()` / `catch()`.

-----

## 🔌 Connecting an economy plugin

A driver connects one economy plugin. Because every plugin bundles its own shaded copy of payment-pool, drivers are not
shared as classes: payment-pool looks at every enabled plugin whose main class has a public `getPaymentDrivers()`
method, and calls the returned objects by method name, with scalars and closures only. That is the
[`PaymentDriver`](src/kim/present/paymentpool/PaymentDriver.php) protocol (version 1).

```php
final class Main extends PluginBase{
    /** @return list<object> */
    public function getPaymentDrivers() : array{
        return [new MyEconomyDriver()]; // implements PaymentDriver of this plugin's copy, or just has its methods
    }
}
```

- Each operation gets `$resolve` and `$reject` closures and must call exactly one of them, now or later. `$reject`
  takes a [`PaymentError`](src/kim/present/paymentpool/PaymentError.php) code and a message.
- An economy plugin can add `getPaymentDrivers()` to its own main class and needs no dependency on payment-pool.
- For an economy plugin whose license should not reach your plugins, put the driver in a separate bridge plugin under
  that plugin's license. Only the bridge talks to the economy plugin; your plugins only talk to the bridge through the
  protocol.
- `PaymentPool::registerDriver()` adds a driver to the calling plugin's copy only, for tests or private economies.

-----

## 📜 License

Distributed under the **MIT License**. See [LICENSE][license-url] for more information.

Version 1, the PaymentPool plugin (`blugin\api\paymentpool`, PocketMine-MP 4, LGPL-3.0), is kept on the
[`legacy/pmmp-5.44`](https://github.com/presentkim-pm/payment-pool/tree/legacy/pmmp-5.44) branch.

-----

[packagist-badge]: https://img.shields.io/packagist/v/presentkim/payment-pool.svg?style=for-the-badge

[packagist-url]: https://packagist.org/packages/presentkim/payment-pool

[ci-badge]: https://img.shields.io/github/actions/workflow/status/presentkim-pm/payment-pool/ci.yml?branch=main&style=for-the-badge

[ci-url]: https://github.com/presentkim-pm/payment-pool/actions/workflows/ci.yml

[stars-badge]: https://img.shields.io/github/stars/presentkim-pm/payment-pool.svg?style=for-the-badge

[license-badge]: https://img.shields.io/github/license/presentkim-pm/payment-pool.svg?style=for-the-badge

[stars-url]: https://github.com/presentkim-pm/payment-pool/stargazers

[issues-url]: https://github.com/presentkim-pm/payment-pool/issues

[license-url]: https://github.com/presentkim-pm/payment-pool/blob/main/LICENSE

[axolotl-url]: https://github.com/axolotl-pm/PocketMine-MP

[plugin-template-url]: https://github.com/presentkim-pm/plugin-template

[await-generator-url]: https://github.com/SOF3/await-generator
