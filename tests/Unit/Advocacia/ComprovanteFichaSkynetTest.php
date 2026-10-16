<?php

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteComprovanteLocalizavel;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;
use App\Support\Telegram\RespostaSkynet;

/**
 * O comprovante das fontes da ponte Telegram.
 *
 * 🔴 **O defeito que este arquivo guarda:** as cinco fontes do bot cobravam R$ 1,00 e devolviam
 * texto de chat — o cliente ficava sem NADA para arquivar, anexar a parecer ou mostrar a quem
 * contratou a diligência. É o mesmo defeito do lote 372 (CETESB), e a mesma correção: comprovante
 * NOSSO, gerado do bloco já normalizado, dizendo no corpo que não é certidão do órgão.
 *
 * O comprovante faz três trabalhos, e o terceiro é o que decide a completude: anexar ao processo,
 * prestar contas de quem pagou a diligência e — semanas depois — **trabalhar o caso**. Nessa altura
 * a tela já não existe, e o que não estiver no PDF vira uma segunda compra da mesma resposta.
 */
$fixture = fn (string $arquivo) => file_get_contents(base_path('tests/Fixtures/Skynet/'.$arquivo));

$bloco = function (string $classe, string $chave, string $parser, string $arquivo) use ($fixture) {
    $fonte = new $classe;
    $estruturado = RespostaSkynet::$parser($fixture($arquivo));

    return [$fonte, $fonte->normalizar(['estruturado' => $estruturado])[$chave]];
};

/**
 * 🔴 `status_consulta` faltava na `FonteSkynetBase` — e é ele que libera o comprovante sintético no
 * job. Sem o campo, nenhuma das cinco gerava documento: a consulta era cobrada e não deixava papel.
 */
it('toda fonte da ponte declara status_consulta nos quatro desfechos', function () {
    $fonte = new App\Services\Consultas\Fontes\Investigacao\TitularTelefoneFonte;

    expect($fonte->normalizar(['estruturado' => []])['titular_telefone']['status_consulta'])->toBe('SUCESSO')
        ->and($fonte->normalizar([], 'nao_encontrado')['titular_telefone']['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($fonte->normalizar([], 'indisponivel')['titular_telefone']['status_consulta'])->toBe('INDISPONIVEL')
        ->and($fonte->normalizar([], 'fatal')['titular_telefone']['status_consulta'])->toBe('INDISPONIVEL');
});

it('as cinco fontes da ponte geram comprovante próprio', function () {
    $registry = app(FonteRegistry::class);

    foreach ([
        'investigativa_cpf', 'confirmacao_veicular', 'busca_cpf_por_nome',
        'titular_telefone', 'titular_email',
    ] as $chave) {
        $fonte = $registry->get($chave);

        expect($fonte)->not->toBeNull("fonte {$chave} ausente do registry")
            ->and($fonte)->toBeInstanceOf(FonteSemComprovanteDaOrigem::class)
            // A origem é um CHAT: nunca há tabela de N linhas iguais para imprimir.
            ->and($fonte)->toBeInstanceOf(FonteComprovanteFicha::class);
    }
});

it('a ficha do telefone abre pelo titular e pelo endereço, que é o que a citação usa', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Investigacao\TitularTelefoneFonte::class,
        'titular_telefone', 'telefone', 'telefone.txt',
    );

    $rotulos = collect($fonte->fichasComprovante($b)[0]['itens'])->pluck('rotulo')->all();

    // A ORDEM é a da decisão: quem é, e onde. O telefone consultado vai por último — é o que o
    // leitor já tinha quando comprou.
    expect(array_slice($rotulos, 0, 3))->toBe(['Titular', 'CPF/CNPJ do titular', 'Endereço'])
        ->and(end($rotulos))->toBe('Telefone consultado');

    // A ressalva do vínculo fica COLADA no titular. Num rodapé, ela não é lida junto com a frase
    // que ela ressalva — e "este telefone é do fulano" é a frase que o leitor leva embora.
    $titular = collect($fonte->fichasComprovante($b)[0]['itens'])->firstWhere('rotulo', 'Titular');
    expect($titular['nota'])->toContain('portado');
});

// 🔴 O endereço é o produto desta fonte, e a imagem é FILTRO DE DILIGÊNCIA: satélite de terreno
// baldio diz que o endereço envelheceu antes de o escritório pagar um oficial de justiça.
it('o telefone entrega endereço geocodificável, e recusa o que não dá para localizar', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Investigacao\TitularTelefoneFonte::class,
        'titular_telefone', 'telefone', 'telefone.txt',
    );

    expect($fonte)->toBeInstanceOf(FonteComprovanteLocalizavel::class)
        ->and($fonte->enderecosComprovante($b))->toHaveCount(1);

    // Sem logradouro E sem CEP a coordenada cai no centro do município: a foto seria de uma rua
    // qualquer — pior que não ter foto, porque parece diligência feita.
    $semEndereco = $b;
    $semEndereco['logradouro'] = null;
    $semEndereco['cep'] = null;
    expect($fonte->enderecosComprovante($semEndereco))->toBe([]);
});

// A peça mais importante do catálogo, e a razão é o uso: o cliente compra LARGURA — o mapa de onde
// procurar em seguida. Resumir "3 telefones" o faria recomprar a ficha para reler o que já pagou.
it('a ficha investigativa imprime contatos e relações item a item, não resumidos', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte::class,
        'investigativa_cpf', 'cpf', 'cpf3.txt',
    );

    $fichas = collect($fonte->fichasComprovante($b));
    $titulos = $fichas->pluck('titulo')->all();

    expect($titulos)->toBe(['Identificação', 'Contatos e endereços conhecidos', 'Relações']);

    $listas = $fichas->flatMap(fn (array $f) => $f['listas'] ?? [])->keyBy('titulo');
    expect($listas['Telefones']['linhas'])->not->toBeEmpty()
        ->and($listas['Endereços']['linhas'])->not->toBeEmpty()
        // Parente é TERCEIRO que não é parte: a peça diz isso a quem a recebe.
        ->and($fichas->firstWhere('titulo', 'Relações')['meta'])->toContain('terceiros não consultados');

    // ⚠️ `idade` fica fora: número derivado que apodrece. Num documento arquivado — que por
    // definição é lido depois — ele afirmaria uma idade errada ao lado da data que a desmente.
    expect(collect($fichas[0]['itens'])->pluck('rotulo'))->not->toContain('Idade');
});

it('imprime todos os números de telefone no PDF do comprovante investigativo', function () {
    $fonte = new App\Services\Consultas\Fontes\Investigacao\InvestigativaCpfFonte;
    $telefones = array_map(fn ($i) => ['numero' => '673253'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)], range(1, 35));
    $telefones[] = ['numero' => '+55 (67) 8162-5058'];
    $fichas = $fonte->fichasComprovante(['nome' => 'Pessoa de exemplo', 'telefones' => $telefones]);
    $pdf = App\Support\PdfReport::render('reports.consulta-evidencia', [
        'fonteLabel' => 'Contatos, endereços e parentes pelo CPF',
        'chaveFonte' => 'investigativa_cpf', 'alvoNome' => 'Pessoa de exemplo',
        'documento' => '52998224725', 'emitidoEm' => '16/10/2026',
        'hashDoc' => 'teste-telefones', 'mensagemOrigem' => '', 'fichas' => $fichas,
    ])->output();
    $arquivo = tempnam(sys_get_temp_dir(), 'comprovante-telefones-');
    try {
        file_put_contents($arquivo, $pdf);
        $processo = new Symfony\Component\Process\Process(['pdftotext', '-layout', $arquivo, '-']);
        $texto = $processo->mustRun()->getOutput();
        foreach ($telefones as $telefone) {
            expect($texto)->toContain(App\Support\TelefoneBr::formatar($telefone['numero']));
        }
        expect($texto)->toContain('Telefones')->not->toContain('Buscar titularidade');
    } finally {
        unlink($arquivo);
    }
});

// 🔴 O valor desta peça não é o dado: é o REGISTRO DA DECISÃO. Meses depois a pergunta é "por que
// este CPF entre onze?", e a resposta defensável exige os descartados impressos.
it('a busca por nome preserva TODOS os candidatos, inclusive os descartados', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Investigacao\BuscaCpfPorNomeFonte::class,
        'busca_cpf_por_nome', 'nome', 'nome.txt',
    );

    $lista = $fonte->fichasComprovante($b)[0]['listas'][0];

    expect($lista['titulo'])->toContain('descartados')
        ->and($lista['linhas'])->toHaveCount(count($b['candidatos']))
        // Nascimento e sexo na MESMA linha do CPF: são eles que sustentam a escolha.
        ->and($lista['linhas'][0])->toContain('529.982.247-25')
        ->and($lista['linhas'][0])->toContain('01/01/1990');
});

// ⚠️ O único comprovante do catálogo cujo valor é DEFENSIVO: registra que se procurou e que o
// resultado NÃO sustenta ação. Um documento atraente aqui convenceria — e o smoke provou que ele
// devolve a pessoa errada.
it('o comprovante de e-mail abre pela ressalva e nunca nomeia um titular', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Investigacao\TitularEmailFonte::class,
        'titular_email', 'email', 'email.txt',
    );

    $ficha = $fonte->fichasComprovante($b)[0];

    expect($ficha['itens'][0]['rotulo'])->toBe('Natureza do resultado')
        ->and($ficha['itens'][0]['valor'])->toBe('Associação, não titularidade')
        ->and($ficha['itens'][0]['nota'])->toContain('Nenhum dos nomes abaixo é apontado como titular')
        ->and($ficha['listas'][0]['titulo'])->not->toContain('Titular');
});

// 🔴 Numa execução a decisão tem dois insumos — restrição e dono de hoje. Cor e combustível são
// ruído, e a ordem do PDF tem de ser a ordem da decisão, não a da resposta do bot.
it('a ficha do veículo abre por restrição e proprietário, não por marca e cor', function () use ($bloco) {
    [$fonte, $b] = $bloco(
        App\Services\Consultas\Fontes\Advocacia\ConfirmacaoVeicularFonte::class,
        'confirmacao_veicular', 'placa', 'placa.txt',
    );

    $itens = collect($fonte->fichasComprovante($b)[0]['itens']);
    $rotulos = $itens->pluck('rotulo')->all();

    expect(array_slice($rotulos, 0, 4))->toBe([
        'Placa', 'Restrições no registro', 'Proprietário atual', 'CPF/CNPJ do proprietário',
    ]);

    // A data do CRV é TETO da posse, não data de venda — e a ressalva vai colada nela.
    expect($itens->firstWhere('rotulo', 'Emissão do último CRV')['nota'])->toContain('TETO');

    // "Nenhuma restrição registrada" é AFIRMAÇÃO e vale dinheiro: separa bem penhorável de bem do
    // banco. Sumir quando não há restrição faria o leitor concluir que ninguém olhou.
    $semRestricao = $b;
    $semRestricao['restricoes'] = [];
    $valor = collect($fonte->fichasComprovante($semRestricao)[0]['itens'])
        ->firstWhere('rotulo', 'Restrições no registro')['valor'];
    expect($valor)->toBe('Nenhuma restrição registrada');
});

// 🔴 O badge do comprovante olhava SÓ `registros`. Com a ficha, um documento que trazia titular,
// documento e endereço abria com "NADA CONSTA" em verde — a primeira linha contradizendo o corpo,
// numa peça que vai para dentro de um processo.
it('o comprovante não diz "nada consta" quando a ficha tem conteúdo', function () {
    $html = view('reports.consulta-evidencia', [
        'hashDoc' => 'ABC123', 'fonteLabel' => 'Fonte demonstrativa',
        'emitidoEm' => '23/09/2026 12:00', 'consultadoEm' => '22/09/2026 10:00',
        'alvoNome' => 'Alvo demonstrativo', 'documento' => '000.000.000-00',
        'mensagemOrigem' => '',
        'fichas' => [['titulo' => 'Identificação', 'itens' => [
            ['rotulo' => 'Quantidade', 'valor' => '0', 'nota' => 'Ressalva preservada.'],
            ['rotulo' => 'Campo ausente', 'valor' => ''],
        ]]],
        'localizacoes' => [['endereco' => 'Endereço demonstrativo', 'imagens' => [
            ['titulo' => 'Fachada', 'dados' => 'data:image/png;base64,demo'],
        ]]],
    ])->render();

    expect($html)->toContain('Dados obtidos', '>0</div>', 'Ressalva preservada.')
        ->toContain('22/09/2026 10:00', '23/09/2026 12:00')
        ->not->toContain('Nada consta', 'Campo ausente')
        ->toContain('Localização do endereço informado', 'não comprovam residência, posse nem');
});

/**
 * 🔴 O rótulo da `investigativa_cpf` é escrito em DOIS lugares: `consultas.fonte_nome` (vitrine,
 * strip de progresso e cabeçalho do comprovante) e `InvestigacaoController::EXPANSOES` (passo fixo
 * no card do canvas). É a mesma fonte, vendida pelo mesmo preço, nas duas telas — nomes diferentes
 * fariam o usuário achar que comprou coisas distintas.
 *
 * ⚠️ A regra NÃO vale para todo o `EXPANSOES`: `cadastro` é "Situação Cadastral (grátis)" na vitrine
 * e "Ficha cadastral e QSA brasileiro" no canvas, e a divergência ali é deliberada (o canvas
 * enquadra a mesma consulta gratuita por outro ângulo). O que este teste trava é a fonte PAGA que
 * aparece nas duas superfícies com a mesma promessa.
 */
it('a fonte investigativa tem o MESMO nome na vitrine e no canvas', function () {
    $controller = new ReflectionClass(App\Http\Controllers\Dashboard\InvestigacaoController::class);
    $expansoes = $controller->getConstant('EXPANSOES');

    expect($expansoes['investigativa_cpf']['titulo'])
        ->toBe(config('consultas.fonte_nome.investigativa_cpf'));
});

/**
 * O nome tem de dizer o que o cliente RECEBE, não o que nós pretendemos.
 *
 * "Fonte Investigativa" nomeava a intenção: quem lia a vitrine sem já conhecer a fonte não
 * descobria que ali estão endereços, telefones, e-mails e parentes de um CPF — e ela é a mais rica
 * das cinco da ponte. As irmãs já nomeiam a pergunta, e esta ficava fora do padrão.
 */
it('o nome do catálogo anuncia a entrega, e a família segue o mesmo padrão', function () {
    $nomes = config('consultas.fonte_nome');

    expect($nomes['investigativa_cpf'])->toBe('Contatos, endereços e parentes pelo CPF')
        ->and($nomes['busca_cpf_por_nome'])->toBe('CPF pelo nome completo')
        ->and($nomes['titular_telefone'])->toBe('Titular e endereço pelo telefone')
        ->and($nomes['titular_email'])->toBe('Cadastros ligados a um e-mail')
        ->and($nomes['confirmacao_veicular'])->toBe('Proprietário do veículo (placa)');
});

it('preserva registros largos, valores zero e aviso de corte no comprovante', function (int $quantidadeColunas) {
    $colunas = [];
    $registro = [];
    for ($i = 1; $i <= $quantidadeColunas; $i++) {
        $colunas['campo'.$i] = 'Coluna '.$i;
        $registro['campo'.$i] = $i === 1 ? '0' : 'Conteúdo '.$i;
    }
    $registro['campo2'] = '<script>origem</script>';
    $html = view('reports.consulta-evidencia._registros', [
        'registros' => collect([$registro]), 'colunasUsadas' => $colunas, 'totalRegistros' => 10,
    ])->render();

    expect($html)->toContain('Exibindo 1 de 10 registros', 'Coluna '.$quantidadeColunas, 'Conteúdo '.$quantidadeColunas)
        ->toContain('&lt;script&gt;origem&lt;/script&gt;')->not->toContain('<script>origem</script>');
    if ($quantidadeColunas > 5) {
        expect($html)->toContain('Registro 1', '>0</div>')->not->toContain('<thead>');
    } else {
        expect($html)->toContain('<thead>', '<td>0</td>');
    }
})->with([5, 6]);
