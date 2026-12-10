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

use kim\present\paymentpool\exception\ProviderUnavailableException;
use pocketmine\Server;
use pocketmine\utils\Config;

/**
 * Finds payment providers by id, so that the plugin using this library lets its server operator choose the currency
 * (in its config, a command or a form) and only keeps the id.
 *
 * An id is `<driver>` or `<driver>.<currency>`, case-insensitive: `bedrockeconomy`, `vaultcore` (its default
 * currency), `vaultcore.coin`. The currency part is passed to the driver as it is, so currencies an economy plugin adds
 * at runtime work without any change here.
 *
 * payment-pool itself knows no economy plugin. Drivers come from enabled plugins whose main class has a public
 * `getPaymentDrivers()` method (bridge plugins, or economy plugins that support payment-pool themselves), see
 * {@link PaymentDriver}, and from {@link PaymentPool::registerDriver()} for this copy of the library only.
 */
final class PaymentPool{
    /** The method of a plugin main class that returns its drivers */
    public const DRIVER_METHOD = "getPaymentDrivers";

    /** @var array<string, PaymentDriver> driver name => driver registered with this copy of the library */
    private static array $registered = [];

    private function __construct(){}

    /**
     * Every driver: those registered with this copy of the library first, then those of enabled plugins
     *
     * @return array<string, PaymentDriver> driver name => driver
     */
    public static function getDrivers() : array{
        $drivers = self::$registered;
        foreach(Server::getInstance()->getPluginManager()->getPlugins() as $plugin){
            if(!$plugin->isEnabled() || !method_exists($plugin, self::DRIVER_METHOD)){
                continue;
            }
            $method = [$plugin, self::DRIVER_METHOD];
            $list = is_callable($method) ? $method() : null;
            if(!is_array($list)){
                continue;
            }
            foreach($list as $object){
                $driver = is_object($object) ? ForeignDriver::wrap($object) : null;
                if($driver !== null){
                    $drivers[strtolower($driver->getName())] ??= $driver;
                }
            }
        }
        return $drivers;
    }

    public static function getDriver(string $name) : ?PaymentDriver{
        $name = strtolower($name);
        return self::$registered[$name] ?? self::getDrivers()[$name] ?? null;
    }

    /**
     * Adds a driver to this copy of the library only (other plugins do not see it), or replaces the one with the
     * same name. To share a driver with every plugin, return it from the `getPaymentDrivers()` method of a plugin.
     */
    public static function registerDriver(PaymentDriver $driver) : void{
        self::$registered[strtolower($driver->getName())] = $driver;
    }

    public static function unregisterDriver(string $name) : void{
        unset(self::$registered[strtolower($name)]);
    }

    /**
     * The provider of an id. The driver is not checked here, so this can run before the economy plugin is enabled:
     * see {@link PaymentProvider::isAvailable()} and {@link PaymentPool::isValidId()}.
     *
     * @throws ProviderUnavailableException when the id is empty or malformed
     */
    public static function get(string $id) : PaymentProvider{
        $id = strtolower(trim($id));
        $parts = explode(".", $id, 2);
        $driverName = $parts[0];
        $currency = $parts[1] ?? null;
        if($driverName === "" || $currency === ""){
            throw new ProviderUnavailableException("\"$id\" is not a payment id such as \"vaultcore.coin\"");
        }
        return new PaymentProvider($driverName, $currency);
    }

    /**
     * The provider of the id at a config key, for the usual "which currency does this plugin use" setting
     *
     * @throws ProviderUnavailableException when the key does not hold a payment id
     */
    public static function fromConfig(Config $config, string $key = "payment") : PaymentProvider{
        $id = $config->getNested($key);
        if(!is_string($id)){
            throw new ProviderUnavailableException("The config key \"$key\" must be a payment id such as \"vaultcore.coin\"");
        }
        return self::get($id);
    }

    /** Whether an id is well formed and can be paid with now */
    public static function isValidId(string $id) : bool{
        try{
            return self::get($id)->isAvailable();
        }catch(ProviderUnavailableException){
            return false;
        }
    }

    /**
     * Every id that can be paid with now, for listing choices to the server operator or the player: the bare driver
     * name for a plugin with a single currency, `<driver>.<currency>` for each currency of the others
     *
     * @return list<string>
     */
    public static function getAvailableIds() : array{
        $ids = [];
        foreach(self::getDrivers() as $name => $driver){
            $currencies = $driver->getCurrencies();
            if($currencies === []){
                if($driver->isAvailable(null)){
                    $ids[] = $name;
                }
                continue;
            }
            foreach($currencies as $currency){
                $currency = strtolower($currency);
                if($driver->isAvailable($currency)){
                    $ids[] = "$name.$currency";
                }
            }
        }
        return $ids;
    }

    /**
     * Every provider that can be paid with now, keyed by id
     *
     * @return array<string, PaymentProvider>
     */
    public static function getAvailable() : array{
        $providers = [];
        foreach(self::getAvailableIds() as $id){
            $providers[$id] = self::get($id);
        }
        return $providers;
    }
}
