<?php

namespace Tests\Feature;

use App\Support\Perfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ajuda da equipe: abre para todos os perfis e cobre os módulos novos. */
class TutorialTest extends TestCase
{
    use RefreshDatabase;

    public function test_ajuda_abre_para_a_equipe_com_os_topicos_novos(): void
    {
        $dono = $this->novaEmpresa();
        $mecanico = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);

        $this->actingAs($dono)->get('/tutorial')->assertOk()
            ->assertSee('WhatsApp automático')->assertSee('Pedidos de agendamento')
            ->assertSee('Área do cliente (pelo site)')->assertSee('Histórico do sistema antigo')
            ->assertSee('E-mail da oficina')->assertSee('Cliente já aprovou')->assertSee('Serviço já feito')->assertSee('Aplicação')->assertSee('Mensalidade do sistema');

        $this->actingAs($mecanico)->get('/tutorial')->assertOk()
            ->assertSee('WhatsApp automático')->assertDontSee('Mensalidade do sistema');
    }
}
