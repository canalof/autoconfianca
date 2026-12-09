<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cada pessoa escolhe o tema da tela (padrão, clássico ou premium); só muda a aparência. */
class TemaTelaTest extends TestCase
{
    use RefreshDatabase;

    public function test_cada_pessoa_escolhe_o_seu_tema_e_o_inicio_muda(): void
    {
        $dono = $this->novaEmpresa();
        $colega = $this->usuarioNaMesmaEmpresa($dono, \App\Support\Perfil::Consultor);

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('tc-header', false);
        $this->get('/conta/tema')->assertOk()->assertSee('Clássico')->assertSee('Premium');

        $this->post('/conta/tema', ['tema' => 'classico'])->assertRedirect(route('painel'));
        $this->get('/')->assertOk()->assertSee('torque-classico', false)->assertSee('Ponto de equilíbrio')->assertSee('class="tc-tema"', false);

        $this->post('/conta/tema', ['tema' => 'premium'])->assertRedirect(route('painel'));
        $this->get('/')->assertOk()->assertSee('torque-premium', false)->assertSee('Receber carro')->assertSee('class="tc-tema"', false);
        $this->get('/os')->assertOk()->assertSee('torque-premium', false);

        $this->post('/conta/tema', ['tema' => 'qualquer'])->assertSessionHasErrors('tema');
        $this->assertSame('premium', $dono->fresh()->temaTela());

        // O colega continua no padrão.
        $this->actingAs($colega)->get('/')->assertOk()->assertDontSee('torque-premium', false);

        // Outra oficina não é afetada.
        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get('/')->assertOk()->assertDontSee('torque-premium', false);
    }
}
