<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPeFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazPeCertidaoProvider;
use App\Services\Consultas\SefazPe\CertidaoPeDocumento;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_pe.base_url', 'http://rpa-pe.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

function textoPeReal(): string
{
    return file_get_contents(base_path('tests/Fixtures/SefazPe/negativa-original.txt'));
}

function pdfPeReal(): string
{
    return file_get_contents(base_path('tests/Fixtures/SefazPe/negativa-original.pdf'));
}

function envelopePe(string $pdf): array
{
    return ['estado' => 'SUCESSO', 'origem_respondeu' => true, 'cliques_pesquisar' => 1,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('também lê a extração com layout sem deduzir validade ou ampliar abrangência', function () {
    $dados = CertidaoPeDocumento::deTexto(textoPeReal(), '63112970000107');
    expect($dados)->not->toBeNull()
        ->and($dados['data_emissao'])->toBe('2026-11-01')
        ->and($dados['data_validade'])->toBe('2027-01-29')
        ->and($dados['invalida_licitacao'])->toBeTrue();
});

it('não normaliza desfechos PE ainda não medidos como certidão homologada', function () {
    $fonte = new CndEstadualDiretaPeFonte;
    foreach ([[], ['situacao' => 'POSITIVA'], ['situacao' => 'DESCONHECIDA'],
        ['restrita_contribuinte' => true]] as $raw) {
        expect($fonte->normalizar($raw))->toBe([]);
    }
});

it('confere número alvo e datas do original sem ampliar escopo para regularidade fiscal', function () {
    $pdf = pdfPeReal();
    expect(hash('sha256', $pdf))->toBe('2a9477330d9e9dbef32a597127e94ea9830c8d69821cb3bf20bc3542ceb34228');
    Http::fake(['rpa-pe.test/sefaz-pe/certidao' => Http::response(envelopePe($pdf))]);
    $r = app(SefazPeCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->raw['certidao_codigo'])->toBe('2026.000021511881-06')
        ->and($r->raw['data_emissao'])->toBe('2026-11-01')
        ->and($r->raw['data_validade'])->toBe('2027-01-29')
        ->and($r->raw['escopo'])->toBe('divida_ativa')
        ->and($r->raw['invalida_licitacao'])->toBeTrue()
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toBe($pdf);
    $bloco = (new CndEstadualDiretaPeFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['mensagem'])->toContain('Dívida Ativa')->toContain('Inválida para Licitação Pública')
        ->not->toContain('nada consta na Receita Estadual')
        ->and($bloco['invalida_licitacao'])->toBeTrue()
        ->and($bloco['status'])->toBe('Negativa')->and($bloco['uf'])->toBe('PE')
        ->and($bloco['comprovante_sha256'])->toBe(hash('sha256', $pdf));
    Http::assertSentCount(1);
});

it('não transforma GCC positiva alvo diverso ou ressalva/datas ausentes em negativa', function () {
    $t = textoPeReal();
    foreach ([str_replace('NEGATIVA', 'POSITIVA', $t),
        str_replace('CERTIDÃO NEGATIVA DE DÉBITOS FISCAIS', 'CERTIDÃO DE REGULARIDADE FISCAL', $t),
        str_replace('63.112.970/0001-07', '19.131.243/0001-97', $t),
        str_replace('01/11/2026', '31/02/2026', $t),
        str_replace('29/01/2027', '01/01/2020', $t),
        str_replace('Inválida para Licitação Pública', 'Ressalva removida', $t),
        str_replace('não possui débitos', 'possui débitos', $t),
        'Em processamento', 'Somente o contribuinte pode acessar'] as $invalido) {
        expect(CertidaoPeDocumento::deTexto($invalido, '63112970000107'))->toBeNull();
    }
});

it('recusa HTML hash divergente e PDF de outro órgão sem fallback pago', function () {
    $ap = file_get_contents(base_path('tests/Fixtures/SefazAp/negativa-original.pdf'));
    foreach ([envelopePe('<html>Erro403</html>'), envelopePe($ap),
        [...envelopePe(pdfPeReal()), 'sha256' => 'hash-invalido']] as $rpa) {
        Http::fake(['rpa-pe.test/sefaz-pe/certidao' => Http::response($rpa)]);
        $r = app(SefazPeCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($r->status)->toBe('retry')->and($r->raw['situacao'] ?? null)->toBeNull();
        Http::assertSentCount(1);
    }
});

it('preserva chave preço e seleção PE apenas com gate e serviço configurados no teste', function () {
    $vendida = new CndEstadualFonte;
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'PE', 'cnpj' => '63112970000107'];
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaPeFonte::GATE]);
    $pe = $resolver->efetiva($vendida, $alvo);
    expect($pe)->toBeInstanceOf(CndEstadualDiretaPeFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($pe->chave())->toBe('cnd_estadual')->and($pe->custoCreditos())->toBe($vendida->custoCreditos())
        ->and($pe->aceitaPessoa())->toBe(['PJ'])
        ->and($resolver->efetiva($vendida, ['uf' => 'SP', 'cnpj' => $alvo['cnpj']]))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_pe.base_url', '');
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    Http::assertNothingSent();
});

it('sem serviço ou para alvo não homologado não consulta origem nem revenda', function () {
    Http::fake();
    config()->set('rpa.sefaz_pe.base_url', '');
    expect(app(SefazPeCertidaoProvider::class)->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    foreach (['19131243000197', '12345678909', 'AA112970000107'] as $doc) {
        expect(app(SefazPeCertidaoProvider::class)->consultar('', ['documento' => $doc])->status)->toBe('fatal');
    }
    Http::assertNothingSent();
});

it('job PE não reenvia após falha ambígua nem abre pendência automática', function (bool $timeout) {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaPeFonte::GATE]);
    config()->set('consultas.retry.auto.cooldown_segundos', 0);
    $pedidos = 0;
    Http::fake(['rpa-pe.test/sefaz-pe/certidao' => function () use (&$pedidos, $timeout) {
        $pedidos++;
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida após pedido');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO']);
    }]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'uf' => 'PE'],
        etapas: ['Preparando consulta', 'Certidão estadual'],
    );
    expect($pedidos)->toBe(1)
        ->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados;
    expect($dados['_fontes_erro']['cnd_estadual'] ?? null)->not->toBeNull();
})->with(['falha' => false, 'timeout' => true]);

it('aceita o segundo alvo autorizado no transporte sem reaproveitar PDF de outro CNPJ', function () {
    Http::fake(['rpa-pe.test/sefaz-pe/certidao' => Http::response(envelopePe(pdfPeReal()))]);
    expect(app(SefazPeCertidaoProvider::class)->consultar('', ['documento' => '44230464000160'])->status)->toBe('retry');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['documento'] === '44230464000160'
        && \Illuminate\Support\Str::isUuid($r['pedido_id']));
});

it('confere o original do terceiro autorizado sem ampliar escopo ou entregar para o próprio', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazPe/negativa-brasil-salomao.pdf'));
    expect(hash('sha256', $pdf))->toBe('2899b74aaae63ebc8c2b05e681739f937dbb989429ca3f17fe2b15042d398c43');
    Http::fake(['rpa-pe.test/sefaz-pe/certidao' => Http::response(envelopePe($pdf))]);
    $provider = app(SefazPeCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => '44230464000160']);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento'])->toBe('44230464000160')
        ->and($r->raw['certidao_codigo'])->toBe('2026.000021516297-65')
        ->and($r->raw['escopo'])->toBe('divida_ativa')->and($r->raw['invalida_licitacao'])->toBeTrue()
        ->and($r->raw['data_validade'])->toBe('2027-01-30');
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertSentCount(2);
});
