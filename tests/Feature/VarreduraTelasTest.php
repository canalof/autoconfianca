<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Abre todas as telas (rotas GET) com os dados de demonstração, como dono, e falha se alguma der erro 500.
 * Pega tela quebrada por variável faltando, relação nula, coluna errada etc.
 */
class VarreduraTelasTest extends TestCase
{
    use RefreshDatabase;

    private const MODELOS = [
        'balanco' => \App\Models\Balanco::class, 'caixa' => \App\Models\Caixa::class, 'cliente' => \App\Models\Cliente::class,
        'compra' => \App\Models\Compra::class, 'condutor' => \App\Models\MobilidadeCondutor::class, 'fornecedor' => \App\Models\Fornecedor::class,
        'frota' => \App\Models\MobilidadeFrota::class, 'os' => \App\Models\OrdemServico::class, 'pedido' => \App\Models\PedidoCompra::class,
        'produto' => \App\Models\Produto::class, 'reserva' => \App\Models\MobilidadeReserva::class, 'usuario' => User::class,
        'veiculo' => \App\Models\Veiculo::class,
    ];

    /** Rotas que baixam arquivo, saem do sistema ou precisam de contexto que a varredura não monta. */
    private const PULAR = ['logout', 'sair', 'livewire', 'sanctum', 'storage', '_ignition', 'up', 'exportar', 'backup', 'google', 'oauth', 'webhook', 'qr'];

    public function test_nenhuma_tela_da_erro_500(): void
    {
        Http::fake();
        Http::preventStrayRequests();
        $this->seed(DatabaseSeeder::class);
        $dono = User::where('email', 'dono@demo.com.br')->firstOrFail();
        $recepcao = User::where('email', 'recepcao@demo.com.br')->firstOrFail();
        $mecanico = User::where('email', 'mecanico@demo.com.br')->firstOrFail();
        \App\Models\Empresa::whereKey($dono->empresa_id)->update([
            'modulos' => json_encode(['condutores' => true, 'bancos' => true, 'comissoes' => true, 'fiscal' => true]),
            'modulo_locacao' => true,
        ]);
        $ids = Tenant::com($dono->empresa_id, fn () => collect(self::MODELOS)->map(fn ($m) => $m::query()->value('id'))->all());

        $erros = [];
        $abertas = 0;
        foreach (Route::getRoutes() as $rota) {
            if (! in_array('GET', $rota->methods(), true)) {
                continue;
            }
            $uri = $rota->uri();
            if (collect(self::PULAR)->contains(fn ($p) => str_contains($uri, $p))) {
                continue;
            }
            $faltou = false;
            $url = preg_replace_callback('/\{(\w+)(\?)?\}/', function ($m) use ($ids, &$faltou) {
                if (! empty($m[2])) {
                    return '';
                }
                $id = $ids[$m[1]] ?? null;
                if (! $id) {
                    $faltou = true;
                }

                return (string) $id;
            }, $uri);
            if ($faltou) {
                continue;
            }
            $abertas++;
            foreach ([[$dono, 'oficina'], [$dono, 'locadora'], [$recepcao, 'oficina'], [$mecanico, 'oficina']] as [$quem, $area]) {
                $resposta = $this->actingAs($quem)->withSession(['area' => $area])->get('/'.ltrim($url, '/'));
                if ($resposta->getStatusCode() >= 500) {
                    $msg = $resposta->exception ? class_basename($resposta->exception).': '.$resposta->exception->getMessage().' @ '.basename($resposta->exception->getFile()).':'.$resposta->exception->getLine() : 'status '.$resposta->getStatusCode();
                    $erros[] = '['.$quem->perfil->value.'/'.$area.'] /'.$url.' → '.$msg;
                }
            }
        }

        $this->assertGreaterThan(40, $abertas);
        $this->assertSame([], array_values(array_unique($erros)), "Telas com erro:\n".implode("\n", array_unique($erros)));
    }
}
