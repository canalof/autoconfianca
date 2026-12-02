<?php

namespace Tests\Unit;

use App\Support\Telefone;
use PHPUnit\Framework\TestCase;

class TelefoneTest extends TestCase
{
    public function test_formata_celular_fixo_e_ddi(): void
    {
        $this->assertSame('(19) 99482-7163', Telefone::formatar('19994827163'));
        $this->assertSame('(19) 3865-1234', Telefone::formatar('1938651234'));
        $this->assertSame('(19) 99482-7163', Telefone::formatar('+55 19 99482-7163'));
        $this->assertSame('', Telefone::formatar(null));
        $this->assertSame('ramal 12', Telefone::formatar('ramal 12'));
    }
}
