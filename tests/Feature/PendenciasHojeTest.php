<?php

namespace Tests\Feature;

use App\Models\AgendaSolicitacao;
use App\Models\Caixa;
use App\Models\ContaReceber;
use App\Support\Perfil;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Caixa "Pendências de hoje" do Início: o que ficou parado, só para quem pode resolver e só da própria oficina. */
class PendenciasHojeTest extends TestCase
{
    use RefreshDatabase;

    public function test_inicio_mostra_caixa_esquecido_contas_de_hoje_e_pedidos_sem_resposta(): void
    {
        $dono = $this->novaEmpresa();
        Tenant::com($dono->empresa_id, function () use ($dono) {
            Caixa::create(['aberto_por' => $dono->id, 'aberto_em' => now()->subDays(2), 'saldo_inicial_centavos' => 0]);
            ContaReceber::create(['descricao' => 'Conta fictícia', 'valor_centavos' => 15000, 'vencimento' => today(), 'forma' => 'aberto', 'status' => 'aberta']);
            AgendaSolicitacao::create(['preferencia' => now()->addDay(), 'servico' => 'Revisão', 'status' => 'pendente', 'origem' => 'site', 'nome' => 'Cliente Fictício', 'telefone' => '19999990000']);
        });

        foreach (['padrao', 'classico', 'premium'] as $tema) {
            $dono->forceFill(['tema' => $tema])->save();
            $this->actingAs($dono)->get('/')->assertOk()
                ->assertSee('Caixa aberto desde '.now()->subDays(2)->format('d/m'))
                ->assertSee('R$ 150,00 a receber hoje')
                ->assertSee('1 pedido de agendamento sem resposta');
        }

        // Mecânico não vê caixa nem dinheiro
        $mecanico = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mecanico)->get('/')->assertOk()->assertDontSee('Caixa aberto desde')->assertDontSee('a receber hoje');

        // Outra oficina não vê nada disso
        $outro = $this->novaEmpresa('Outra');
        $this->actingAs($outro)->get('/')->assertOk()->assertDontSee('Caixa aberto desde')->assertDontSee('a receber hoje')->assertDontSee('pedido de agendamento sem resposta');
    }
}
