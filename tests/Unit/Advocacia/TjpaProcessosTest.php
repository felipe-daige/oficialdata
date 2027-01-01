<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjpaProcessosFonte;
use App\Services\Consultas\Providers\TjpaProcessosProvider;
use App\Services\Rpa\RpaClient;

/*
 * Consulta Unificada do TJPA pelo nó `rpa-tjpa` (`src/tjpa/processos.js`), 15/11/2026. Os payloads
 * `bruto` são cópias das respostas medidas em produção da `consilium-rest`.
 */

beforeEach(function () {
    config([
        'consultas.providers.tjpa_processos.habilitado' => true,
        'consultas.providers.tjpa_processos.custo_passagem' => 0.02,
        'rpa.token' => 'teste',
        'rpa.tjpa_processos.base_url' => 'http://rpa-tjpa:3000',
    ]);
});

function tjpaFichaBruto(): array
{
    return [
        'numero' => '00001523320098140304',
        'numeroFormatado' => '0000152-33.2009.8.14.0304',
        'listaProcessos' => [[
            'numero' => '00001523320098140304',
            'numeroFormatado' => '0000152-33.2009.8.14.0304',
            'instancia' => 'Primeiro Grau',
            'comarca' => 'Belém - Fórum Cível',
            'vara' => '1ª Vara Do Juizado Especial Cível De Belém',
            'dataDistribuicao' => 1254162891000,
            'classe' => '436 - Procedimento Do Juizado Especial Cível',
            'assunto' => '8826 - DIREITO PROCESSUAL CIVIL E DO TRABALHO',
            'valorCausaFormatado' => 'R$ 16.568,68',
            'magistrado' => 'Não Informado',
            'segredoJustica' => 'Não',
            'partes' => [
                ['nome' => 'WADY JOAO HOMCI DA COSTA', 'tipo' => 'RECLAMANTE', 'cpfcnpj' => null, 'polo' => 'A'],
                ['nome' => 'BANCO BRADESCO SA', 'tipo' => 'RECLAMADO', 'cpfcnpj' => null, 'polo' => 'P'],
                ['nome' => 'JOSE AUGUSTO FREIRE FIGUEIREDO', 'tipo' => 'ADVOGADO', 'cpfcnpj' => null, 'polo' => 'A'],
            ],
        ]],
    ];
}

it('por número mapeia a ficha: classe sem código, partes por polo e advogado separado', function () {
    $this->mock(RpaClient::class)->shouldReceive('tjpaProcessosConsultar')
        ->once()->with('00001523320098140304', '')
        ->andReturn(['estado' => 'SUCESSO', 'tipo' => 'numero', 'tentativas' => 1, 'bruto' => tjpaFichaBruto()]);

    $r = app(TjpaProcessosProvider::class)->consultar('tjpa-processos/primeiro-grau', ['processo' => '00001523320098140304']);
    $p = $r->raw['data'][0]['processos'][0];
    // O card de verdade: os nomes de campo têm de ser os que `linha()` lê, senão somem na tela.
    $linha = (new TjpaProcessosFonte)->normalizar($r->raw, 'sucesso')['tjpa_processos_primeiro_grau']['registros'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($p['processo'])->toBe('0000152-33.2009.8.14.0304')
        ->and($p['classe'])->toBe('Procedimento Do Juizado Especial Cível')
        ->and($p['assunto'])->toBe('DIREITO PROCESSUAL CIVIL E DO TRABALHO')
        ->and($p['foro'])->toBe('Belém - Fórum Cível')          // comarca → foro (chave que o card lê)
        ->and($p['valor_acao'])->toBe('R$ 16.568,68')           // valorCausa → valor_acao
        ->and($p['partes_rotulos'])->toBe(['Reclamante', 'Reclamado'])
        ->and($p['Reclamante'])->toBe('WADY JOAO HOMCI DA COSTA')
        ->and($p['Reclamado'])->toBe('BANCO BRADESCO SA')
        ->and($p['advogados'])->toBe(['JOSE AUGUSTO FREIRE FIGUEIREDO'])
        ->and($p)->not->toHaveKey('juiz')                       // "Não Informado" vira ausência
        // e o que a tela mostra: partes com rótulo da origem, valor e foro presentes.
        ->and($linha['partes'])->toContain('Reclamante: WADY JOAO HOMCI DA COSTA')->toContain('Reclamado: BANCO BRADESCO SA')
        ->and($linha['valor_acao'])->toBe('R$ 16.568,68')
        ->and($linha['foro'])->toBe('Belém - Fórum Cível');
});

it('número inexistente é nada consta; número de outro tribunal nem sai', function () {
    $this->mock(RpaClient::class)->shouldReceive('tjpaProcessosConsultar')
        ->once()->andReturn(['estado' => 'SUCESSO', 'tipo' => 'numero', 'tentativas' => 1,
            'bruto' => ['numero' => '00000010020098140304', 'listaProcessos' => []]]);
    $prov = app(TjpaProcessosProvider::class);

    expect($prov->consultar('tjpa-processos/primeiro-grau', ['processo' => '00000010020098140304'])->status)->toBe('nao_encontrado')
        ->and($prov->consultar('tjpa-processos/primeiro-grau', ['processo' => '08075592120268230010'])->status)->toBe('fatal');
});

it('por documento dedupe, declara o total e marca lista parcial', function () {
    $linha = fn (string $num) => [
        'numero' => preg_replace('/\D/', '', $num), 'numeroFormatado' => $num,
        'instancia' => 'Primeiro Grau', 'comarca' => 'Comarca De Belém', 'vara' => '1ª Vara',
        'classe' => 'Ação De Cobrança', 'assunto' => 'Não informado', 'dataDistribuicao' => 1254162891719,
        'partes' => [['nome' => 'FULANO', 'tipo' => 'Promovente', 'polo' => "\u{0000}"],
            ['nome' => 'BANCO BRADESCO SA', 'tipo' => 'Promovido', 'polo' => "\u{0000}"]],
    ];
    $this->mock(RpaClient::class)->shouldReceive('tjpaProcessosConsultar')
        ->once()->with('', '60746948000112')
        ->andReturn(['estado' => 'SUCESSO', 'tipo' => 'documento', 'tentativas' => 1, 'bruto' => [
            'pagina' => 1, 'qtdRegistrosPagina' => 10, 'qtdRegistrosTotal' => 198,
            'listaResultado' => [
                ['numero' => '1', 'listaProcessos' => [$linha('0000152-33.2009.8.14.0304'), $linha('0000152-33.2009.8.14.0304')]],
                ['numero' => '2', 'listaProcessos' => [$linha('0000200-00.2016.8.14.0060')]],
            ],
        ]]);

    $r = app(TjpaProcessosProvider::class)->consultar('tjpa-processos/primeiro-grau', ['documento' => '60746948000112']);
    $card = (new TjpaProcessosFonte)->normalizar($r->raw, $r->status)['tjpa_processos_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and(array_column($r->raw['data'][0]['processos'], 'processo'))->toBe(['0000152-33.2009.8.14.0304', '0000200-00.2016.8.14.0060'])
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(198)   // total da ORIGEM, não o da página
        ->and($r->raw['data'][0]['mostrados'])->toBe(2)
        ->and($card['total_registros'])->toBe(198)
        ->and($card['nada_consta'])->toBeFalse()
        ->and($card['mensagem'])->toContain('198 processo(s)')->toContain('mostramos os 2 primeiros')
        ->and($card['relacao_limitada'] ?? false)->toBeFalse(); // 198 é exato, não teto
    // polo pela LISTA (polo=\0): classifica pelo tipo textual, e a tela mostra o rótulo da origem.
    expect($r->raw['data'][0]['processos'][1]['Promovido'])->toBe('BANCO BRADESCO SA')
        ->and($card['registros'][1]['partes'])->toContain('Promovido: BANCO BRADESCO SA');
});

it('F5 recusou toda passagem vira retry sem cobrar, nunca nada consta', function () {
    $this->mock(RpaClient::class)->shouldReceive('tjpaProcessosConsultar')
        ->once()->andReturn(['estado' => 'FALHA', 'codigo' => 'TJPA_F5_RECUSOU', 'tentativas' => 6]);

    $r = app(TjpaProcessosProvider::class)->consultar('tjpa-processos/primeiro-grau', ['documento' => '60746948000112']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0)->and($r->mensagem)->toContain('não respondeu');
});

it('a fonte está no registro, reconhece o 8.14 e entra na busca por documento', function () {
    $chaves = array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas());
    $f = new TjpaProcessosFonte;

    expect($chaves)->toContain('tjpa_processos_primeiro_grau')
        ->and($f->tribunaisAtendidos())->toBe(['8.14'])
        ->and($f->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($f->aplicavelPara(['documento' => '60746948000112']))->toBeTrue()
        ->and($f->provider())->toBe('tjpa_processos');
});

it('a certidão do TJPA vai ao mesmo nó, e não ao robô do gov.br, que não tem a rota', function () {
    config(['rpa.base_url' => 'http://rpa:3000', 'rpa.token' => 't']);
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Http::fake(['http://rpa-tjpa:3000/tjpa/certidao/descartar' => Illuminate\Support\Facades\Http::response(['ok' => true])]);

    app(App\Services\Rpa\RpaClient::class)->tjpaCertidaoDescartar('s-1');

    Illuminate\Support\Facades\Http::assertSent(fn ($r) => $r->url() === 'http://rpa-tjpa:3000/tjpa/certidao/descartar');
});
