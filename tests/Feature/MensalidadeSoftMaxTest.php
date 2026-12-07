<?php

namespace Tests\Feature;

use App\Support\Perfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Mensalidade do sistema cobrada pela SoftMax (Pix). Dados fictícios. */
class MensalidadeSoftMaxTest extends TestCase
{
    use RefreshDatabase;

    private const PIX = '00020126360014br.gov.bcb.pix0114+55199999999995204000053039865406150.005802BR5911EDSON NUNES6006SUMARE62150511SMX000000016304322F';

    private function ligar(array $abertas, int $status = 200): void
    {
        config(['softmax.token' => 'smx_teste', 'softmax.url' => 'https://softmax.teste', 'softmax.mostrar_aviso' => true]);

        Http::preventStrayRequests();
        Http::fake([
            'softmax.teste/api/mensalidade.php' => function (Request $r) use ($abertas, $status) {
                if ($status !== 200) {
                    return Http::response(['ok' => false], $status);
                }

                return $r->method() === 'POST'
                    ? Http::response(['ok' => true])
                    : Http::response([
                        'ok' => true, 'cliente' => 'Oficina Teste', 'valor_centavos' => 15000, 'dia_vencimento' => 10,
                        'recebedor' => 'EDSON NUNES', 'abertas' => $abertas,
                        'pagas' => [['descricao' => 'Mensalidade 10/2026', 'valor_centavos' => 15000, 'vencimento' => '2026-10-10', 'pago_em' => '2026-10-09']],
                    ]);
            },
        ]);
    }

    private function fatura(string $vencimento, string $situacao = 'aberta', bool $atrasada = false): array
    {
        return ['id' => 7, 'competencia' => substr($vencimento, 0, 7), 'descricao' => 'Mensalidade '.substr($vencimento, 5, 2).'/'.substr($vencimento, 0, 4),
            'valor_centavos' => 15000, 'itens' => [['descricao' => 'Sistema de gestão', 'valor_centavos' => 10000], ['descricao' => 'Hospedagem e backup', 'valor_centavos' => 5000]], 'vencimento' => $vencimento, 'situacao' => $situacao, 'atrasada' => $atrasada,
            'pix' => $situacao === 'aberta' || $atrasada ? self::PIX : null];
    }

    public function test_sem_token_nada_aparece_e_nao_chama_a_softmax(): void
    {
        Http::preventStrayRequests();
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('Mensalidade do sistema');
        $this->actingAs($dono)->get('/mensalidade')->assertForbidden();
    }

    public function test_dono_ve_aviso_perto_do_vencimento_e_paga_com_pix(): void
    {
        $this->ligar([$this->fatura(today()->addDays(2)->toDateString())]);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertSee('Pagar com Pix')->assertSee('R$ 150,00');

        $this->actingAs($dono)->get('/mensalidade')->assertOk()
            ->assertSee('data-qrcode="'.self::PIX.'"', false)
            ->assertSee('Copiar Pix')->assertSee('Já paguei')->assertSee('EDSON NUNES')
            ->assertSee('Hospedagem e backup')->assertSee('R$ 50,00');

        $this->actingAs($dono)->post('/mensalidade/7/paguei')->assertSessionHas('ok');
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['acao'] === 'informar' && $r['fatura_id'] === 7
            && $r->hasHeader('Authorization', 'Bearer smx_teste'));
    }

    public function test_fatura_longe_do_vencimento_nao_mostra_aviso(): void
    {
        $this->ligar([$this->fatura(today()->addDays(9)->toDateString())]);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('Pagar com Pix');
        $this->actingAs($dono)->get('/mensalidade')->assertOk()->assertSee('Copiar Pix');
    }

    public function test_vencida_aparece_em_destaque(): void
    {
        $this->ligar([$this->fatura(today()->subDays(3)->toDateString(), 'aberta', true)]);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertSee('venceu em')->assertSee('Pagar com Pix');
    }

    public function test_informada_nao_repete_aviso(): void
    {
        $this->ligar([$this->fatura(today()->addDay()->toDateString(), 'informada')]);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('Pagar com Pix');
        $this->actingAs($dono)->get('/mensalidade')->assertOk()->assertSee('Você avisou que pagou')->assertDontSee('Copiar Pix');
    }

    public function test_so_o_dono_da_empresa_titular_ve(): void
    {
        $this->ligar([$this->fatura(today()->toDateString())]);
        $dono = $this->novaEmpresa();
        $gerente = $this->usuarioNaMesmaEmpresa($dono, Perfil::Gerente);
        $outraEmpresa = $this->novaEmpresa('Outra Oficina');

        $this->actingAs($gerente)->get('/mensalidade')->assertForbidden();
        $this->actingAs($gerente)->get('/')->assertOk()->assertDontSee('Pagar com Pix');

        $this->actingAs($outraEmpresa)->get('/mensalidade')->assertForbidden();
        $this->actingAs($outraEmpresa)->post('/mensalidade/7/paguei')->assertForbidden();
        $this->actingAs($outraEmpresa)->get('/')->assertOk()->assertDontSee('Pagar com Pix');
    }

    public function test_softmax_fora_do_ar_nao_atrapalha(): void
    {
        $this->ligar([], 500);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('Pagar com Pix');
        $this->actingAs($dono)->get('/mensalidade')->assertOk()->assertSee('Não foi possível consultar');
    }

    public function test_aviso_desligado_nao_aparece_mas_a_tela_continua(): void
    {
        $this->ligar([$this->fatura(today()->addDays(2)->toDateString())]);
        config(['softmax.mostrar_aviso' => false]);
        $dono = $this->novaEmpresa();

        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('Pagar com Pix');
        $this->actingAs($dono)->get('/mensalidade')->assertOk()->assertSee('Copiar Pix');
    }
}
