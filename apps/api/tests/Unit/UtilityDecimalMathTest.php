<?php

namespace Tests\Unit;

use App\Services\Utilities\UtilityDecimalMath;
use PHPUnit\Framework\TestCase;

class UtilityDecimalMathTest extends TestCase
{
    public function test_tariff_multiplication_sums_and_annualization_keep_decimal_precision(): void
    {
        self::assertSame('12.35', UtilityDecimalMath::moneyProduct('100.000000', '0.123456'));
        self::assertSame('100000000000000.01', UtilityDecimalMath::sumMoney(['99999999999999.99', '0.02']));
        self::assertSame('160.89', UtilityDecimalMath::annualizedMoney('150.75', 365, 342));
        self::assertSame('-0.01', UtilityDecimalMath::differenceMoney('1.99', '2.00'));
    }
}
