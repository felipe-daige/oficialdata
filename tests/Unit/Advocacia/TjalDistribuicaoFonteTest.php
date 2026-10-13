<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\CaminhoDiretoResolver;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjalCivelFonte;
use App\Services\Consultas\Fontes\Advocacia\TjalCriminalFonte;
use App\Services\Consultas\Fontes\Advocacia\TjalFalenciaFonte;
use App\Support\JanelaFonte;

/**
 * As 3 certidões do TJAL (2026-09-12). O que estes testes travam é o que a medição do portal
 * decidiu — os códigos de modelo são do TJAL e não têm relação com os do TJSP.
 */
it('declara o modelo que o portal do TJAL publica, e não o do TJSP', function () {
    $esperado = [
        TjalCivelFonte::class => ['certidao_tjal_civel', '38'],
        TjalCriminalFonte::class => ['certidao_tjal_criminal', '39'],
        TjalFalenciaFonte::class => ['certidao_tjal_falencia', '40'],
    ];

    foreach ($esperado as $classe => [$chave, $modelo]) {
        $fonte = new $classe;
        $espelho = new ReflectionClass($fonte);

        expect($fonte->chave())->toBe($chave);
        expect($espelho->getMethod('modelo')->invoke($fonte))->toBe($modelo);
        expect($espelho->getMethod('tribunal')->invoke($fonte))->toBe('tjal');
    }
});

it('roteia para o portal do TJAL nas duas etapas', function () {
    $fonte = new TjalCivelFonte;

    expect($fonte->slug())->toBe('saj-certidoes/tjal/pedido');
    expect($fonte->slugObter([]))->toBe('saj-certidoes/tjal/obter');
    expect(config('consultas.providers.saj_certidoes.portais.tjal'))->toBe('https://www2.tjal.jus.br');
});

it('confere a natureza que o PDF real de cada modelo declara', function () {
    // Lidas das certidões 4944163/64/65, abertas em 2026-09-12. Antes disso eram `null` de
    // propósito: inventar a frase faria TODA certidão do tribunal voltar INDETERMINADO.
    $esperado = [
        TjalCivelFonte::class => 'AÇÕES CÍVEIS',
        TjalCriminalFonte::class => 'AÇÕES CRIMINAIS com condenação transitada em julgado ou EXECUÇÕES PENAIS',
        TjalFalenciaFonte::class => 'AÇÕES DE FALÊNCIA, INSOLVÊNCIA, RECUPERAÇÃO JUDICIAL E EXTRAJUDICIAL E CONCORDATA',
    ];

    foreach ($esperado as $classe => $frase) {
        $fonte = new $classe;
        $padrao = (new ReflectionClass($fonte))->getMethod('natureza')->invoke($fonte);

        expect($padrao)->not->toBeNull();
        expect(preg_match($padrao, $frase))->toBe(1);

        // E não casa com a frase das irmãs: pedir cível e receber criminal tem de ser divergência.
        foreach (array_diff($esperado, [$frase]) as $outra) {
            expect(preg_match($padrao, $outra))->toBe(0);
        }
    }
});

it('é produto próprio, não caminho direto de uma revenda', function () {
    // Não existe slug `tribunal/tjal/*` no catálogo da InfoSimples: não há vendida para parear.
    foreach (['certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia'] as $chave) {
        expect(CaminhoDiretoResolver::CAMINHOS_DIRETOS)->not->toHaveKey($chave);
        expect(array_search($chave, CaminhoDiretoResolver::CAMINHOS_DIRETOS, true))->toBeFalse();
    }
});

it('vende a R$ 4,90 (certidão, preço do Gratuito), fora da janela de admin, com o PF só onde há PDF conferido', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $registry = app(FonteRegistry::class);

    foreach (['certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia'] as $chave) {
        // Saíram da janela em 2026-09-12: PJ provado nas três, com os PDFs abertos.
        expect(JanelaFonte::emJanelaFechada($chave))->toBeFalse();
        expect($catalogo->precoDe($chave))->toBe(4.90);
        expect(config("advocacia.catalogo_fontes.{$chave}.tipos_pessoa"))->toBe(['PF', 'PJ']);
    }

    // PF liberado nas três em 2026-09-12, cada uma com a SUA certidão de pessoa física aberta e
    // lida sem ajuste: 004944186 (cível), 004944344 (criminal) e 004944340 (falência).
    foreach (['certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia'] as $chave) {
        expect($registry->get($chave)->aceitaPessoa())->toBe(['PF', 'PJ']);
    }
});

it('exige de PF o que o TJAL cobrou, em duas formas — e traduz os códigos do portal', function () {
    // Medido pelas recusas de validação do tribunal, que não protocolam nada.
    expect(config('advocacia.requisitos_pf.certidao_tjal_civel'))
        ->toBe(['nome', 'genero', 'nacionalidade', 'estado_civil']);
    expect(config('advocacia.requisitos_pf.certidao_tjal_falencia'))
        ->toBe(['nome', 'genero', 'nacionalidade', 'estado_civil']);
    // A criminal soma mãe e nascimento — e SÓ ela: mandar `dtNascimento` a um modelo que não o
    // declara derruba todo alvo nascido antes de 1968 no mesmo motor.
    expect(config('advocacia.requisitos_pf.certidao_tjal_criminal'))
        ->toBe(['nome', 'genero', 'nacionalidade', 'estado_civil', 'nome_mae', 'birthdate']);

    // `rg` é RG × CIN (o mesmo OU exclusivo do TJSP, herdado de `SajDistribuicaoDiretaFonteBase`)
    // — vive à parte, em `requisitos_pf_alternativos`, não na lista E acima.
    foreach (['certidao_tjal_civel', 'certidao_tjal_falencia', 'certidao_tjal_criminal'] as $chave) {
        expect(config("advocacia.requisitos_pf_alternativos.{$chave}"))->toBe([['rg'], ['cin_expedicao']]);
    }

    $civel = new TjalCivelFonte;
    $criminal = new TjalCriminalFonte;
    $campos = fn ($f) => array_keys((new ReflectionClass($f))->getMethod('camposPfDoModelo')->invoke($f));

    expect($campos($criminal))->toContain('nome_mae')->toContain('birthdate');
    expect($campos($civel))->not->toContain('birthdate');

    // Os códigos do portal, provados pelo eco da certidão 004944186 ("brasileira, solteiro").
    $alvo = ['nacionalidade' => 'Brasileira', 'estado_civil' => 'Solteiro'];
    $espelho = new ReflectionClass($civel);
    expect($espelho->getMethod('codigoNacionalidade')->invoke($civel, $alvo))->toBe('1');
    expect($espelho->getMethod('codigoEstadoCivil')->invoke($civel, $alvo))->toBe('1');
    expect($espelho->getMethod('codigoEstadoCivil')->invoke($civel, ['estado_civil' => 'União Estável']))->toBe('8');

    // Rótulo fora da tabela devolve '' — e aí o alvo é RECUSADO, nunca protocolado com dado errado.
    expect($espelho->getMethod('codigoNacionalidade')->invoke($civel, ['nacionalidade' => 'Argentina']))->toBe('');
});

it('está registrada e executável pelo registry', function () {
    $registry = app(FonteRegistry::class);

    foreach (['certidao_tjal_civel', 'certidao_tjal_criminal', 'certidao_tjal_falencia'] as $chave) {
        $fonte = $registry->get($chave);

        expect($fonte)->not->toBeNull();
        expect($fonte->provider())->toBe('saj_certidoes');
        expect($fonte->pronta())->toBeTrue();
    }
});

/*
|--------------------------------------------------------------------------
| As grafias do TJAL no PDF — medidas nas certidões 4944163/64/65 (2026-09-12)
|--------------------------------------------------------------------------
*/

/** Trecho fiel da certidão 4944163, com a pontuação e os acentos que o tribunal imprime. */
function textoCertidaoTjal(string $natureza): string
{
    return 'TRIBUNAL DE JUSTIÇA DO ESTADO DE ALAGOAS C E R T I D Ã O E S T A D U A L CÍVEL '
        .'CERTIDÃO Nº: 004944163 FOLHA: 1/1 Certifico que, pesquisando os registros de distribuição '
        .'de feitos do Estado de Alagoas, anteriores, verifiquei NÃO CONSTAR distribuições em nome '
        .'de: F. D. D. SERVICOS LTDA, vinculado ao CNPJ: 63.112.970/0001-07 '
        ."Certifico ainda que a pesquisa acima refere-se a {$natureza} em andamento nas unidades "
        .'judiciárias do Poder Judiciário do Estado de Alagoas, com as ressalvas abaixo: '
        .'Esta certidão foi emitida pela internet e sua validade é de 30 dias. '
        .'Maceió, sábado, 12 de setembro de 2026 às 09h56min.';
}

it('lê o NÃO CONSTAR do TJAL como veredito, e não como certidão ilegível', function () {
    // TJSP escreve "verificou NADA CONSTAR", TJMS "verifiquei NADA CONSTAR", TJAL "verifiquei NÃO
    // CONSTAR". Sem a terceira grafia, uma certidão NEGATIVA voltava sem veredito nenhum.
    $pdf = new \App\Services\Consultas\SajCertidoes\CertidaoSajPdf(textoCertidaoTjal('AÇÕES CÍVEIS'));

    expect($pdf->nadaConsta())->toBeTrue();
});

it('lê a validade do TJAL, que escreve "validade É de 30 dias"', function () {
    // O "é" fazia o padrão falhar, e a certidão entrava no acervo SEM data de vencimento.
    $pdf = new \App\Services\Consultas\SajCertidoes\CertidaoSajPdf(textoCertidaoTjal('AÇÕES CÍVEIS'));

    expect($pdf->validadeDias())->toBe(30);
});

it('lê o fecho do TJAL, que emenda a hora à data', function () {
    $pdf = new \App\Services\Consultas\SajCertidoes\CertidaoSajPdf(textoCertidaoTjal('AÇÕES CÍVEIS'));

    expect($pdf->emissao())->toBe('12/09/2026');
});

it('separa as naturezas do TJAL pela frase certa — o registros() é igual nos três', function () {
    $civel = new \App\Services\Consultas\SajCertidoes\CertidaoSajPdf(textoCertidaoTjal('AÇÕES CÍVEIS'));
    $criminal = new \App\Services\Consultas\SajCertidoes\CertidaoSajPdf(
        textoCertidaoTjal('AÇÕES CRIMINAIS com condenação transitada em julgado ou EXECUÇÕES PENAIS')
    );

    // A mesma frase nos dois: é por isso que conferir só o `registros()` não distingue nada.
    expect($civel->registros())->toBe('feitos do Estado de Alagoas');
    expect($criminal->registros())->toBe('feitos do Estado de Alagoas');

    expect($civel->refereSe())->toBe('AÇÕES CÍVEIS');
    expect($criminal->refereSe())->toStartWith('AÇÕES CRIMINAIS');

    // E a natureza de cada fonte casa com a frase da SUA certidão, não com a da irmã.
    $reCivel = (new ReflectionClass(TjalCivelFonte::class))->getMethod('natureza')->invoke(new TjalCivelFonte);
    expect(preg_match($reCivel, $civel->refereSe()))->toBe(1);
    expect(preg_match($reCivel, $criminal->refereSe()))->toBe(0);
});

it('traduz nacionalidade estrangeira pela tabela lida do servidor do TJAL', function () {
    $fonte = new TjalCivelFonte;
    $codigo = fn (string $n) => (new ReflectionClass($fonte))->getMethod('codigoNacionalidade')->invoke($fonte, ['nacionalidade' => $n]);

    // Pares devolvidos pelo próprio `/sco/AjaxServlet.ajax` (2026-09-12). Fora da ordem
    // alfabética de propósito: nenhum código pode ser deduzido de outro.
    expect($codigo('Brasileira'))->toBe('1');
    expect($codigo('brasileiro'))->toBe('1');
    expect($codigo('Argentino'))->toBe('11');
    // Acento e caixa não importam — a chave é normalizada dos dois lados.
    expect($codigo('PORTUGUÊS'))->toBe($codigo('portugues'));

    // Os 4 que o portal não separa por busca ficam SEM código, e o alvo é recusado antes de cobrar.
    foreach (['Americano', 'Equatoriano', 'Russo', 'Turco'] as $ambigua) {
        expect($codigo($ambigua))->toBe('');
    }

    expect(\App\Services\Consultas\SajCertidoes\NacionalidadesTjal::CODIGOS)->toHaveCount(191);
    // Nenhum código repetido: dois nomes no mesmo código declarariam a nacionalidade errada.
    $codigos = array_values(\App\Services\Consultas\SajCertidoes\NacionalidadesTjal::CODIGOS);
    expect(count(array_unique($codigos)))->toBe(count($codigos));
});

it('certidão do TJAL não recusa empresa de fora de AL — lote #815 (SP perguntando por Alagoas)', function () {
    $pjSp = ['tipo_pessoa' => 'PJ', 'documento' => '58071614000144', 'cnpj' => '58071614000144', 'razao_social' => 'MASIPACK', 'uf' => 'SP'];

    foreach ([
        \App\Services\Consultas\Fontes\Advocacia\TjalCivelFonte::class,
        \App\Services\Consultas\Fontes\Advocacia\TjalCriminalFonte::class,
        \App\Services\Consultas\Fontes\Advocacia\TjalFalenciaFonte::class,
    ] as $classe) {
        $fonte = new $classe;
        expect($fonte->aplicavelPara($pjSp))->toBeTrue()
            ->and(config("advocacia.catalogo_fontes.{$fonte->chave()}.uf_escopo_bloqueia"))->toBeFalse()
            ->and(config("advocacia.catalogo_fontes.{$fonte->chave()}.uf_escopo_aviso"))->toContain('qualquer estado');
    }
});
