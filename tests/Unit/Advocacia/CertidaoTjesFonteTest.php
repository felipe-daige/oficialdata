<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTjesCivel2gFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjesCriminal2gFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTjesFonte;
use App\Services\Consultas\Providers\RpaTjesProvider;
use App\Services\Rpa\RpaClient;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjes', 'certidao_tjes_civel_2g', 'certidao_tjes_criminal_2g']);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('rpa.tjes.base_url', 'http://rpa-tjes:3000');
});

$pj = ['documento' => '63112970000107', 'razao_social' => 'F. D. D. SERVICOS LTDA', 'uf' => 'ES'];
$pf = ['documento' => '00000000191', 'nome' => 'Maria Aparecida Souza', 'nome_mae' => 'Joana Souza', 'uf' => 'ES'];

test('1ª instância pede a natureza 99, que cobre cinco naturezas numa emissão', function () use ($pj) {
    $f = new CertidaoTjesFonte;

    expect($f->pronta())->toBeTrue()
        ->and($f->params($pj))->toMatchArray(['pessoa' => 'PJ', 'instancia' => '1', 'natureza' => '99',
            'documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);
});

test('o 2º grau tem chave própria por natureza — o portal não oferece "todas" lá', function () use ($pj) {
    expect((new CertidaoTjesCivel2gFonte)->params($pj))->toMatchArray(['instancia' => '2', 'natureza' => '1'])
        ->and((new CertidaoTjesCriminal2gFonte)->params($pj))->toMatchArray(['instancia' => '2', 'natureza' => '5']);
});

test('sem o nó no ar a fonte fica INDISPONÍVEL em vez de cair no nó comum, que não tem a rota', function () {
    config()->set('rpa.tjes.base_url', '');

    expect((new CertidaoTjesFonte)->pronta())->toBeFalse();
});

test('PF exige nome da mãe — a origem só reclama depois de a banda do proxy ser gasta', function () use ($pf) {
    $f = new CertidaoTjesFonte;

    expect($f->aplicavelPara($pf))->toBeTrue()
        ->and($f->params($pf))->toMatchArray(['pessoa' => 'PF', 'nome_mae' => 'Joana Souza'])
        ->and($f->aplicavelPara([...$pf, 'nome_mae' => '  ']))->toBeFalse()
        ->and($f->motivoIndisponivel([...$pf, 'nome_mae' => '']))->toContain('nome da mãe');
});

test('PJ não precisa de nome da mãe, mas precisa de razão social', function () use ($pj) {
    $f = new CertidaoTjesFonte;

    expect($f->aplicavelPara($pj))->toBeTrue()
        ->and($f->params($pj))->not->toHaveKey('nome_mae')
        ->and($f->aplicavelPara(['documento' => '63112970000107']))->toBeFalse();
});

test('nada consta vira Negativa, com número, validade do documento e o PDF do robô', function () {
    $bloco = (new CertidaoTjesFonte)->normalizar([
        'nada_consta' => true,
        'certidao_numero' => '2026626318',
        'emitida_em' => '2026-11-05',
        'validade_ate' => '2026-12-05',
        'validade_dias' => 30,
        'instancia' => '1',
        'natureza' => '99',
        'natureza_rotulo' => 'Todas exceto família',
        'nome' => 'F. D. D. SERVICOS LTDA',
        'arquivo_rpa' => 'rpa/tjes/tjes-1g-99-63112970000107-1762.pdf',
        'texto' => 'CERTIDÃO NEGATIVA DE PRIMEIRA INSTÂNCIA ✓ NADA CONSTA contra o solicitante.',
    ])['certidao_tjes'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['certidao_codigo'])->toBe('2026626318')
        ->and($bloco['data_validade'])->toBe('2026-12-05')
        ->and($bloco['instancia'])->toBe('1ª instância (Fóruns)')
        ->and($bloco['natureza'])->toBe('Todas exceto família')
        ->and($bloco['arquivo_rpa'])->toBe('rpa/tjes/tjes-1g-99-63112970000107-1762.pdf')
        ->and($bloco['mensagem'])->toBeNull();
});

test('🔴 documento que não afirma nada consta é INDETERMINADO, nunca Positiva', function () {
    // O TJES recusa a emissão por HOMONÍMIA. Tratar recusa como positiva acusaria todo alvo de
    // nome comum numa certidão que o tribunal se recusou a emitir.
    $bloco = (new CertidaoTjesCriminal2gFonte)->normalizar([
        'nada_consta' => null,
        'certidao_numero' => '2026626999',
        'emitida_em' => '2026-11-05',
        'validade_dias' => 30,
        'instancia' => '2',
        'texto' => 'Não foi possível emitir a certidão pela internet.',
    ])['certidao_tjes_criminal_2g'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['instancia'])->toBe('2ª instância (Tribunal)')
        ->and($bloco['mensagem'])->toContain('homonímia')
        // Sem `validade_ate` a data sai da soma com os dias que o próprio documento declara.
        ->and($bloco['data_validade'])->toBe('2026-12-05');
});

test('falha do provider não vira bloco nenhum', function () {
    expect((new CertidaoTjesFonte)->normalizar(['codigo' => 'DESAFIO_ANTIBOT'], 'retry'))->toBe([]);
});

test('sem arquivo adotado não existe documento vigente para o alerta contar', function () {
    $f = new CertidaoTjesFonte;

    expect($f->blocoCertidao(['status' => 'Negativa', 'arquivo_path' => null]))->toBe([])
        ->and($f->blocoCertidao(['status' => 'Negativa', 'arquivo_path' => 'comprovantes/9/x.pdf']))
        ->toMatchArray(['comprovante_arquivo' => 'comprovantes/9/x.pdf'])
        ->and($f->documentoComVigencia())->toBeTrue();
});

test('as três chaves saem no catálogo com UF ES, preço único e custo zero', function () {
    foreach (['certidao_tjes', 'certidao_tjes_civel_2g', 'certidao_tjes_criminal_2g'] as $chave) {
        expect(config("advocacia.catalogo_fontes.$chave.uf_escopo"))->toBe(['ES'])
            ->and(config("advocacia.catalogo_fontes.$chave.descricao"))->not->toBeEmpty()
            ->and(config("advocacia.precos.$chave"))->toBe(1.00)
            ->and(config("advocacia.custo_proprio.$chave"))->toBe(0.00)
            ->and(config("advocacia.esferas.$chave"))->toBe('estadual')
            ->and(config("advocacia.requisitos_pf.$chave"))->toBe(['nome', 'nome_mae']);
    }

    expect(config('relatorios.certidoes_dossie.ES'))
        ->toBe(['certidao_tjes', 'certidao_tjes_civel_2g', 'certidao_tjes_criminal_2g']);
});

test('🔴 impedimento COM contagem é Positiva, sem PDF e sem vigência', function () {
    // Medido em 2026-11-05: o "positivo" do TJES é a recusa de emitir online, com o número de
    // registros achados. Jogar isso fora como erro perderia a única informação que o cliente quer.
    $bloco = (new CertidaoTjesFonte)->normalizar([
        'impedimento' => true,
        'processos_encontrados' => 26,
        'mensagem_origem' => 'O sistema identificou registros em 26 processos que impossibilitam a emissão online de certidão negativa para TRANSPORTADORA JOLIVAN LTDA.',
        'instancia' => '1',
        'natureza_rotulo' => 'Todas exceto família',
        'nome' => 'TRANSPORTADORA JOLIVAN LTDA',
    ])['certidao_tjes'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['processos_encontrados'])->toBe(26)
        ->and($bloco['certidao_codigo'])->toBeNull()
        ->and($bloco['arquivo_rpa'])->toBeNull()
        ->and($bloco['mensagem'])->toContain('26 processos')
        ->and($bloco['mensagem'])->toContain('balcão')
        // Sem documento não existe certidão vigente: nada vai para o alerta de vencimento.
        ->and((new CertidaoTjesFonte)->blocoCertidao($bloco))->toBe([]);
});

test('🔴 impedimento SEM contagem é INDETERMINADO — pode ser identificação fraca, não acusação', function () {
    $bloco = (new CertidaoTjesCivel2gFonte)->normalizar([
        'impedimento' => true,
        'processos_encontrados' => null,
        'mensagem_origem' => '',
        'instancia' => '2',
    ])['certidao_tjes_civel_2g'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['processos_encontrados'])->toBeNull()
        ->and($bloco['instancia'])->toBe('2ª instância (Tribunal)')
        ->and($bloco['mensagem'])->toContain('identificação insuficiente');
});

test('🔴 impedimento COM contagem cobra; SEM contagem estorna e não cobra', function () {
    // Regra da casa (2026-10-15): cobra quando a origem diz algo conclusivo sobre o alvo, estorna
    // quando não diz. 26 processos é conclusivo; impedimento sem número pode ser homônimo.
    $comContagem = new class extends RpaClient
    {
        public function tjesCertidao(string $documento, string $nome, string $instancia = '1', string $natureza = '99',
            string $pessoa = 'PJ', ?string $nomeMae = null, ?string $nomePai = null): array
        {
            return ['estado' => 'SUCESSO', 'impedimento' => true, 'processos_encontrados' => 26,
                'mensagem_origem' => 'O sistema identificou registros em 26 processos...', 'texto' => 'IMPEDIMENTO'];
        }
    };

    $semContagem = new class extends RpaClient
    {
        public function tjesCertidao(string $documento, string $nome, string $instancia = '1', string $natureza = '99',
            string $pessoa = 'PJ', ?string $nomeMae = null, ?string $nomePai = null): array
        {
            return ['estado' => 'SUCESSO', 'impedimento' => true, 'processos_encontrados' => null,
                'mensagem_origem' => '', 'texto' => 'IMPEDIMENTO ENCONTRADO'];
        }
    };

    $params = ['pessoa' => 'PJ', 'documento' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA',
        'instancia' => '1', 'natureza' => '99'];

    $cobrado = (new RpaTjesProvider($comContagem))->consultar('tjes/certidao', $params);
    expect($cobrado->status)->toBe('sucesso')
        ->and($cobrado->raw['processos_encontrados'])->toBe(26);

    $estornado = (new RpaTjesProvider($semContagem))->consultar('tjes/certidao', $params);
    expect($estornado->status)->toBe('fatal')
        ->and($estornado->raw['codigo'])->toBe('IMPEDIMENTO_SEM_CONTAGEM')
        // `origemRespondeu` mantém o breaker quieto: a origem está viva, só não se pronunciou.
        ->and($estornado->origemRespondeu)->toBeTrue()
        ->and($estornado->foiFaturada())->toBeFalse();
});
