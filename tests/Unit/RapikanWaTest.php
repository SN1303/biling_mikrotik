<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class RapikanWaTest extends TestCase
{
  public function test_nomor_dirapikan_ke_format_lokal(): void
  {
    $this->assertSame('085266867715', User::rapikanWa('-0852-6686-7715'));
    $this->assertSame('081234567890', User::rapikanWa('+62 812-3456-7890'));
    $this->assertSame('081234567890', User::rapikanWa('6281234567890'));
    $this->assertSame('081234567890', User::rapikanWa('+62 0812 3456 7890'));
    $this->assertSame('081234567890', User::rapikanWa('81234567890'));
    $this->assertSame('60138918954', User::rapikanWa('60138918954'), 'Nomor luar negeri dibiarkan');
    $this->assertSame('-', User::rapikanWa('-'));
    $this->assertNull(User::rapikanWa(null));
  }
}
