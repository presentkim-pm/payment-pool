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

/** The error codes a {@link PaymentDriver} rejects with. Each one becomes an exception of the same name */
interface PaymentError{
    /** Anything else: PaymentException */
    public const OTHER = 0;
    /** The balance is smaller than the amount to take: InsufficientFundsException */
    public const INSUFFICIENT_FUNDS = 1;
    /** The account does not exist: AccountNotFoundException */
    public const ACCOUNT_NOT_FOUND = 2;
    /** The balance would leave the range the currency allows: AmountLimitException */
    public const AMOUNT_LIMIT = 3;
    /** The economy plugin is not ready or has no such currency: ProviderUnavailableException */
    public const UNAVAILABLE = 4;
}
