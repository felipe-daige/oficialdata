<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3CriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3DiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3EleitoralFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CivelFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalDiretaFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6CriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf6EleitoralFonte;
use App\Services\Consultas\Providers\RpaTrf3Provider;
use App\Services\Consultas\Providers\RpaTrf6Provider;
use App\Services\Consultas\Trf3\CertidaoTrf3Documento;
use App\Services\Consultas\Trf6\CertidaoTrf6Documento;
use App\Services\Consultas\Trf6\EprocCertidaoCliente;
use App\Services\Rpa\RpaClient;

/**
 * Caminhos diretos das certidões da Justiça Federal da 3ª (SP/MS) e da 6ª Região (MG). Os textos
 * são os REAIS de 2026-09-28: a tela da certidão do TRF3 (negativa da casa, positiva do Mercado Livre
 * com 42 processos) e o `pdftotext` das duas folhas do TRF6 (PJe e eproc) da casa.
 */
function textoTrf36(string $arquivo): string
{
    return (string) file_get_contents(base_path("tests/Fixtures/{$arquivo}"));
}

function rpaTrf36Falso(array $trf3 = [], array $trf6 = []): RpaClient
{
    return new class($trf3, $trf6) extends RpaClient
    {
        public array $chamadas = [];

        public function __construct(private array $trf3, private array $trf6) {}

        public function configurado(): bool
        {
            return true;
        }

        public function trf3Certidao(string $documento, string $tipo = 'CIVEL', string $abrangencia = 'REGIONAL'): array
        {
            $this->chamadas[] = ['trf3', $documento, $tipo];

            return $this->trf3;
        }

        public function trf6Certidao(string $documento, string $tipo, ?string $eprocArquivo = null): array
        {
            $this->chamadas[] = ['trf6', $documento, $tipo, $eprocArquivo];

            return $this->trf6;
        }
    };
}

function eprocTrf6Falso(array $resposta): EprocCertidaoCliente
{
    return new class($resposta) extends EprocCertidaoCliente
    {
        public function __construct(private array $resposta) {}

        public function emitir(string $documento, string $tipo): array
        {
            return $this->resposta;
        }
    };
}

/** Bloco da fonte TRF6 a partir das duas folhas. */
function blocoTrf6(array $pje, array $eproc, ?string $arquivo = 'rpa/trf6/x.pdf'): array
{
    return (new CertidaoTrf6CivelDiretaFonte)->normalizar(['data' => [[
        'pje' => $pje, 'eproc' => $eproc, 'documento_consultado' => '63112970000107', 'arquivo_rpa' => $arquivo,
    ]]])['certidao_trf6_civel_direta'];
}

beforeEach(function () {
    config()->set('rpa.token', 'test-token');
    config()->set('rpa.trf3.base_url', 'http://rpa-cjf:3000');
    config()->set('rpa.trf6.base_url', 'http://rpa-cjf:3000');
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_trf3_direta', 'certidao_trf6_civel_direta', 'certidao_trf6_criminal_direta', 'certidao_trf3_criminal', 'certidao_trf3_eleitoral', 'certidao_trf6_eleitoral']);
});

// ── TRF3 ────────────────────────────────────────────────────────────────────────────────────────

it('TRF3 documento: negativa com número, código, emissão, abrangência, documento e nome', function () {
    $doc = CertidaoTrf3Documento::deTexto(textoTrf36('Trf3/negativa_pj.txt'));

    expect($doc->veredito())->toBe(CertidaoTrf3Documento::NEGATIVA)
        ->and($doc->numero())->toBe('2026/000006723739')
        ->and($doc->codigoSeguranca())->toBe('2ECA2913FE9DFA29')
        ->and($doc->emissao())->toBe('28/09/2026')
        ->and($doc->abrangencia())->toBe('Regional')
        ->and($doc->documento())->toBe('63112970000107')
        ->and($doc->nome())->toBe('F. D. D. SERVICOS LTDA')
        ->and($doc->processos())->toBe([]);
});

it('TRF3 documento: positiva lista TODOS os processos, do primeiro ao último', function () {
    $doc = CertidaoTrf3Documento::deTexto(textoTrf36('Trf3/positiva_pj.txt'));
    $processos = $doc->processos();

    expect($doc->veredito())->toBe(CertidaoTrf3Documento::POSITIVA)
        ->and($doc->documento())->toBe('03007331000141')
        ->and($processos)->toHaveCount(substr_count(textoTrf36('Trf3/positiva_pj.txt'), 'Registro n.'))
        ->and($processos[0])->toBe('5001870-66.2025.4.03.6121 · 7 - PROCEDIMENTO COMUM CÍVEL · ANDAMENTO · 2ª Vara Federal de Taubaté · REU')
        ->and($processos[21])->toContain('1116 - EXECUÇÃO FISCAL');
});

it('🔴 TRF3 documento: sem a frase ancorada não há veredito — "CONSTAM" solto não decide', function () {
    $semFrase = str_replace('abaixo indicados, NÃO CONSTAM', 'abaixo indicados, [ilegível]', textoTrf36('Trf3/negativa_pj.txt'));

    expect(CertidaoTrf3Documento::deTexto($semFrase)->veredito())->toBeNull();
});

it('TRF3 provider: certidão emitida vira sucesso com os campos lidos e o arquivo do volume', function () {
    $rpa = rpaTrf36Falso(trf3: ['estado' => 'SUCESSO', 'emitida' => true, 'arquivo' => 'rpa/trf3/a.pdf', 'texto' => textoTrf36('Trf3/positiva_pj.txt')]);
    $r = (new RpaTrf3Provider($rpa))->consultar('trf3/certidao', ['documento' => '03.007.331/0001-41', 'tipo' => 'CIVEL']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($d['veredito'])->toBe(CertidaoTrf3Documento::POSITIVA)
        ->and($d['documento_consultado'])->toBe('03007331000141')
        ->and($d['arquivo_rpa'])->toBe('rpa/trf3/a.pdf')
        ->and($rpa->chamadas[0])->toBe(['trf3', '03007331000141', 'CIVEL']);
});

it('TRF3 provider: "evento inesperado" e documento recusado são desfecho da origem — fatal, sem cobrar', function () {
    $inesperado = (new RpaTrf3Provider(rpaTrf36Falso(trf3: ['estado' => 'SUCESSO', 'emitida' => false, 'motivo' => 'origem-nao-emite'])))
        ->consultar('trf3/certidao', ['documento' => '00360305000104']);
    $recusado = (new RpaTrf3Provider(rpaTrf36Falso(trf3: ['estado' => 'SUCESSO', 'emitida' => false, 'documento_recusado' => true, 'mensagem' => 'CNPJ inválido'])))
        ->consultar('trf3/certidao', ['documento' => '03007331000142']);

    expect($inesperado->status)->toBe('fatal')
        ->and($inesperado->origemRespondeu)->toBeTrue()
        ->and($inesperado->mensagem)->toContain('Nada foi cobrado')
        ->and($recusado->status)->toBe('fatal')
        ->and($recusado->mensagem)->toContain('CNPJ inválido');
});

it('TRF3 provider: robô que não concluiu é retry', function () {
    $r = (new RpaTrf3Provider(rpaTrf36Falso(trf3: ['estado' => 'FALHA', 'codigo' => 'DESAFIO_ANTIBOT', 'mensagem' => 'Turnstile'])))
        ->consultar('trf3/certidao', ['documento' => '63112970000107']);

    expect($r->status)->toBe('retry');
});

it('TRF3 fonte: positiva conta os processos; certidão em nome de outro documento é INDETERMINADO', function () {
    $fonte = new CertidaoTrf3DiretaFonte;
    $dados = fn (string $consultado) => ['data' => [[
        'veredito' => CertidaoTrf3Documento::POSITIVA, 'certidao_codigo' => '2026/1', 'processos' => ['a', 'b'],
        'documento_certidao' => '03007331000141', 'documento_consultado' => $consultado, 'arquivo_rpa' => 'rpa/trf3/a.pdf',
    ]]];

    $bloco = $fonte->normalizar($dados('03007331000141'))['certidao_trf3_direta'];
    $outro = $fonte->normalizar($dados('63112970000107'))['certidao_trf3_direta'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['quantidade_processos'])->toBe(2)
        ->and($bloco['mensagem'])->toContain('CONSTAM 2 processos')
        ->and($bloco['data_validade'])->toBeNull()
        ->and($fonte->arquivoDoRpa($bloco))->toBe('rpa/trf3/a.pdf')
        ->and($outro['status'])->toBe('INDETERMINADO');
});

it('TRF3 resolver: a vendida troca para a direta liberada; sem liberação nem a vendida fica de pé', function () {
    $vendida = app(FonteRegistry::class)->get('certidao_trf3');
    $alvo = ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'razao_social' => 'X'];

    expect($vendida)->toBeInstanceOf(CertidaoTrf3Fonte::class)
        ->and($vendida->pronta())->toBeTrue()
        ->and((new CaminhoDiretoResolver)->efetiva($vendida, $alvo))->toBeInstanceOf(CertidaoTrf3DiretaFonte::class)
        // A revenda está pausada: sem liberação própria a vendida nunca roda sozinha.
        ->and($vendida->aplicavelPara($alvo))->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect($vendida->pronta())->toBeFalse()
        ->and((new CaminhoDiretoResolver)->efetiva($vendida, $alvo))->toBe($vendida);
});

// ── TRF6 ────────────────────────────────────────────────────────────────────────────────────────

it('TRF6 documento: folha do PJe e folha do eproc, cada uma reconhecida pelo que consultou', function () {
    $pje = CertidaoTrf6Documento::deTexto(textoTrf36('Trf6/pje_negativa_pj.txt'));
    $eproc = CertidaoTrf6Documento::deTexto(textoTrf36('Trf6/eproc_negativa_pj.txt'));

    expect($pje->negativa())->toBeTrue()
        ->and($pje->sistema())->toBe(CertidaoTrf6Documento::PJE)
        ->and($pje->numero())->toBe('17572688/2026')
        ->and($pje->codigoValidacao())->toBe('2B5D F575 6E55 763E 38FA D4A9 EEDC EC72')
        ->and($pje->documento())->toBe('63112970000107')
        // 🔴 A folha do eproc CITA o PJe no que não abrange; o sistema dela é o eproc.
        ->and($eproc->sistema())->toBe(CertidaoTrf6Documento::EPROC)
        ->and($eproc->negativa())->toBeTrue()
        ->and($eproc->numero())->toBe('4709117/2026')
        ->and($eproc->codigoValidacao())->toBe('01M3-MM7Q-G2TW-B1AQ-97DA-K83J-VK')
        ->and($eproc->emissao())->toBe('28/09/2026');
});

it('TRF6 documento: a folha CÍVEL do PJe não traz "NEGATIVA" no cabeçalho e o número sai com o ano', function () {
    $civel = CertidaoTrf6Documento::deTexto(textoTrf36('Trf6/pje_negativa_civel_pj.txt'));

    expect($civel->negativa())->toBeTrue()
        ->and($civel->sistema())->toBe(CertidaoTrf6Documento::PJE)
        ->and($civel->numero())->toMatch('/^\d{6,}\/2026$/')
        ->and($civel->documento())->toBe('03007331000141');
});

it('TRF6 fonte: Negativa só com as DUAS metades negativas', function () {
    $b = blocoTrf6(['situacao' => 'negativa', 'numero' => '17572688/2026'], ['situacao' => 'negativa', 'numero' => '4709117/2026']);

    expect($b['status'])->toBe('Negativa')
        ->and($b['certidao_codigo'])->toBe('17572688/2026')
        ->and($b['certidao_codigo_eproc'])->toBe('4709117/2026')
        ->and($b['arquivo_rpa'])->toBe('rpa/trf6/x.pdf')
        ->and(array_column($b['sistemas'], 'sistema'))->toBe(['PJe', 'eproc']);
});

it('🔴 TRF6 fonte: PJe negativo e eproc com registro é Positiva — o caso que a revenda entregava como nada consta', function () {
    $b = blocoTrf6(['situacao' => 'negativa', 'numero' => '17572144/2026'], ['situacao' => 'consta']);

    expect($b['status'])->toBe('Positiva')
        ->and($b['mensagem'])->toContain('no eproc')
        // Nenhuma certidão emitida para este resultado: o número da negativa do PJe fica só na linha dele.
        ->and($b['certidao_codigo'])->toBeNull()
        ->and($b['sistemas'][0]['numero'])->toBe('17572144/2026')
        // A única folha é a negativa da OUTRA metade: não vira comprovante de uma Positiva.
        ->and($b)->not->toHaveKey('arquivo_rpa');
});

it('TRF6 fonte: registro num portal decide mesmo com o outro fora; sem registro e com falta é INDETERMINADO', function () {
    expect(blocoTrf6(['situacao' => 'consta', 'pedido_id' => 17572698], ['situacao' => 'indisponivel'])['status'])->toBe('Positiva')
        ->and(blocoTrf6(['situacao' => 'consta'], ['situacao' => 'consta'])['mensagem'])->toContain('no PJe e no eproc');

    $faltaEproc = blocoTrf6(['situacao' => 'negativa'], ['situacao' => 'indisponivel']);
    $pjeIlegivel = blocoTrf6(['situacao' => 'ilegivel'], ['situacao' => 'negativa']);

    expect($faltaEproc['status'])->toBe('INDETERMINADO')
        ->and($faltaEproc['mensagem'])->toContain('do eproc')
        ->and($pjeIlegivel['status'])->toBe('INDETERMINADO')
        ->and($pjeIlegivel['mensagem'])->toContain('do PJe');
});

it('TRF6 provider: o eproc vai primeiro e o PDF dele segue ao robô; folhas lidas pelo texto', function () {
    $rpa = rpaTrf36Falso(trf6: [
        'estado' => 'SUCESSO',
        'pje' => ['situacao' => 'negativa', 'texto' => textoTrf36('Trf6/pje_negativa_pj.txt')],
        'eproc' => ['texto' => textoTrf36('Trf6/eproc_negativa_pj.txt')],
        'arquivo' => 'rpa/trf6/junto.pdf',
    ]);
    $eproc = eprocTrf6Falso(['situacao' => 'negativa', 'codigo' => '01M3', 'arquivo' => 'rpa/trf6/eproc.pdf']);

    $r = (new RpaTrf6Provider($rpa, $eproc))->consultar('trf6/certidao', ['documento' => '63112970000107', 'tipo' => 'criminal']);
    $d = $r->raw['data'][0];

    expect($r->status)->toBe('sucesso')
        ->and($rpa->chamadas[0])->toBe(['trf6', '63112970000107', 'criminal', 'rpa/trf6/eproc.pdf'])
        ->and($d['pje']['situacao'])->toBe('negativa')
        ->and($d['pje']['numero'])->toBe('17572688/2026')
        ->and($d['eproc']['situacao'])->toBe('negativa')
        ->and($d['eproc']['numero'])->toBe('4709117/2026')
        ->and($d['arquivo_rpa'])->toBe('rpa/trf6/junto.pdf');
});

it('🔴 TRF6 provider: PJe "negativa" sem a frase na folha é ilegível, nunca nada consta', function () {
    $rpa = rpaTrf36Falso(trf6: ['estado' => 'SUCESSO', 'pje' => ['situacao' => 'negativa', 'texto' => 'PODER JUDICIÁRIO'], 'eproc' => null, 'arquivo' => null]);
    $r = (new RpaTrf6Provider($rpa, eprocTrf6Falso(['situacao' => 'consta', 'codigo' => 'X'])))
        ->consultar('trf6/certidao', ['documento' => '63112970000107', 'tipo' => 'civel']);

    expect($r->raw['data'][0]['pje']['situacao'])->toBe('ilegivel')
        ->and($r->raw['data'][0]['eproc']['situacao'])->toBe('consta');
});

it('TRF6 provider: documento recusado no eproc é fatal e o robô nem é chamado', function () {
    $rpa = rpaTrf36Falso();
    $r = (new RpaTrf6Provider($rpa, eprocTrf6Falso(['situacao' => null, 'documento_recusado' => true, 'erro' => 'Documento inválido'])))
        ->consultar('trf6/certidao', ['documento' => '63112970000108', 'tipo' => 'civel']);

    expect($r->status)->toBe('fatal')
        ->and($r->mensagem)->toContain('Documento inválido')
        ->and($rpa->chamadas)->toBe([]);
});

it('TRF6 eproc: o captcha matemático sai do bcrypt da própria chave, e a página do Inertia do data-page', function () {
    $chave = password_hash('24', PASSWORD_BCRYPT, ['cost' => 4]);
    $html = '<div id="app" data-page="{&quot;component&quot;:&quot;Certidao\/Negativa&quot;,&quot;props&quot;:{&quot;certidao&quot;:{&quot;codigo&quot;:&quot;01M3&quot;}},&quot;version&quot;:&quot;cecca587&quot;}"></div>';

    expect(EprocCertidaoCliente::resolverCaptcha($chave))->toBe(24)
        ->and(EprocCertidaoCliente::resolverCaptcha(password_hash('abc', PASSWORD_BCRYPT, ['cost' => 4])))->toBeNull()
        ->and(EprocCertidaoCliente::paginaInertia($html)['component'])->toBe('Certidao/Negativa')
        ->and(EprocCertidaoCliente::versaoInertia($html))->toBe('cecca587');
});

it('TRF6 resolver: as duas vendidas trocam para as diretas da mesma natureza', function () {
    $alvo = ['cnpj' => '63112970000107', 'documento' => '63112970000107'];
    $resolver = new CaminhoDiretoResolver;

    expect($resolver->efetiva(new CertidaoTrf6CivelFonte, $alvo))->toBeInstanceOf(CertidaoTrf6CivelDiretaFonte::class)
        ->and($resolver->efetiva(new CertidaoTrf6CriminalFonte, $alvo))->toBeInstanceOf(CertidaoTrf6CriminalDiretaFonte::class)
        ->and((new CertidaoTrf6CriminalDiretaFonte)->params($alvo))->toBe(['documento' => '63112970000107', 'tipo' => 'criminal']);

    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect($resolver->efetiva(new CertidaoTrf6CivelFonte, $alvo))->toBeInstanceOf(CertidaoTrf6CivelFonte::class);
});

// ── Tipos sem gêmea paga (2026-09-29) ───────────────────────────────────────────────────────────

it('TRF3 criminal: pede CRIMINAL ao robô, cobra pela própria chave e lê a negativa real', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_trf3_criminal');
    $alvo = ['cnpj' => '63112970000107', 'documento' => '63112970000107'];
    config()->set('consultas.fontes.certidao_trf3_criminal', 1.23);

    $doc = CertidaoTrf3Documento::deTexto(textoTrf36('Trf3/criminal_negativa_pj.txt'));
    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => $doc->veredito(), 'certidao_codigo' => $doc->numero(),
        'documento_certidao' => $doc->documento(), 'documento_consultado' => '63112970000107',
    ]]])['certidao_trf3_criminal'];

    expect($fonte)->toBeInstanceOf(CertidaoTrf3CriminalFonte::class)
        ->and($fonte->pronta())->toBeTrue()
        ->and($fonte->params($alvo))->toBe(['documento' => '63112970000107', 'tipo' => 'CRIMINAL'])
        ->and($fonte->custoCreditos())->toBe(1.23)
        ->and($doc->veredito())->toBe(CertidaoTrf3Documento::NEGATIVA)
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('processos criminais')
        // A cível continua pedindo CIVEL e dizendo "cíveis".
        ->and((new CertidaoTrf3DiretaFonte)->params($alvo)['tipo'])->toBe('CIVEL');
});

it('TRF6 eleitoral: só CPF, pede "eleitoral" e a negativa fala em inelegibilidade', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_trf6_eleitoral');
    $folha = CertidaoTrf6Documento::deTexto(textoTrf36('Trf6/pje_eleitoral_pf.txt'));
    $bloco = $fonte->normalizar(['data' => [[
        'pje' => ['situacao' => 'negativa', 'numero' => $folha->numero(), 'documento_certidao' => $folha->documento()],
        'eproc' => ['situacao' => 'negativa'], 'documento_consultado' => '52998224725',
    ]]])['certidao_trf6_eleitoral'];

    expect($fonte)->toBeInstanceOf(CertidaoTrf6EleitoralFonte::class)
        ->and($fonte->aceitaPessoa())->toBe(['PF'])
        ->and($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->params(['documento' => '52998224725']))->toBe(['documento' => '52998224725', 'tipo' => 'eleitoral'])
        ->and($folha->negativa())->toBeTrue()
        ->and($folha->sistema())->toBe(CertidaoTrf6Documento::PJE)
        ->and($folha->numero())->toBe('17576103/2026')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('potencial de gerar inelegibilidade');
});

it('TRF3 eleitoral: só CPF, pede ELEITORAL e lê a negativa real de inelegibilidade', function () {
    $fonte = app(FonteRegistry::class)->get('certidao_trf3_eleitoral');
    $doc = CertidaoTrf3Documento::deTexto(textoTrf36('Trf3/eleitoral_negativa_pf.txt'));
    $bloco = $fonte->normalizar(['data' => [[
        'veredito' => $doc->veredito(), 'certidao_codigo' => $doc->numero(),
        'documento_certidao' => $doc->documento(), 'documento_consultado' => '52998224725',
    ]]])['certidao_trf3_eleitoral'];

    expect($fonte)->toBeInstanceOf(CertidaoTrf3EleitoralFonte::class)
        ->and($fonte->aceitaPessoa())->toBe(['PF'])
        ->and($fonte->aplicavelPara(['documento' => '63112970000107']))->toBeFalse()
        ->and($fonte->params(['documento' => '52998224725']))->toBe(['documento' => '52998224725', 'tipo' => 'ELEITORAL'])
        ->and($doc->veredito())->toBe(CertidaoTrf3Documento::NEGATIVA)
        ->and($doc->numero())->toBe('2026/000006733412')
        ->and($doc->documento())->toBe('52998224725')
        ->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('potencial de gerar inelegibilidade');
});
