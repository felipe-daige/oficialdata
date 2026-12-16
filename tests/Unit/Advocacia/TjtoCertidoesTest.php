<?php

use App\Services\Consultas\Dto\TjtoCertidaoConsultaV1;
use App\Services\Consultas\Fontes\Advocacia\TjtoCertidaoFonte;
use App\Services\Consultas\Providers\TjtoCertidoesProvider;
use App\Services\Consultas\Tjto\CertidaoTjtoDocumento;
use Illuminate\Support\Facades\Http;

function tjtoCertFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/TjtoCertidoes/'.$nome));
}

beforeEach(function () {
    config()->set('consultas.providers.tjto_certidoes.capacidades', [2 => ['civel' => ['PJ' => true]]]);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjto_civel_2g']);
    // Os testes abaixo exercem o HTTP direto; o caminho pela sessão gov.br (23/11/2026) tem os seus no fim.
    config()->set('consultas.providers.tjto_certidoes.via_sessao', false);
    Http::preventStrayRequests();
});

it('lê os nove títulos oficiais PF e metadados sem inventar abrangência', function () {
    foreach ([1 => ['civel', 'criminal', 'falencia', 'execucao_fiscal', 'geral', 'tutela_curatela'], 2 => ['civel', 'criminal', 'geral']] as $g => $tipos) {
        foreach ($tipos as $tipo) {
            $d = CertidaoTjtoDocumento::texto(tjtoCertFixture("{$tipo}_{$g}g_pf.txt"));
            expect($d->tipo)->toBe($tipo)->and($d->grau)->toBe($g)
                ->and($d->veredito)->toBe('NEGATIVA')->and($d->validadeDias)->toBe(60)
                ->and($d->documento)->toBe('00000000000')->and($d->paraArray()['acervos'])->toBe(['eproc']);
        }
    }
});

it('extrai PDF oficial real e recusa HTML, título desconhecido e corpo positivo sem contrato', function () {
    $pdf = tjtoCertFixture('civel_2g_pj.pdf');
    $txt = tjtoCertFixture('civel_2g_pf.txt');
    expect(CertidaoTjtoDocumento::de($pdf)->codigo)->toBe('965df408')
        ->and(CertidaoTjtoDocumento::de('<html>Negativa</html>')->veredito)->toBeNull()
        ->and(CertidaoTjtoDocumento::texto(str_replace('NÃO CONSTAM', 'CONSTAM', $txt))->veredito)->toBeNull()
        ->and(CertidaoTjtoDocumento::texto(str_replace('AÇÕES E EXECUÇÕES CÍVEIS', 'CERTIDÃO DESCONHECIDA', $txt))->veredito)->toBeNull();
});

it('emite com fallback local, confere PDF e consulta verificador; jar não compartilha cookies', function () {
    $jars = [];
    Http::fake(function ($request, $options) use (&$jars) {
        $jars[] = $options['cookies'];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $q);

        return match ($q['acao']) {
            'cj_online' => Http::response(tjtoCertFixture($request->method() === 'GET' ? 'formulario.html' : 'consulta_local.html')),
            'cj_online_off' => Http::response(tjtoCertFixture('emitida.html')),
            'visualizar_pdf_certidao_judicial' => Http::response(tjtoCertFixture('civel_2g_pj.pdf'), 200, ['Content-Type' => 'application/pdf']),
            'cj' => Http::response(tjtoCertFixture('verificada.html')),
        };
    });
    $p = new TjtoCertidoesProvider;
    $params = ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'];
    $a = $p->consultar('tjto-certidoes/2/civel/emitir', $params);
    $b = $p->consultar('tjto-certidoes/2/civel/emitir', $params);
    expect($a->status)->toBe('sucesso')->and($b->status)->toBe('sucesso')->and($a->price)->toBe(0.0)
        ->and($a->raw['data'][0]['verificada'])->toBeTrue()->and($jars[0])->toBe($jars[4])->not->toBe($jars[5]);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'acao=cj_online_off') && $r['txtStrParte'] === $params['nome'] && $r['txtCpfCnpj'] === $params['cnpj'] && $r['competencia'] === '2');
    $fonte = new TjtoCertidaoFonte('civel', 2);
    $bloco = $fonte->normalizar($a->raw)['certidao_tjto_civel_2g'];
    expect($bloco['nada_consta'])->toBeTrue()->and($bloco['emissao_data'])->toBe('07/10/2026')
        ->and($bloco['data_validade'])->toBe('06/12/2026');
});

it('encaminhamento manual não cria protocolo, não decide veredito e é fatal estornável', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('consulta_local.html'))->push(tjtoCertFixture('manual.html'));
    $r = (new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '29979036000140', 'nome' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']);
    expect($r->status)->toBe('fatal')->and($r->origemRespondeu)->toBeTrue()->and($r->raw['motivo'])->toBe('REQUERIMENTO_MANUAL')
        ->and($r->raw)->not->toHaveKey('protocolo');
    $bloco = (new TjtoCertidaoFonte('civel', 2))->normalizar($r->raw, $r->status)['certidao_tjto_civel_2g'];
    expect($bloco['nada_consta'])->toBeNull()->and($bloco['status'])->toBe('INDETERMINADO');
    Http::assertSentCount(3);
});

it('recusa PDF de outro alvo, grau ou modalidade antes de conferir sucesso', function ($slug, $params) {
    config()->set('consultas.providers.tjto_certidoes.capacidades.1.civel.PJ', true);
    config()->set('consultas.providers.tjto_certidoes.capacidades.2.criminal.PJ', true);
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('emitida.html'))->push(tjtoCertFixture('civel_2g_pj.pdf'));
    $r = (new TjtoCertidoesProvider)->consultar($slug, $params);
    expect($r->status)->toBe('fatal')->and($r->raw['motivo'])->toBe('DOCUMENTO_DIVERGENTE');
    Http::assertSentCount(3);
})->with([
    ['tjto-certidoes/2/civel/emitir', ['cnpj' => '29979036000140', 'nome' => 'INSTITUTO NACIONAL DO SEGURO SOCIAL']],
    ['tjto-certidoes/1/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']],
    ['tjto-certidoes/2/criminal/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']],
]);

it('HTML login, vazio ou URL externa não concluem certidão', function ($html) {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push($html);
    $r = (new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);
    expect($r->status)->toBe('retry');
    Http::assertSentCount(2);
})->with(['<html>Login gov.br</html>', '', "window_certidao = window.open('https://example.test/externo_controlador.php?acao=visualizar_pdf_certidao_judicial&idCertidao=965df408', 'tjto_certidao');"]);

it('verificador divergente não autoriza entrega do PDF', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push(tjtoCertFixture('emitida.html'))
        ->push(tjtoCertFixture('civel_2g_pj.pdf'))->push(str_replace('965df408', '12345678', tjtoCertFixture('verificada.html')));
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('retry');
});

it('gate PF/PJ é independente e custas PJ não se abrem por engano', function () {
    config()->set('consultas.providers.tjto_certidoes.capacidades.1.falencia', ['PF' => true, 'PJ' => true]);
    config()->set('advocacia.fontes_publicas_liberadas', ['certidao_tjto_falencia_1g']);
    expect((new TjtoCertidaoFonte('falencia', 1))->aceitaPessoa())->toBe(['PF']);
    $p = new TjtoCertidoesProvider;
    expect($p->consultar('tjto-certidoes/1/falencia/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('fatal')
        ->and($p->consultar('tjto-certidoes/2/civel/emitir', ['cpf' => '00000000000', 'nome' => 'PESSOA DE TESTE'])->status)->toBe('fatal');
    Http::assertNothingSent();
    expect(TjtoCertidaoConsultaV1::de(['cnpj' => '63112970000107'])->valida())->toBeFalse();
});

it('segue somente o redirecionamento medido para a consulta local', function () {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))
        ->push('', 302, ['Location' => 'externo_controlador.php?acao=cj_online_off&mensagem=S'])
        ->push(tjtoCertFixture('consulta_local.html'))->push(tjtoCertFixture('emitida.html'))
        ->push(tjtoCertFixture('civel_2g_pj.pdf'))->push(tjtoCertFixture('verificada.html'));
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('sucesso');
    Http::assertSentCount(6);
});

it('redirecionamento externo e timeout não são seguidos nem certificados', function ($location) {
    Http::fakeSequence()->push(tjtoCertFixture('formulario.html'))->push('', 302, ['Location' => $location]);
    expect((new TjtoCertidoesProvider)->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('retry');
    Http::assertSentCount(2);
})->with(['https://example.test/externo_controlador.php?acao=cj_online_off&mensagem=S', '/login']);

it('as nove chaves registradas têm card, sigla, órgão, modalidade e exemplo real', function () {
    $p = new ReflectionClass(App\Services\Consultas\ResultadoDetalhePresenter::class);
    foreach ([1 => ['civel', 'criminal', 'falencia', 'execucao_fiscal', 'geral', 'tutela_curatela'], 2 => ['civel', 'criminal', 'geral']] as $g => $tipos) {
        foreach ($tipos as $tipo) {
            $key = "certidao_tjto_{$tipo}_{$g}g";
            $f = app(App\Services\Consultas\FonteRegistry::class)->get($key);
            expect($f)->toBeInstanceOf(TjtoCertidaoFonte::class)
                ->and($p->getConstant('ORDEM'))->toContain($key)
                ->and($p->getConstant('SIGLAS'))->toHaveKey($key)
                ->and($p->getConstant('ORGAO'))->toHaveKey($key)
                ->and(config('advocacia.esferas.'.$key))->toBe('estadual')
                ->and(is_file(base_path($f->manifesto()->exemplo)))->toBeTrue();
        }
    }
});

/**
 * Atendente falso: serve as MESMAS fixtures da origem como o `tjto-atendente.mjs` devolveria, com o
 * redirecionamento já seguido pelo navegador e o PDF em base64.
 */
function tjtoAtendenteFalso(?callable $pagina = null, bool $disponivel = true, bool $sessao = true): \App\Services\Consultas\Eproc\TjtoTransporte
{
    return new class($pagina, $disponivel, $sessao) extends \App\Services\Consultas\Eproc\TjtoTransporte
    {
        public array $pedidos = [];

        public int $garantias = 0;

        public function __construct(private $resposta, private bool $vivo, private bool $sessao) {}

        public function garantirSessao(int $grau): bool
        {
            $this->garantias++;

            return $this->sessao;
        }

        public function disponivel(int $grau): bool
        {
            return $this->vivo;
        }

        public function pagina(int $grau, string $metodo, string $caminho, array $campos = [], int $tetoS = 170): ?array
        {
            $this->pedidos[] = compact('grau', 'metodo', 'caminho', 'campos');
            $base = "https://eproc{$grau}.tjto.jus.br/eprocV2_prod_{$grau}grau/";
            if ($this->resposta) {
                return ($this->resposta)($base, $metodo, $caminho, $campos);
            }
            parse_str((string) parse_url($caminho, PHP_URL_QUERY), $q);

            return match ($q['acao']) {
                'cj_online' => ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture($metodo === 'GET' ? 'formulario.html' : 'consulta_local.html')],
                'cj_online_off' => ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture('emitida.html')],
                'visualizar_pdf_certidao_judicial' => ['http' => 200, 'url' => $base.$caminho, 'tipo' => 'application/pdf', 'corpo_base64' => base64_encode(tjtoCertFixture('civel_2g_pj.pdf'))],
                'cj' => ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture('verificada.html')],
            };
        }
    };
}

it('via sessão gov.br: as páginas vão pelo atendente logado e a certidão sai conferida', function () {
    // 23/11/2026: `acao=cj_online` passou a redirecionar para o login gov.br; só a aba logada emite.
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso();
    $params = ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'];
    // O PDF abre sem sessão pelo link com hash (medido em 15/12/2026): vem por HTTP direto, fora do atendente.
    Http::fake(['eproc2.tjto.jus.br/*' => Http::response(tjtoCertFixture('civel_2g_pj.pdf'), 200, ['Content-Type' => 'application/pdf'])]);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', $params);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['verificada'])->toBeTrue()
        ->and(base64_decode($r->raw['data'][0]['comprovante_bytes_base64']))->toStartWith('%PDF-');
    $off = collect($atendente->pedidos)->first(fn ($p) => str_contains($p['caminho'], 'acao=cj_online_off'));
    expect($off['metodo'])->toBe('POST')
        ->and($off['campos']['txtStrParte'])->toBe($params['nome'])
        ->and($off['campos']['txtCpfCnpj'])->toBe($params['cnpj'])
        ->and(collect($atendente->pedidos)->pluck('caminho')->filter(fn ($c) => str_contains($c, 'visualizar_pdf')))->toBeEmpty();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'acao=visualizar_pdf_certidao_judicial&idCertidao=965df408'));
});

it('via sessão gov.br: a sessão caindo depois da emissão entrega o PDF conferido, sem reemitir', function () {
    // 15/12/2026: a sessão do 1º grau caiu 14 s depois do envio; o PDF bateu no login e a certidão
    // emitida se perdia. Um `retry` aqui emitiria outra. O verificador exige sessão; o PDF não.
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(function ($base, $metodo, $caminho) {
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $q);

        return match ($q['acao']) {
            'cj_online' => ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture($metodo === 'GET' ? 'formulario.html' : 'consulta_local.html')],
            'cj_online_off' => ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture('emitida.html')],
            'cj' => ['http' => 200, 'url' => $base.'externo_controlador.php?acao=tjto@md_tjto_logar_com_govbr/paginaLogin', 'corpo' => '<html>Entrar com gov.br</html>'],
        };
    });
    Http::fake(['eproc2.tjto.jus.br/*' => Http::response(tjtoCertFixture('civel_2g_pj.pdf'), 200, ['Content-Type' => 'application/pdf'])]);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['verificada'])->toBeFalse();
    // O cliente recebe a certidão: a fonte não pode transformar em indeterminado um PDF já conferido.
    $bloco = (new TjtoCertidaoFonte('civel', 2))->normalizar($r->raw)['certidao_tjto_civel_2g'];
    expect($bloco['status'])->toBe('Negativa')->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['verificada'])->toBeFalse()
        ->and($bloco['mensagem'])->toContain('verificador do tribunal');
});

it('via sessão gov.br: verificador que responde e não confirma segue bloqueando a entrega', function () {
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(function ($base, $metodo, $caminho) {
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $q);

        return ['http' => 200, 'url' => $base.$caminho, 'corpo' => match ($q['acao']) {
            'cj_online' => tjtoCertFixture($metodo === 'GET' ? 'formulario.html' : 'consulta_local.html'),
            'cj_online_off' => tjtoCertFixture('emitida.html'),
            'cj' => str_replace('965df408', '12345678', tjtoCertFixture('verificada.html')),
        }];
    });
    Http::fake(['eproc2.tjto.jus.br/*' => Http::response(tjtoCertFixture('civel_2g_pj.pdf'), 200, ['Content-Type' => 'application/pdf'])]);

    expect((new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA'])->status)->toBe('retry');
});

it('via sessão gov.br: página de login no lugar do formulário é retry sem emitir', function () {
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(fn ($base) => ['http' => 200,
        'url' => $base.'externo_controlador.php?acao=tjto@md_tjto_logar_com_govbr/paginaLogin', 'corpo' => '<html>Entrar com gov.br</html>']);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('retry')
        ->and($r->raw['errors'][0])->toContain('sessão gov.br')
        ->and($atendente->pedidos)->toHaveCount(1);
});

it('via sessão gov.br: garante a sessão antes de emitir e, sem ela, não abre página nenhuma', function () {
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(sessao: false);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('retry')->and($r->raw['errors'][0])->toContain('nada foi emitido')
        ->and($atendente->garantias)->toBe(1)->and($atendente->pedidos)->toBe([]);
    Http::assertNothingSent();
});

it('via sessão gov.br: login no envio diz que nada foi emitido', function () {
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(fn ($base, $metodo, $caminho) => $metodo === 'GET'
        ? ['http' => 200, 'url' => $base.$caminho, 'corpo' => tjtoCertFixture('formulario.html')]
        : ['http' => 200, 'url' => $base.'externo_controlador.php?acao=tjto@md_tjto_logar_com_govbr/paginaLogin', 'corpo' => '<html>Entrar com gov.br</html>']);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('retry')->and($r->raw['errors'][0])->toContain('tela de login')->toContain('nada foi emitido');
});

it('via sessão gov.br: sem atendente de pé não chama a origem', function () {
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $atendente = tjtoAtendenteFalso(disponivel: false);

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('retry')
        ->and($r->raw['errors'][0])->toContain('sessão gov.br')
        ->and($atendente->pedidos)->toBe([]);
    Http::assertNothingSent();
});

it('via sessão gov.br: HTML em Windows-1252 chega em bytes e o encaminhamento manual é reconhecido', function () {
    // 23/11/2026: o atendente decodificava como UTF-8 e "Não foi possível a emissão..." virava
    // "N�o foi poss�vel", então o manual caía em `retry` genérico. Agora vem em bytes crus.
    config()->set('consultas.providers.tjto_certidoes.via_sessao', true);
    $cp1252 = fn (string $f) => base64_encode(mb_convert_encoding(tjtoCertFixture($f), 'Windows-1252', 'UTF-8'));
    $atendente = tjtoAtendenteFalso(function ($base, $metodo, $caminho) use ($cp1252) {
        parse_str((string) parse_url($caminho, PHP_URL_QUERY), $q);

        return ['http' => 200, 'url' => $base.$caminho, 'corpo_base64' => $cp1252(match ($q['acao']) {
            'cj_online' => $metodo === 'GET' ? 'formulario.html' : 'consulta_local.html',
            'cj_online_off' => 'manual.html',
        })];
    });

    $r = (new TjtoCertidoesProvider($atendente))->consultar('tjto-certidoes/2/civel/emitir', ['cnpj' => '63112970000107', 'nome' => 'F. D. D. SERVICOS LTDA']);

    expect($r->status)->toBe('fatal')->and($r->raw['motivo'])->toBe('REQUERIMENTO_MANUAL');
});
