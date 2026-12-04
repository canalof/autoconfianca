<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Lembrete;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AgendaExtrasTest extends TestCase
{
    use RefreshDatabase;

    public function test_agenda_mostra_entregas_revisoes_e_aniversarios_so_da_empresa(): void
    {
        Carbon::setTestNow('2026-12-02 09:00'); // quarta-feira
        $dono = $this->novaEmpresa('A');
        Tenant::com($dono->empresa_id, function () {
            $c = Cliente::create(['nome' => 'Joana Aniversariante', 'whatsapp' => '19999990000', 'nascimento' => '1980-12-03']);
            $v = Veiculo::create(['cliente_id' => $c->id, 'placa' => 'ABC1D23', 'modelo' => 'Gol']);
            $os = OrdemServico::abrir(['cliente_id' => $c->id, 'veiculo_id' => $v->id]);
            $os->update(['previsao_entrega' => '2026-12-04 17:00']);
            Lembrete::create(['cliente_id' => $c->id, 'veiculo_id' => $v->id, 'descricao' => 'Troca de óleo preventiva', 'data_prevista' => '2026-12-05', 'status' => 'pendente']);
        });

        $this->actingAs($dono)->get('/agenda')->assertOk()
            ->assertSee('Entrega 17:00')
            ->assertSee('Troca de óleo preventiva')
            ->assertSee('Aniversário')
            ->assertSee('Joana Aniversariante');

        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/agenda')->assertOk()
            ->assertDontSee('Joana Aniversariante')->assertDontSee('Troca de óleo preventiva');
        Carbon::setTestNow();
    }
}
