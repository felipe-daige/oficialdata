<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjgoCertidaoFonte;
use App\Services\Consultas\Providers\TjgoCertidoesProvider;
use App\Services\Consultas\Tjgo\CertidaoTjgoConsulta;
use App\Services\Consultas\Tjgo\CertidaoTjgoDocumento;
use App\Services\Consultas\Tjgo\CertidaoTjgoTransporte;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Fixtures/TjgoCertidoes/PdfPfSintetico.php';

it('primeiro grau PF exige cobertura estadual e ressalvas reais sem aceitar segundo grau', function (string $tipo) {
    $pdf = tjgoCertPdfPfSintetico($tipo, 1);
    $doc = CertidaoTjgoDocumento::de($pdf);
    expect($doc)->not->toBeNull()->and($doc['grau'])->toBe(1)
        ->and($doc['cobertura_inicio'])->toBe('1996-05')
        ->and($doc['abrangencia'])->toContain('Todas as comarcas');
    $texto = \App\Services\Consultas\Pdf\TextoPdf::identityH($pdf, winAnsi: true);
    foreach (['TODAS AS COMARCAS', '05/1996', $tipo === 'civel' ? 'jurisdição voluntária' : 'Vara da Auditoria Militar'] as $obrigatorio) {
        expect(CertidaoTjgoDocumento::texto(str_replace($obrigatorio, 'REMOVIDO', $texto)))->toBeNull();
    }
    $raw = ['data' => [$doc + ['verificada' => true, 'comprovante_bytes_base64' => base64_encode($pdf)]]];
    $f = new TjgoCertidaoFonte($tipo, 1, 'PF');
    expect($f->normalizar($raw)[$f->chave()]['nada_consta'])->toBeTrue();
    $outro = new TjgoCertidaoFonte($tipo, 2, 'PF');
    expect($outro->normalizar($raw)[$outro->chave()]['nada_consta'])->toBeNull();
})->with(['civel', 'criminal']);

it('homologa as quatro famílias 2g e mantém identidade tipo e abrangência distintos', function (string $pessoa, string $tipo) {
    $pf = $pessoa === 'PF';
    $pdf = $pf ? tjgoCertPdfPfSintetico($tipo) : file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/'.$tipo.'_2g_pj.pdf'));
    $doc = CertidaoTjgoDocumento::de($pdf);
    expect($doc)->not->toBeNull()->and($doc['tipo'])->toBe($tipo)->and($doc['tipo_pessoa'])->toBe($pessoa)
        ->and(in_array('SEEU', $doc['acervos'], true))->toBe($pf && $tipo === 'criminal');
    $alvo = ['documento' => $doc['documento_certidao'], 'nome' => $doc['nome_certidao'],
        'nome_mae' => 'MÃE SINTÉTICA', 'birthdate' => '01/01/1980'];
    Http::fakeSequence()->push(tjgoCertForm($pf ? 'pf2' : 'pj2'))->push($pdf)->push(tjgoCertForm('localizador'))->push($pdf);
    $r = (new CertidaoTjgoTransporte)->emitirValidada(new CertidaoTjgoConsulta($pessoa, 2, $tipo, $alvo), fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('PDF_VALIDADO');
    $fonte = new TjgoCertidaoFonte($tipo, 2, $pessoa);
    $bloco = $fonte->normalizar(['data' => [$r['dados']]])[$fonte->chave()];
    expect($bloco['nada_consta'])->toBeTrue();
    $outra = new TjgoCertidaoFonte($tipo === 'civel' ? 'criminal' : 'civel', 2, $pessoa);
    expect($outra->normalizar(['data' => [$r['dados']]])[$outra->chave()]['nada_consta'])->toBeNull();
})->with([['PF', 'civel'], ['PF', 'criminal'], ['PJ', 'civel'], ['PJ', 'criminal']]);

it('não valida PDF PF com mãe ou nascimento divergentes nem consome captcha do localizador', function (string $campo, string $valor) {
    $alvo = ['documento' => '52998224725', 'nome' => 'JOÃO SINTÉTICO', 'nome_mae' => 'MÃE SINTÉTICA', 'birthdate' => '01/01/1980'];
    $alvo[$campo] = $valor;
    Http::fakeSequence()->push(tjgoCertForm('pf2'))->push(tjgoCertPdfPfSintetico());
    $r = (new CertidaoTjgoTransporte)->emitirValidada(new CertidaoTjgoConsulta('PF', 2, 'civel', $alvo), fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('DOCUMENTO_DIVERGENTE');
    Http::assertSentCount(2);
})->with([['nome_mae', 'OUTRA MÃE'], ['birthdate', '02/01/1980']]);

function tjgoCertEntrada(string $pessoa = 'PF', int $grau = 1, string $tipo = 'civel'): CertidaoTjgoConsulta
{
    return new CertidaoTjgoConsulta($pessoa, $grau, $tipo, [
        'documento' => $pessoa === 'PF' ? '529.982.247-25' : '63.112.970/0001-07',
        'nome' => 'IDENTIDADE SINTETICA PARA TESTE', 'nome_mae' => 'MAE SINTETICA PARA TESTE',
        'data_nascimento' => '01/01/1980', 'id_comarca' => '1', 'comarca' => 'COMARCA SINTETICA',
    ]);
}

function tjgoCertForm(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/'.$nome.'.html'));
}

beforeEach(function () {
    Http::preventStrayRequests();
    foreach (['civel_1g_pf', 'criminal_1g_pf', 'civel_2g_pf', 'criminal_2g_pf', 'civel_2g_pj', 'criminal_2g_pj'] as $modalidade) {
        config()->set('consultas.providers.tjgo_certidoes.'.$modalidade.'_habilitado', false);
    }
});

it('vende somente as seis famílias medidas e permite pausar cada uma sem chamada externa', function () {
    $keys = [];
    foreach ([[1, 'PF'], [2, 'PF'], [2, 'PJ']] as [$grau, $pessoa]) {
        foreach (['civel', 'criminal'] as $tipo) {
            $f = new TjgoCertidaoFonte($tipo, $grau, $pessoa);
            $keys[] = $f->chave();
            config()->set('consultas.providers.tjgo_certidoes.'.$tipo.'_'.$grau.'g_'.strtolower($pessoa).'_habilitado', true);
        }
    }
    config()->set('advocacia.fontes_publicas_liberadas', $keys);
    foreach ([[1, 'PF'], [2, 'PF'], [2, 'PJ']] as [$grau, $pessoa]) {
        $disponiveis = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesDisponiveis($pessoa);
        foreach (['civel', 'criminal'] as $tipo) {
            $f = new TjgoCertidaoFonte($tipo, $grau, $pessoa);
            expect($disponiveis)->toContain($f->chave())
                ->and($f->custoCreditos())->toBe(0.03);
            config()->set('consultas.providers.tjgo_certidoes.'.$tipo.'_'.$grau.'g_'.strtolower($pessoa).'_habilitado', false);
            expect($f->pronta())->toBeFalse()
                ->and((new TjgoCertidoesProvider)->consultar($f->slug(), [])->billable)->toBeFalse();
        }
    }
    Http::assertNothingSent();
});

it('original de outra certidão não confirma a emissão', function () {
    $fixture = fn ($name) => file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/'.$name));
    Http::fakeSequence()->push(tjgoCertForm('pj2'))->push($fixture('civel_2g_pj.pdf'))
        ->push(tjgoCertForm('localizador'))->push($fixture('criminal_2g_pj_validado.pdf'));
    $doc = CertidaoTjgoDocumento::de($fixture('civel_2g_pj.pdf'));
    $entrada = new CertidaoTjgoConsulta('PJ', 2, 'civel', ['documento' => $doc['documento_certidao'], 'nome' => $doc['nome_certidao']]);
    $r = (new CertidaoTjgoTransporte)->emitirValidada($entrada, fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('VERIFICADOR_DIVERGENTE')->and($r)->not->toHaveKey('dados');
    Http::assertSentCount(4);
});

it('lê PDF criminal real e confere identidade abrangência e gratuidade sem inventar validade', function () {
    $pdf = file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj.pdf'));
    $validado = file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj_validado.pdf'));
    $doc = CertidaoTjgoDocumento::de($pdf);
    expect($doc)->not->toBeNull()->and($doc)->toBe(CertidaoTjgoDocumento::de($validado))
        ->and($doc['documento_certidao'])->toBe('00000000000191')
        ->and($doc['certidao_codigo'])->toBe('102989363482')->and($doc['data_validade'])->toBeNull()
        ->and($doc['emissao_gratuita'])->toBeTrue()->and($doc['exclusoes'])->toBe(['SEEU']);
    $texto = \App\Services\Consultas\Pdf\TextoPdf::identityH($pdf, winAnsi: true);
    foreach (['NADA CONSTA', 'NATUREZA CRIMINAL', 'Sistema de Segundo Grau (SSG)', 'CNPJ :', 'CÓDIGO DE AUTENTICAÇÃO', 'SEEU'] as $obrigatorio) {
        expect(CertidaoTjgoDocumento::texto(str_replace($obrigatorio, 'REMOVIDO', $texto)))->toBeNull();
    }
});

it('emite e valida PDF real em duas tarefas sem seguir URLs arbitrárias', function () {
    Http::fakeSequence()->push(tjgoCertForm('pj2'))
        ->push(file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj.pdf')))
        ->push(tjgoCertForm('localizador'))
        ->push(file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj_validado.pdf')));
    $e = new CertidaoTjgoConsulta('PJ', 2, 'criminal', ['documento' => '00000000000191', 'nome' => 'BANCO DO BRASIL S.A.']);
    $n = 0;
    $r = (new CertidaoTjgoTransporte)->emitirValidada($e, function () use (&$n) {
        $n++;

        return 'TOKEN_SINTETICO';
    });
    expect($r['motivo'])->toBe('PDF_VALIDADO')->and($n)->toBe(2);
    Http::assertSent(fn ($req) => $req->method() === 'POST' && str_ends_with($req->url(), '/CertidaoPublica') && $req['codCertidao'] === '102989363482');
    $f = new TjgoCertidaoFonte('criminal', 2, 'PJ');
    $bloco = $f->normalizar(['data' => [$r['dados']]])[$f->chave()];
    expect($bloco['nada_consta'])->toBeTrue()->and($f->blocoCertidao($bloco)['certidao_codigo'])->toBe('102989363482');
    Http::assertSentCount(4);
});

it('PDF de outra identidade não chega ao solver do verificador', function () {
    Http::fakeSequence()->push(tjgoCertForm('pj2'))
        ->push(file_get_contents(base_path('tests/Fixtures/TjgoCertidoes/criminal_2g_pj.pdf')));
    $e = tjgoCertEntrada('PJ', 2, 'criminal');
    $r = (new CertidaoTjgoTransporte)->emitirValidada($e, fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('DOCUMENTO_DIVERGENTE');
    Http::assertSentCount(2);
});

it('timeout de formulário é indisponibilidade e não contrato divergente ou captcha pago', function () {
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout sintético'));
    $r = (new CertidaoTjgoTransporte)->sondar(tjgoCertEntrada('PJ', 2), fn () => throw new RuntimeException('Não resolver captcha'));
    expect($r['motivo'])->toBe('ORIGEM_INDISPONIVEL')->and($r['paginas'][0]['http'])->toBeNull();
});

it('registra as seis modalidades e impede emissão mesmo com allowlist acidental', function () {
    $registry = app(FonteRegistry::class);
    foreach ([[1, 'PF'], [2, 'PF'], [2, 'PJ']] as [$g, $p]) {
        foreach (['civel', 'criminal'] as $tipo) {
            $chave = 'certidao_tjgo_'.$tipo.'_'.$g.'g_'.strtolower($p);
            config()->set('advocacia.fontes_publicas_liberadas', [$chave]);
            $fonte = $registry->get($chave);
            expect($fonte)->toBeInstanceOf(TjgoCertidaoFonte::class)
                ->and($fonte->pronta())->toBeFalse()->and($fonte->aceitaPessoa())->toBe([$p])
                ->and($fonte->aplicavelPara(tjgoCertEntrada($p, $g, $tipo)->alvo))->toBeFalse()
                ->and($registry->chavePorSlug($fonte->slug()))->toBe($chave);
        }
    }
    expect((new TjgoCertidoesProvider)->consultar('tjgo-certidoes/1/civel/pf/emitir', [])->status)->toBe('fatal');
    foreach (['PF', 'PJ'] as $pessoa) {
        $grupos = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->grupos($pessoa);
        foreach ($grupos as $grupo) {
            foreach ($grupo['fontes'] ?? [] as $item) {
                if (str_starts_with($item['chave'] ?? '', 'certidao_tjgo_')) {
                    expect($item['pronta'] ?? false)->toBeFalse();
                }
            }
        }
    }
    Http::assertNothingSent();
});

it('não aceita PJ 1g ou modalidade com guia como emissão automática', function () {
    expect(fn () => new TjgoCertidaoFonte('civel', 1, 'PJ'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new CertidaoTjgoConsulta('PF', 1, 'narrativa', []))->toThrow(InvalidArgumentException::class);
});

it('exige filiação e nascimento e usa emissor oficial sem deduzir domicílio', function () {
    $entrada = tjgoCertEntrada();
    $alvo = array_replace($entrada->alvo, ['nome_mae' => '', 'data_nascimento' => '31/02/1980',
        'id_comarca' => '', 'municipio' => 'GOIANIA', 'uf' => 'GO']);
    $dados = new CertidaoTjgoConsulta('PF', 1, 'civel', $alvo);
    expect($dados->faltantes())->toContain('nome da mãe', 'nascimento real em dd/mm/aaaa');
    expect($dados->campos()['Id_Comarca'])->toBe('12')->and($dados->campos()['Comarca'])->toBe('GOIÂNIA');
    expect(fn () => (new CertidaoTjgoTransporte)->sondar($dados))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
});

it('confere contratos GET reais e envia POST 3 com tipo, identidade e comarca corretos', function ($pessoa, $grau, $form) {
    $jars = [];
    $resolucoes = 0;
    Http::fake(function ($request, $options) use ($form, &$jars) {
        $jars[] = $options['cookies'];

        return Http::response($request->method() === 'GET' ? tjgoCertForm($form) : '<html>Resultado ainda não homologado</html>');
    });
    $e = tjgoCertEntrada($pessoa, $grau);
    $t = new CertidaoTjgoTransporte;
    $resolver = function ($sitekey, $pagina) use (&$resolucoes, $e) {
        $resolucoes++;
        expect($sitekey)->toBe('0x4AAAAAABeYdOewv6AT0dzB')
            ->and($pagina)->toContain($e->endpoint());

        return 'TOKEN_SINTETICO';
    };
    $r = $t->sondar($e, $resolver);
    $t->sondar($e, $resolver);
    expect($r['motivo'])->toBe('RESPOSTA_NAO_HOMOLOGADA')->and($resolucoes)->toBe(2)
        ->and($jars[0])->toBe($jars[1])->not->toBe($jars[2]);
    Http::assertSent(function ($req) use ($e) {
        if ($req->method() !== 'POST') {
            return false;
        }
        expect($req['PaginaAtual'])->toBe('3')->and($req['TipoArea'])->toBe('1')
            ->and($req['g-recaptcha-response'])->toBe('TOKEN_SINTETICO');
        foreach ($e->campos() as $campo => $valor) {
            expect($req[$campo])->toBe($valor);
        }
        if ($e->grau === 2) {
            expect($req->data())->not->toHaveKeys(['Id_Comarca', 'Comarca']);
        }

        return true;
    });
})->with([['PF', 1, 'pf1'], ['PF', 2, 'pf2'], ['PJ', 2, 'pj2']]);

it('formulário divergente ou captcha ausente não submete nem resolve desafio', function () {
    Http::fakeSequence()->push('<html>login</html>')->push(tjgoCertForm('pf1'));
    $t = new CertidaoTjgoTransporte;
    expect($t->sondar(tjgoCertEntrada(), fn () => throw new RuntimeException('Solver não deve rodar'))['motivo'])->toBe('FORMULARIO_DIVERGENTE')
        ->and($t->sondar(tjgoCertEntrada())['motivo'])->toBe('FORMULARIO_CONFERIDO');
    Http::assertSentCount(2);
    Http::assertNotSent(fn ($r) => $r->method() === 'POST');
});

it('smoke preserva a saída do solver no GET e POST da mesma sessão', function () {
    $saidas = [];
    Http::fake(function ($request, $options) use (&$saidas) {
        $saidas[] = $options['proxy'] ?? null;

        return Http::response($request->method() === 'GET' ? tjgoCertForm('pj2') : '<html>Sem contrato de emissão</html>');
    });
    $r = (new CertidaoTjgoTransporte('http://proxy-sintetico.example:8080'))
        ->sondar(tjgoCertEntrada('PJ', 2), fn () => 'TOKEN_SINTETICO');
    expect($saidas)->toBe(['http://proxy-sintetico.example:8080', 'http://proxy-sintetico.example:8080'])
        ->and($r['motivo'])->toBe('RESPOSTA_NAO_HOMOLOGADA');
});

it('reconhece encaminhamento manual real sem inferir positiva ou cobrança', function () {
    Http::fakeSequence()->push(tjgoCertForm('pj2'))->push(tjgoCertForm('manual_pj_2g'));
    $r = (new CertidaoTjgoTransporte)->sondar(tjgoCertEntrada('PJ', 2), fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('REQUERIMENTO_MANUAL')->and($r)->not->toHaveKeys(['status', 'protocolo', 'certidao_codigo', 'nada_consta', 'custas']);
    Http::assertSentCount(2);
});

it('não segue redirect de login e não transforma PDF ou resposta ambígua em certidão', function () {
    Http::fakeSequence()->push(tjgoCertForm('pf1'))->push('', 302, ['Location' => 'https://outro.example/login']);
    $r = (new CertidaoTjgoTransporte)->sondar(tjgoCertEntrada(), fn () => 'TOKEN_SINTETICO');
    expect($r['motivo'])->toBe('ORIGEM_INDISPONIVEL');
    Http::assertSentCount(2);
    $fonte = new TjgoCertidaoFonte('civel', 1, 'PF');
    $bloco = $fonte->normalizar(['data' => [['status' => 'Negativa', 'verificada' => true,
        'comprovante_bytes_base64' => base64_encode('%PDF- NÃO CONSTA')]]])[$fonte->chave()];
    expect($bloco['status'])->toBe('INDETERMINADO')->and($bloco['nada_consta'])->toBeNull()
        ->and($bloco)->not->toHaveKeys(['comprovante_bytes_base64', 'comprovante_arquivo', 'certidao_codigo', 'data_validade'])
        ->and($fonte->blocoCertidao(['status' => 'Negativa'])['status'])->toBe('INDETERMINADO');
});

it('tipo criminal usa área 2 e não aceita o formulário cível de primeiro grau', function () {
    $t = new CertidaoTjgoTransporte;
    $e = tjgoCertEntrada('PF', 1, 'criminal');
    expect($e->campos()['TipoArea'])->toBe('2')
        ->and($t->conferirFormulario(tjgoCertForm('pf1'), $e))->toBeNull();
    $html = str_replace('name="TipoArea" type="hidden" value="1"', 'name="TipoArea" type="hidden" value="2"', tjgoCertForm('pf1'));
    expect($t->conferirFormulario($html, $e))->not->toBeNull();
});

it('smoke GET salva evidência privada sem cobrar e sem publicar documento', function () {
    Storage::fake('local');
    $path = tempnam(sys_get_temp_dir(), 'tjgo-cert-');
    $e = tjgoCertEntrada('PJ', 2);
    file_put_contents($path, json_encode(['pessoa' => 'PJ', 'grau' => 2, 'tipo' => 'civel', 'alvo' => $e->alvo]));
    try {
        Http::fakeSequence()->push(tjgoCertForm('pj2'));
        $this->artisan('tjgo:certidao-smoke', ['--entrada' => $path])->assertSuccessful();
        $files = Storage::disk('local')->allFiles('smokes/tjgo-certidoes');
        expect($files)->toHaveCount(2);
        $manifestPath = collect($files)->first(fn ($p) => str_ends_with($p, 'manifest.json'));
        $manifest = json_decode(Storage::disk('local')->get($manifestPath), true);
        expect($manifest['homologada'])->toBeFalse()->and($manifest['solver_acionado'])->toBeFalse()
            ->and($manifest)->not->toHaveKeys(['documento', 'nome', 'token']);
        Http::assertSentCount(1);
    } finally {
        unlink($path);
    }
});

it('smoke POST com token explícito remove eco e não declara homologação', function () {
    Storage::fake('local');
    $path = tempnam(sys_get_temp_dir(), 'tjgo-cert-');
    $tokenPath = tempnam(sys_get_temp_dir(), 'tjgo-token-');
    $e = tjgoCertEntrada('PJ', 2);
    file_put_contents($path, json_encode(['pessoa' => 'PJ', 'grau' => 2, 'tipo' => 'civel', 'alvo' => $e->alvo]));
    file_put_contents($tokenPath, 'TOKEN_SINTETICO_SECRETO');
    try {
        Http::fakeSequence()->push(tjgoCertForm('pj2'))->push('<html>TOKEN_SINTETICO_SECRETO sem certidão</html>');
        $this->artisan('tjgo:certidao-smoke', ['--entrada' => $path, '--token-arquivo' => $tokenPath])->assertFailed();
        $files = Storage::disk('local')->allFiles('smokes/tjgo-certidoes');
        expect($files)->toHaveCount(3);
        foreach ($files as $file) {
            expect(Storage::disk('local')->get($file))->not->toContain('TOKEN_SINTETICO_SECRETO');
        }
        Http::assertSentCount(2);
    } finally {
        unlink($path);
        unlink($tokenPath);
    }
});

it('aceita nascimento ISO, que é o formato da API, e envia ao TJGO em dd/mm/aaaa', function () {
    // A doc da API publica `birthdate` como AAAA-MM-DD; o TJGO só conhece dd/mm/aaaa. Sem normalizar,
    // a prova de 22/11/2026 recusou as 4 certidões PF com "nascimento real em dd/mm/aaaa".
    $alvo = ['documento' => '52998224725', 'nome' => 'JOÃO SINTÉTICO', 'nome_mae' => 'MÃE SINTÉTICA', 'birthdate' => '1980-01-31'];
    $dados = new CertidaoTjgoConsulta('PF', 1, 'civel', $alvo);

    expect($dados->faltantes())->not->toContain('nascimento real em dd/mm/aaaa')
        ->and($dados->nascimento())->toBe('31/01/1980');
    expect((new CertidaoTjgoConsulta('PF', 1, 'civel', array_replace($alvo, ['birthdate' => '1980-02-31'])))->faltantes())
        ->toContain('nascimento real em dd/mm/aaaa');
});
