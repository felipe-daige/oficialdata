<?php

use App\Services\Consultas\Esaj\ProcessoParser;
use App\Services\Consultas\FonteRegistry;

/**
 * Conferência #2 do protocolo em `docs/verticais/advocacia/conferencia-tribunais.md` —
 * **TJSP 2º grau (`cposg`), conferida no portal pelo Felipe em 2026-09-11.**
 *
 * A fonte foi escolhida por exposição, não por ordem de lista: das 14 fontes de tribunal sem prova
 * externa, é a ÚNICA que entrega processo a cliente real hoje (5 de 7 consultas de produção
 * devolveram acervo; todas as outras 13 estão em ZERO). Defeito aqui é defeito que o cliente vê.
 *
 * Alvos: `29979036000140` (INSS, 489 processos no portal) · CPF `89795237853` (1 processo, censo
 * completo possível) · `02558157000162` (Bradesco, vazio no 2º grau).
 *
 * As fixtures são o HTML CRU do portal, baixado do host de produção. Ver o ledger da spec.
 */

/**
 * ✅ O que a conferência humana confirmou CERTO, campo a campo, contra a tela.
 *
 * Trava a leitura da ficha do 2º grau: sem isto, qualquer um dos campos pode voltar a sumir na
 * próxima mexida no parser — foi assim com a última movimentação, com os apensos e com o polo.
 */
test('a ficha do cposg le os campos que o portal mostra', function () {
    $ficha = app(ProcessoParser::class)->ficha(
        file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_ficha_remetido.html'))
    );

    expect($ficha['processo'])->toBe('2149311-60.2025.8.26.0000')
        ->and($ficha['classe'])->toBe('Agravo de Instrumento')
        ->and($ficha['assunto'])->toBe('DIREITO CIVIL-Coisas-Promessa de Compra e Venda')
        // No 2º grau a "seção" ocupa a chave `foro` e o "órgão julgador" a chave `vara`.
        ->and($ficha['foro'])->toBe('Direito Privado 1')
        ->and($ficha['vara'])->toBe('6ª Câmara de Direito Privado')
        // O parser guarda o relator na chave `juiz`; quem separa os rótulos é a `linha()`.
        ->and($ficha['juiz'])->toBe('COSTA NETTO')
        ->and($ficha['valor_acao'])->toBe('114.385,16')
        ->and($ficha['normalizado_valor_acao'])->toBe(114385.16)
        // Os rótulos vêm da ORIGEM — lista fixa não cobre as classes todas.
        ->and($ficha['partes_rotulos'])->toBe(['agravante', 'agravado', 'interessado']);
});

/**
 * 🔴 DEFEITO ACHADO NA CONFERÊNCIA #2 — o desfecho que não chegava ao cliente.
 *
 * O portal estampa **"Remetido a Outro Tribunal"** no alto da ficha: o agravo saiu do TJSP rumo ao
 * STJ. O parser lia (`situacao`), a `linha()` não emitia, e o cliente recebia um processo com cara
 * de vivo no TJSP — com julgamento, embargos e quatro petições — sem saber que ele mudou de casa.
 *
 * É a **quarta** vez que esta mesma lista branca perde dado já lido: antes foram a última
 * movimentação, os apensos e o polo, todas registradas no docblock da `linha()`.
 */
test('a situacao do processo chega ao cliente, e nao morre na lista branca', function () {
    $fonte = app(FonteRegistry::class)->get('tjsp_esaj_segundo_grau');

    $ficha = app(ProcessoParser::class)->ficha(
        file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_ficha_remetido.html'))
    );

    $bloco = $fonte->normalizar(['data' => [[
        'pagina_atual' => 1,
        'paginas' => 1,
        'total_encontrado' => 1,
        'processos' => [$ficha],
    ]]], 'sucesso');

    expect($bloco['tjsp_esaj_segundo_grau']['registros'][0])
        ->toHaveKey('situacao')
        ->and($bloco['tjsp_esaj_segundo_grau']['registros'][0]['situacao'])
        ->toBe('Remetido a Outro Tribunal');
});

/**
 * 🔴 DEFEITO ACHADO NA CONFERÊNCIA #2 — a parte BUSCADA sumia da própria busca.
 *
 * A relação do e-SAJ estampa, em cada linha, **quem é o documento consultado e em que polo**
 * (`Impetrado: Instituto Nacional do Seguro Social - Inss — CNPJ 29.979.036/0001-40`). Nós líamos
 * só a âncora — `codigo`, `foro`, `processo` — e montávamos as partes a partir da FICHA, que
 * trunca a lista atrás de um "Mais".
 *
 * Resultado medido na conferência: o INSS, que é parte nos 25 processos por construção (a busca foi
 * pelo CNPJ dele), aparecia em **14 das 25 linhas**. Em 11 o cliente não encontrava o próprio alvo
 * entre as partes — a pergunta que ele faz é justamente "meu cliente processa ou é processado?".
 *
 * ⚠️ O dado já estava na fixture desde 2026-09-06: o CNPJ do INSS aparece 28 vezes nela, e
 * `Recebido em` 25 vezes — uma por linha. Nunca foi rede, nunca foi a origem: era leitura nossa.
 */
test('cada linha da relacao carrega a parte consultada, o polo dela e o recebido em', function () {
    $itens = app(ProcessoParser::class)->itensDaRelacao(
        file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_relacao_documento.html'))
    );

    expect($itens)->toHaveCount(25);

    $primeiro = collect($itens)->firstWhere('processo', '0016833-11.2014.8.26.0000');

    expect($primeiro['parte_consultada'])->toBe('Instituto Nacional do Seguro Social - Inss')
        ->and($primeiro['parte_consultada_polo'])->toBe('Impetrado')
        // "Recebido em" é o campo do 2º grau equivalente à distribuição do 1º — e aqui a origem
        // diz, com todas as letras, que o processo NÃO foi distribuído. Frase da origem, preservada.
        ->and($primeiro['recebido_em'])->toBe('Processo não distribuído');

    // 🔴 A asserção que mede o defeito — e ela para em 23, não em 25.
    //
    // ⚠️ **Duas linhas da relação não trazem parte nenhuma, e o silêncio é da ORIGEM**: o portal
    // publica o bloco `tipoDeParticipacao` em 23 dos 25 processos desta página (os Agravos
    // `2212857-55.2026` e `2188363-29.2026` saem sem). Afirmar 25 aqui obrigaria o parser a
    // inventar o que o tribunal não serviu — o mesmo pecado do `total_movimentacoes = 0` que a
    // `linha()` já aprendeu a não cometer. Antes da correção eram 14; o teto honesto é 23.
    $comParte = collect($itens)->filter(fn (array $i) => ($i['parte_consultada'] ?? '') !== '');

    expect($comParte)->toHaveCount(23);
});

/**
 * 🔴 **A conclusão desta conferência estava ERRADA, e o teste continua por outro motivo.**
 *
 * Em 2026-09-11 descobriu-se que o `02558157000162` (que é da **Telefônica**, não do Bradesco como
 * a spec dizia) volta vazio porque o 2º grau do TJSP não acha parte por documento começado em ZERO
 * — não porque o acervo esteja vazio. O "portal e leitor concordam" era o portal concordando com o
 * próprio defeito.
 *
 * O que se trava aqui é só a LEITURA da página: o parser reconhece o "nada consta" da origem e não
 * inventa registro. Quem decide que essa página não vira veredito é o
 * `EsajDocumentoComZeroTest`, com o alvo de controle.
 */
test('o nada consta do 2o grau e honesto — portal e leitor dizem o mesmo', function () {
    $html = file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html'));
    $parser = app(ProcessoParser::class);

    expect($parser->reconhecida($html))->toBeTrue()
        ->and($parser->semResultado($html))->toBeTrue()
        ->and($parser->itensDaRelacao($html))->toBe([]);
});

/**
 * 🔴 O dado corrigido só vale se ele APARECE — e neste repositório essa é uma falha recorrente:
 * chave sem rótulo é descartada em SILÊNCIO pelas duas superfícies (o comprovante que o cliente
 * guarda, em `colunasComprovante()`, e o card da tela, no `ResultadoDetalhePresenter`). Já mordeu a
 * última movimentação, os apensos e o polo.
 *
 * Este teste existe para a conferência #2 não repetir o padrão: consertar o parser, celebrar, e o
 * cliente continuar sem ver.
 *
 * ⚠️ **A metade da tela é guard-rail de TEXTO, e é uma limitação assumida**: o mapa de rótulos é um
 * array local dentro de um método privado do presenter, então não há API para perguntar a ele. O
 * teste trava a presença do rótulo; quem quiser mudar a forma do mapa vai ter de mexer aqui também,
 * que é exatamente o aviso desejado.
 */
test('a parte consultada e a situacao tem rotulo nas duas superficies', function () {
    $colunas = (new App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte)->colunasComprovante();

    expect($colunas)->toHaveKeys(['parte_consultada', 'situacao', 'recebido_em'])
        ->and($colunas['parte_consultada'])->toBe('Parte consultada');

    $presenter = file_get_contents(base_path('app/Services/Consultas/ResultadoDetalhePresenter.php'));

    expect($presenter)->toContain("'parte_consultada' => 'Parte consultada'")
        ->and($presenter)->toContain("'recebido_em' => 'Recebido em'")
        // `situacao` já tinha rótulo antes desta conferência — travado para não sumir junto.
        ->and($presenter)->toContain("'situacao' =>");
});
