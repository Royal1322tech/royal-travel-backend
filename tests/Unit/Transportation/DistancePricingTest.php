<?php
namespace Tests\Unit\Transportation;

use App\Modules\Transportation\Commercial\CommercialPolicy;
use PHPUnit\Framework\TestCase;

final class DistancePricingTest extends TestCase
{
    public function test_exact_kilometres_and_minor_unit_rounding(): void
    {
        $this->assertSame(60000,CommercialPolicy::calculate(120000,500));
        $this->assertSame(617,CommercialPolicy::calculate(1234,500));
        $this->assertSame(1,CommercialPolicy::calculate(500,1));
        $this->assertSame(0,CommercialPolicy::calculate(499,1));
        $this->assertSame(10000,CommercialPolicy::calculate(1000,500,10000));
    }
}
