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
use Error;

/**
 * A driver object of another copy of payment-pool (or of an economy plugin that implements the protocol without the
 * library), called by method name. A method that is missing or returns the wrong type makes the driver unavailable
 * instead of breaking the plugin that pays.
 *
 * @internal
 */
final class ForeignDriver implements PaymentDriver{
    public function __construct(private readonly object $driver){}

    /** Wraps an object when it has every method of the protocol, else returns null */
    public static function wrap(object $driver) : ?PaymentDriver{
        if($driver instanceof PaymentDriver){
            return $driver;
        }
        foreach(["getProtocolVersion", "getName", "isAvailable", "getCurrencies", "getCurrencyName", "format", "balance", "give", "take", "transfer"] as $method){
            if(!method_exists($driver, $method)){
                return null;
            }
        }
        $wrapped = new self($driver);
        return $wrapped->getProtocolVersion() === self::PROTOCOL && $wrapped->getName() !== "" ? $wrapped : null;
    }

    public function getProtocolVersion() : int{
        $version = $this->call("getProtocolVersion");
        return is_int($version) ? $version : -1;
    }

    public function getName() : string{
        $name = $this->call("getName");
        return is_string($name) ? strtolower($name) : "";
    }

    public function isAvailable(?string $currency) : bool{
        return $this->call("isAvailable", $currency) === true;
    }

    public function getCurrencies() : array{
        $currencies = $this->call("getCurrencies");
        if(!is_array($currencies)){
            return [];
        }
        $list = [];
        foreach($currencies as $currency){
            if(is_string($currency)){
                $list[] = $currency;
            }
        }
        return $list;
    }

    public function getCurrencyName(?string $currency) : string{
        $name = $this->call("getCurrencyName", $currency);
        return is_string($name) ? $name : (string) $currency;
    }

    public function format(?string $currency, int $amount) : string{
        $formatted = $this->call("format", $currency, $amount);
        return is_string($formatted) ? $formatted : (string) $amount;
    }

    public function balance(?string $currency, string $name, ?string $xuid, Closure $resolve, Closure $reject) : void{
        $this->operation($reject, "balance", $currency, $name, $xuid, $resolve, $reject);
    }

    public function give(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void{
        $this->operation($reject, "give", $currency, $name, $xuid, $amount, $reason, $resolve, $reject);
    }

    public function take(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void{
        $this->operation($reject, "take", $currency, $name, $xuid, $amount, $reason, $resolve, $reject);
    }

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
    ) : void{
        $this->operation($reject, "transfer", $currency, $fromName, $fromXuid, $toName, $toXuid, $amount, $reason, $resolve, $reject);
    }

    /**
     * Calls an operation, and rejects when it cannot be called, so the payment is never left waiting
     *
     * @param Closure(int, string) : void $reject
     */
    private function operation(Closure $reject, string $method, mixed ...$args) : void{
        $callable = [$this->driver, $method];
        if(!is_callable($callable)){
            $reject(PaymentError::OTHER, "The payment driver has no method $method()");
            return;
        }
        try{
            $callable(...$args);
        }catch(Error $e){
            $reject(PaymentError::OTHER, "The payment driver failed: {$e->getMessage()}");
        }
    }

    private function call(string $method, mixed ...$args) : mixed{
        $callable = [$this->driver, $method];
        if(!is_callable($callable)){
            return null;
        }
        try{
            return $callable(...$args);
        }catch(Error){
            // a signature that does not match the protocol
            return null;
        }
    }
}
