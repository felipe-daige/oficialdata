<?php

use App\Models\EprocDistribuicao;
use App\Services\Consultas\Eproc\ListaDistribuicaoParser;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoFonte;
use App\Services\Consultas\Providers\IndiceDistribuicaoProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\NomeParte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Índice da Lista de Distribuição do eproc do TJSP (2026-10-02). O eproc do TJSP não busca por
 * CPF/CNPJ; a lista pública do dia traz as partes POR NOME. Fixture: recorte REAL de 30/09/2026
 * (as 30 primeiras de 11.271 linhas, sem edição).
 */
beforeEach(function () {
    config()->set('consultas.providers.eproc_distribuicao.habilitado', true);
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_eproc_distribuicao']);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');
});

function indiceDistHtml(): string
{
    return mb_convert_encoding(file_get_contents(base_path('tests/Fixtures/Eproc/tjsp_lista_distribuicao_recorte.html')), 'UTF-8', 'ISO-8859-1');
}

function indiceDistGravar(string $numero, array $partes, int $grau = 1): EprocDistribuicao
{
    $d = EprocDistribuicao::create([
        'tribunal' => '8.26', 'grau' => $grau, 'numero_cnj' => $numero, 'classe' => 'Procedimento Comum Cível',
        'assunto' => 'Indenização', 'localidade' => 'São Paulo', 'orgao' => '1ª Vara Cível',
        'distribuido_em' => '2026-09-30 10:00:00', 'dia_lista' => '2026-09-30',
    ]);
    foreach ($partes as [$polo, $papel, $nome]) {
        $d->partes()->create(['polo' => $polo, 'papel' => $papel, 'nome' => $nome, 'nome_normalizado' => NomeParte::normalizar($nome)]);
    }

    return $d;
}

it('lê a lista real: número, classe, órgão, data e as partes por polo', function () {
    $p = new ListaDistribuicaoParser;
    $linhas = $p->linhas(indiceDistHtml());

    expect($linhas)->toHaveCount(30)
        ->and($p->totalDeclarado(indiceDistHtml()))->toBe(11271)
        ->and($linhas[0])->toMatchArray([
            'numero_cnj' => '40841303820268260002',
            'classe' => 'PROCEDIMENTO DO JUIZADO ESPECIAL CÍVEL',
            'orgao' => 'Ofício Único da 1ª e 2ª Vara do JEC - Regional II - Santo Amaro',
            'distribuido_em' => '2026-09-30 02:13:07',
        ])
        ->and($linhas[0]['partes'])->toBe([
            ['polo' => 'ativo', 'papel' => 'AUTOR', 'nome' => 'EDER ALENCAR SILVA'],
            ['polo' => 'passivo', 'papel' => 'RÉU', 'nome' => 'BROOKLIN IN RESIDENCIAL EMPREENDIMENTO IMOBILIARIO SPE LTDA.'],
        ]);
});

it('o nome normalizado junta grafias da mesma empresa', function () {
    expect(NomeParte::normalizar('Qualicorp Administradora de Benefícios S.A.'))->toBe('QUALICORP ADMINISTRADORA DE BENEFICIOS SA')
        ->and(NomeParte::normalizar('QUALICORP ADMINISTRADORA DE BENEFICIOS SA'))->toBe('QUALICORP ADMINISTRADORA DE BENEFICIOS SA')
        ->and(NomeParte::normalizar('Brooklin In Residencial Empreendimento Imobiliário SPE Ltda.'))->toBe('BROOKLIN IN RESIDENCIAL EMPREENDIMENTO IMOBILIARIO SPE LTDA');
});

it('busca pelo nome do alvo, marca a correspondência por nome e identifica o polo', function () {
    indiceDistGravar('40195342720268260008', [['ativo', 'EXEQUENTE', 'JESSICA LIMA DE JESUS'], ['passivo', 'EXECUTADO', 'QUALICORP ADMINISTRADORA DE BENEFICIOS S.A.']]);
    indiceDistGravar('40000000020268260100', [['ativo', 'AUTOR', 'OUTRA PESSOA'], ['passivo', 'RÉU', 'EMPRESA QUALQUER LTDA']]);

    $r = (new IndiceDistribuicaoProvider)->consultar('indice/tjsp', ['alvo_nome' => 'Qualicorp Administradora de Benefícios SA']);
    $p = $r->raw['data'][0]['processos'];

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and($p)->toHaveCount(1)
        ->and($p[0]['processo'])->toBe('4019534-27.2026.8.26.0008')
        ->and($p[0]['correspondencia'])->toBe('nome')
        ->and($p[0]['parte_consultada_polo'])->toBe('Executado')
        ->and($p[0]['reu'])->toContain('QUALICORP');
});

it('nome ausente ou curto demais não busca — nunca vira nada consta', function () {
    expect((new IndiceDistribuicaoProvider)->consultar('indice/tjsp', [])->status)->toBe('retry')
        ->and((new IndiceDistribuicaoProvider)->consultar('indice/tjsp', ['alvo_nome' => 'ANA'])->status)->toBe('retry');
});

it('o roteador nunca manda processo por número ao índice: a leitura é da porta eproc do e-SAJ', function () {
    $router = app(TribunalRouter::class);

    expect($router->resolver('40195342720268260008', 1)?->chave())->toBe('tjsp_esaj_primeiro_grau')
        ->and($router->fonteDoDestino('8.26', 1)?->chave())->toBe('tjsp_esaj_primeiro_grau')
        // Para a vigilância, é o OUTRO acervo do TJSP.
        ->and(collect($router->outrosAcervosPorDocumento($router->fonteDoDestino('8.26', 1), '8.26', 1))->map->chave()->all())
        ->toBe(['tjsp_eproc_distribuicao']);
});

it('a fonte avisa que achou pelo nome e desde quando cobre', function () {
    indiceDistGravar('40195342720268260008', [['passivo', 'EXECUTADO', 'QUALICORP ADMINISTRADORA DE BENEFICIOS SA']]);
    $f = new TjspEprocDistribuicaoFonte;
    $r = (new IndiceDistribuicaoProvider)->consultar('indice/tjsp', $f->params(['razao_social' => 'Qualicorp Administradora de Benefícios S.A.', 'cnpj' => '07658098000118']));

    $bloco = $f->normalizar($r->raw, $r->status)['tjsp_eproc_distribuicao'];

    expect($bloco['mensagem'])->toContain('pelo NOME')->toContain('30/09/2026');
});

it('depois da coleta, toda vigilância do TJSP lê o índice na hora, sem cobrar nem mover a cadência', function () {
    Illuminate\Support\Facades\Queue::fake();
    $user = App\Models\User::factory()->create();
    $cliente = App\Models\Cliente::create(['user_id' => $user->id, 'documento' => '02558157000162', 'razao_social' => 'Qualicorp Administradora de Benefícios SA', 'ativo' => true]);
    $proxima = now()->addDays(5)->startOfMinute();
    foreach ([1, 2] as $grau) {
        App\Models\VigilanciaParte::create([
            'user_id' => $user->id, 'cliente_id' => $cliente->id, 'tribunal' => '8.26', 'grau' => $grau,
            'status' => App\Models\VigilanciaParte::STATUS_ATIVA, 'frequencia_dias' => 7, 'preco_mensal' => 7, 'proxima_varredura_em' => $proxima,
        ]);
    }
    indiceDistGravar('40195342720268260008', [['ativo', 'EXEQUENTE', 'JESSICA LIMA DE JESUS'], ['passivo', 'EXECUTADO', 'QUALICORP ADMINISTRADORA DE BENEFICIOS S.A.']]);
    indiceDistGravar('40000000020268260100', [['ativo', 'AUTOR', 'OUTRA PESSOA'], ['passivo', 'RÉU', 'EMPRESA QUALQUER LTDA']]);

    $vig = app(App\Services\Monitoramento\VigilanciaPartes::class);

    expect($vig->varrerIndiceDistribuicao())->toBe(1)
        // Segunda leitura do mesmo índice não inventa processo novo.
        ->and($vig->varrerIndiceDistribuicao())->toBe(0);

    $p = App\Models\Processo::where('user_id', $user->id)->sole();
    expect($p->numero_cnj)->toBe('40195342720268260008')
        ->and($p->extras['correspondencia'])->toBe('nome')
        ->and(App\Models\VigilanciaParte::pluck('proxima_varredura_em')->map->eq($proxima)->all())->toBe([true, true]);

    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\ConferirProcessoDistribuicaoJob::class, 1);
});

it('o processo do 2º grau achado no índice nasce como 2º grau', function () {
    $dados = (new TjspEprocDistribuicaoFonte)->dadosProcessoDe(['processo' => '4030377-75.2026.8.26.0000', 'grau' => 2, 'correspondencia' => 'nome']);

    expect($dados['grau'])->toBe(2);
});
