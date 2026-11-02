<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaApFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazApCertidaoProvider;
use App\Services\Consultas\SefazAp\CertidaoApDocumento;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_ap.base_url', 'http://rpa-ap.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

function textoApMedido(): string
{
    return file_get_contents(base_path('tests/Fixtures/SefazAp/negativa-transcrita.txt'));
}

/** PDF sintético de transporte: não substitui a prova do original da origem. */
function pdfApSintetico(string $texto): string
{
    $texto = str_replace(['\\', '(', ')', "\n"], ['\\\\', '\\(', '\\)', ' '], Str::ascii($texto));
    $stream = "BT /F1 10 Tf 20 750 Td ({$texto}) Tj ET";
    $objetos = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream"];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objetos as $i => $objeto) {
        $offsets[] = strlen($pdf);
        $pdf .= ($i + 1)." 0 obj\n{$objeto}\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
}

function respostaApRpa(string $pdf): array
{
    return ['estado' => 'SUCESSO', 'origem_http' => 200, 'submissoes' => 1,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('lê o PDF original real autorizado e preserva seu hash no envelope e comprovante', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAp/negativa-original.pdf'));
    expect(hash('sha256', $pdf))->toBe('42059036f70f7693041831bf4fbb148b8910e6a68647e680b6ab51bb3a30683a');
    Http::fake(['rpa-ap.test/sefaz-ap/certidao' => Http::response(respostaApRpa($pdf))]);
    $r = app(SefazApCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['certidao_codigo'])->toBe('88DD.278F.93F5.25A6')
        ->and($r->raw['data_emissao'])->toBe('2026-10-31')
        ->and($r->raw['data_validade'])->toBe('2026-12-30')
        ->and($r->raw['observacao_origem'])->toContain('cartão de inscrição')
        ->and(base64_decode($r->raw['certidao_pdf_base64']))->toBe($pdf);
    Http::assertSentCount(1);
});

it('lê somente o contrato negativo medido e calcula validade pelo prazo do documento', function () {
    $dados = CertidaoApDocumento::deTexto(textoApMedido(), '63112970000107');
    expect($dados)->not->toBeNull()
        ->and($dados['certidao_codigo'])->toBe('D401.7147.93D3.FE85')
        ->and($dados['data_emissao'])->toBe('2026-10-31')
        ->and($dados['data_validade'])->toBe('2026-12-30')
        ->and($dados['observacao_origem'])->toContain('licitação');
    $outroPrazo = str_replace('60 (sessenta)', '30 (trinta)', textoApMedido());
    expect(CertidaoApDocumento::deTexto($outroPrazo, '63112970000107')['data_validade'])->toBe('2026-11-30');
});

it('confere PDF real do terceiro autorizado e rejeita sua entrega para outro alvo', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazAp/negativa-brasil-salomao.pdf'));
    expect(hash('sha256', $pdf))->toBe('8bc2395392ff95e3b9e8031a49d88372e1ff995ca781f9a376df1cd34a492bab');
    Http::fake(['rpa-ap.test/sefaz-ap/certidao' => Http::response(respostaApRpa($pdf))]);
    $provider = app(SefazApCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => '44230464000160']);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento'])->toBe('44230464000160')
        ->and($r->raw['certidao_codigo'])->toBe('EF2E.FA5E.9D15.0F61');
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertSentCount(2);
});

it('não transforma restrição, desconhecido, alvo divergente ou datas inválidas em veredito', function () {
    $texto = textoApMedido();
    foreach (['Somente o contribuinte pode acessar', 'Em processamento',
        str_replace('NEGATIVA', 'POSITIVA', $texto), str_replace('31/10/2026', '31/02/2026', $texto),
        str_replace('D401.7147.93D3.FE85', 'CONTROLE DESCONHECIDO', $texto)] as $invalido) {
        expect(CertidaoApDocumento::deTexto($invalido, '63112970000107'))->toBeNull();
    }
    expect(CertidaoApDocumento::deTexto($texto, '19131243000197'))->toBeNull();
});

it('preserva chave preço cota e roteamento por UF com gate fechado e aberto apenas no teste', function () {
    $resolver = app(CaminhoDiretoResolver::class);
    $vendida = new CndEstadualFonte;
    $alvo = ['cnpj' => '63112970000107', 'uf' => 'AP'];
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaApFonte::GATE]);
    $ap = $resolver->efetiva($vendida, $alvo);
    expect($ap)->toBeInstanceOf(CndEstadualDiretaApFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($ap->chave())->toBe('cnd_estadual')->and($ap->custoCreditos())->toBe($vendida->custoCreditos())
        ->and($ap->aceitaPessoa())->toBe(['PJ'])
        ->and($resolver->efetiva($vendida, ['cnpj' => $alvo['cnpj'], 'uf' => 'SP']))->toBeInstanceOf(CndEstadualFonte::class)
        ->and($resolver->efetiva($vendida, ['cpf' => '12345678909', 'uf' => 'AP']))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_ap.base_url', '');
    expect($resolver->efetiva($vendida, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    Http::assertNothingSent();
});

it('integra RPA PDF parser e normalização sem chamada paga', function () {
    $pdf = pdfApSintetico(textoApMedido());
    Http::fake(['rpa-ap.test/sefaz-ap/certidao' => Http::response(respostaApRpa($pdf))]);
    $r = app(SefazApCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)->and($r->billable)->toBeFalse();
    $bloco = (new CndEstadualDiretaApFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Negativa')->and($bloco['uf'])->toBe('AP')
        ->and($bloco['mensagem'])->toContain('licitação')
        ->and($bloco['comprovante_bytes_base64'])->toBe(base64_encode($pdf));
    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => $req->url() === 'http://rpa-ap.test/sefaz-ap/certidao'
        && $req['documento'] === '63112970000107');
});

it('recusa HTML do visualizador hash errado e PDF de outro alvo sem fallback', function () {
    foreach ([respostaApRpa('<html><embed type="application/pdf"></html>'),
        respostaApRpa(pdfApSintetico('Somente o contribuinte pode acessar')),
        array_merge(respostaApRpa(pdfApSintetico(textoApMedido())), ['sha256' => 'hash-invalido']),
        respostaApRpa(pdfApSintetico(str_replace('63.112.970/0001-07', '19.131.243/0001-97', textoApMedido())))] as $resposta) {
        Http::fake(['rpa-ap.test/sefaz-ap/certidao' => Http::response($resposta)]);
        $r = app(SefazApCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($r->status)->toBe('retry')->and($r->raw['situacao'] ?? null)->toBeNull();
        Http::assertSentCount(1);
    }
});

it('sem nó configurado ou com CPF inválido não chama origem RPA ou revenda', function () {
    Http::fake();
    config()->set('rpa.sefaz_ap.base_url', '');
    expect(app(SefazApCertidaoProvider::class)->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    expect(app(SefazApCertidaoProvider::class)->consultar('', ['tipo' => 'cpf', 'documento' => '12345678909'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('job não repete emissão AP nem cria pendência após falha ou timeout ambíguo', function (bool $timeout) {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaApFonte::GATE]);
    config()->set('consultas.retry.auto.cooldown_segundos', 0);
    $pedidos = 0;
    Http::fake(['rpa-ap.test/sefaz-ap/certidao' => function () use (&$pedidos, $timeout) {
        $pedidos++;
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida após pedido');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'DOCUMENTO_NAO_CAPTURADO']);
    }]);
    [$loteId, $participanteId, $userId] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(
        loteId: $loteId, alvoTipo: 'participante', alvoId: $participanteId, userId: $userId,
        tabId: 'tab-test', consultasIncluidas: ['cnd_estadual'],
        alvo: ['cnpj' => '63112970000107', 'documento' => '63112970000107', 'uf' => 'AP'],
        etapas: ['Preparando consulta', 'Certidão estadual'],
    );
    expect($pedidos)->toBe(1)
        ->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
    if (! $timeout) {
        Http::assertSentCount(1);
    }
    $dados = (array) \App\Models\ConsultaResultado::where('consulta_lote_id', $loteId)->firstOrFail()->resultado_dados;
    expect($dados['_fontes_erro']['cnd_estadual'] ?? null)->not->toBeNull();
})->with(['falha AP' => false, 'timeout AP' => true]);
