<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Captcha\CapSolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjgoProjudiPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjgoProjudiSegundoGrauFonte;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
 * TJGO separado por grau (Felipe, 01/12/2026: consultas sempre separadas; no TJGO, "abre todas as
 * fichas"). A relação não traz instância: quem diz é a ficha. A consulta de um grau lê uma janela fixa
 * de páginas da relação e abre a ficha de todas as linhas pela rota pública por número (sem captcha e
 * sem proxy, medida em 02/12/2026); só a que ela não abre vai pelo residencial, com teto.
 */

beforeEach(function () {
    config()->set('consultas.providers.projudi_tjgo', [
        'habilitado' => true, 'url' => 'https://projudi.tjgo.jus.br', 'timeout' => 60, 'user_agent' => 'teste',
        'custo_captcha' => 0.03, 'sitekey' => '0x4AAAAAABeYdOewv6AT0dzB', 'numero_direto' => true,
        'abrir_fichas' => true, 'abrir_responsaveis' => false, 'max_fichas' => 15, 'fichas_paralelas' => 5,
        'pausa_ms' => 0, 'janela_por_grau' => 2, 'fichas_residenciais_por_janela' => 0, 'sessao_ttl_min' => 15,
    ]);
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
        'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http', 'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m']);
    config()->set('cache.default', 'array');
    Cache::flush();
    Http::preventStrayRequests();
});

function tjgoGrauSolver(int $vezes): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstile')->times($vezes)->andReturn('token-turnstile');

    return $m;
}

function tjgoGrauNumero(int $i): string
{
    return sprintf('%07d-11.2024.8.09.0051', $i);
}

/** @param list<int> $indices */
function tjgoGrauLista(array $indices, int $paginas): string
{
    $linhas = implode('', array_map(fn (int $i) => '<tr class="TabelaLinha1"><td>'.$i.'</td><td >'.tjgoGrauNumero($i).'</td>'
        ."<td><button onclick=\"AlterarValue('Id_Processo','{$i}999')\"></button></td></tr>", $indices));

    return '<tbody id="tabListaProcesso">'.$linhas.'</tbody>'
        .($paginas > 1 ? '<a onclick="buscaPublica('.($paginas - 1).')">Última</a>' : '');
}

/** `$local`: 1 = vara; 2 = recurso na Câmara com origem na vara; 3 = originária do tribunal; 0 = Turma Recursal. */
function tjgoGrauFicha(string $numero, int $local): array
{
    $base = ['processo' => $numero, 'segredo_justica' => 'Não', 'situacao' => 'ATIVO', 'classe' => 'Procedimento Comum Cível',
        'ultimas_movimentacoes' => [['data' => '01/11/2026', 'movimento' => 'Juntada', 'evento' => 1]]];

    return $base + match ($local) {
        1 => ['grau' => 1, 'vara' => '1ª Vara Cível'],
        2 => ['grau' => 2, 'vara' => '10ª Câmara Cível', 'serventia_origem' => '1ª Vara Cível'],
        3 => ['grau' => 2, 'vara' => 'Órgão Especial'],
        default => ['vara' => '1ª Turma Recursal'],
    };
}

/**
 * Origem falsa: lista por página e ficha direta por número. O parser da ficha é trocado por um que lê o
 * índice do corpo, para o teste escolher onde cada processo está (o parser real tem teste próprio).
 *
 * @param  array<int, list<int>>  $paginas  página => índices
 * @param  array<int, int|null>  $locais  índice => local (`null` = a ficha não abre)
 */
function tjgoGrauProvider(array $paginas, array $locais, int $captchas = 1): ProjudiTjgoProvider
{
    Http::fake(function (Request $req) use ($paginas) {
        $q = $req->method() === 'GET' ? $req->data() : [];
        parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $url);
        $q += $url;

        if (isset($q['ProcessoNumero'])) {
            return Http::response('FICHA:'.$q['ProcessoNumero']);
        }
        if (isset($q['PosicaoPaginaAtual'])) {
            return Http::response(tjgoGrauLista($paginas[(int) $q['PosicaoPaginaAtual'] + 1] ?? [], count($paginas)));
        }
        if (($q['TipoConsultaProcesso'] ?? null) !== null) {
            return Http::response('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>');
        }
        if ($req->method() === 'POST' && array_key_exists('CpfCnpjParte', $req->data())) {
            return Http::response(tjgoGrauLista($paginas[1], count($paginas)));
        }

        return Http::response('<html>landing</html>');
    });

    $parser = new class($locais) extends \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser
    {
        public function __construct(private array $locais) {}

        public function ficha(string $html): array
        {
            if (! str_starts_with($html, 'FICHA:')) {
                return [];
            }
            $numero = substr($html, 6);
            $local = $this->locais[(int) substr($numero, 0, 7)] ?? null;

            return $local === null ? [] : tjgoGrauFicha($numero, $local);
        }
    };

    return new ProjudiTjgoProvider(parser: $parser, capsolver: tjgoGrauSolver($captchas));
}

it('abre a ficha de todas as linhas da janela, sem proxy, e fica com as do grau', function () {
    $p = tjgoGrauProvider([1 => range(1, 15), 2 => range(16, 20)], array_fill(1, 12, 1) + array_fill(13, 8, 3));

    $r = $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.03)
        ->and($d['processos'])->toHaveCount(12)
        ->and($d['itens_lidos'])->toBe(20)
        ->and($d['processos_sem_grau'])->toBe(0)
        ->and($d['pagina_atual'])->toBe(1)->and($d['paginas'])->toBe(1);
    // Nenhuma ficha pelo residencial (`POST` com Id_Processo).
    Http::assertNotSent(fn (Request $q) => $q->method() === 'POST' && isset($q->data()['Id_Processo']) && ($q->data()['PaginaAtual'] ?? '') === '-1');
});

it('o recurso na Câmara aparece nos dois graus; a originária só no 2º; a Turma Recursal só no 1º', function (string $grau, array $esperados) {
    $p = tjgoGrauProvider([1 => [1, 2, 3, 4]], [1 => 1, 2 => 2, 3 => 3, 4 => 0]);

    $r = $p->consultar('projudi_tjgo/tjgo/'.$grau, ['documento' => '00000000000191']);

    expect(array_column($r->raw['data'][0]['processos'], 'processo'))->toBe(array_map(tjgoGrauNumero(...), $esperados));
})->with(['1º grau' => ['primeiro-grau', [1, 2, 4]], '2º grau' => ['segundo-grau', [2, 3]]]);

it('o outro grau reaproveita a mesma leitura: um captcha para as duas consultas', function () {
    $p = tjgoGrauProvider([1 => [1, 2]], [1 => 1, 2 => 3], captchas: 1);

    $um = $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191']);
    $dois = $p->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '00000000000191']);

    expect($um->price)->toBe(0.03)->and($dois->price)->toBe(0.0)
        ->and(array_column($dois->raw['data'][0]['processos'], 'processo'))->toBe([tjgoGrauNumero(2)]);
});

it('o outro grau leva a mesma evidência da origem: o job arquiva a página como prova nos dois', function () {
    $p = tjgoGrauProvider([1 => [1, 2]], [1 => 1, 2 => 3], captchas: 1);

    $um = $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191']);
    $dois = $p->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '00000000000191']);

    expect($um->paginas)->not->toBe([])->and($dois->paginas)->toBe($um->paginas);
});

it('parte sem processo: os dois graus saem de um captcha só, cada um dizendo o seu grau', function () {
    Http::fake(fn (Request $req) => Http::response(match (true) {
        $req->method() === 'POST' => "<script>mensagemErro = 'Nenhum Processo foi localizado.';</script>",
        str_contains($req->url(), 'TipoConsultaProcesso') => '<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>',
        default => '<html>landing</html>',
    }));
    $p = new ProjudiTjgoProvider(capsolver: tjgoGrauSolver(1));

    $um = $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '63112970000107']);
    $dois = $p->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '63112970000107']);

    expect($um->status)->toBe('nao_encontrado')->and($um->price)->toBe(0.03)->and($um->mensagem)->toContain('1º grau')
        ->and($dois->status)->toBe('nao_encontrado')->and($dois->price)->toBe(0.0)->and($dois->mensagem)->toContain('2º grau');
});

it('o mesmo grau de novo lê a origem de novo, nunca a leitura guardada', function () {
    $p = tjgoGrauProvider([1 => [1]], [1 => 1], captchas: 2);

    $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191']);

    expect($p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191'])->price)->toBe(0.03);
});

it('a página N do grau é a N-ésima janela da relação', function () {
    $p = tjgoGrauProvider([1 => [1], 2 => [2], 3 => [3], 4 => [4], 5 => [5]], array_fill(1, 5, 1));

    $d = $p->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191', 'pagina' => 2])->raw['data'][0];

    expect(array_column($d['processos'], 'processo'))->toBe([tjgoGrauNumero(3), tjgoGrauNumero(4)])
        ->and($d['pagina_atual'])->toBe(2)->and($d['paginas'])->toBe(3);
});

it('ficha que não abre não vira nada consta: sem nenhum do grau é retry sem cobrança; com algum, é contada', function () {
    $nenhum = tjgoGrauProvider([1 => [1, 2]], [1 => 1, 2 => null])->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '00000000000191']);
    expect($nenhum->status)->toBe('retry');

    Cache::flush();
    $algum = tjgoGrauProvider([1 => [1, 2]], [1 => 1, 2 => null])->consultar('projudi_tjgo/tjgo/primeiro-grau', ['documento' => '00000000000191']);
    expect($algum->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($algum->raw['data'][0]['processos_sem_grau'])->toBe(1)
        ->and((new TjgoProjudiPrimeiroGrauFonte)->normalizar($algum->raw)['tjgo_projudi_processos_primeiro_grau']['mensagem'])->toContain('1 processo(s) sem a ficha');
});

it('relação inteira lida sem o grau é nada consta e diz o grau', function () {
    $r = tjgoGrauProvider([1 => [1]], [1 => 1])->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '00000000000191']);
    expect($r->status)->toBe('nao_encontrado')->and($r->mensagem)->toContain('2º grau');
});

it('janela sem o grau, com mais páginas na relação, é indeterminado, nunca nada consta', function () {
    $r = tjgoGrauProvider([1 => [1], 2 => [2], 3 => [3]], array_fill(1, 3, 1))->consultar('projudi_tjgo/tjgo/segundo-grau', ['documento' => '00000000000191']);
    $bloco = (new TjgoProjudiSegundoGrauFonte)->normalizar($r->raw)['tjgo_projudi_processos_segundo_grau'];

    expect($r->status)->toBe('sucesso')->and($bloco['status'])->toBe('Indeterminado')
        ->and($bloco['nada_consta'])->toBeFalse()->and($bloco['tem_mais_paginas'])->toBeTrue();
});

it('por número, o grau que não é o do processo é nada consta', function () {
    $numero = tjgoGrauNumero(1);

    expect(tjgoGrauProvider([1 => [1]], [1 => 1], captchas: 0)->consultar('projudi_tjgo/tjgo/primeiro-grau', ['processo' => $numero])->status)->toBe('sucesso')
        ->and(tjgoGrauProvider([1 => [1]], [1 => 1], captchas: 0)->consultar('projudi_tjgo/tjgo/segundo-grau', ['processo' => $numero])->status)->toBe('nao_encontrado');
});

it('as fontes são uma por grau, sem OAB; o monitoramento segue na combinada', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['tjgo_projudi_processos', 'tjgo_projudi_processos_primeiro_grau', 'tjgo_projudi_processos_segundo_grau']]);

    foreach ([[new TjgoProjudiPrimeiroGrauFonte, 'tjgo_projudi_processos_primeiro_grau', 'primeiro-grau', [1]],
        [new TjgoProjudiSegundoGrauFonte, 'tjgo_projudi_processos_segundo_grau', 'segundo-grau', [2]]] as [$f, $chave, $sufixo, $graus]) {
        expect($f->chave())->toBe($chave)->and($f->slug())->toBe('projudi_tjgo/tjgo/'.$sufixo)
            ->and($f->grausAtendidos())->toBe($graus)->and($f->aceitaBuscaPorOab())->toBeFalse()
            ->and($f->paginasPorChamada())->toBe(30)->and($f->pronta())->toBeTrue()
            ->and(app(FonteRegistry::class)->get($chave))->toBeInstanceOf($f::class);
        // Sem abrir fichas não há grau: a fonte não vende.
        config(['consultas.providers.projudi_tjgo.abrir_fichas' => false]);
        expect($f->pronta())->toBeFalse();
        config(['consultas.providers.projudi_tjgo.abrir_fichas' => true]);
    }

    $router = app(TribunalRouter::class);
    foreach ([1, 2] as $grau) {
        $principal = $router->fonteDoDestino('8.09', $grau);
        expect($principal->chave())->toBe('tjgo_projudi_processos')
            ->and(array_map(fn ($f) => $f->chave(), $router->outrosAcervosPorDocumento($principal, '8.09', $grau)))
            ->not->toContain('tjgo_projudi_processos_primeiro_grau', 'tjgo_projudi_processos_segundo_grau');
    }
});

it('está publicada por grau na tela e na API; a busca nacional segue na combinada', function () {
    foreach (['tjgo_projudi_processos_primeiro_grau' => '1º grau', 'tjgo_projudi_processos_segundo_grau' => '2º grau'] as $chave => $grau) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("advocacia.esferas.{$chave}"))->toBe('estadual')
            ->and(config("advocacia.precos_por_plano.{$chave}"))->toBe(config('advocacia.precos_por_plano.tjgo_projudi_processos'))
            ->and(config("advocacia.custo_medido_captcha.{$chave}"))->toBe(config('advocacia.custo_medido_captcha.tjgo_projudi_processos'))
            ->and(config('planos.ordinarias'))->toContain($chave)
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('tjgo')
            ->and(config("consultas.fonte_nome.{$chave}"))->toContain($grau)
            ->and(config("varredura_judicial.fontes.{$chave}"))->toBeNull()
            ->and(config("varredura_judicial.pendencias.{$chave}"))->toContain('uma chamada');
    }
    $catalogo = app(CatalogoApisProprias::class)->todas();

    expect(config('advocacia.grupos.processual.fontes'))->not->toContain('tjgo_projudi_processos')
        ->and(config('advocacia.fontes_publicas_liberadas'))->toContain('tjgo_projudi_processos')
        ->and(config('advocacia.fontes_internas_busca_nacional'))->toContain('tjgo_projudi_processos')
        ->and(config('varredura_judicial.fontes.tjgo_projudi_processos'))->toBeArray()
        ->and($catalogo)->toHaveKeys(['processos-tjgo-primeiro-grau', 'processos-tjgo-segundo-grau'])
        ->and($catalogo)->not->toHaveKey('processos-tjgo')
        ->and($catalogo['processos-tjgo-segundo-grau']->chaveFonte())->toBe('tjgo_projudi_processos_segundo_grau')
        ->and($catalogo['processos-tjgo-segundo-grau']->integravel())->toBeTrue();
});
