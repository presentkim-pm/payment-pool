<?php

declare(strict_types=1);

namespace kim\present\paymentpool\tests;

use Closure;

/**
 * A driver that does not implement PaymentDriver, like one from another shaded copy of the library. It answers
 * synchronously and keeps balances in memory, by name.
 */
final class FakeDriver{
    /** @var array<string, int> */
    public array $balances = [];

    public function getProtocolVersion() : int{
        return 1;
    }

    public function getName() : string{
        return "Fake";
    }

    public function isAvailable(?string $currency) : bool{
        return $currency === null || $currency === "coin";
    }

    /** @return list<string> */
    public function getCurrencies() : array{
        return ["coin"];
    }

    public function getCurrencyName(?string $currency) : string{
        return "Coin";
    }

    public function format(?string $currency, int $amount) : string{
        return "$amount coins";
    }

    /**
     * @param Closure(int|null) : void    $resolve
     * @param Closure(int, string) : void $reject
     */
    public function balance(?string $currency, string $name, ?string $xuid, Closure $resolve, Closure $reject) : void{
        $resolve($this->balances[$name] ?? null);
    }

    /**
     * @param Closure() : void            $resolve
     * @param Closure(int, string) : void $reject
     */
    public function give(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void{
        if(!isset($this->balances[$name])){
            $reject(2, "no account");
            return;
        }
        $this->balances[$name] += $amount;
        $resolve();
    }

    /**
     * @param Closure() : void            $resolve
     * @param Closure(int, string) : void $reject
     */
    public function take(?string $currency, string $name, ?string $xuid, int $amount, ?string $reason, Closure $resolve, Closure $reject) : void{
        if(!isset($this->balances[$name])){
            $reject(2, "no account");
            return;
        }
        if($this->balances[$name] < $amount){
            $reject(1, "not enough");
            return;
        }
        $this->balances[$name] -= $amount;
        $resolve();
    }

    /**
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
    ) : void{
        $this->take($currency, $fromName, $fromXuid, $amount, $reason, function() use ($toName, $amount, $resolve) : void{
            $this->balances[$toName] = ($this->balances[$toName] ?? 0) + $amount;
            $resolve();
        }, $reject);
    }
}
