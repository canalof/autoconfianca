<?php

namespace Tests\Feature;

use App\Support\Perfil;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Link do webmail no menu (abre em outra aba, login próprio do e-mail). */
class WebmailLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipe_ve_o_link_do_email_e_ele_some_sem_configuracao(): void
    {
        $dono = $this->novaEmpresa();
        $mecanico = $this->usuarioNaMesmaEmpresa($dono, Perfil::Mecanico);

        config(['oficina.webmail' => 'https://mail.oficina.teste']);
        $this->actingAs($dono)->get('/')->assertOk()->assertSee('E-mail da oficina')->assertSee('href="https://mail.oficina.teste" target="_blank" rel="noopener"', false);
        $this->actingAs($mecanico)->get('/')->assertOk()->assertDontSee('E-mail da oficina'); // mecânico não usa o e-mail da oficina

        config(['oficina.webmail' => '']);
        $this->actingAs($dono)->get('/')->assertOk()->assertDontSee('E-mail da oficina');
    }
}
