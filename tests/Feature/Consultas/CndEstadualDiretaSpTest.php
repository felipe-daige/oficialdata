<?php

use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte;
use App\Services\Consultas\Fontes\CndEstadualFonte;
use App\Services\Consultas\Providers\SefazSpCertidaoProvider;
use App\Services\Consultas\SefazSp\CertidaoSpDocumento;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    config()->set('rpa.token', 'teste');
    config()->set('rpa.sefaz_sp.base_url', 'http://rpa-sp.test');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    // O aviso único da 1ª CPEN manda WhatsApp; só o teste dele o rearma.
    \Illuminate\Support\Facades\Cache::put('aviso:sefaz-sp:cpen-primeira', true);
});

function contextoSpReal(): array
{
    return ['documento_base_origem' => '63112970', 'data_emissao_origem' => '02/11/2026 01:24:10'];
}

function envelopeSpReal(): array
{
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.pdf'));

    return contextoSpReal() + ['estado' => 'SUCESSO', 'origem_respondeu' => true,
        'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)];
}

it('confere o PDF real com a data do link da origem sem interpretar fevereiro', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    $r = CertidaoSpDocumento::deTexto($texto, '63112970000107', contextoSpReal());
    expect($r)->not->toBeNull()->and($r['certidao_codigo'])->toBe('8843B540B02C7')
        ->and($r['data_emissao'])->toBe('2026-11-02')->and($r['data_validade'])->toBe('2027-01-31')
        ->and($r['data_emissao_pdf_original'])->toBe('11/02/2026 01:24:10')
        ->and($r['data_emissao_origem_original'])->toBe('02/11/2026 01:24:10')
        ->and($r['data_conferida_com_origem'])->toBeTrue()
        ->and($r['abrange_matriz_filiais'])->toBeTrue();
});

it('sem contexto pareado nunca deduz formato ou validade do original', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    foreach ([[], ['documento_base_origem' => '63112970'],
        [...contextoSpReal(), 'documento_base_origem' => '19131243'],
        [...contextoSpReal(), 'data_emissao_origem' => '12/02/2026 01:24:10'],
        [...contextoSpReal(), 'data_emissao_origem' => '31/02/2026 01:24:10'],
        [...contextoSpReal(), 'data_emissao_origem' => '02/11/2026 01:24:11']] as $contexto) {
        expect(CertidaoSpDocumento::deTexto($texto, '63112970000107', $contexto))->toBeNull();
    }
});

it('recusa positiva outro alvo escopo incompleto e prazo ou data modificados', function () {
    $t = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-original.txt'));
    foreach ([str_replace('CERTIDÃO NEGATIVA', 'CERTIDÃO POSITIVA', $t),
        str_replace('63.112.970', '19.131.243', $t), str_replace('(PGE)', '(OUTRO)', $t),
        str_replace('90 dias', '180 dias', $t), str_replace('11/02/2026', '11/03/2026', $t),
        str_replace('não constam pendências', 'constam pendências', $t), 'Em processamento'] as $texto) {
        expect(CertidaoSpDocumento::deTexto($texto, '63112970000107', contextoSpReal()))->toBeNull();
    }
});

it('provider confere bytes e normaliza SFP PGE e datas sem mudar o original', function () {
    $env = envelopeSpReal();
    expect($env['sha256'])->toBe('47ccb5f450ba25838bb51d10ed1bad6b4977c45ec774943bb4caab7abb88cea6');
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($env)]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->raw['data_emissao'])->toBe('2026-11-02')
        ->and($r->raw['data_validade'])->toBe('2027-01-31')
        ->and($r->raw['certidao_pdf_base64'])->toBe($env['pdf_base64']);
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['uf'])->toBe('SP')->and($bloco['status'])->toBe('Negativa')
        ->and($bloco['mensagem'])->toContain('SFP')->toContain('PGE')->toContain('mês/dia/ano')
        ->and($bloco['data_validade'])->toBe('2027-01-31')
        ->and($bloco['validade_calculada'])->toBeTrue()
        ->and($bloco['comprovante_sha256'])->toBe($env['sha256']);
    Http::assertSentCount(1);
});

it('sem data pareada PDF ou hash confiáveis não atribui veredito nem cai na revenda', function () {
    $r = envelopeSpReal();
    foreach ([[...$r, 'data_emissao_origem' => ''], [...$r, 'sha256' => 'incorreto'],
        [...$r, 'pdf_base64' => base64_encode('<html>Erro500</html>')]] as $env) {
        Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($env)]);
        $resposta = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
        expect($resposta->status)->toBe('retry')->and($resposta->raw['situacao'] ?? null)->toBeNull();
        Http::assertSentCount(1);
    }
    expect((new CndEstadualDiretaSpFonte)->normalizar(['situacao' => 'NEGATIVA']))->toBe([]);
});

it('preserva chave preço cota gate UF e recusa serviço vazio ou alvo não medido', function () {
    $fonte = new CndEstadualFonte;
    $resolver = app(CaminhoDiretoResolver::class);
    $alvo = ['uf' => 'SP', 'cnpj' => '63112970000107'];
    expect($resolver->efetiva($fonte, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    $sp = $resolver->efetiva($fonte, $alvo);
    expect($sp)->toBeInstanceOf(CndEstadualDiretaSpFonte::class)->toBeInstanceOf(FonteNaoIdempotente::class)
        ->and($sp->chave())->toBe('cnd_estadual')->and($sp->custoCreditos())->toBe($fonte->custoCreditos())
        ->and($resolver->efetiva($fonte, ['uf' => 'PE', 'cnpj' => $alvo['cnpj']]))->toBeInstanceOf(CndEstadualFonte::class);
    config()->set('rpa.sefaz_sp.base_url', '');
    expect($resolver->efetiva($fonte, $alvo))->toBeInstanceOf(CndEstadualFonte::class);
    expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    foreach (['19131243000198', '12345678900', 'AA112970000107', '11111111111111', '11111111111'] as $doc) {
        expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => $doc])->status)->toBe('fatal');
    }
    Http::assertNothingSent();
});

it('job SP não repete falha ambígua ou timeout nem abre pendência automática', function (bool $timeout) {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    config()->set('consultas.retry.auto.cooldown_segundos', 0);
    $pedidos = 0;
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => function () use (&$pedidos, $timeout) {
        $pedidos++;
        if ($timeout) {
            throw new \Illuminate\Http\Client\ConnectionException('Resposta perdida');
        }

        return Http::response(['estado' => 'FALHA', 'codigo' => 'RESULTADO_INDETERMINADO_SEM_REPETICAO']);
    }]);
    [$lote, $participante, $user] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(loteId: $lote, alvoTipo: 'participante',
        alvoId: $participante, userId: $user, tabId: 'sp-teste', consultasIncluidas: ['cnd_estadual'],
        alvo: ['documento' => '63112970000107', 'cnpj' => '63112970000107', 'uf' => 'SP'],
        etapas: ['Preparando consulta', 'Certidão estadual']);
    expect($pedidos)->toBe(1)->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
})->with(['falha' => false, 'timeout' => true]);

it('aceita o segundo alvo autorizado no transporte mas recusa PDF do CNPJ próprio', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopeSpReal())]);
    expect(app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '44230464000160'])->status)->toBe('retry');
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r['documento'] === '44230464000160'
        && \Illuminate\Support\Str::isUuid($r['pedido_id']));
});

it('confere original SP do terceiro com CNPJ base e data pareada sem trocar alvos', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-brasil-salomao.pdf'));
    $contexto = ['documento_base_origem' => '44230464', 'data_emissao_origem' => '02/11/2026 14:37:15'];
    $sha = hash('sha256', $pdf);
    expect($sha)->toBe('b05967a5322554030abdcd534e453a5075ead7bc61697ef74e20afbe5083237c');
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($contexto + [
        'estado' => 'SUCESSO', 'origem_respondeu' => true, 'pdf_base64' => base64_encode($pdf), 'sha256' => $sha,
    ])]);
    $provider = app(SefazSpCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => '44230464000160']);
    expect($r->status)->toBe('sucesso')->and($r->raw['documento_base'])->toBe('44230464')
        ->and($r->raw['certidao_codigo'])->toBe('83234F183084B')
        ->and($r->raw['data_emissao'])->toBe('2026-11-02')
        ->and($r->raw['data_validade'])->toBe('2027-01-31')
        ->and($r->raw['validade_calculada'])->toBeTrue()
        ->and($r->raw['abrange_matriz_filiais'])->toBeTrue();
    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('retry');
    Http::assertSentCount(2);
});

function envelopePositivaSp(array $troca = []): array
{
    return $troca + ['estado' => 'POSITIVA', 'certidao_emitida' => false, 'resultado_origem' => 'Positiva',
        'motivo_origem' => 'DEBITOS_VINCULADOS', 'documento_base_origem' => '18236120',
        'data_consulta_origem' => '07/12/2026 18:59:17', 'origem_respondeu' => true];
}

it('qualquer CNPJ ou CPF válido de SP usa o SIDEB próprio, DV inválido não', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    $resolver = app(CaminhoDiretoResolver::class);
    foreach (['18236120000158', '19131243000197', '52998224725'] as $cnpj) {
        expect($resolver->efetiva(new CndEstadualFonte, ['uf' => 'SP', 'cnpj' => $cnpj]))->toBeInstanceOf(CndEstadualDiretaSpFonte::class);
    }
    foreach (['19131243000198', '12345678900'] as $doc) {
        expect((new CndEstadualDiretaSpFonte)->aplicavelPara(['uf' => 'SP', 'documento' => $doc]))->toBeFalse();
    }
});

it('positiva do SIDEB vira veredito Positiva sem PDF e sem custo de origem', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopePositivaSp())]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '18236120000158']);
    expect($r->status)->toBe('sucesso')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and($r->raw['situacao'])->toBe('POSITIVA')->and($r->raw)->not->toHaveKey('certidao_pdf_base64');
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Positiva')->and($bloco['uf'])->toBe('SP')
        ->and($bloco['mensagem'])->toContain('débitos')->toContain('procurador')->not->toContain('—')
        ->and($bloco['data_consulta_origem'])->toBe('07/12/2026 18:59:17')
        ->and($bloco)->not->toHaveKey('comprovante_bytes_base64')->not->toHaveKey('data_validade');
});

it('positiva que não confere com o alvo não vira veredito', function (array $troca) {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopePositivaSp($troca))]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '18236120000158']);
    expect($r->status)->toBe('retry')->and($r->raw['situacao'] ?? null)->toBeNull();
    expect((new CndEstadualDiretaSpFonte)->normalizar(['situacao' => 'POSITIVA']))->toBe([]);
})->with([
    'outro alvo' => [['documento_base_origem' => '63112970']],
    'sem data' => [['data_consulta_origem' => 'ontem']],
    'certidão emitida' => [['certidao_emitida' => true]],
]);

it('fora do horário e relogin recusado repetem sem veredito e o relogin avisa no log', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::sequence()
        ->push(['estado' => 'FALHA', 'codigo' => 'FORA_DO_HORARIO_ORIGEM', 'recuperavel' => true])
        ->push(['estado' => 'FALHA', 'codigo' => 'RELOGIN_FALHOU', 'motivo' => 'FREIO_LIMITE_DIARIO', 'rodadas' => 0, 'recuperavel' => true])]);
    \Illuminate\Support\Facades\Log::spy();
    // O relogin recusado também avisa o admin no WhatsApp (job); aqui só o contrato do provider.
    \Illuminate\Support\Facades\Queue::fake();
    $provider = app(SefazSpCertidaoProvider::class);
    $fora = $provider->consultar('', ['documento' => '18236120000158']);
    expect($fora->status)->toBe('retry')->and($fora->mensagem)->toContain('6h às 21h');
    $login = $provider->consultar('', ['documento' => '18236120000158']);
    expect($login->status)->toBe('retry')->and($login->mensagem)->toContain('Fazenda de SP');
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()
        ->withArgs(fn ($m, $c) => str_contains($m, 'relogin') && $c['motivo'] === 'FREIO_LIMITE_DIARIO');
});

it('job grava a positiva de SP no lote sem pendência', function () {
    config()->set('advocacia.fontes_publicas_liberadas', [CndEstadualDiretaSpFonte::GATE]);
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopePositivaSp())]);
    [$lote, $participante, $user] = montarLoteParticipante();
    \App\Jobs\ProcessarConsultaJob::dispatchSync(loteId: $lote, alvoTipo: 'participante',
        alvoId: $participante, userId: $user, tabId: 'sp-positiva', consultasIncluidas: ['cnd_estadual'],
        alvo: ['documento' => '18236120000158', 'cnpj' => '18236120000158', 'uf' => 'SP'],
        etapas: ['Preparando consulta', 'Certidão estadual']);
    $dados = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote)->firstOrFail()->resultado_dados;
    expect($dados['cnd_estadual']['status'])->toBe('Positiva')
        ->and(\App\Models\ConsultaPendencia::where('fonte', 'cnd_estadual')->count())->toBe(0);
});

it('PDF de 12/2026 com data em dia/mês igual ao link vira negativa conferida', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-2026-12-08.pdf'));
    $sha = hash('sha256', $pdf);
    expect($sha)->toBe('e32298e139f9bacbac78ac90f2e86103685780975c1cd653a0383aff2759a6a2');
    $contexto = ['documento_base_origem' => '63112970', 'data_emissao_origem' => '08/12/2026 10:23:23'];
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response($contexto + [
        'estado' => 'SUCESSO', 'origem_respondeu' => true, 'pdf_base64' => base64_encode($pdf), 'sha256' => $sha,
    ])]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['certidao_codigo'])->toBe('2509446744984')
        ->and($r->raw['data_emissao'])->toBe('2026-12-08')
        ->and($r->raw['data_validade'])->toBe('2027-03-08')
        ->and($r->raw['data_pdf_formato'])->toBe('d/m/Y H:i:s')
        ->and($r->raw['observacao_origem'])->not->toContain('mês/dia');
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Negativa')->and($bloco['data_validade'])->toBe('2027-03-08');
});

it('PDF de 12/2026 não casa com link de outro instante nem com a leitura mês/dia', function () {
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-2026-12-08.txt'));
    foreach (['08/12/2026 10:23:24', '09/12/2026 10:23:23', '08/11/2026 10:23:23'] as $origem) {
        expect(CertidaoSpDocumento::deTexto($texto, '63112970000107',
            ['documento_base_origem' => '63112970', 'data_emissao_origem' => $origem]))->toBeNull();
    }
});

/*
 * CPF (08/12/2026). O texto vem da primeira emissão por CPF no SIDEB, com CPF e número da certidão
 * trocados por fictícios: documento de terceiro não entra no repositório.
 */
function textoCpfSp(): string
{
    return file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-cpf-ficticio.txt'));
}

it('CPF: confere a negativa pelo CPF inteiro e a data em dia/mês do link', function () {
    $contexto = ['documento_base_origem' => '52998224725', 'data_emissao_origem' => '08/12/2026 09:37:19'];
    $r = CertidaoSpDocumento::deTexto(textoCpfSp(), '52998224725', $contexto);
    expect($r)->not->toBeNull()->and($r['situacao'])->toBe('NEGATIVA')
        ->and($r['documento_base'])->toBe('52998224725')
        ->and($r['certidao_codigo'])->toBe('ABCDEF1234567')
        ->and($r['data_emissao'])->toBe('2026-12-08')->and($r['data_validade'])->toBe('2027-03-08')
        ->and($r['data_pdf_formato'])->toBe('d/m/Y H:i:s');
    foreach ([['documento_base_origem' => '52998224'] + $contexto, ['data_emissao_origem' => '08/12/2026 09:37:20'] + $contexto] as $errado) {
        expect(CertidaoSpDocumento::deTexto(textoCpfSp(), '52998224725', $errado))->toBeNull();
    }
    expect(CertidaoSpDocumento::deTexto(textoCpfSp(), '11144477735', ['documento_base_origem' => '11144477735'] + $contexto))->toBeNull()
        ->and(CertidaoSpDocumento::deTexto(textoCpfSp(), '52998224000180', ['documento_base_origem' => '52998224'] + $contexto))->toBeNull();
});

it('CPF: positiva vira veredito pelo CPF e a frase fala em CPF', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopePositivaSp(['documento_base_origem' => '52998224725']))]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '52998224725', 'tipo' => 'cpf']);
    expect($r->status)->toBe('sucesso')->and($r->raw['tipo_consulta'])->toBe('cpf')
        ->and($r->raw['documento_base'])->toBe('52998224725');
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Positiva')->and($bloco['mensagem'])->toContain('ao CPF')->not->toContain('CNPJ');
    Http::assertSent(fn ($req) => $req['documento'] === '52998224725');
});

function envelopeCpenSp(array $trocas = []): array
{
    return $trocas + [
        'estado' => 'POSITIVA_COM_EFEITO_NEGATIVA',
        'resultado_origem' => CertidaoSpDocumento::RESULTADO_CPEN,
        'certidao_emitida' => true,
        'documento_base_origem' => '63112970',
        'data_emissao_origem' => '15/12/2026 14:47:42',
        'origem_respondeu' => true,
    ];
}

it('CPEN confirmada sem PDF tem efeito de negativa e preserva a data da origem', function () {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopeCpenSp())]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['situacao'])->toBe(CertidaoSpDocumento::SITUACAO_CPEN)
        ->and($r->raw['data_emissao'])->toBe('2026-12-15')
        ->and($r->raw)->not->toHaveKeys(['data_validade', 'certidao_pdf_base64']);
    $bloco = (new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual'];
    expect($bloco['status'])->toBe('Positiva com efeito de negativa')
        ->and($bloco['mensagem'])->toContain('regularidade fiscal')
        ->and($bloco)->not->toHaveKeys(['data_validade', 'comprovante_bytes_base64']);
});

it('CPEN com PDF confere o título, o documento, a data da origem e o hash', function () {
    $documento = '63112970000107';
    $texto = file_get_contents(base_path('tests/Fixtures/SefazSp/negativa-2026-12-08.txt'));
    $texto = str_replace(
        ['CERTIDÃO NEGATIVA', 'não constam pendências', '08/12/2026 10:23:23'],
        ['CERTIDÃO POSITIVA COM EFEITOS DE NEGATIVA', 'constam débitos com exigibilidade suspensa', '15/12/2026 14:47:42'],
        $texto,
    );
    $contexto = envelopeCpenSp();
    $prazoEstendido = str_replace('90 dias', '180 (cento e oitenta) dias', $texto);
    expect(CertidaoSpDocumento::deTexto($prazoEstendido, $documento, $contexto)['prazo_validade_dias'])->toBe(180);

    $dompdf = new \Dompdf\Dompdf;
    $dompdf->loadHtml('<meta charset="utf-8"><div style="width:490px;font-family:DejaVu Sans;font-size:10px">'.nl2br(e($texto)).'</div>');
    $dompdf->render();
    $pdf = $dompdf->output();
    $envelope = envelopeCpenSp(['estado' => 'SUCESSO', 'pdf_base64' => base64_encode($pdf), 'sha256' => hash('sha256', $pdf)]);
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::sequence()
        ->push($envelope)
        ->push(array_replace($envelope, ['sha256' => str_repeat('0', 64)]))
        ->push(envelopeSpReal() + ['resultado_origem' => CertidaoSpDocumento::RESULTADO_CPEN])]);

    $provider = app(SefazSpCertidaoProvider::class);
    $r = $provider->consultar('', ['documento' => $documento]);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['certidao_pdf_base64'])->toBe(base64_encode($pdf))
        ->and($r->raw['certidao_pdf_sha256'])->toBe(hash('sha256', $pdf))
        ->and($r->raw['data_validade'])->toBe('2027-03-15')
        ->and((new CndEstadualDiretaSpFonte)->normalizar($r->raw)['cnd_estadual']['status'])->toBe('Positiva com efeito de negativa')
        ->and($provider->consultar('', ['documento' => $documento])->status)->toBe('retry')
        ->and($provider->consultar('', ['documento' => $documento])->status)->toBe('retry');
});

it('CPEN sem PDF recusa alvo, resultado ou data divergentes', function (array $trocas) {
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::response(envelopeCpenSp($trocas))]);
    $r = app(SefazSpCertidaoProvider::class)->consultar('', ['documento' => '63112970000107']);
    expect($r->status)->toBe('retry')->and($r->raw)->not->toHaveKey('situacao');
})->with([
    'outro alvo' => [['documento_base_origem' => '18236120']],
    'resultado divergente' => [['resultado_origem' => 'Positiva']],
    'data inválida' => [['data_emissao_origem' => '31/02/2026 14:47:42']],
]);

it('avisa o admin uma vez só no primeiro caso real de positiva com efeito de negativa', function () {
    \Illuminate\Support\Facades\Bus::fake([\App\Jobs\AvisarFalhaSefazSpAdminJob::class]);
    \Illuminate\Support\Facades\Cache::forget('aviso:sefaz-sp:cpen-primeira');
    Http::fake(['rpa-sp.test/sefaz-sp/certidao' => Http::sequence()
        ->push(envelopeSpReal())
        ->push(envelopeCpenSp())
        ->push(envelopeCpenSp())]);
    $provider = app(SefazSpCertidaoProvider::class);

    $provider->consultar('', ['documento' => '63112970000107']);
    \Illuminate\Support\Facades\Bus::assertNotDispatched(\App\Jobs\AvisarFalhaSefazSpAdminJob::class);

    expect($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('sucesso')
        ->and($provider->consultar('', ['documento' => '63112970000107'])->status)->toBe('sucesso');
    \Illuminate\Support\Facades\Bus::assertDispatchedTimes(\App\Jobs\AvisarFalhaSefazSpAdminJob::class, 1);
    \Illuminate\Support\Facades\Bus::assertDispatched(\App\Jobs\AvisarFalhaSefazSpAdminJob::class,
        fn ($job) => $job->motivo === 'CPEN_PRIMEIRA' && str_contains((string) $job->detalhe, 'sem PDF'));
    expect(\App\Jobs\AvisarFalhaSefazSpAdminJob::texto('CPEN_PRIMEIRA', 'entregue sem PDF'))
        ->toContain('primeiro pedido real')->toContain('não se repete')->not->toContain('—');
});
