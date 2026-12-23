<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\OrdemServico;
use App\Models\Veiculo;
use App\Services\Os\PosVenda;
use App\Services\WhatsApp\WhatsApp;
use App\Support\Perfil;
use App\Support\StatusOs;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosVendaTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 10;

    private function entregue($dono, int $diasAtras, bool $aceita = true): OrdemServico
    {
        $final = $this->seq++;
        return Tenant::com($dono->empresa_id, function () use ($diasAtras, $aceita, $final) {
            $c = Cliente::create(['nome' => 'Maria Pós', 'whatsapp' => '19988887777', 'aceita_whatsapp' => $aceita]);
            $v = Veiculo::create(['placa' => 'POS1A'.$final, 'modelo' => 'Onix', 'cliente_id' => $c->id]);
            $os = OrdemServico::abrir(['cliente_id' => $c->id, 'veiculo_id' => $v->id]);
            $os->forceFill(['status' => StatusOs::Entregue, 'entregue_em' => now()->subDays($diasAtras)])->saveQuietly();

            return $os;
        });
    }

    public function test_lista_pos_venda_manual_e_marcar_enviado(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->entregue($dono, 3);
        $this->entregue($dono, 1); // ainda não chegou o dia
        $this->entregue($dono, 4, false); // cliente não aceita WhatsApp

        $empresa = Empresa::find($dono->empresa_id);
        $this->assertCount(1, Tenant::com($dono->empresa_id, fn () => PosVenda::pendentes($empresa)));

        $this->actingAs($dono)->get('/pos-venda')->assertOk()->assertSee('Maria Pós')->assertSee('wa.me/5519988887777', false);
        $this->get('/')->assertSee('pós-venda para enviar');
        $this->post("/pos-venda/{$os->id}/enviado")->assertSessionHas('ok');
        $this->assertCount(0, Tenant::com($dono->empresa_id, fn () => PosVenda::pendentes($empresa)));

        Empresa::whereKey($dono->empresa_id)->update(['posvenda_dias' => 0]);
        $this->assertCount(0, Tenant::com($dono->empresa_id, fn () => PosVenda::pendentes($empresa->fresh())));
    }

    public function test_envio_automatico_marca_a_os(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->entregue($dono, 5);
        $zap = \Mockery::mock(WhatsApp::class);
        $zap->shouldReceive('disponivel')->andReturn(true);
        $zap->shouldReceive('enviar')->once()->withArgs(fn ($e, $tel, $txt, $tipo) => $tipo === 'pos_venda' && str_contains($txt, 'como ficou o Onix'))->andReturn(true);
        $n = Tenant::com($dono->empresa_id, fn () => (new PosVenda)->executar(Empresa::find($dono->empresa_id), $zap));
        $this->assertSame(1, $n);
        $this->assertNotNull(Tenant::com($dono->empresa_id, fn () => $os->fresh()->posvenda_enviado_em));
    }

    private function dadosEmpresa(Empresa $e): array
    {
        return ['nome_fantasia' => $e->nome_fantasia, 'regime_tributario' => 1, 'cfop_padrao' => '5102', 'csosn_padrao' => '102',
            'item_lista_servico' => '14.01', 'aliquota_iss' => '0', 'fiscal_ambiente' => 'homologacao', 'agenda_capacidade' => 5,
            'orcamento_validade_dias' => 10, 'posvenda_dias' => 3];
    }

    public function test_pede_avaliacao_quando_tem_link(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->entregue($dono, 3);
        $empresa = Empresa::find($dono->empresa_id);
        $this->assertStringNotContainsString('avaliação', Tenant::com($dono->empresa_id, fn () => PosVenda::mensagem($os->fresh(), $empresa)));

        $this->actingAs($dono)->put('/empresa', ['link_avaliacao' => 'nao-e-link'] + $this->dadosEmpresa($empresa))->assertSessionHasErrors('link_avaliacao');
        $this->put('/empresa', ['link_avaliacao' => 'https://g.page/r/exemplo/review'] + $this->dadosEmpresa($empresa))->assertSessionHasNoErrors();
        $texto = Tenant::com($dono->empresa_id, fn () => PosVenda::mensagem($os->fresh(), $empresa->fresh()));
        $this->assertStringContainsString('avaliação no Google', $texto);
        $this->assertStringContainsString('https://g.page/r/exemplo/review', $texto);

        $outra = $this->novaEmpresa('B');
        $this->assertNull(Empresa::find($outra->empresa_id)->link_avaliacao);
    }

    public function test_isolamento_e_permissao(): void
    {
        $dono = $this->novaEmpresa('A');
        $os = $this->entregue($dono, 3);
        $outro = $this->novaEmpresa('B');
        $this->actingAs($outro)->get('/pos-venda')->assertOk()->assertDontSee('Maria Pós');
        $this->post("/pos-venda/{$os->id}/enviado")->assertNotFound();
        $mec = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);
        $this->actingAs($mec)->post("/pos-venda/{$os->id}/enviado")->assertForbidden();
    }
}
