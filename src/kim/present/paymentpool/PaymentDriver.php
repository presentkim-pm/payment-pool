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

/**
 * The bridge protocol: how payment-pool talks to one economy plugin.
 *
 * Every plugin bundles its own shaded copy of payment-pool, so a driver is never checked with `instanceof`: payment-pool
 * calls these methods by name, with scalars and closures only. A driver can therefore come from a bridge plugin, or
 * from the economy plugin itself, without either of them depending on the payment-pool copy of the plugin that pays.
 * Expose drivers from the main class of a plugin with a public `getPaymentDrivers()` method that returns a list of
 * objects that have these methods (implementing this interface is the easy way, not a requirement).
 *
 * `$currency` is what follows the driver name in an id (`coin` in `vaultcore.coin`, already in lower case), or null
 * for the default currency. Accounts are a player name and the XUID when known. Amounts are positive integers in the
 * smallest unit of the currency. A method that fails calls `$reject` with a {@link PaymentError} code and a message
 * and changes nothing; every operation must call exactly one of `$resolve` or `$reject`, now or later.
 */
interface PaymentDriver{
    /** The version of this protocol a driver implements */
    public const PROTOCOL = 1;

    /** The protocol version the driver implements, {@link PaymentDriver::PROTOCOL} */
    public function getProtocolVersion() : int;

    /** The driver name in lower case, without dots, such as `vaultcore` */
    public function getName() : string;

    /** Whether the economy plugin is ready and has the currency, null for the default one */
    public function isAvailable(?string $currency) : bool;

    /**
     * The currencies the economy plugin has now, for listing choices. Empty for a plugin with a single currency,
     * which is then used with the bare driver name.
     *
     * @return list<string>
     */
    public function getCurrencies() : array;

    /** The display name of a currency. Only called when {@link PaymentDriver::isAvailable()} is true */
    public function getCurrencyName(?string $currency) : string;

    /** Formats an amount the way the economy plugin shows it. Only called when it is available */
    public function format(?string $currency, int $amount) : string;

    /**
     * @param Closure(int|null) : void      $resolve with the balance, or null when the account does not exist
     * @param Closure(int, string) : void   $reject  with a {@link PaymentError} code and a message
     */
    public function balance(?string $currency, string $name, ?string $xuid, Closure $resolve, Closure $reject) : void;

    /**
     * Adds an amount to the balance
     *
     * @param Closure() : void            $resolve
     * @param Closure(int, string) : void $reject
     */
    public function give(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void;

    /**
     * Takes an amount from the balance, atomically: rejects with {@link PaymentError::INSUFFICIENT_FUNDS} and takes
     * nothing when the balance is too small
     *
     * @param Closure() : void            $resolve
     * @param Closure(int, string) : void $reject
     */
    public function take(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void;

    /**
     * Moves an amount from one account to another, atomically
     *
     * @param Closure() : void            $resolve
     * @param Closure(int, string) : void $reject
     */
    public function transfer(
        ?string $currency,
        string $fromName,
        ?string $fromXuid,
        string $toName,
        ?string $toXuid,
        int $amount,
        ?string $reason,
        Closure $resolve,
        Closure $reject
    ) : void;
}
