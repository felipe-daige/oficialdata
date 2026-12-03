<?php

use App\Models\EprocDistribuicao;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspEprocDistribuicaoSegundoGrauFonte;
use App\Services\Consultas\Providers\IndiceDistribuicaoProvider;
use App\Services\Monitoramento\TribunalRouter;
use App\Support\NomeParte;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
 * Índice da lista de distribuição do TJSP separado por grau (Felipe, 01/12/2026: consultas sempre
 * separadas em 1º e 2º grau, cada uma cobrada). O índice já guarda o grau de cada linha; a fonte de
 * cada grau lê só o seu. A combinada sai da vitrine e da liberação: a vigilância passa a ler o índice
 * do grau dela, em vez de trazer os dois graus em toda vigilância.
 */

if (! function_exists('indiceGrauGravar')) {
    function indiceGrauGravar(string $numero, string $nome, int $grau): EprocDistribuicao
    {
        $d = EprocDistribuicao::create([
            'tribunal' => '8.26', 'grau' => $grau, 'numero_cnj' => $numero, 'classe' => 'Procedimento Comum Cível',
            'assunto' => 'Indenização', 'localidade' => 'São Paulo', 'orgao' => $grau === 2 ? '1ª Câmara de Direito Privado' : '1ª Vara Cível',
            'distribuido_em' => '2026-09-30 10:00:00', 'dia_lista' => '2026-09-30',
        ]);
        $d->partes()->create(['polo' => 'passivo', 'papel' => 'RÉU', 'nome' => $nome, 'nome_normalizado' => NomeParte::normalizar($nome)]);

        return $d;
    }
}

beforeEach(function () {
    config()->set('consultas.providers.eproc_distribuicao.habilitado', true);
    config()->set('advocacia.fontes_em_manutencao', []);
});

it('cada fonte lê só o grau dela, mesmo que o alvo peça outro', function () {
    indiceGrauGravar('40195342720268260008', 'EMPRESA DE CONTROLE SA', 1);
    indiceGrauGravar('20195342720268260000', 'EMPRESA DE CONTROLE SA', 2);

    foreach ([[new TjspEprocDistribuicaoPrimeiroGrauFonte, 1, '40195342720268260008'], [new TjspEprocDistribuicaoSegundoGrauFonte, 2, '20195342720268260000']] as [$f, $grau, $numero]) {
        $params = $f->params(['razao_social' => 'Empresa de Controle S.A.', 'cnpj' => '07658098000118', 'grau' => $grau === 1 ? 2 : 1]);
        $r = (new IndiceDistribuicaoProvider)->consultar($f->slug(), $params);
        $processos = $r->raw['data'][0]['processos'];

        expect($params['grau'])->toBe($grau)
            ->and($r->status)->toBe('sucesso')
            ->and(array_column($processos, 'grau'))->toBe([$grau])
            ->and(preg_replace('/\D/', '', $processos[0]['processo']))->toBe($numero)
            ->and($f->normalizar($r->raw, $r->status)[$f->chave()]['mensagem'])->toContain("{$grau}º grau");
    }
});

it('as fontes são uma por grau, do sistema eproc, e a vigilância de cada grau lê só a do grau', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
        'tjsp_eproc_distribuicao_primeiro_grau', 'tjsp_eproc_distribuicao_segundo_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', 'https://esaj.test');

    foreach ([[new TjspEprocDistribuicaoPrimeiroGrauFonte, 'tjsp_eproc_distribuicao_primeiro_grau', [1]],
        [new TjspEprocDistribuicaoSegundoGrauFonte, 'tjsp_eproc_distribuicao_segundo_grau', [2]]] as [$f, $chave, $graus]) {
        expect($f->chave())->toBe($chave)->and($f->grausAtendidos())->toBe($graus)
            ->and($f->provider())->toBe('eproc_distribuicao')->and($f->sistema())->toBe('eproc')
            ->and($f->reconheceNumero('40195342720268260008'))->toBeFalse()
            ->and($f->custoCreditos())->toBe(0.0)->and($f->pronta())->toBeTrue()
            ->and(app(FonteRegistry::class)->get($chave))->toBeInstanceOf($f::class);
    }

    $router = app(TribunalRouter::class);
    foreach ([1 => 'tjsp_eproc_distribuicao_primeiro_grau', 2 => 'tjsp_eproc_distribuicao_segundo_grau'] as $grau => $chave) {
        $principal = $router->fonteDoDestino('8.26', $grau);
        $outros = array_map(fn ($f) => $f->chave(), $router->outrosAcervosPorDocumento($principal, '8.26', $grau));

        expect($outros)->toContain($chave)
            ->not->toContain('tjsp_eproc_distribuicao', $grau === 1 ? 'tjsp_eproc_distribuicao_segundo_grau' : 'tjsp_eproc_distribuicao_primeiro_grau');
    }
});

it('está à venda por grau; a combinada sai da vitrine e da liberação, e segue fora da busca nacional', function () {
    foreach (['tjsp_eproc_distribuicao_primeiro_grau', 'tjsp_eproc_distribuicao_segundo_grau'] as $chave) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
            ->and(config("advocacia.precos_por_plano.{$chave}.essencial"))->toBe(0.60)
            ->and(config('planos.ordinarias'))->toContain($chave)
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjsp')
            ->and(config("consultas.fonte_nome.{$chave}"))->toContain(str_contains($chave, 'primeiro') ? '1º grau' : '2º grau')
            ->and(config("varredura_judicial.fontes.{$chave}"))->toBeNull()
            ->and(config("varredura_judicial.pendencias.{$chave}"))->toContain('Complemento nominal');
    }

    expect(config('advocacia.fontes_publicas_liberadas'))->not->toContain('tjsp_eproc_distribuicao')
        ->and(config('advocacia.grupos.processual.fontes'))->not->toContain('tjsp_eproc_distribuicao')
        // A combinada segue registrada: resultados antigos continuam abrindo.
        ->and(app(FonteRegistry::class)->get('tjsp_eproc_distribuicao'))->not->toBeNull();
});
