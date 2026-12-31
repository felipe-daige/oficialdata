<?php

use App\Models\ConsultaPauta;
use App\Models\ConsultaPautaPergunta;
use App\Models\User;
use App\Services\Advocacia\CatalogoPautas;
use Database\Seeders\ConsultaPerguntaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Skynet, robôs e revendas prontos como em produção: o phpunit os trava desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    ligarRevendasTeste();
    $this->seed(ConsultaPerguntaSeeder::class);
    $this->user = User::factory()->create(['is_admin' => false]);
    $this->actingAs($this->user);
    $this->pautas = app(CatalogoPautas::class);
});

it('resolve a pauta em perguntas, do nacional para o estadual', function () {
    $r = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', null, null);

    expect(array_column($r['perguntas'], 'chave'))->toContain('quem_e', 'empresas_do_socio', 'imoveis_no_nome')
        ->and($r['pendente_de_uf'])->toContain('processos_{uf}');
});

it('troca o token pela pergunta do estado quando a UF é conhecida', function () {
    $r = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', 'SP', null);

    expect(array_column($r['perguntas'], 'chave'))->toContain('processos_tjsp')
        ->and($r['pendente_de_uf'])->toBe([]);
});

it('nomeia o que não entrega naquela UF em vez de omitir a pergunta', function () {
    $r = $this->pautas->resolver($this->pautas->de('vendedor_imovel'), 'PF', 'AC', null);

    expect(array_column($r['sem_entrega'], 'chave'))->not->toBeEmpty();
});

it('execucao tem dinheiro_esquecido e socio_futuro não', function () {
    expect($this->pautas->de('execucao')->perguntas)->toContain('dinheiro_esquecido')
        ->and($this->pautas->de('socio_futuro')->perguntas)->not->toContain('dinheiro_esquecido');
});

it('mantém a ordem gravada, não a alfabética', function () {
    $p = ConsultaPauta::create(['chave' => 'teste_ordem', 'rotulo' => 'T', 'texto' => 't', 'ordem' => 99, 'ativo' => true]);
    foreach (['quem_e', 'imoveis_no_nome', 'achar_cpf'] as $i => $c) {
        ConsultaPautaPergunta::create(['pauta_id' => $p->id, 'pergunta_chave' => $c, 'ordem' => $i + 1]);
    }
    $r = $this->pautas->resolver($this->pautas->de('teste_ordem'), 'PF', null, null);
    $todas = array_merge(array_column($r['perguntas'], 'chave'), array_column($r['sem_entrega'], 'chave'));

    expect($todas)->toBe(['quem_e', 'imoveis_no_nome', 'achar_cpf']);
});

it('pergunta inexistente na pauta é nomeada em sem_entrega', function () {
    $p = ConsultaPauta::create(['chave' => 'teste_orfa', 'rotulo' => 'T', 'texto' => 't', 'ordem' => 98, 'ativo' => true]);
    ConsultaPautaPergunta::create(['pauta_id' => $p->id, 'pergunta_chave' => 'pergunta_que_sumiu', 'ordem' => 1]);
    $r = $this->pautas->resolver($this->pautas->de('teste_orfa'), 'PF', null, null);

    expect($r['perguntas'])->toBe([])
        ->and($r['sem_entrega'][0]->chave)->toBe('pergunta_que_sumiu')
        ->and($r['sem_entrega'][0]->resposta)->toContain('não está mais no catálogo');
});

it('vendedor_imovel em UF sem tribunal devolve sem_entrega, nunca lista vazia', function () {
    $r = $this->pautas->resolver($this->pautas->de('vendedor_imovel'), 'PF', 'AC', null);

    expect(count($r['perguntas']) + count($r['sem_entrega']) + count($r['nao_se_aplica']) + count($r['pendente_de_uf']))
        ->toBe(count($this->pautas->de('vendedor_imovel')->perguntas))
        ->and(array_column($r['sem_entrega'], 'chave'))->toContain('certidoes_tjac_civel');
});

it('pergunta restrita ao outro tipo de pessoa vai para nao_se_aplica, nao para sem_entrega', function () {
    $socio = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PJ', 'SP', $this->user->id);
    $forn = $this->pautas->resolver($this->pautas->de('fornecedor_licitacao'), 'PF', 'SP', $this->user->id);

    expect(array_column($socio['nao_se_aplica'], 'chave'))->toContain('empresas_do_socio')
        ->and(array_column($socio['sem_entrega'], 'chave'))->not->toContain('empresas_do_socio')
        ->and(array_column($forn['nao_se_aplica'], 'chave'))->toContain('cadastro_fiscal_empresa')
        ->and(array_column($forn['sem_entrega'], 'chave'))->not->toContain('cadastro_fiscal_empresa');
});

it('a quarta lista não rouba de sem_entrega a pergunta que não entrega e é do tipo certo', function () {
    $r = $this->pautas->resolver($this->pautas->de('execucao'), 'PF', null, $this->user->id);

    // `veiculos_no_nome` existe para PF e está em manutenção: sem_entrega.
    // `falencia` só tem fonte de PJ (`falencias`): não se aplica a um CPF, e não é "não temos".
    expect(array_column($r['sem_entrega'], 'chave'))->toContain('veiculos_no_nome')
        ->and(array_column($r['nao_se_aplica'], 'chave'))->not->toContain('veiculos_no_nome')
        ->and(array_column($r['nao_se_aplica'], 'chave'))->toContain('falencia')
        ->and(array_column($r['sem_entrega'], 'chave'))->not->toContain('falencia');
});

it('nenhuma combinação de pauta, tipo de alvo e UF devolve a frase genérica', function () {
    $generica = 0;
    $combos = 0;
    foreach (['PF', 'PJ'] as $tipo) {
        foreach ($this->pautas->todas($tipo, $this->user->id) as $pauta) {
            foreach (\App\Support\Uf::TODAS as $uf) {
                $combos++;
                foreach ($this->pautas->resolver($pauta, $tipo, $uf, $this->user->id)['sem_entrega'] as $p) {
                    if (str_contains((string) $p->resposta, 'nenhuma das fontes desta pergunta')) {
                        $generica++;
                    }
                }
            }
        }
    }

    expect($combos)->toBeGreaterThan(300)->and($generica)->toBe(0);
});

it('as quatro listas somam o total da pauta, cada pergunta em exatamente uma', function () {
    foreach ($this->pautas->todas() as $pauta) {
        foreach (['PF', 'PJ'] as $tipo) {
            foreach ([null, 'SP', 'AC'] as $uf) {
                $r = $this->pautas->resolver($pauta, $tipo, $uf, $this->user->id);
                $chaves = array_merge(
                    array_column($r['perguntas'], 'chave'),
                    array_column($r['sem_entrega'], 'chave'),
                    array_column($r['nao_se_aplica'], 'chave'),
                    $r['pendente_de_uf'],
                );
                expect(count($chaves))->toBe(count($pauta->perguntas))
                    ->and(count(array_unique($chaves)))->toBe(count($chaves));
            }
        }
    }
});

it('UF sem tribunal integrado nomeia a certidão do estado, com a UF na resposta', function () {
    $r = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', 'AC', $this->user->id);
    $p = collect($r['sem_entrega'])->firstWhere('chave', 'certidoes_tjac_civel');

    expect($p)->not->toBeNull()
        ->and($p->resposta)->toContain('AC')
        ->and(array_column($r['perguntas'], 'chave'))->not->toContain('certidoes_tjac_civel');
});

it('UF inválida é recusada, não vira pergunta fantasma', function () {
    $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', 'XX', $this->user->id);
})->throws(InvalidArgumentException::class);

it('aceita UF em minúscula', function () {
    $r = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', 'sp', $this->user->id);

    expect(array_column($r['perguntas'], 'chave'))->toContain('processos_tjsp');
});

it('socio_futuro PF/SP segue a sequência curada exata', function () {
    $r = $this->pautas->resolver($this->pautas->de('socio_futuro'), 'PF', 'SP', $this->user->id);

    // A pauta GRAVADA, exata: é a curadoria (bloco judicial nacional incluído em 10/11/2026).
    expect($this->pautas->de('socio_futuro')->perguntas)->toBe([
        'quem_e', 'onde_esta', 'empresas_do_socio', 'imoveis_no_nome', 'como_paga', 'capacidade_de_pagar',
        'protestos', 'deve_ao_poder_publico', 'ficha_criminal', 'certidoes_trf_geral', 'certidoes_trf_criminal',
        'certidoes_stj_geral', 'certidoes_trt_trabalhista', 'certidoes_{uf}_civel', 'certidoes_{uf}_criminal',
        'processos_{uf}', 'processos_administrativos', 'sancoes_impedimentos',
    ]);

    // O que ENTREGA sai na ordem curada. Quais entregam depende do catálogo do ambiente (o app-test
    // não tem as fontes federais de produção), então afirma-se a ORDEM sobre o que veio, sem `toContain`.
    $curada = ['quem_e', 'onde_esta', 'empresas_do_socio', 'imoveis_no_nome', 'como_paga', 'capacidade_de_pagar',
        'protestos', 'deve_ao_poder_publico', 'ficha_criminal', 'certidoes_trf_geral', 'certidoes_trf_criminal',
        'certidoes_stj_geral', 'certidoes_trt_trabalhista', 'certidoes_tjsp_civel', 'certidoes_tjsp_criminal',
        'processos_tjsp', 'processos_administrativos', 'sancoes_impedimentos'];
    $entregam = array_column($r['perguntas'], 'chave');

    expect($entregam)->toBe(array_values(array_intersect($curada, $entregam)))
        ->and(array_slice($entregam, 0, 7))->toBe(['quem_e', 'onde_esta', 'empresas_do_socio', 'imoveis_no_nome',
            'como_paga', 'capacidade_de_pagar', 'deve_ao_poder_publico'])
        ->and(array_column($r['sem_entrega'], 'chave'))->toContain('protestos')
        ->and(array_search('certidoes_tjsp_civel', $entregam, true))->toBeLessThan(array_search('certidoes_tjsp_criminal', $entregam, true))
        ->and(end($entregam))->toBe('sancoes_impedimentos');
});

it('execucao PF/SP segue a sequência curada nas listas que a compõem', function () {
    $r = $this->pautas->resolver($this->pautas->de('execucao'), 'PF', 'SP', $this->user->id);

    // A CENPROT-SP saiu e a consulta nacional com datas ficou fora da seleção padrão da pauta.
    expect(array_column($r['perguntas'], 'chave'))->toBe(['imoveis_no_nome', 'empresas_do_socio', 'deve_ao_poder_publico', 'processos_tjsp'])
        ->and(array_column($r['sem_entrega'], 'chave'))->toBe(['veiculos_no_nome', 'dinheiro_esquecido', 'protestos'])
        ->and(array_column($r['nao_se_aplica'], 'chave'))->toBe(['falencia']);
});

it('fontesDoKit exige o tipo de alvo quando a pauta não o declara, e congela um conjunto selecionável', function () {
    $pauta = $this->pautas->de('socio_futuro');
    expect($pauta->tipoPessoa)->toBeNull();

    $pf = $this->pautas->fontesDoKit($pauta, 'PF');
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

    expect($pf)->not->toBeEmpty()
        ->and($catalogo->fontesIncompativeis($pf, 'PF'))->toBe([])
        ->and($pf)->not->toEqualCanonicalizing($this->pautas->fontesDoKit($pauta, 'PJ'));
});

it('fontesDoKit sem tipo de alvo numa pauta sem tipo é recusado, nunca a união dos dois', function () {
    $this->pautas->fontesDoKit($this->pautas->de('socio_futuro'));
})->throws(InvalidArgumentException::class);

it('fontesDoKit só congela fonte que entrega agora, mesmo estando no padrão da pergunta', function () {
    $pauta = ConsultaPauta::create(['chave' => 'teste_kit', 'rotulo' => 'K', 'texto' => 't', 'ordem' => 96, 'ativo' => true]);
    $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $fontes = collect($catalogo->grupos('PF', null))->flatMap(fn ($g) => $g['fontes']);
    $disponivel = $fontes->firstWhere('estado', 'disponivel')['chave'];
    $parada = $fontes->first(fn ($f) => $f['estado'] === 'manutencao')['chave'];
    \App\Models\ConsultaPergunta::create([
        'chave' => 'teste_kit_pergunta', 'rotulo' => 'P', 'texto' => 'P?', 'eixo' => 'identidade',
        'fontes' => [$disponivel, $parada], 'padrao' => [$disponivel, $parada],
        'cobertura' => 'nacional', 'ordem' => 996, 'ativo' => true,
    ]);
    ConsultaPautaPergunta::create(['pauta_id' => $pauta->id, 'pergunta_chave' => 'teste_kit_pergunta', 'ordem' => 1]);

    $congelado = app(CatalogoPautas::class)->fontesDoKit($this->pautas->de('teste_kit'), 'PF');

    expect($congelado)->toContain($disponivel)->and($congelado)->not->toContain($parada);
});
