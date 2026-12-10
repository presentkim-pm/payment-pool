<?php

declare(strict_types=1);

namespace kim\present\paymentpool\tests;

use Generator;
use kim\present\paymentpool\exception\AccountNotFoundException;
use kim\present\paymentpool\exception\InsufficientFundsException;
use kim\present\paymentpool\exception\ProviderUnavailableException;
use kim\present\paymentpool\ForeignDriver;
use kim\present\paymentpool\PaymentAccount;
use kim\present\paymentpool\PaymentPool;
use kim\present\paymentpool\PaymentProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SOFe\AwaitGenerator\Await;
use Throwable;

#[CoversClass(PaymentPool::class)]
#[CoversClass(PaymentProvider::class)]
#[CoversClass(ForeignDriver::class)]
final class PaymentPoolTest extends TestCase{
    private FakeDriver $fake;

    protected function setUp() : void{
        $this->fake = new FakeDriver();
        $this->fake->balances = ["Alex" => 100, "Steve" => 0];
        $driver = ForeignDriver::wrap($this->fake);
        self::assertNotNull($driver);
        PaymentPool::registerDriver($driver);
    }

    protected function tearDown() : void{
        PaymentPool::unregisterDriver("fake");
    }

    /**
     * Runs a coroutine that finishes synchronously and returns its result or its exception
     *
     * @param Generator<mixed, mixed, mixed, mixed> $generator
     */
    private static function await(Generator $generator) : mixed{
        $result = null;
        Await::g2c($generator, function(mixed $value) use (&$result) : void{
            $result = $value;
        }, function(Throwable $e) use (&$result) : void{
            $result = $e;
        });
        return $result;
    }

    public function testIdParsing() : void{
        $provider = PaymentPool::get(" Fake.Coin ");
        self::assertSame("fake.coin", $provider->getId());
        self::assertSame("fake", $provider->getDriverName());
        self::assertSame("coin", $provider->getCurrency());
        self::assertTrue($provider->isAvailable());
        self::assertNull(PaymentPool::get("fake")->getCurrency());
        self::assertFalse(PaymentPool::get("fake.gem")->isAvailable());
    }

    public function testMalformedIds() : void{
        foreach(["", ".coin", "fake."] as $id){
            try{
                PaymentPool::get($id);
                self::fail("\"$id\" was accepted");
            }catch(ProviderUnavailableException){
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPayments() : void{
        $coin = PaymentPool::get("fake.coin");
        $alex = new PaymentAccount("Alex");
        $steve = new PaymentAccount("Steve");

        self::assertSame(100, self::await($coin->balance($alex)));
        self::assertNull(self::await($coin->balance(new PaymentAccount("Nobody"))));

        self::await($coin->take($alex, 30));
        self::await($coin->give($steve, 5));
        self::await($coin->transfer($alex, $steve, 20));
        self::assertSame(["Alex" => 50, "Steve" => 25], $this->fake->balances);

        self::assertSame("Coin", $coin->getName());
        self::assertSame("7 coins", $coin->format(7));
    }

    public function testFailuresBecomeExceptions() : void{
        $coin = PaymentPool::get("fake.coin");
        self::assertInstanceOf(InsufficientFundsException::class, self::await($coin->take(new PaymentAccount("Alex"), 101)));
        self::assertInstanceOf(AccountNotFoundException::class, self::await($coin->give(new PaymentAccount("Nobody"), 1)));
        self::assertInstanceOf(ProviderUnavailableException::class, self::await(PaymentPool::get("fake.gem")->take(new PaymentAccount("Alex"), 1)));
        self::assertSame(["Alex" => 100, "Steve" => 0], $this->fake->balances);
    }

    public function testIncompleteObjectIsNotADriver() : void{
        self::assertNull(ForeignDriver::wrap(new \stdClass()));
    }
}
