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

use pocketmine\player\Player;

/**
 * Whose money a payment moves: a player name and, when known, the XUID.
 *
 * Economy plugins key their accounts differently (VaultCore by XUID, BedrockEconomy by XUID or name), so an account
 * carries both. Use {@link PaymentAccount::of()} for an online player; an offline account without a XUID is looked up
 * by name by the driver that needs one.
 */
final readonly class PaymentAccount{
    public function __construct(
        public string $name,
        public ?string $xuid = null
    ){}

    public static function of(Player $player) : self{
        $xuid = $player->getXuid();
        return new self($player->getName(), $xuid === "" ? null : $xuid);
    }
}
