<?php

namespace Tests\Unit;

use App\Helpers\Helper;
use PHPUnit\Framework\TestCase;

class MoneyFormatTest extends TestCase
{
    public function test_indian_currency_groups_integer_digits_and_keeps_paise_separate(): void
    {
        foreach ([
            [0,'0'],[999,'999'],[1000,'1,000'],[1593750,'15,93,750'],
            [876562.5,'8,76,562.50'],[749062.5,'7,49,062.50'],
            ['12345678.25','1,23,45,678.25'],[-123456.75,'-1,23,456.75'],
            ['100000.00','1,00,000'],['0.5','0.50'],[-0.001,'0'],[12.999,'13'],
        ] as [$input,$expected]) {
            $this->assertSame($expected,Helper::moneyFormat($input));
        }
    }
}
