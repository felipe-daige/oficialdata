<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfDiretaFonteBase;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfEleitoralFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrfFonte;
use App\Services\Consultas\Providers\RpaCjfProvider;
use App\Services\Rpa\RpaClient;
use App\Support\CertidaoBadge;

/**
 * Caminho direto da Certidão Unificada do CJF. Os textos são o `pdftotext -layout` dos PDFs REAIS
 * emitidos em 2026-09-27 para o CNPJ próprio (`63112970000107`) — fixtures em `tests/Fixtures/Cjf/`.
 */
function textoCjf(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/Cjf/{$arquivo}"));
}

function rpaCjfFalso(array $resposta): RpaClient
{
    return new class($resposta) extends RpaClient
    {
        public array $chamadas = [];

        public function __construct(private array $resposta) {}

        public function configurado(): bool
        {
            return true;
        }

        public function cjfCertidao(string $tipo, string $documento, string $email, ?string $nomeSocial = null, array $orgaos = [], ?string $anexarA = null): array
        {
            $this->chamadas[] = compact('tipo', 'documento', 'email', 'orgaos', 'anexarA');

            return $this->resposta;
        }
    };
}

beforeEach(function () {
    config()->set('rpa.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf_direta', 'certidao_trf_criminal_direta', 'certidao_trf_eleitoral']);
});

it('criminal com as 5 regiões "NÃO CONSTAM" é Negativa, com número, código e data do PDF', function () {
    $bloco = (new CertidaoTrfCriminalDiretaFonte)->normalizar([
        'pdf' => true,
        'texto' => textoCjf('criminal-negativa-5-regioes.txt'),
        'arquivo_rpa' => 'rpa/cjf/cjf-crim-63112970000107-1.pdf',
    ])['certidao_trf_criminal_direta'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['regioes_indisponiveis'])->toBe([])
        ->and($bloco['tribunais_com_feitos'])->toBe([])
        ->and($bloco['certidao_codigo'])->toBe('4404999/2026')
        ->and($bloco['codigo_validacao'])->toBe('QTZJ.8M9C.KULQ.ELU9.XNO2')
        ->and($bloco['emissao_data'])->toBe('27/09/2026')
        ->and($bloco['arquivo_rpa'])->toBe('rpa/cjf/cjf-crim-63112970000107-1.pdf');
});

it('🔴 cível que veio sem TRF2 e TRF4 NÃO é Negativa — é INDETERMINADO com as regiões nomeadas', function () {
    // O PDF real traz só TRF1/3/5, e o e-mail do CJF listou TRF2 e TRF4 como "não foi possível
    // gerar". A revenda grava isso como Negativa; aqui um "nada consta" sobre região que ninguém
    // consultou é exatamente o que não pode sair.
    $bloco = (new CertidaoTrfCivelDiretaFonte)->normalizar([
        'pdf' => true,
        'texto' => textoCjf('civel-parcial-trf1-3-5.txt'),
    ])['certidao_trf_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['regioes_indisponiveis'])->toBe(['TRF2', 'TRF4'])
        ->and($bloco['mensagem'])->toBe('Nada consta no TRF1, TRF3 e TRF5. O CJF não emitiu a certidão do TRF2 e TRF4 desta vez.')
        ->and(array_column($bloco['regioes'], 'resultado', 'sigla'))->toBe([
            'TRF1' => 'nada_consta', 'TRF2' => 'nao_emitida', 'TRF3' => 'nada_consta', 'TRF4' => 'nao_emitida', 'TRF5' => 'nada_consta',
        ])
        ->and($bloco['regioes'][0]['certidao_codigo'])->toBe('4404996/2026')
        ->and($bloco['regioes'][0]['codigo_validacao'])->toBe('CYUT.OLIF.6LTD.9BEM.S66C')
        // Região que faltou não é dada por perdida: o motor agenda a reconsulta só dela.
        ->and($bloco['complemento']['pendente'])->toBeTrue()
        ->and($bloco['complemento']['tentativas'])->toBe(0)
        // O card diz QUANDO tenta de novo desde a 1ª gravação (lote 786 prometia sem hora).
        ->and($bloco['complemento']['proxima_em'])->toBe(now()->addMinutes(30)->toIso8601String())
        ->and($bloco['certidao_codigo'])->toBe('4404996/2026');
});

it('feito numa região vence a ausência das outras: Positiva, com a região apontada', function () {
    // Só a PRIMEIRA folha (TRF1) positiva: as demais seguem "NÃO CONSTAM".
    $original = textoCjf('criminal-negativa-5-regioes.txt');
    $pos = strpos($original, 'NÃO CONSTAM');
    $texto = substr_replace($original, 'CONSTAM', $pos, strlen('NÃO CONSTAM'));

    $bloco = (new CertidaoTrfCriminalDiretaFonte)->normalizar(['pdf' => true, 'texto' => $texto])['certidao_trf_criminal_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['tribunais_com_feitos'])->toBe(['TRF1']);
});

it('documento da classe errada não vira veredito — o TJMG já entregou cível no lugar de criminal', function () {
    $bloco = (new CertidaoTrfCriminalDiretaFonte)->normalizar([
        'pdf' => true,
        'texto' => textoCjf('civel-parcial-trf1-3-5.txt'),
    ])['certidao_trf_criminal_direta'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and(array_column($bloco['regioes'], 'resultado'))->not->toContain('nada_consta')
        ->and($bloco['regioes'][0]['resultado'])->toBe('ilegivel');
});

it('sem PDF no SSE fica EM ANDAMENTO e correlaciona pelo MESMO endereço que foi à origem', function () {
    $fonte = new CertidaoTrfCivelDiretaFonte;
    $alvo = ['documento' => '63.112.970/0001-07'];

    $params = $fonte->params($alvo);
    $bloco = $fonte->normalizar(['pdf' => false])['certidao_trf_direta'];

    expect($params['tipo'])->toBe('CIV')
        ->and($params['documento'])->toBe('63112970000107')
        ->and($bloco['status'])->toBe(CertidaoBadge::STATUS_EM_ANDAMENTO)
        ->and($fonte->correlacaoEmail($alvo, $bloco)['email_envio'])->toBe($params['email']);
});

it('atende CPF e CNPJ — PF provada em 2026-09-28', function () {
    $fonte = new CertidaoTrfCivelDiretaFonte;

    expect($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '08403652178']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '123']))->toBeFalse();
});

it('eleitoral: só CPF, lida pela frase de inelegibilidade', function () {
    $fonte = new CertidaoTrfEleitoralFonte;
    // O PDF real da eleitoral tem a mesma estrutura, com outra classe e outra frase (pedido 4405113/2026).
    $texto = str_replace(
        ['CERTIDÃO JUDICIAL CRIMINAL NEGATIVA', 'PROCESSOS de classes CRIMINAIS'],
        ['CERTIDÃO JUDICIAL PARA FINS ELEITORAIS', 'PROCESSOS com potencial de gerar inelegibilidade'],
        textoCjf('criminal-negativa-5-regioes.txt'),
    );

    $bloco = $fonte->normalizar(['pdf' => true, 'texto' => $texto])['certidao_trf_eleitoral'];

    expect($fonte->aplicavelPara(['documento' => '08403652178']))->toBeTrue()
        ->and($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->params(['documento' => '08403652178'])['tipo'])->toBe('ELE')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['complemento'])->toBeNull()
        // A criminal NÃO serve de eleitoral: classe errada não vira veredito.
        ->and($fonte->normalizar(['pdf' => true, 'texto' => textoCjf('criminal-negativa-5-regioes.txt')])['certidao_trf_eleitoral']['status'])
        ->toBe('INDETERMINADO');
});

it('o preço é o da chave VENDIDA — o caminho não barateia o produto', function () {
    config()->set('consultas.fontes.certidao_trf', 1.50);
    config()->set('consultas.fontes.certidao_trf_criminal', 1.70);

    expect((new CertidaoTrfCivelDiretaFonte)->custoCreditos())->toBe(1.50)
        ->and((new CertidaoTrfCriminalDiretaFonte)->custoCreditos())->toBe(1.70);
});

it('o registry enxerga as diretas pelo atributo — senão o job roda zero fonte e cobra', function () {
    $registry = app(FonteRegistry::class);

    expect(array_map(fn ($f) => $f->chave(), $registry->fontesDe(['certidao_trf_direta'])))->toBe(['certidao_trf_direta'])
        ->and(array_map(fn ($f) => $f->chave(), $registry->fontesDe(['certidao_trf_criminal_direta'])))->toBe(['certidao_trf_criminal_direta']);
});

it('resolver: troca com a direta liberada; fora disso a revenda roda', function (string $vendidaClasse, string $direta) {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new $vendidaClasse;
    $pj = ['documento' => '63112970000107'];
    $pf = ['documento' => '08403652178'];

    expect($resolver->efetiva($vendida, $pj)->chave())->toBe($direta)
        ->and($resolver->efetiva($vendida, $pf)->chave())->toBe($direta);

    // Saída de emergência sem deploy: fora da lista, a revenda volta.
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect($resolver->efetiva($vendida, $pj)->chave())->toBe($vendida->chave());

    // E sem RPA configurado, também — nunca trocar por um caminho que não tem como executar.
    config()->set('advocacia.fontes_publicas_liberadas', [$direta]);
    config()->set('rpa.token', '');
    expect($resolver->efetiva($vendida, $pj)->chave())->toBe($vendida->chave());
})->with([
    'cível' => [CertidaoTrfFonte::class, 'certidao_trf_direta'],
    'criminal' => [CertidaoTrfCriminalFonte::class, 'certidao_trf_criminal_direta'],
]);

it('provider: sucesso repassa PDF, texto e regiões sem decidir veredito', function () {
    $rpa = rpaCjfFalso([
        'estado' => 'SUCESSO', 'pdf' => true, 'tipo' => 'CRIM', 'arquivo' => 'rpa/cjf/x.pdf', 'texto' => 'T',
        'orgaos_pedidos' => ['TRF-1'], 'orgaos_emitidos' => ['TRF-1'], 'tentativas' => [['id' => 'a']],
    ]);

    $r = (new RpaCjfProvider($rpa))->consultar('cjf/certidao-unificada', ['tipo' => 'CRIM', 'documento' => '63112970000107', 'email' => 'certidoes-x@oficialdata.com.br']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['arquivo_rpa'])->toBe('rpa/cjf/x.pdf')
        ->and($r->raw['pdf'])->toBeTrue()
        ->and($rpa->chamadas[0]['tipo'])->toBe('CRIM');
});

it('provider: recusa 4xx do CJF é fatal; borda/instabilidade é retry', function (array $falha, string $esperado) {
    $r = (new RpaCjfProvider(rpaCjfFalso(['estado' => 'FALHA'] + $falha)))
        ->consultar('cjf/certidao-unificada', ['tipo' => 'CIV', 'documento' => '63112970000107', 'email' => 'certidoes-x@oficialdata.com.br']);

    expect($r->status)->toBe($esperado);
})->with([
    'CJF recusou o documento' => [['codigo' => 'FORMA_INESPERADA', 'recuperavel' => false], 'fatal'],
    'F5 recusou o pedido' => [['codigo' => 'DESAFIO_ANTIBOT', 'recuperavel' => true], 'retry'],
    'nenhum TRF de pé' => [['codigo' => 'FONTE_EM_MANUTENCAO', 'recuperavel' => true], 'retry'],
    'timeout' => [['codigo' => 'TIMEOUT', 'recuperavel' => true], 'retry'],
]);

it('provider: sem endereço do pedido nem abre navegador', function () {
    $rpa = rpaCjfFalso(['estado' => 'SUCESSO']);
    $r = (new RpaCjfProvider($rpa))->consultar('cjf/certidao-unificada', ['tipo' => 'CIV', 'documento' => '63112970000107']);

    expect($r->status)->toBe('fatal')
        ->and($rpa->chamadas)->toBe([]);
});

it('card: o resultado de CADA TRF, com badge parcial em vez de "Indeterminada"', function () {
    $bloco = (new CertidaoTrfCivelDiretaFonte)->normalizar(['pdf' => true, 'texto' => textoCjf('civel-parcial-trf1-3-5.txt')])['certidao_trf_direta'];
    $bloco['complemento']['proxima_em'] = now()->addMinutes(30)->toIso8601String();

    $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
    $card = (fn () => $this->blocoCertidao('certidao_trf_direta', $bloco))->call($presenter);

    expect($card['badge']['label'])->toBe('Parcial (3 de 5)')
        ->and(collect($card['itens'])->firstWhere('label', 'Situação informada')['valor'])->toBe('Nada consta em 3 de 5 regiões; 2 sem certidão ainda')
        ->and(array_column($card['regioes_trf'], 'rotulo', 'sigla'))->toBe([
            'TRF1' => 'Nada consta', 'TRF2' => 'Sem certidão', 'TRF3' => 'Nada consta', 'TRF4' => 'Sem certidão', 'TRF5' => 'Nada consta',
        ])
        ->and($card['regioes_trf'][1]['detalhe'])->toContain('pede de novo sozinho')
        ->and($card['regioes_trf'][1]['link'])->toBeNull()
        ->and($card['regioes_trf'][2]['ufs'])->toBe('MS, SP')
        ->and($card['regioes_trf'][0]['detalhe'])->toBe('Certidão nº 4404996/2026');

    // Esgotadas as tentativas: o card deixa de prometer e aponta o site do tribunal.
    $bloco['complemento'] = ['pendente' => false, 'tentativas' => 3];
    $card = (fn () => $this->blocoCertidao('certidao_trf_direta', $bloco))->call($presenter);
    expect($card['regioes_trf'][3]['link'])->toBe(CertidaoTrfDiretaFonteBase::SITE_DO_TRF['TRF4']);
});

it('card: 5 regiões limpas é "Nada consta", sem tabela escondendo o veredito', function () {
    $bloco = (new CertidaoTrfCriminalDiretaFonte)->normalizar(['pdf' => true, 'texto' => textoCjf('criminal-negativa-5-regioes.txt')])['certidao_trf_criminal_direta'];
    $card = (fn () => $this->blocoCertidao('certidao_trf_criminal_direta', $bloco))->call(app(\App\Services\Consultas\ResultadoDetalhePresenter::class));

    expect($card['badge']['label'])->toBe('Nada consta')
        ->and($card['badge']['hex'])->toBe(\App\Support\CertidaoBadge::HEX_REGULAR)
        ->and(count($card['regioes_trf']))->toBe(5);
});

it('card: depois da reconsulta são DOIS números, e cada um diz quais regiões certifica', function () {
    $bloco = (new CertidaoTrfCivelDiretaFonte)->normalizar(['pdf' => true, 'texto' => textoCjf('civel-parcial-trf1-3-5.txt')])['certidao_trf_direta'];
    // Lote 782: o TRF3 veio na reconsulta, com número próprio.
    $bloco['regioes'][2]['certidao_codigo'] = '4405115/2026';

    $card = (fn () => $this->blocoCertidao('certidao_trf_direta', $bloco))->call(app(\App\Services\Consultas\ResultadoDetalhePresenter::class));

    expect(collect($card['itens'])->firstWhere('label', 'Certidões nº')['valor'])
        ->toBe('4404996/2026 (TRF1 e TRF5) · 4405115/2026 (TRF3)')
        ->and(collect($card['itens'])->firstWhere('label', 'Certidão nº'))->toBeNull();
});

it('card: fonte excluída pela compra diz "Não se aplica" e por quê, não "Não consultada"', function () {
    // Lote 786: eleitoral selecionada num lote com CNPJ. O CJF só emite para CPF; a matriz tirou a
    // fonte deste alvo e gravou o motivo — a tela dizia "ainda não foi realizada".
    $r = new \App\Models\ConsultaResultado(['resultado_dados' => [
        '_fontes_excluidas' => ['certidao_trf_eleitoral' => ['motivo' => 'incompativel_tipo', 'detalhe' => 'Certidão Eleitoral da Justiça Federal (TRFs) não aceita CNPJ.', 'campos' => []]],
    ]]);
    $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);

    $chip = collect($presenter->certidoes($r, ['certidao_trf_eleitoral']))->firstWhere('chave', 'certidao_trf_eleitoral');

    expect($chip['label'])->toBe('Não se aplica')
        ->and($chip['descricao'])->toBe('Certidão Eleitoral da Justiça Federal (TRFs) não aceita CNPJ. Por isso não foi pedida nem cobrada para este documento.');
});
