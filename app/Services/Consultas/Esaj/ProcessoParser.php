<?php

namespace App\Services\Consultas\Esaj;

/**
 * Parser do HTML do e-SAJ (SAJ/PG e SAJ/SG) — a relação de processos e a ficha de UM processo.
 *
 * 🔴 **O `raw` que sai daqui é DELIBERADAMENTE o mesmo shape do endpoint pago da InfoSimples**
 * (`tribunal/tjsp/primeiro-grau`): `data[0].processos[]`, com `ultimas_movimentacoes` como
 * `[{data, movimento}]`. Não é coincidência nem preguiça — é o que permite ao
 * `ProcessosDeRelacaoSimples` e ao `PersistenciaProcessos` continuarem funcionando sem uma linha
 * de mudança, e o que torna a troca de origem reversível: se o portal fechar, volta-se ao provedor
 * pago trocando o `provider()` da fonte, e nada acima percebe.
 *
 * ## O que foi MEDIDO em 2026-09-01, no processo 0041913-62.2006.8.26.0224
 *
 * Contra a fixture PAGA do mesmo processo (`tests/Fixtures/Consultas/tjsp_primeiro_grau_por_processo.json`):
 *
 * | campo | InfoSimples (R$ 0,20) | aqui (R$ 0,00) |
 * |---|---|---|
 * | classe · assunto · foro · vara · juiz | ✅ | ✅ idêntico |
 * | valor da ação | R$ 724.808,06 | R$ 724.808,06 |
 * | distribuição · controle · área | ✅ | ✅ idêntico |
 * | **movimentações** | **5** (teto do endpoint) | **105** |
 * | **teor do ato** | ✅ só no que cabe na janela (1 ato) | ✅ os 8 atos que têm teor |
 *
 * Ou seja: a origem gratuita não empata com a paga, **ganha dela**. O teto de 5 é do endpoint do
 * provedor, não do portal — é a limitação que o doc do monitoramento chama de "não amplia a janela
 * de 5", e a razão de `possivel_lacuna` existir. Aqui a janela é o processo inteiro.
 *
 * ⚠️ **A linha do teor já esteve ERRADA aqui** (marcava ❌ para a InfoSimples). O provedor embute o
 * teor no próprio `movimento`, igual ao portal — 65 de 755 movimentos nas 7 fixtures pagas, ~1 em
 * 12. O que muda é quantos atos entram, não se o campo existe: 1 contra 8 neste processo.
 *
 * ## Armadilhas medidas
 *
 * ⚠️ **Este parser assume UTF-8 e não negocia.** Quem normaliza é `EsajProvider::corpo()`, porque
 * é lá que o cabeçalho da resposta existe — e ele mente nas duas direções (o e-SAJ anuncia
 * ISO-8859-1 e entrega UTF-8; o eproc entrega latin-1 de verdade). 🔴 Alimentar este parser com
 * latin-1 não estoura nada: os padrões usam `/u` e o PCRE devolve `null` em silêncio sobre bytes
 * inválidos, apagando exatamente os campos acentuados. Medido em 2026-09-01: ficha voltou sem
 * classe, sem órgão julgador e com 1 movimentação em vez de 10.
 *
 * ⚠️ **A ficha não é endereçável por número.** O par `(processo.codigo, processo.foro)` é a chave
 * real, e o `codigo` é opaco e ESTÁVEL por processo. Quem só tem o número CNJ passa antes pelo
 * `search.do?cbPesquisa=NUMPROC`, que responde `302` para o `show.do` certo. É por isso que o
 * provider guarda `codigo`/`foro` no registro: a segunda varredura do mesmo processo pula a busca.
 *
 * ⚠️ **`Não existem informações disponíveis para os parâmetros informados`** é o "nada consta" do
 * portal, e vem com `200`. Confundir com falha técnica transformaria acervo vazio em `retry`
 * eterno; confundir falha com vazio afirmaria ausência de processo sem ter lido a página.
 */
class ProcessoParser
{
    /** Marcador de "nada consta" do e-SAJ — texto do portal, `200` na mesma resposta. */
    private const SEM_RESULTADO = 'Não existem informações disponíveis para os parâmetros informados';

    /**
     * Campos escalares da ficha, por `id` do elemento. A chave da esquerda é a nossa (e casa com
     * o que `ProcessosDeRelacaoSimples` procura); a da direita é o `id` do e-SAJ.
     */
    private const CAMPOS_FICHA = [
        'processo' => ['numeroProcesso'],
        'classe' => ['classeProcesso'],
        'assunto' => ['assuntoProcesso'],
        // 🔴 Candidatos em ORDEM, porque o 1º e o 2º grau nomeiam a mesma coisa diferente: o
        // `cpopg` diz `varaProcesso`/`juizProcesso` e o `cposg` diz `orgaoJulgadorProcesso`/
        // `relatorProcesso`. Medido em 2026-09-01 no `2210819-07.2025.8.26.0000`. Sem o segundo
        // candidato, a ficha de 2º grau nasceria sem órgão julgador e sem relator — os dois campos
        // que identificam o recurso.
        'foro' => ['foroProcesso', 'secaoProcesso'],
        'vara' => ['varaProcesso', 'orgaoJulgadorProcesso'],
        'juiz' => ['juizProcesso', 'relatorProcesso'],
        'valor_acao' => ['valorAcaoProcesso'],
        'distribuicao' => ['dataHoraDistribuicaoProcesso'],
        'controle' => ['numeroControleProcesso'],
        'area' => ['areaProcesso'],
        'situacao' => ['situacaoProcesso'],
        'outros_numeros' => ['outrosNumerosProcesso'],
    ];

    /**
     * Blocos tabulares da ficha, por TÍTULO do `<h2 class="subtitle tituloDoBloco">`.
     *
     * 🔴 São os campos que a InfoSimples entrega e a primeira versão desta fonte NÃO entregava —
     * medido em 2026-09-01 contra `tests/Fixtures/Consultas/tjsp_primeiro_grau_p3.json`. Um deles,
     * `apensos`, alimenta `VinculosProcesso` e a tela de apensos descobertos: sem ele, trocar a
     * origem paga pela gratuita apagaria uma feature inteira EM SILÊNCIO — que é o modo exato como
     * "de graça" vira "pior".
     *
     * A chave é a nossa (e casa com `chavesExtras()` de `ProcessosDeRelacaoSimples`); o valor é
     * `[título do bloco, [colunas na ordem da tabela]]`.
     */
    private const BLOCOS_FICHA = [
        'peticoes_diversas' => ['Petições diversas', ['data', 'tipo']],
        'incidentes' => ['Incidentes, ações incidentais, recursos e execuções de sentenças', ['recebido_em', 'classe']],
        'apensos' => ['Apensos, Entranhados e Unificados', ['numero', 'classe', 'apensamento', 'motivo']],
        'audiencias' => ['Audiências', ['data', 'audiencia', 'situacao', 'quantidade_pessoas']],
        'historico_classes' => ['Histórico de classes', ['data', 'tipo', 'classe', 'area', 'motivo']],
    ];

    /** A página é um "nada consta" legítimo da origem (e não uma falha de leitura)? */
    public function semResultado(string $html): bool
    {
        return str_contains($this->texto($html), self::SEM_RESULTADO);
    }

    /**
     * A página foi RECONHECIDA como e-SAJ?
     *
     * Vale para os dois desfechos: a ficha (tem `numeroProcesso`), a relação (tem âncora de
     * `processo.codigo`) e o vazio declarado. Página que não é nenhum dos três é layout novo,
     * WAF ou erro — e vira `retry`, nunca "nada consta".
     */
    public function reconhecida(string $html): bool
    {
        return $this->semResultado($html)
            || str_contains($html, 'id="numeroProcesso"')
            // 🔴 A ficha de INCIDENTE (cumprimento de sentença, execução de sentença, recurso) não
            // tem `numeroProcesso`: o número mora dentro do `unj-larger`, entre parênteses. Medido
            // em 2026-09-01 num censo de 99 processos reais do TJSP tirados do DJEN — **16 deles**
            // vinham nesse layout. Sem esta linha, um sexto do acervo ativo caía em `retry` eterno
            // ou (pior) virava registro meio-vazio, sem classe, sem assunto e sem juiz.
            || str_contains($html, 'id="containerDadosPrincipaisProcesso"')
            || str_contains($html, 'processo.codigo=');
    }

    /**
     * A ficha existe, mas o conteúdo está atrás da SENHA do processo (segredo de justiça / Res.
     * 121 do CNJ)?
     *
     * 🔴 **Não é "nada consta" e não é falha nossa.** É um terceiro desfecho, e precisa de nome
     * próprio: 21 dos 99 processos ativos medidos em 2026-09-01 respondem assim. O portal devolve
     * `200` com o cabeçalho da ficha VAZIO e o `popupSenha` no lugar das movimentações.
     *
     * ⚠️ Para comparação — a InfoSimples cobra R$ 0,20 por este mesmo processo e devolve
     * `code 200` com **todos os campos em branco** (medido no `1008102-66.2025.8.26.0309`), o que
     * um consumidor desatento lê como "processo sem movimentação". Declarar a parede é mais
     * honesto que fingir que se leu.
     */
    public function acessoRestrito(string $html): bool
    {
        return str_contains($html, 'id="containerDadosPrincipaisProcesso"')
            && ! str_contains($html, 'id="tablePartesPrincipais"')
            && ! str_contains($html, 'id="tabelaTodasMovimentacoes"')
            && ! str_contains($html, 'id="tabelaUltimasMovimentacoes"');
    }

    /**
     * Itens da RELAÇÃO de processos (`search.do` por documento/nome/OAB).
     *
     * Devolve só o par de endereçamento e o número: os campos da linha existem, mas são um
     * resumo do que a ficha traz completo, e misturar as duas origens produziria registro
     * meio-cheio quando o drill for truncado pelo teto.
     *
     * @return list<array{codigo: string, foro: string, processo: string}>
     */
    /**
     * A página é a RELAÇÃO paginada, ou o e-SAJ pulou direto para a ficha?
     *
     * 🔴 Quando o documento da parte tem **exatamente um** processo, o `search.do` não devolve
     * lista nenhuma: redireciona para a ficha. Sem distinguir os dois, `itensDaRelacao()` lia as
     * âncoras que a FICHA tem para apenso e incidente e devolvia o processo errado — ou zero, e
     * zero aqui é "nada consta" falso num produto de prazo. Medido em 2026-09-01 com dois CPFs
     * reais: um devolvia o incidente linkado no lugar do processo, o outro devolvia nada.
     *
     * `listagemDeProcessos` só existe na relação; `containerDadosPrincipaisProcesso` só na ficha.
     */
    public function relacaoDeProcessos(string $html): bool
    {
        return str_contains($html, 'id="listagemDeProcessos"')
            || str_contains($html, 'id="contadorDeProcessos"');
    }

    public function paginaDaRelacao(string $html): ?int
    {
        if (preg_match('/class="[^"]*\bpaginaAtual\b[^"]*"[^>]*>\s*(\d+)/u', $html, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public function itensDaRelacao(string $html): array
    {
        // Uma âncora por processo. O href carrega o endereço da ficha, e é o único lugar da
        // página onde os pedaços aparecem juntos.
        //
        // 🔴 `processo.foro` é OPCIONAL, e a ausência dele não é dado faltando: **2ª instância
        // não tem foro**. O `cposg` do TJSP (SAJ5) endereça só por `processo.codigo`, e enquanto
        // o foro era obrigatório neste regex a relação casava 0 de 25 âncoras — a página vinha
        // certa, com 493 processos declarados, e nós líamos vazio. Foi essa leitura que virou
        // "o cposg não indexa por documento" em 2026-09-01 e manteve o TJSP 2º grau na fonte
        // paga por mais cinco dias. Os SAJ6 (`cposg5`/`cposgcr`) MANDAM o foro e continuam
        // casando pelo mesmo caminho — medido: TJCE 25 âncoras com foro, TJSP 25 sem.
        preg_match_all(
            '/href="[^"]*?processo\.codigo=([A-Z0-9]+)[^"]*"/i',
            $html,
            $ancoras,
            PREG_SET_ORDER,
        );

        $itens = [];
        foreach ($ancoras as $ancora) {
            $codigo = $ancora[1];

            // A mesma âncora aparece duas vezes por linha (número e resumo). Chave por código
            // porque é ele que endereça — deduplicar por número perderia processo desmembrado.
            preg_match('/processo\.foro=(\d+)/i', $ancora[0], $comForo);

            $itens[$codigo] ??= array_merge(
                ['codigo' => $codigo, 'foro' => $comForo[1] ?? '', 'processo' => ''],
                $this->linhaDaRelacao($html, $codigo),
            );
        }

        // O número CNJ mora no texto da âncora, não no href.
        preg_match_all(
            '/processo\.codigo=([A-Z0-9]+)[^>]*>\s*([\d.\-]{20,25})\s*</i',
            $html,
            $numeros,
            PREG_SET_ORDER,
        );

        foreach ($numeros as $numero) {
            if (isset($itens[$numero[1]]) && $itens[$numero[1]]['processo'] === '') {
                $itens[$numero[1]]['processo'] = trim($numero[2]);
            }
        }

        return array_values($itens);
    }

    /**
     * O que a LINHA da relação diz, e a âncora não: quem é a parte consultada, em que polo ela
     * está, e quando o processo foi recebido.
     *
     * 🔴 **A parte buscada sumia da própria busca.** Até a conferência #2 (TJSP 2º grau,
     * 2026-09-11) esta função não existia: líamos só `codigo`, `foro` e `processo` da âncora, e as
     * partes vinham da FICHA — que trunca a lista atrás de um "Mais". Medido no INSS
     * (`29979036000140`), que é parte nos 25 processos por construção: ele aparecia em **14 das
     * 25 linhas**. Em 11 o cliente não achava o próprio alvo entre as partes, que é exatamente a
     * pergunta que ele faz ao comprar ("meu cliente processa ou é processado?").
     *
     * O dado sempre esteve na página que já baixávamos: a fixture de 2026-09-06 traz o CNPJ do
     * INSS 28 vezes e `Recebido em` 25 vezes, uma por linha.
     *
     * ⚠️ **Silêncio da origem é silêncio nosso.** O portal publica o bloco da parte em 23 das 25
     * linhas — dois Agravos saem sem —, e aqui isso vira string vazia, que o `array_filter` da
     * `linha()` descarta. Preencher no chute repetiria o `total_movimentacoes = 0` sobre trilha
     * não servida.
     *
     * `recebido_em` é o campo do 2º grau equivalente à distribuição do 1º, e a origem escreve nele
     * tanto a data quanto a frase `Processo não distribuído` — que é informação, não vazio.
     *
     * @return array{parte_consultada: string, parte_consultada_polo: string, recebido_em: string}
     */
    private function linhaDaRelacao(string $html, string $codigo): array
    {
        $vazio = ['parte_consultada' => '', 'parte_consultada_polo' => '', 'recebido_em' => ''];

        // O bloco da linha vai do `divProcesso{codigo}` até o começo do próximo — é o único
        // recorte que garante que a parte lida pertence a ESTE processo e não ao vizinho.
        if (! preg_match(
            '/id="divProcesso'.preg_quote($codigo, '/').'".*?(?=id="divProcesso|\z)/si',
            $html,
            $bloco,
        )) {
            return $vazio;
        }

        $linha = $bloco[0];

        $polo = preg_match('/class="[^"]*tipoDeParticipacao[^"]*"[^>]*>(.*?)<\/label>/si', $linha, $m)
            ? rtrim($this->texto($m[1]), ':')
            : '';

        // O nome e o documento moram no MESMO `div`, separados por um `<br/>`. Cortar no `<br`
        // preserva a razão social sem colar o "CNPJ 29.979.036/0001-40" no fim dela.
        // 🔴 O portal RENOMEIA o mesmo elemento entre os graus: `nomeParticipante` no `cposg`,
        // `nomeParte` no `cpopg` — e `dataLocalDistribuicao` ganha o sufixo `Processo` no 1º grau.
        // Casar só a grafia do 2º grau deixaria o 1º sem parte, em silêncio, que é o modo de falha
        // que esta conferência inteira existe para caçar.
        $nome = preg_match('/class="[^"]*nome(?:Participante|Parte)[^"]*"[^>]*>(.*?)<\/div>/si', $linha, $m)
            ? $this->texto(preg_split('/<br\s*\/?>/i', $m[1])[0] ?? '')
            : '';

        $recebido = preg_match('/class="[^"]*dataLocalDistribuicao(?:Processo)?[^"]*"[^>]*>(.*?)<\/div>/si', $linha, $m)
            ? $this->texto($m[1])
            : '';

        return [
            'parte_consultada' => $nome,
            'parte_consultada_polo' => $polo,
            'recebido_em' => $recebido,
        ];
    }

    /**
     * Total de processos que a origem diz existir para a busca — não o que veio nesta página.
     *
     * Serve ao aviso de continuação: a relação pagina de 25 em 25, e afirmar como total o que
     * coube na página 1 subdeclararia o acervo (medido: 1.000 processos numa parte grande).
     */
    public function totalDaRelacao(string $html): ?int
    {
        // ⚠️ Ancorado no `id="contadorDeProcessos"`, e NÃO na frase "Processos encontrados".
        // Medido em 2026-09-01: o número vem ANTES da frase ("1000 Processos encontrados"), e a
        // primeira versão deste método casava o "1" de "Mostrando de 1 até 25" logo depois dela —
        // declarava 1 processo numa parte com 1.000. Erro silencioso e do pior tipo: some no teste
        // de acervo pequeno, onde 1 página realmente é o total.
        if (preg_match('/id="contadorDeProcessos"[^>]*>\s*([\d.]+)/i', $html, $m)) {
            return (int) str_replace('.', '', $m[1]);
        }

        // 🔴 O 2º GRAU não tem `contadorDeProcessos` — nem o SAJ5 do TJSP nem os SAJ6. Ele
        // declara o total em `class="resultadoPaginacao"`, e sem esta segunda leitura o
        // `abrirRelacao()` caía em `count($itens)` = 25 e anunciava **1 página** sobre acervo de
        // centenas. Não era hipótese: as 5 fontes SAJ6 de 2º grau já vendiam assim — medido em
        // 2026-09-06 na fixture do TJCE, que declara 431 e era lida como 25.
        //
        // Ancorado na CLASSE + a palavra "Processos", pelo mesmo motivo do contador acima: solto,
        // o número casaria o "1" de "Mostrando de 1 até 25", que vem logo depois na mesma caixa.
        if (preg_match('/resultadoPaginacao[^>]*>\s*([\d.]+)\s*Processos/i', $html, $m)) {
            return (int) str_replace('.', '', $m[1]);
        }

        return null;
    }

    /**
     * A ficha COMPLETA de um processo, no shape de um registro da relação da InfoSimples.
     *
     * @return array<string, mixed>
     */
    public function ficha(string $html): array
    {
        $registro = [];

        foreach (self::CAMPOS_FICHA as $nosso => $candidatos) {
            foreach ($candidatos as $id) {
                if (($valor = $this->porId($html, $id)) !== null) {
                    $registro[$nosso] = $valor;
                    break;
                }
            }
        }

        // O valor formatado ("R$ 724.808,06") não serve para conta: o trait procura primeiro o
        // `normalizado_*`, exatamente como a InfoSimples entrega. Converter aqui, uma vez, evita
        // que cada consumidor erre a escala do milhar brasileiro.
        if (isset($registro['valor_acao'])) {
            $registro['normalizado_valor_acao'] = $this->valorNumerico($registro['valor_acao']);
        }

        // Layout de INCIDENTE: preenche o que o cabeçalho reduzido não tem por `id`.
        $registro += $this->cabecalhoDeIncidente($html);

        $partes = $this->partes($html);
        $registro += $partes;

        // 🔴 Quais chaves do registro são PARTE — declarado, não adivinhado.
        //
        // O rótulo do polo no e-SAJ é a classe processual, e o universo é aberto: num censo de 43
        // fichas reais do TJSP (2026-09-01) apareceram `exeqte`, `exectdo`, `reqte`, `reqdo`,
        // `reqda`, `exectda`, `perito`, `interesdo`, `terintcer`, `gestor`, `conftefato` e
        // `conjuge`. A lista fixa de `ProcessosDeRelacaoSimples::chavesPolo()` conhece 4 deles —
        // os outros 8 seriam extraídos aqui e DESCARTADOS na fonte, em silêncio, levando junto o
        // réu do processo. Quem sabe o que é parte é quem leu a tabela; por isso a lista viaja
        // com o registro em vez de ser mantida à mão em outro arquivo.
        $registro['partes_rotulos'] = array_keys($partes);
        $registro['ultimas_movimentacoes'] = $this->movimentacoes($html);

        // 🔴 Trilha AUSENTE ≠ trilha vazia, e do vazio não dá para deduzir qual das duas é.
        //
        // Medido no lote 618 (2026-09-10): o `1008315-79.2019.8.26.0019` veio na véspera com 92
        // movimentações numa ficha de 163 KB e voltou com 59 KB, boa em todo o resto (partes,
        // apensos, valor da ação) e SEM nenhuma âncora de movimentação. Quem lê a lista vazia
        // conclui "nada aconteceu" — afirmação falsa sobre um feito com 92 atos, num produto de
        // prazo. É a mesma cegueira que o eproc declara em `janela_movimentacoes`; a diferença é
        // que lá a janela é rasa por contrato e aqui ela simplesmente não veio.
        // ⚠️ Campo PRÓPRIO, e não o `janela_movimentacoes` do eproc, embora a cegueira seja irmã.
        // Lá a janela é ESTRUTURAL e contratual ("os 10 últimos eventos públicos"), e é o que liga
        // o bloco "Histórico completo" — que oferece a CHAVE DO EPROC. Marcar este caso com aquele
        // campo faria a tela pedir uma credencial do eproc num processo do e-SAJ, comprando nada.
        // Aqui o fato é outro: nesta captura a origem não serviu a lista, e na próxima pode servir.
        if (! $this->serviuMovimentacoes($html)) {
            $registro['movimentacoes_nao_servidas'] = true;
        }

        $registro['sistema_migrado'] = $this->migracao($registro['ultimas_movimentacoes']);

        foreach (self::BLOCOS_FICHA as $chave => [$titulo, $colunas]) {
            $registro[$chave] = $this->bloco($html, $titulo, $colunas);
        }

        $registro += $this->ligacoes($html);

        return array_filter($registro, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Cabeçalho da ficha de INCIDENTE — o layout sem `numeroProcesso`.
     *
     * O e-SAJ tem dois cabeçalhos, separados no HTML pelos comentários `<!--principal -->` e
     * `<!-- incidente -->`. No do incidente, classe e número vêm juntos num só `unj-larger`
     * ("Cumprimento de sentença&nbsp;(0003299-55.2016.8.26.0347)"), a situação vem num `unj-tag`
     * sem `id`, e o tipo ("Execução de Sentença") num `unj-label` sem `id`.
     *
     * 🔴 Só preenche o que ainda NÃO veio por `id`: numa ficha principal este bloco existe vazio,
     * e sobrescrever apagaria o dado bom.
     *
     * @return array<string, string>
     */
    private function cabecalhoDeIncidente(string $html): array
    {
        if (! preg_match('/<!--\s*incidente\s*-->(.*?)<\/div>\s*<\/div>/si', $html, $bloco)) {
            return [];
        }

        $trecho = $bloco[1];
        $achados = [];

        if (preg_match('/class="unj-larger"[^>]*>(.*?)<\/span>/si', $trecho, $m)) {
            $texto = $this->texto($m[1]);

            // "Cumprimento de sentença (0003299-55.2016.8.26.0347)" => classe + número.
            if (preg_match('/^(.*?)\s*\((\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})\)$/u', $texto, $par)) {
                $achados['processo'] = $par[2];
                $achados['classe'] = trim($par[1]);
            } elseif ($texto !== '') {
                $achados['classe'] = $texto;
            }
        }

        if (preg_match('/class="unj-tag"[^>]*>(.*?)<\/span>/si', $trecho, $m)) {
            $achados['situacao'] = $this->texto($m[1]);
        }

        if (preg_match('/class="unj-label"[^>]*>(.*?)<\/span>/si', $trecho, $m)) {
            $achados['tipo_incidente'] = $this->texto($m[1]);
        }

        return array_filter($achados, fn ($v) => $v !== '');
    }

    /**
     * Os dois vínculos que o e-SAJ declara no CABEÇALHO, cada um com sua âncora própria.
     *
     * - `.processoPaiApenso` ("Apensado ao") => `apensado`, a string única que `VinculosProcesso`
     *   converte em `ProcessoVinculo::TIPO_APENSADO_A`. É a MESMA chave da InfoSimples;
     * - `.processoPrinc` ("Processo principal") => `processo_principal`, o feito de onde o
     *   incidente saiu. ⚠️ **Não é apenso**, e mapeá-lo para `apensado` faria a linha do tempo
     *   dizer "Este processo foi apensado a outro" sobre um cumprimento de sentença — afirmação
     *   errada sobre o feito do cliente. Chave própria, preservada em `extras`.
     *
     * @return array<string, string>
     */
    private function ligacoes(string $html): array
    {
        $mapa = ['apensado' => 'processoPaiApenso', 'processo_principal' => 'processoPrinc'];
        $achados = [];

        foreach ($mapa as $chave => $classe) {
            if (preg_match('/class="'.$classe.'"[^>]*>(.*?)<\/a>/si', $html, $m)) {
                $numero = $this->texto($m[1]);

                if (preg_match('/\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}/', $numero)) {
                    $achados[$chave] = $numero;
                }
            }
        }

        return $achados;
    }

    /**
     * Um bloco tabular da ficha (petições, incidentes, apensos, audiências, histórico de classes).
     *
     * Todos têm a mesma anatomia: um `<h2 class="subtitle tituloDoBloco">TÍTULO</h2>` e, logo
     * depois, UMA tabela. As linhas de cabeçalho vêm com `class="label"` e as separadoras com
     * `aria-hidden`; nenhuma das duas é dado.
     *
     * ⚠️ **Linha de placeholder não é registro.** Quando não há nada, o portal escreve uma linha
     * única "Não há processos apensados…" / "Não há Audiências futuras…". A InfoSimples devolve
     * esse texto como se fosse uma petição de verdade (`{"data": "Não há petições diversas…",
     * "tipo": null}` na fixture paga) — aqui ela é descartada, de propósito. É divergência
     * consciente do shape pago: repetir o defeito só para "ficar igual" poria uma frase de aviso
     * dentro de uma lista de datas.
     *
     * @param  list<string>  $colunas
     * @return list<array<string, string>>
     */
    private function bloco(string $html, string $titulo, array $colunas): array
    {
        $padrao = '/tituloDoBloco"[^>]*>\s*'.preg_quote($titulo, '/').'\s*<\/h2>(.*?)<\/table>/si';

        if (! preg_match($padrao, $html, $trecho)) {
            return [];
        }

        preg_match_all('/<tr\b(.*?)<\/tr>/si', $trecho[1], $linhas, PREG_SET_ORDER);

        $registros = [];
        foreach ($linhas as $linha) {
            if (preg_match('/^[^>]*(class="label"|aria-hidden)/i', $linha[1])) {
                continue;
            }

            preg_match_all('/<t[dh][^>]*>(.*?)<\/t[dh]>/si', $linha[0], $celulas);

            // Menos células que colunas é a linha de placeholder ("Não há …"), que ocupa a tabela
            // inteira com um `colspan`.
            if (count($celulas[1]) < count($colunas)) {
                continue;
            }

            $registro = [];
            foreach ($colunas as $i => $coluna) {
                $registro[$coluna] = $this->texto($celulas[1][$i]);
            }

            // O número do processo do bloco de incidentes mora no texto da âncora, junto da
            // classe: "Cumprimento de sentença (0018563-28.2026.8.26.0100)".
            if (isset($registro['classe']) && preg_match('/^(.*?)\s*\((\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4})\)$/u', $registro['classe'], $par)) {
                $registro['classe'] = trim($par[1]);
                $registro['numero'] ??= $par[2];
            }

            if (implode('', $registro) === '') {
                continue;
            }

            $registros[] = $registro;
        }

        return $registros;
    }

    /**
     * Partes do processo, com o rótulo da origem virando chave.
     *
     * O e-SAJ nomeia o polo pela CLASSE processual ("Exeqte"/"Reqdo" na execução fiscal,
     * "Autor"/"Réu" no cível), e é assim que a InfoSimples entrega. Manter o rótulo original é o
     * que faz `chavesPolo()` do trait continuar reconhecendo os dois lados sem tabela de/para.
     *
     * @return array<string, string>
     */
    private function partes(string $html): array
    {
        if (! preg_match('/id="tablePartesPrincipais".*?<\/table>/si', $html, $tabela)) {
            return [];
        }

        preg_match_all('/<tr.*?<\/tr>/si', $tabela[0], $linhas);

        $partes = [];
        foreach ($linhas[0] as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $linha, $celulas);

            if (count($celulas[1]) < 2) {
                continue;
            }

            $rotulo = $this->chaveDoRotulo($this->texto($celulas[1][0]));
            $nome = $this->texto($celulas[1][1]);

            if ($rotulo === '' || $nome === '') {
                continue;
            }

            // Mesma parte repetida (litisconsórcio) empilha em vez de sobrescrever: perder o
            // segundo réu é perder metade do polo.
            $partes[$rotulo] = isset($partes[$rotulo]) ? $partes[$rotulo].' | '.$nome : $nome;
        }

        return $partes;
    }

    /**
     * TODAS as movimentações, da mais nova para a mais antiga.
     *
     * 🔴 Aqui mora a vantagem sobre o provedor pago: a origem entrega o histórico inteiro (105
     * no processo medido, contra 5 do endpoint pago) e, em parte delas, o **teor do ato** inline
     * ("Teor do ato: Vistos. Cuida-se de embargos..."). O classificador de tier e a linha do tempo
     * passam a ler o ato, não só o rótulo.
     *
     * A data fica em `dd/mm/aaaa` de propósito: quem converte é `DataBr::parse`, na fonte, e
     * duplicar a conversão aqui criaria dois lugares para errar o mês.
     *
     * @return list<array{data: string, movimento: string}>
     */
    /**
     * A página trouxe a ÂNCORA da trilha, ou nem isso?
     *
     * ⚠️ São as mesmas âncoras de `movimentacoes()` de propósito: o que decide "não veio" tem de
     * ser exatamente o que decide "de onde ler", senão as duas respostas divergem no dia em que o
     * portal mudar de layout — e divergir aqui significa declarar íntegra uma trilha decepada.
     */
    private function serviuMovimentacoes(string $html): bool
    {
        if (str_contains($html, 'movimentacaoProcesso') || str_contains($html, 'containerMovimentacao')) {
            return true;
        }

        foreach (['tabelaTodasMovimentacoes', 'tabelaUltimasMovimentacoes'] as $id) {
            if (str_contains($html, 'id="'.$id.'"')) {
                return true;
            }
        }

        return false;
    }

    /**
     * O processo SAIU deste sistema — e por isso a trilha daqui não cresce mais.
     *
     * 🔴 Medido em 06/11/2026 no TJAM `0635409-07.2017.8.04.0001`: o e-SAJ entrega 119
     * movimentações e a última é o próprio ato `31/10/2025 Processo transferido para o PROJUDI`;
     * o DataJud do CNJ tem o mesmo auto até **29/10/2026**, com 214. Sem esta declaração o
     * monitoramento mostra um feito que parou de se mover e a leitura honesta da tela é "nada
     * aconteceu" — falso por doze meses, no produto em que isso significa perder prazo.
     *
     * ⚠️ **Só declara quando a transferência é o ato MAIS NOVO da trilha.** Havendo ato posterior,
     * a origem seguiu publicando e o corte não existe; afirmá-lo seria o defeito espelho do
     * horizonte inventado (ver `LinhaDoTempoProcesso::horizonte()`).
     *
     * ⚠️ **E não é `janela_movimentacoes`**, pelo motivo escrito acima em `ficha()`: aquele campo
     * liga o bloco que vende a CHAVE DO EPROC, e aqui não há chave que compre nada — o histórico
     * seguinte está em OUTRO sistema do tribunal, e na base do CNJ.
     *
     * @param  array<int, array<string, string>>  $movimentacoes
     * @return array{sistema: string, data: string}|null
     */
    private function migracao(array $movimentacoes): ?array
    {
        $primeira = $movimentacoes[0] ?? null;

        if (! is_array($primeira)) {
            return null;
        }

        // A grafia da origem: "Processo transferido para o PROJUDI". Exige o verbo de
        // transferência, para não morder petição que só MENCIONA o outro sistema.
        if (! preg_match('/\btransferid[oa]\s+(?:para|ao)\s+(?:o\s+|a\s+)?(?:sistema\s+)?([\p{Lu}][\p{Lu}\d.\-]{2,})/u',
            (string) ($primeira['movimento'] ?? ''), $achado)) {
            return null;
        }

        return ['sistema' => rtrim($achado[1], '.'), 'data' => (string) ($primeira['data'] ?? '')];
    }

    private function movimentacoes(string $html): array
    {
        // 🔴 O 2º grau NÃO pode ser recortado pelo `<tbody>`. As páginas de AJAX vêm concatenadas
        // pelo provider, e **só a primeira traz o `<tbody id="tabelaMovimentacoesAjax">`** — da
        // segunda em diante o portal devolve `<tr>` soltos, sem tabela em volta. Medido em
        // 2026-09-01: recortar pelo tbody entregava 5 atos de um recurso com 19, ou seja,
        // exatamente a janela da fonte paga que esta origem existe para superar. Por isso, quando
        // as linhas têm a classe `movimentacaoProcesso`, elas são lidas DIRETO, onde estiverem.
        if (str_contains($html, 'movimentacaoProcesso')) {
            preg_match_all('/<tr[^>]*class="[^"]*movimentacaoProcesso[^"]*".*?<\/tr>/si', $html, $linhas);
        } else {
            $bloco = null;

            foreach (['tabelaTodasMovimentacoes', 'tabelaUltimasMovimentacoes'] as $id) {
                if (preg_match('/id="'.$id.'".*?<\/tbody>/si', $html, $achado)) {
                    $bloco = $achado[0];
                    break;
                }
            }

            if ($bloco !== null) {
                preg_match_all('/<tr.*?<\/tr>/si', $bloco, $linhas);
            } elseif (str_contains($html, 'containerMovimentacao')) {
                // 1º grau do TJSP sob demanda (2026-10-01): páginas de AJAX concatenadas, a 1ª em
                // `tabelaPrimeiraPaginaMovimentacoes`, as seguintes em `<tr>` soltos. ⚠️ Só depois
                // das tabelas acima: a ficha ANTIGA usa a mesma classe nas duas (últimas + todas),
                // e ler pela classe ali duplicaria as 5 últimas.
                preg_match_all('/<tr[^>]*class="[^"]*containerMovimentacao[^"]*".*?<\/tr>/si', $html, $linhas);
            } else {
                return [];
            }
        }

        $movimentacoes = [];
        foreach ($linhas[0] as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $linha, $celulas);

            if (count($celulas[1]) < 3) {
                continue;
            }

            $data = $this->texto($celulas[1][0]);
            $texto = $this->texto($celulas[1][2]);

            if (! preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $data) || $texto === '') {
                continue;
            }

            $movimentacoes[] = ['data' => $data, 'movimento' => $texto];
        }

        return $movimentacoes;
    }

    /**
     * O código opaco que endereça as movimentações do 2º grau (`cdProcessoMovimentacoes`).
     *
     * 🔴 No `cposg` a ficha vem SEM movimentação nenhuma: o portal carrega as linhas por AJAX,
     * de 5 em 5, atrás de um `carregarMovimentacoesAjax.do?cdProcesso=…`. Medido em 2026-09-01 no
     * `2210819-07.2025.8.26.0000` — a ficha traz partes, relator e órgão julgador, e a tabela de
     * atos simplesmente não existe no HTML. Quem parar na ficha declara "processo sem
     * movimentação" sobre um recurso com 19 atos.
     */
    public function codigoDasMovimentacoes(string $html): ?string
    {
        if (! preg_match("/cdProcessoMovimentacoes\s*=\s*'([A-Z0-9]+)'/i", $html, $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * O cursor da PRÓXIMA página de movimentações do 2º grau, ou `null` quando acabou.
     *
     * O portal pagina de 5 em 5 e só o link "Mais" carrega o cursor seguinte. Parar na primeira
     * página devolveria exatamente a janela de 5 da fonte paga — perdendo o motivo de existir
     * desta fonte.
     */
    public function cursorDasMovimentacoes(string $html): ?string
    {
        // 1º grau do TJSP (2026-10-01): da 2ª página em diante o cursor vem no mesmo `data-cursor`
        // (linha `trCursorMovimentacoes`), mas a 1ª o entrega num input oculto.
        if (! preg_match('/data-cursor="([^"]+)"/', $html, $m)
            && ! preg_match('/id="cursorMovimentacoesPaginado"\s+value="([^"]+)"/', $html, $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * O código que endereça a trilha do 1º grau quando ela vem SOB DEMANDA (`processo.codigo`).
     *
     * 🔴 Medido em 2026-10-01 no TJSP: o `show.do` do `cpopg` passou a vir com o botão "Exibir
     * movimentações" e a lista vazia; as linhas moram em `carregarMovimentacoesAjax.do`, que o
     * botão chama com o `codigoProcesso` declarado em `$.saj.movimentacoes`. Só vale com o botão
     * na página — ficha que já trouxe a trilha não deve gerar requisição a mais.
     */
    public function codigoDasMovimentacoesSobDemanda(string $html): ?string
    {
        if (! str_contains($html, 'btnExibirMovimentacoes')
            || ! preg_match("/\\\$\.saj\.movimentacoes\s*=\s*\{\s*codigoProcesso:\s*'([A-Z0-9]+)'/i", $html, $m)) {
            return null;
        }

        return $m[1];
    }

    /** Conteúdo textual do elemento de `id` informado. */
    private function porId(string $html, string $id): ?string
    {
        // ⚠️ `[^>]*` não serve: o portal põe HTML dentro de atributo (tooltip com `<div>`), e o
        // casador pararia no `>` de dentro das aspas, começando a captura no meio do atributo.
        // Aqui as aspas são consumidas inteiras antes de aceitar o `>` que fecha a tag.
        if (! preg_match('/id="'.preg_quote($id, '/').'"(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>(.*?)<\/(?:span|div|td)>/si', $html, $m)) {
            return null;
        }

        $valor = $this->texto($m[1]);

        return $valor === '' ? null : $valor;
    }

    /**
     * "R$ 724.808,06" => 724808.06.
     *
     * Ponto é milhar e vírgula é decimal — inverter a regra pelo padrão de `floatval` leria o
     * valor da causa como 724,00 e o número apareceria em tela mil vezes menor.
     */
    private function valorNumerico(string $formatado): ?float
    {
        if (! preg_match('/([\d.]+,\d{2}|\d+)/u', $formatado, $m)) {
            return null;
        }

        return (float) str_replace(',', '.', str_replace('.', '', $m[1]));
    }

    /**
     * Rótulo do polo ("Exeqte:", "Réu") vira chave estável (`exeqte`, `reu`).
     *
     * Sem acento e sem pontuação porque é chave de array comparada com `chavesPolo()` — "Réu" e
     * "Reu" precisam cair no mesmo lugar.
     */
    private function chaveDoRotulo(string $rotulo): string
    {
        $limpo = rtrim(trim($rotulo), ':');
        $semAcento = @iconv('UTF-8', 'ASCII//TRANSLIT', $limpo);

        return strtolower(preg_replace('/[^a-zA-Z]/', '', $semAcento === false ? $limpo : $semAcento) ?? '');
    }

    /**
     * HTML => texto corrido, com entidades resolvidas e espaço normalizado.
     *
     * 🔴 O `cposg` escreve `Advogado:&nbsp Fulano` — entidade SEM o ponto-e-vírgula. O HTML5
     * manda o navegador aceitar assim, mas `html_entity_decode()` exige o `;` e devolve o
     * `&nbsp` literal, que vazava para dentro do nome da parte gravada. Fechar a entidade antes
     * de decodificar resolve sem tocar nas que já vêm corretas.
     */
    private function texto(string $html): string
    {
        $semTag = preg_replace('/<[^>]+>/', ' ', $html) ?? '';
        $semTag = preg_replace('/&nbsp(?!;)/i', '&nbsp;', $semTag) ?? $semTag;

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode($semTag, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }
}
