<?php

/**
 *
 *  ____                           _   _  ___
 * |  _ \ _ __ ___  ___  ___ _ __ | |_| |/ (_)_ __ ___
 * | |_) | '__/ _ \/ __|/ _ \ '_ \| __| ' /| | '_ ` _ \
 * |  __/| | |  __/\__ \  __/ | | | |_| . \| | | | | | |
 * |_|   |_|  \___||___/\___|_| |_|\__|_|\_\_|_| |_| |_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the MIT License. see <https://opensource.org/licenses/MIT>.
 *
 * @author       PresentKim (debe3721@gmail.com)
 * @link         https://github.com/PresentKim
 * @license      https://opensource.org/licenses/MIT MIT License
 *
 *   (\ /)
 *  ( . .) ♥
 *  c(")(")
 *
 * @noinspection PhpUnused
 */

declare(strict_types=1);

namespace kim\present\paymentpool;

use Closure;
use Generator;
use InvalidArgumentException;
use kim\present\paymentpool\exception\AccountNotFoundException;
use kim\present\paymentpool\exception\AmountLimitException;
use kim\present\paymentpool\exception\InsufficientFundsException;
use kim\present\paymentpool\exception\PaymentException;
use kim\present\paymentpool\exception\ProviderUnavailableException;
use SOFe\AwaitGenerator\Await;

/**
 * One currency of one economy plugin, such as `vaultcore.coin`. Get it with {@link PaymentPool::get()}.
 *
 * The methods that touch a balance are await-generator coroutines: run them with `yield from` inside `Await::f2c()`,
 * or turn them into a promise with `AwaitablePromise::g2p()` of presentkim/await-utils. On failure they throw a
 * {@link PaymentException} and nothing is changed.
 *
 * The driver is looked up again on every call, so a provider can be created in onEnable() before the economy plugin
 * or its bridge is enabled, and keeps working when they are reloaded.
 */
final class PaymentProvider{
    /** @internal use {@link PaymentPool::get()} */
    public function __construct(
        private readonly string $driverName,
        private readonly ?string $currency
    ){}

    /** The id, in lower case: `<driver>` or `<driver>.<currency>` */
    public function getId() : string{
        return $this->currency === null ? $this->driverName : "$this->driverName.$this->currency";
    }

    public function getDriverName() : string{
        return $this->driverName;
    }

    public function getCurrency() : ?string{
        return $this->currency;
    }

    /** Whether the economy plugin is ready and has the currency, so the payment methods can succeed now */
    public function isAvailable() : bool{
        return PaymentPool::getDriver($this->driverName)?->isAvailable($this->currency) === true;
    }

    /**
     * The display name of the currency
     *
     * @throws ProviderUnavailableException
     */
    public function getName() : string{
        return $this->driver()->getCurrencyName($this->currency);
    }

    /**
     * Formats an amount the way the economy plugin shows it, unit included
     *
     * @throws ProviderUnavailableException
     */
    public function format(int $amount) : string{
        return $this->driver()->format($this->currency, $amount);
    }

    /**
     * The balance of the account, or null when it has no account
     *
     * @return Generator<mixed, mixed, mixed, int|null>
     * @throws PaymentException
     */
    public function balance(PaymentAccount $account) : Generator{
        $driver = $this->driver();
        /** @var int|null $balance */
        $balance = yield from self::promise(fn(Closure $resolve, Closure $reject) => $driver->balance(
            $this->currency, $account->name, $account->xuid, $resolve, $reject
        ));
        return $balance;
    }

    /**
     * Adds a positive amount to the balance
     *
     * @return Generator<mixed, mixed, mixed, void>
     * @throws AccountNotFoundException
     * @throws AmountLimitException when the balance would go over the currency maximum
     * @throws PaymentException
     */
    public function give(PaymentAccount $account, int $amount, ?string $reason = null) : Generator{
        self::checkAmount($amount);
        $driver = $this->driver();
        yield from self::promise(fn(Closure $resolve, Closure $reject) => $driver->give(
            $this->currency, $account->name, $account->xuid, $amount, $reason, $resolve, $reject
        ));
    }

    /**
     * Takes a positive amount from the balance, atomically: nothing is taken when the balance is too small
     *
     * @return Generator<mixed, mixed, mixed, void>
     * @throws AccountNotFoundException
     * @throws InsufficientFundsException
     * @throws PaymentException
     */
    public function take(PaymentAccount $account, int $amount, ?string $reason = null) : Generator{
        self::checkAmount($amount);
        $driver = $this->driver();
        yield from self::promise(fn(Closure $resolve, Closure $reject) => $driver->take(
            $this->currency, $account->name, $account->xuid, $amount, $reason, $resolve, $reject
        ));
    }

    /**
     * Moves a positive amount from one account to another, atomically
     *
     * @return Generator<mixed, mixed, mixed, void>
     * @throws AccountNotFoundException
     * @throws InsufficientFundsException
     * @throws AmountLimitException
     * @throws PaymentException
     */
    public function transfer(PaymentAccount $from, PaymentAccount $to, int $amount, ?string $reason = null) : Generator{
        self::checkAmount($amount);
        $driver = $this->driver();
        yield from self::promise(fn(Closure $resolve, Closure $reject) => $driver->transfer(
            $this->currency, $from->name, $from->xuid, $to->name, $to->xuid, $amount, $reason, $resolve, $reject
        ));
    }

    /** @throws ProviderUnavailableException */
    private function driver() : PaymentDriver{
        $driver = PaymentPool::getDriver($this->driverName);
        if($driver === null || !$driver->isAvailable($this->currency)){
            throw new ProviderUnavailableException("The payment \"{$this->getId()}\" is not available");
        }
        return $driver;
    }

    /**
     * Runs a driver operation and waits for its resolve or reject. A reject becomes the exception of its code
     *
     * @param Closure(Closure(mixed=) : void, Closure(int, string) : void) : void $operation
     *
     * @return Generator<mixed, mixed, mixed, mixed>
     */
    private static function promise(Closure $operation) : Generator{
        return yield from Await::promise(static function(Closure $resolve, Closure $reject) use ($operation) : void{
            try{
                $operation($resolve, static fn(int $code, string $message) => $reject(self::exception($code, $message)));
            }catch(PaymentException $e){
                $reject($e);
            }
        });
    }

    private static function exception(int $code, string $message) : PaymentException{
        return match($code){
            PaymentError::INSUFFICIENT_FUNDS => new InsufficientFundsException($message, $code),
            PaymentError::ACCOUNT_NOT_FOUND => new AccountNotFoundException($message, $code),
            PaymentError::AMOUNT_LIMIT => new AmountLimitException($message, $code),
            PaymentError::UNAVAILABLE => new ProviderUnavailableException($message, $code),
            default => new PaymentException($message, $code)
        };
    }

    private static function checkAmount(int $amount) : void{
        if($amount <= 0){
            throw new InvalidArgumentException("The amount must be positive, $amount given");
        }
    }
}
