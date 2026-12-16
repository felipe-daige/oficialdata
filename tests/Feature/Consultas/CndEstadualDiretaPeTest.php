<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\ConsultaPendencia;
use App\Models\ConsultaResultado;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazPeCertidaoProvider;
use App\Services\Consultas\SefazPe\CertidaoPeDocumento;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

const CNPJ_PE = '63112970000107';
const CPF_PE_FIXTURE = '12345678909';

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'rpa.token' => 'teste',
        'rpa.sefaz_pe.base_url' => 'http://rpa-pe.test:3033',
        'advocacia.fontes_publicas_liberadas' => [],
        'consultas.infosimples_ativo' => true,
        'consultas.infosimples_token' => 'somente-teste',
    ]);
});

function textoRegularidadePe(string $situacao, string $licitacao = 'VÁLIDA PARA LICITAÇÃO PÚBLICA'): string
{
    return "CERTIDÃO DE REGULARIDADE FISCAL\nCPF/CNPJ: 63.112.970/0001-07\nNÚMERO: 2026.000000000001-20\n"
        ."DATA DE EMISSÃO: 15/12/2026\nVÁLIDA ATÉ: 15/03/2027\nSITUAÇÃO FISCAL: {$situacao}\n{$licitacao}";
}

function envelopeRegularidadePe(string $pdf): array
{
    return [
        'estado' => 'SUCESSO',
        'formato_original' => 'PDF',
        'pdf_tipo' => 'ORIGINAL',
        'pdf_base64' => base64_encode($pdf),
        'sha256' => hash('sha256', $pdf),
        'situacao' => 'NEGATIVA',
        'protocolo' => 'PE-TESTE-123',
        'irregularidades' => [],
    ];
}

it('lê a situação e a declaração de licitação de textos fictícios de regularidade fiscal', function (string $literal, string $situacao) {
    $texto = textoRegularidadePe($literal);

    expect(CertidaoPeDocumento::deTexto($texto, CNPJ_PE))->toMatchArray([
        'situacao' => $situacao,
        'identidade_pdf_conferida' => true,
        'data_emissao' => '2026-12-15',
        'data_validade' => '2027-03-15',
        'validade_calculada' => false,
        'valida_licitacao' => true,
        'invalida_licitacao' => false,
    ]);
})->with([
    'negativa' => ['NEGATIVA', 'NEGATIVA'],
    'positiva' => ['POSITIVA', 'POSITIVA'],
    'positiva com efeito' => ['POSITIVA COM EFEITO DE NEGATIVA', 'POSITIVA COM EFEITOS DE NEGATIVA'],
]);

it('reconhece o CPF fictício, recusa dívida ativa legada e preserva datas ou licitação desconhecidas', function () {
    $texto = str_replace('CPF/CNPJ: 63.112.970/0001-07', 'CPF: 123.456.789-09',
        textoRegularidadePe('POSITIVA', 'INVÁLIDA PARA LICITAÇÃO PÚBLICA'));
    expect(CertidaoPeDocumento::deTexto($texto, CPF_PE_FIXTURE))->toMatchArray([
        'valida_licitacao' => false,
        'invalida_licitacao' => true,
    ]);
    $texto = str_replace('15/03/2027', '31/02/2027', textoRegularidadePe('NEGATIVA', ''));
    expect(CertidaoPeDocumento::deTexto($texto, CNPJ_PE))->toMatchArray([
        'data_validade' => null,
        'valida_licitacao' => null,
        'invalida_licitacao' => null,
    ])->and(CertidaoPeDocumento::deTexto($texto, CPF_PE_FIXTURE))->toBeNull()
        ->and(CertidaoPeDocumento::deTexto(textoRegularidadePe('DESCONHECIDA'), CNPJ_PE))->toBeNull()
        ->and(CertidaoPeDocumento::deTexto(file_get_contents(base_path('tests/Fixtures/SefazPe/negativa-original.txt')), CNPJ_PE))
        ->toBeNull();
});

it('preserva a ressalva delimitada do formato da CRF e lê a declaração de regularidade', function (string $declaracao) {
    $ressalva = $declaracao.' no que se refere ao fornecimento de mercadorias se o requerente estiver em Pernambuco.';
    $texto = str_replace('SITUAÇÃO FISCAL: NEGATIVA', 'O requerente está em situação REGULAR perante a Fazenda Pública Estadual.',
        textoRegularidadePe('NEGATIVA', $ressalva));
    $dados = CertidaoPeDocumento::deTexto($texto, CNPJ_PE);

    expect($dados)->toMatchArray([
        'situacao' => 'NEGATIVA',
        'valida_licitacao' => null,
        'invalida_licitacao' => null,
        'ressalva_licitacao' => $ressalva,
    ])->and((new CndEstadualDiretaPeFonte)->normalizar($dados)['cnd_estadual']['mensagem'])->toContain($ressalva);
})->with(['Inválida para licitação', 'Válida para licitação']);

it('confere e arquiva os bytes originais no responsável, com protocolo e hash', function () {
    Storage::fake('local');
    $dompdf = new Dompdf;
    $dompdf->loadHtml('<meta charset="utf-8"><pre>'.e(textoRegularidadePe('NEGATIVA')).'</pre>');
    $dompdf->render();
    $pdf = $dompdf->output();
    $envelope = envelopeRegularidadePe($pdf);
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response($envelope)]);
    $pedido = (string) Str::uuid();
    $provider = app(SefazPeCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => CNPJ_PE, 'pedido_id' => $pedido, 'responsavel_api_id' => '1']);
    $bloco = (new CndEstadualDiretaPeFonte)->normalizar($r->raw)['cnd_estadual'];

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($bloco)->toMatchArray([
            'uf' => 'PE',
            'status' => 'Negativa',
            'protocolo' => 'PE-TESTE-123',
            'valida_licitacao' => true,
            'data_validade' => '2027-03-15',
            'comprovante_sha256' => hash('sha256', $pdf),
        ])
        ->and(Storage::disk('local')->get($bloco['comprovante_arquivo']))->toBe($pdf)
        ->and($provider->conferirEntrega($envelope, CPF_PE_FIXTURE, 1)->status)->toBe('fatal')
        ->and($provider->conferirEntrega(array_replace($envelope, ['sha256' => str_repeat('0', 64)]), CNPJ_PE, 1)->status)->toBe('fatal')
        ->and($provider->conferirEntrega(array_replace($envelope, ['situacao' => 'POSITIVA']), CNPJ_PE, 1)->status)->toBe('fatal');
    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req['documento'] === CNPJ_PE && $req['pedido_id'] === $pedido);
});

it('expõe irregularidades sem PDF como desfecho sem veredito e sem cobrança', function () {
    $irregularidades = [['descricao' => 'Pendência fictícia']];
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response([
        'estado' => 'IRREGULARIDADES_SEM_PDF', 'protocolo' => 'PE-TESTE-123', 'irregularidades' => $irregularidades,
    ])]);
    $r = app(SefazPeCertidaoProvider::class)->consultar('', [
        'documento' => CPF_PE_FIXTURE, 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1',
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->origemRespondeu)->toBeTrue()
        ->and($r->raw)->toBe(['desfecho' => 'IRREGULARIDADES_SEM_PDF', 'protocolo' => 'PE-TESTE-123', 'irregularidades' => $irregularidades]);
    Http::assertSent(fn ($req) => $req['documento'] === CPF_PE_FIXTURE);
});

it('usa a revenda com o gate fechado e aceita CNPJ e CPF na fonte própria quando aberta', function () {
    $vendida = new CndEstadualFonte;
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'PE', 'cnpj' => CNPJ_PE];

    $api = $alvo + ['canal' => 'api'];
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class)
        ->and($resolver->efetiva($vendida, $api))->toBeInstanceOf(CndEstadualFonte::class);
    config(['advocacia.fontes_publicas_liberadas' => [CndEstadualDiretaPeFonte::GATE]]);
    $pe = $resolver->efetiva($vendida, $alvo);
    expect($pe)->toBeInstanceOf(CndEstadualDiretaPeFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($pe->chave())->toBe('cnd_estadual')
        ->and($pe->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($resolver->efetiva($vendida, ['uf' => 'PE', 'cpf' => CPF_PE_FIXTURE]))->toBeInstanceOf(CndEstadualDiretaPeFonte::class)
        ->and($resolver->efetiva($vendida, ['uf' => 'PE', 'documento' => 'AB112970000107']))->toBeInstanceOf(CndEstadualFonte::class);
    expect($resolver->efetiva($vendida, $api)->provider())->toBe(SefazPeCertidaoProvider::NOME);
    config(['rpa.sefaz_pe.base_url' => '']);
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class)
        ->and($resolver->efetiva($vendida, $api)->pronta())->toBeFalse();
    Http::assertNothingSent();
});

it('não envia uma intenção inválida e classifica 500 de origem como indisponível', function () {
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'ORIGEM_INDISPONIVEL', 'origem_http' => 200, 'origem_status' => 500,
    ])]);
    $provider = app(SefazPeCertidaoProvider::class);
    expect($provider->consultar('', ['documento' => CNPJ_PE])->status)->toBe('fatal');
    Http::assertNothingSent();

    $r = $provider->consultar('', ['documento' => CNPJ_PE, 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1']);
    expect($r->httpCode)->toBe(503)
        ->and($r->status)->toBe('fatal')
        ->and($r->billable)->toBeFalse()
        ->and($r->raw)->toBe([])
        ->and($r->semRetentativa)->toBeTrue()
        ->and($r->origemRespondeu)->toBeFalse();
    Http::assertSentCount(1);
});

it('não reenvia o job PE nem abre pendência automática após falha', function (bool $timeout) {
    config([
        'advocacia.fontes_publicas_liberadas' => [CndEstadualDiretaPeFonte::GATE],
        'consultas.retry.auto.cooldown_segundos' => 0,
    ]);
    $pedidos = [];
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => function ($request) use (&$pedidos, $timeout) {
        $pedidos[] = $request['pedido_id'];
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida após pedido');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'ORIGEM_INDISPONIVEL']);
    }]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => CNPJ_PE, 'documento' => CNPJ_PE, 'uf' => 'PE'],
        etapas: ['Preparando consulta', 'Certidão estadual'],
    );
    expect($pedidos)->toHaveCount(1)
        ->and(Str::isUuid($pedidos[0]))->toBeTrue()
        ->and(ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    $dados = (array) ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados;
    expect($dados['_fontes_erro']['cnd_estadual'] ?? null)->not->toBeNull();
})->with(['origem indisponível' => false, 'timeout' => true]);

it('conserva a recusa de relogin com SP autenticado como falha sem cobrança ou retentativa', function () {
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'SESSAO_SP_VIVA_PE_SEM_LOGIN', 'custo_estimado_brl' => 0,
    ])]);
    $r = app(SefazPeCertidaoProvider::class)->consultar('', [
        'documento' => CNPJ_PE, 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1',
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->httpCode)->toBe(503)
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.0)
        ->and($r->semRetentativa)->toBeTrue()
        ->and($r->raw)->toBe(['codigo' => 'SESSAO_SP_VIVA_PE_SEM_LOGIN']);
    Http::assertSentCount(1);
});

it('registra no log o código do robô quando o PE não entrega PDF, sem repassar ao cliente', function () {
    Log::spy();
    Http::fake(['http://rpa-pe.test:3033/sefaz-pe/certidao' => Http::response([
        'estado' => 'FALHA', 'codigo' => 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO', 'relogins' => 1, 'custo_estimado_brl' => 0.04,
    ])]);
    $r = app(SefazPeCertidaoProvider::class)->consultar('', [
        'documento' => CNPJ_PE, 'pedido_id' => (string) Str::uuid(), 'responsavel_api_id' => '1',
    ]);

    expect($r->status)->toBe('fatal')
        ->and($r->raw)->toBe([])
        ->and($r->mensagem)->not->toContain('RELOGIN');
    Log::shouldHaveReceived('warning')->once()->with('sefaz_pe.sem_pdf', [
        'estado' => 'FALHA', 'codigo' => 'RELOGIN_PE_SEM_RETORNO_AO_FORMULARIO', 'relogins' => 1, 'custo_estimado_brl' => 0.04,
    ]);
});
