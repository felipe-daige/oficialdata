<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\PrefeituraSp\CertidaoImovelSpDocumento;
use App\Services\Consultas\Providers\SpCertidaoImovelProvider;
use App\Services\Rpa\RpaClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Certidão de IPTU de SP pela rota do robô (aba viva entre captchas). Medido em 27/11/2026 com
 * emissão real (nº 0002665489-2026): captcha do formulário de 4 caracteres, desafio da F5 de 6, e o
 * PDF por download. A fixture é o `pdftotext -layout` daquele PDF.
 */
beforeEach(function () {
    RateLimiter::clear('sp-iptu-certidao');
    Cache::lock('sp-iptu-certidao-emissao')->forceRelease();
    config()->set('rpa.sp_iptu', ['timeout' => 150, 'tentativas_form' => 3, 'tentativas_f5' => 3, 'max_por_hora' => 20, 'prazo_total' => 420, 'espera_vez' => 0]);
});

afterEach(function () {
    Carbon::setTestNow();
});

function spTexto(): string
{
    return file_get_contents(base_path('tests/Fixtures/PrefeituraImovel/sp_certidao.txt'));
}

function spPendente(string $tipo): array
{
    return ['estado' => 'CAPTCHA_PENDENTE', 'sessao' => 's1', 'tipo' => $tipo, 'imagemBase64' => base64_encode('img-'.$tipo), 'tamanhoEsperado' => $tipo === 'f5' ? 6 : 4];
}

function spSucesso(?string $texto = null): array
{
    return ['estado' => 'SUCESSO', 'pdfBase64' => base64_encode('%PDF-1.4 certidao'), 'texto' => $texto ?? spTexto()];
}

/**
 * Robô falso: a 1ª resposta vem de `spIptuCertidao`, as seguintes de `spIptuResponder`, na ordem.
 *
 * @param  list<array<string, mixed>>  $respostas
 */
function spRobo(array $respostas, ?array &$chamadas = null, int $segundosPorResposta = 0): RpaClient
{
    $chamadas = [];

    return new class($respostas, $chamadas, $segundosPorResposta) extends RpaClient
    {
        private mixed $chamadas;

        public function __construct(private array $respostas, array &$chamadas, private int $segundosPorResposta)
        {
            $this->chamadas = &$chamadas;
        }

        public function spIptuEncerrar(string $sessao): array
        {
            $this->chamadas[] = ['encerrar', $sessao];

            return ['estado' => 'VAZIO'];
        }

        public function spIptuCertidao(string $sql): array
        {
            $this->chamadas[] = ['abrir', $sql];

            return array_shift($this->respostas) ?? ['estado' => 'FALHA', 'codigo' => 'SEM_RESPOSTA'];
        }

        public function spIptuResponder(string $sessao, string $resposta): array
        {
            $this->chamadas[] = ['responder', $resposta];

            if ($this->segundosPorResposta > 0) {
                Carbon::setTestNow(now()->addSeconds($this->segundosPorResposta));
            }

            return array_shift($this->respostas) ?? ['estado' => 'FALHA', 'codigo' => 'SEM_RESPOSTA'];
        }
    };
}

/** @param list<?string> $leituras */
function spSolver(array $leituras, ?array &$opcoes = null): TwoCaptcha
{
    $opcoes = [];

    return new class($leituras, $opcoes) extends TwoCaptcha
    {
        private mixed $opcoes;

        public function __construct(private array $leituras, array &$opcoes)
        {
            $this->opcoes = &$opcoes;
        }

        public function resolverImagem(string $base64, array $opcoes = []): ?string
        {
            $this->opcoes[] = $opcoes;

            return array_shift($this->leituras);
        }
    };
}

function spParams(): array
{
    return ['inscricao' => '00107103931', 'inscricao_informada' => '001.071.0393-1', 'municipio' => 'São Paulo', 'uf' => 'SP', 'sistema' => 'sp_certidao_anonima'];
}

it('form, F5 e PDF: entrega Negativa', function () {
    $robo = spRobo([spPendente('form'), spPendente('f5'), spSucesso()], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['t3ym', '5uebem'], $opcoes));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->price)->toBe(0.0)
        ->and($resposta->raw['emitida'])->toBeTrue()
        ->and($resposta->raw['status'])->toBe('Negativa')
        ->and($resposta->raw['numero_certidao'])->toBe('0002665489-2026')
        ->and($resposta->raw['codigo_autenticidade'])->toBe('1D47EF2D')
        ->and($resposta->raw['emissao_data'])->toBe('27/11/2026')
        ->and($resposta->raw['data_validade'])->toBe('26/05/2027')
        ->and($resposta->raw['inscricao'])->toBe('001.071.0393-1')
        ->and(base64_decode($resposta->raw['certidao_pdf_base64']))->toStartWith('%PDF')
        ->and($chamadas)->toBe([['abrir', '00107103931'], ['responder', 't3ym'], ['responder', '5uebem']])
        ->and($opcoes)->toBe([
            ['case' => true, 'min' => 4, 'max' => 4],
            ['case' => true, 'min' => 6, 'max' => 6],
        ]);
});

it('PDF de outro SQL não é entregue', function () {
    $texto = str_replace('001.071.0393-1', '999.999.9999-9', spTexto());
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), spSucesso($texto)]), spSolver(['abcd']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($resposta->billable)->toBeFalse()
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');
});

it('arquivo que não é PDF não é entregue', function () {
    $sucesso = ['estado' => 'SUCESSO', 'pdfBase64' => base64_encode('<html>erro</html>'), 'texto' => spTexto()];
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), $sucesso]), spSolver(['abcd']));

    expect($provider->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry');
});

it('situação que não é REGULAR fica indeterminada', function () {
    $texto = str_replace("é:\nREGULAR.", "é:\nIRREGULAR.", spTexto());
    $provider = new SpCertidaoImovelProvider(spRobo([spPendente('form'), spSucesso($texto)]), spSolver(['abcd']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['status'])->toBeNull();
});

it('leitura do solver de tamanho errado não é enviada', function () {
    $robo = spRobo([spPendente('form')], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['abc']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe([['abrir', '00107103931'], ['encerrar', 's1']]);
});

it('solver sem leitura é retry sem responder', function () {
    $robo = spRobo([spPendente('form')], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver([null]));

    expect($provider->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry')
        ->and($chamadas)->toBe([['abrir', '00107103931'], ['encerrar', 's1']]);
});

it('teto de captchas do formulário', function () {
    $robo = spRobo(array_fill(0, 6, spPendente('form')), $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(array_fill(0, 6, 'abcd')));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($chamadas)->where(0, 'responder')->count())->toBe(3)
        ->and(end($chamadas))->toBe(['encerrar', 's1']);
});

it('teto de desafios da F5', function () {
    $robo = spRobo([spPendente('form'), ...array_fill(0, 6, spPendente('f5'))], $chamadas);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['abcd', ...array_fill(0, 6, 'abcdef')]));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($chamadas)->where(0, 'responder')->count())->toBe(4);
});

it('sessão vencida ou robô fora do ar é retry', function () {
    $vencida = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA']]), spSolver(['abcd']));
    $foraDoAr = new SpCertidaoImovelProvider(spRobo([['estado' => 'FALHA', 'codigo' => 'RPA_INALCANCAVEL']]), spSolver([]));

    expect($vencida->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry')
        ->and($foraDoAr->consultar('sp/certidao-imovel', spParams())->status)->toBe('retry');
});

it('diálogo da prefeitura: inscrição desconhecida é não encontrada, o resto é retry', function () {
    $naoAchou = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'VAZIO', 'mensagem' => 'Contribuinte não encontrado']]), spSolver(['abcd']));
    $outro = new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'VAZIO', 'mensagem' => 'Erro qualquer']]), spSolver(['abcd']));

    $a = $naoAchou->consultar('sp/certidao-imovel', spParams());
    $b = $outro->consultar('sp/certidao-imovel', spParams());

    expect($a->status)->toBe('nao_encontrado')
        ->and($a->raw['mensagem'])->toContain('não encontrado')
        ->and($b->status)->toBe('retry')
        ->and($b->origemRespondeu)->toBeTrue()
        ->and($b->semRetentativa)->toBeTrue()
        ->and($b->mensagem)->toContain('Erro qualquer')
        ->and($b->mensagem)->not->toContain('—');
});

it('SQL inexistente e SQL mal digitado (medidos em 28/11/2026) são não encontrados', function () {
    $mensagens = [
        'SQL informado não existe na Base. Informe um SQL válido',
        "Existem inconsistências no formulário. Favor verifique.\n\nDocumento. Setor Quadra Lote informado incorretamente\n",
    ];

    foreach ($mensagens as $mensagem) {
        $resposta = (new SpCertidaoImovelProvider(spRobo([spPendente('form'), ['estado' => 'VAZIO', 'mensagem' => $mensagem]]), spSolver(['abcd'])))
            ->consultar('sp/certidao-imovel', spParams());

        expect($resposta->status)->toBe('nao_encontrado')
            ->and($resposta->origemRespondeu)->toBeTrue()
            ->and($resposta->raw['inscricao'])->toBe('001.071.0393-1');
    }
});

it('recusa por débito (SP não emite positiva) é resposta: Positiva sem documento', function () {
    $frase = 'Não foi possivel emitir a certidão para SQL informado. O débito pode estar no SQL informado ou no SQL ascendente.';
    $resposta = (new SpCertidaoImovelProvider(
        spRobo([spPendente('form'), spPendente('f5'), ['estado' => 'VAZIO', 'mensagem' => $frase, 'motivo' => 'DEBITO']]),
        spSolver(['abcd', 'abcdef']),
    ))->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->origemRespondeu)->toBeTrue()
        ->and($resposta->raw['emitida'])->toBeFalse()
        ->and($resposta->raw['status'])->toBe('Positiva')
        ->and($resposta->raw['mensagem'])->toBe($frase)
        ->and($resposta->raw)->not->toHaveKey('certidao_pdf_base64');

    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte)->normalizar($resposta->raw)['cnd_imovel_municipal'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['mensagem'])->toContain('recusou a certidão negativa do imóvel por débito na Prefeitura de São Paulo')
        ->and($bloco['mensagem'])->toContain('SQL ascendente');
});

it('teto por hora não chama o robô', function () {
    for ($i = 0; $i < 20; $i++) {
        RateLimiter::hit('sp-iptu-certidao', 3600);
    }

    $robo = spRobo([spPendente('form')], $chamadas);
    $resposta = (new SpCertidaoImovelProvider($robo, spSolver(['abcd'])))->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe([]);
});

it('CertidaoImovelSpDocumento lê os campos', function () {
    $doc = CertidaoImovelSpDocumento::deTexto(spTexto());

    expect($doc->numero())->toBe('0002665489-2026')
        ->and($doc->sql())->toBe('00107103931')
        ->and($doc->emissao())->toBe('27/11/2026')
        ->and($doc->validade())->toBe('26/05/2027')
        ->and($doc->codigoAutenticidade())->toBe('1D47EF2D')
        ->and($doc->situacao())->toBe('REGULAR');
});

it('outra emissão de SP em andamento: espera a vez e desiste sem chamar o robô', function () {
    $trava = Cache::lock('sp-iptu-certidao-emissao', 60);
    $trava->get();

    $robo = spRobo([spPendente('form')], $chamadas);
    $resposta = (new SpCertidaoImovelProvider($robo, spSolver(['abcd'])))->consultar('sp/certidao-imovel', spParams());

    $trava->release();

    expect($resposta->status)->toBe('retry')
        ->and($chamadas)->toBe([]);
});

it('prazo total vencido encerra a sessão e devolve retry', function () {
    Carbon::setTestNow(Carbon::parse('2026-11-27 10:00'));
    $robo = spRobo([spPendente('form'), spPendente('f5'), spPendente('f5'), spPendente('f5')], $chamadas, 200);
    $provider = new SpCertidaoImovelProvider($robo, spSolver(['abcd', 'abcdef', 'abcdef', 'abcdef']));

    $resposta = $provider->consultar('sp/certidao-imovel', spParams());

    expect($resposta->status)->toBe('retry')
        ->and(collect($chamadas)->where(0, 'responder')->count())->toBe(3)
        ->and(end($chamadas))->toBe(['encerrar', 's1']);
});

it('o pedido ao robô leva o prazo, e o encerrar vai à rota própria', function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.token', 'token-de-teste');
    Carbon::setTestNow(Carbon::parse('2026-11-27 10:00:00'));
    Http::fake(['*' => Http::response(['estado' => 'VAZIO'])]);

    $rpa = new RpaClient;
    $rpa->spIptuCertidao('00107103931');
    $rpa->spIptuEncerrar('s1');

    $agoraMs = Carbon::parse('2026-11-27 10:00:00')->getTimestampMs();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sp-iptu/certidao')
        && $r['sql'] === '00107103931'
        && $r['prazo'] === $agoraMs + 145000);
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sp-iptu/certidao/encerrar') && $r['sessao'] === 's1');
});

/*
 * Nó próprio (29/11/2026): o robô de SP não mora no `rpa-1` (recriar aquele contêiner derruba os
 * Chromes gov.br), e a aba de cada emissão vive no nó que a abriu, então o captcha e o encerrar
 * precisam ir ao MESMO lugar que a certidão.
 */
it('o robô de SP mora no nó próprio: certidão, captcha e encerrar vão ao rpa-sp-iptu', function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.sp_iptu.base_url', 'http://rpa-sp-iptu:3000');
    config()->set('rpa.token', 'token-de-teste');
    Http::fake(['*' => Http::response(['estado' => 'VAZIO'])]);

    $rpa = new RpaClient;
    $rpa->spIptuCertidao('00107103931');
    $rpa->spIptuResponder('s1', 'abcd');
    $rpa->spIptuEncerrar('s1');

    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $r) => ! str_starts_with($r->url(), 'http://rpa-sp-iptu:3000/sp-iptu/'));
});

it('sem nó próprio configurado, SP segue no rpa base', function () {
    config()->set('rpa.base_url', 'http://rpa:3000');
    config()->set('rpa.sp_iptu.base_url', '');
    config()->set('rpa.token', 'token-de-teste');
    Http::fake(['*' => Http::response(['estado' => 'VAZIO'])]);

    (new RpaClient)->spIptuCertidao('00107103931');

    Http::assertSent(fn (Request $r) => $r->url() === 'http://rpa:3000/sp-iptu/certidao');
});

it('confere o titular e só libera a CTM identificada', function ($doc, $texto, $esperado) {
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('spCertidaoMobiliaria')->once()->with($doc)->andReturn(spSucesso($texto));
    $provider = new App\Services\Consultas\Providers\SpCertidaoMobiliariaProvider($rpa);
    app()->instance($provider::class, $provider);
    $rota = app(App\Services\Consultas\ProviderResolver::class)->resolver('prefeitura_municipal');
    $r = $rota->consultar('sp/ctm', ['sistema' => 'sp_certidao_anonima', 'documento' => $doc]);
    expect($r->raw['status'] ?? $r->status)->toBe($esperado)
        ->and(isset($r->raw['certidao_pdf_base64']))->toBe($esperado !== 'retry')
        ->and(RateLimiter::attempts('sp-iptu-certidao'))->toBe(1);
})->with([
    ['12345678000190', "CPF/CNPJ Raiz: 12.345.678/\naté a presente data é:\nREGULAR.", 'Negativa'],
    ['12345678901', "CPF/CNPJ: 123.456.789-01\naté a presente data é:\nIRREGULAR.", 'INDETERMINADO'],
    ['12345678901', 'CPF/CNPJ: 123.456.789-02', 'retry'],
    ['12345678000190', 'CPF/CNPJ Raiz: 99.345.678/', 'retry'],
    ['12345678000190', 'CPF/CNPJ Raiz: 12345678901', 'retry'],
    ['12345678000190', "CPF/CNPJ Raiz: 12.345.678/0002-00\naté a presente data é: REGULAR.", 'Negativa'],
    ['12345678000190', "CPF/CNPJ Raiz: 12.345.678/\nCPF/CNPJ Raiz: 12.345.678/", 'retry'],
    ['12345678000190', 'REGULAR.', 'retry'],
]);

it('lê campos e preserva o complemento da CTM normalizada', function ($complemento, $status) {
    $texto = <<<TXT
    Certidão Número:             1234567 - 2026
    CPF/CNPJ Raiz:              12.345.678/
    Contribuinte:               EMPRESA EXEMPLO S.A.
    Liberação:                  21/07/2026
    Validade:                   17/01/2027
    abrangidos por esta certidão, até a presente data é:
    REGULAR. {$complemento}
    Código de Autenticidade: A1B2C3D4
    TXT;
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('spCertidaoMobiliaria')->once()->andReturn(spSucesso($texto));
    $r = (new App\Services\Consultas\Providers\SpCertidaoMobiliariaProvider($rpa))->consultar('sp/ctm', ['documento' => '12345678000190']);
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte)->normalizar($r->raw)['cnd_municipal_direta'];
    expect($bloco)->toMatchArray([
        'certidao_codigo' => '1234567 - 2026',
        'chave_autenticidade' => 'A1B2C3D4',
        'contribuinte' => 'EMPRESA EXEMPLO S.A.',
        'emissao_data' => '21/07/2026',
        'data_validade' => '17/01/2027',
        'status' => $status,
    ])->toHaveKey('comprovante_bytes_base64');
    if ($complemento !== '') {
        expect($bloco['mensagem'])->toContain(str_replace("\n", ' ', $complemento));
    }
})->with([
    ['', 'Negativa'],
    ["Certidão positiva com efeitos de negativa\nemitida nos termos do artigo 151...", 'Positiva com efeito de negativa'],
    ['Certificamos que o contribuinte possui créditos tributários que não constituem óbice para a certidão positiva com efeitos de negativa*******', 'Positiva com efeito de negativa'],
    ['CERTIFICAMOS QUE CONSTAM AUTOS DE INFRAÇÃO INSCRITOS EM DÍVIDA ATIVA QUE NÃO CONSTITUEM ÓBICE PARA A EXPEDIÇÃO DA CPD-EN...', 'Positiva com efeito de negativa'],
    ['Outro complemento.', 'INDETERMINADO'],
]);

it('o rodapé da portaria logo após o REGULAR não vira complemento da CTM', function ($complemento, $status, $mensagem) {
    $texto = <<<TXT
    Certidão Número:             1234567 - 2026
    CPF/CNPJ Raiz:              12.345.678/
    Contribuinte:               EMPRESA EXEMPLO S.A.
    Liberação:                  21/07/2026
    Validade:                   17/01/2027
    abrangidos por esta certidão, até a presente data é:
    REGULAR.{$complemento}

     Certidão expedida com base na Portaria Conjunta SF/PGM nº 4, de 12 de abril de 2017, Instrução Normativa SF/SUREM nº 3, de 6 de abril de 2015,
     Decreto 50.691, de 29 de junho de 2009.
     Certidão emitida às 01:01:19 horas do dia 16/09/2026 (hora e data de Brasília).
     Código de Autenticidade: A1B2C3D4
    TXT;
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('spCertidaoMobiliaria')->once()->andReturn(spSucesso($texto));
    $r = (new App\Services\Consultas\Providers\SpCertidaoMobiliariaProvider($rpa))->consultar('sp/ctm', ['documento' => '12345678000190']);
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte)->normalizar($r->raw)['cnd_municipal_direta'];

    expect($r->raw['status'])->toBe($status)
        ->and($r->raw['mensagem'])->toBe($mensagem)
        ->and($bloco['status'])->toBe($status)
        ->and($bloco['chave_autenticidade'])->toBe('A1B2C3D4')
        ->and((string) $bloco['mensagem'])->not->toContain('Certidão expedida')
        ->and((string) $bloco['mensagem'])->not->toContain('Certidão emitida às');
    if ($mensagem !== null) {
        expect($bloco['mensagem'])->toEndWith('25/10/1966.');
    }
})->with([
    'regular limpa' => ['', 'Negativa', null],
    'efeito de negativa' => [
        ' Certidão positiva com efeitos de negativa emitida nos termos do artigo 151, da lei 5.172 de 25/10/1966.',
        'Positiva com efeito de negativa',
        'Certidão positiva com efeitos de negativa emitida nos termos do artigo 151, da lei 5.172 de 25/10/1966.',
    ],
]);

it('encerra a recusa da CTM sem repetir a emissão', function ($ccm, $debitos, $status) {
    $rpa = Mockery::mock(RpaClient::class);
    $contagens = ['ccm_pendentes' => $ccm, 'debitos_pendentes' => $debitos];
    $mensagem = 'Não foi possivel emitir a certidão para o CNPJ informado.';
    $rpa->shouldReceive('spCertidaoMobiliaria')->once()->andReturn([
        'estado' => 'VAZIO', 'motivo' => 'RECUSA_CTM', 'mensagem' => $mensagem, 'contagens' => $contagens,
    ]);
    $r = (new App\Services\Consultas\Providers\SpCertidaoMobiliariaProvider($rpa))->consultar('sp/ctm', ['documento' => '12345678000190']);
    expect($r->status)->toBe('sucesso');
    $bloco = (new App\Services\Consultas\Fontes\Advocacia\CndMunicipalDiretaFonte)->normalizar($r->raw)['cnd_municipal_direta'];
    expect($bloco)->toMatchArray(['status' => $status, 'emitida' => false, 'mensagem' => $mensagem, 'contagens' => $contagens])
        ->not->toHaveKey('comprovante_bytes_base64');
})->with([[1, 0, 'Positiva'], [0, 2, 'Positiva'], [0, 0, 'INDETERMINADO']]);

it('não presume débito nem regularidade sem emissão da CTM', function ($mensagem, $esperado) {
    $rpa = Mockery::mock(RpaClient::class);
    $rpa->shouldReceive('spCertidaoMobiliaria')->andReturn(['estado' => 'VAZIO', 'mensagem' => $mensagem, 'motivo' => 'DEBITO']);
    $r = (new App\Services\Consultas\Providers\SpCertidaoMobiliariaProvider($rpa))->consultar('sp/ctm', ['documento' => '12345678901']);
    expect($r->raw['status'] ?? $r->status)->toBe($esperado);
})->with([
    ['Solicitação de análise de débitos aberta', 'INDETERMINADO'],
    ['Sem cadastro', 'nao_encontrado'],
    ['Outra tela', 'retry'],
]);
