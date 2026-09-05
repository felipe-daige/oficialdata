<?php

namespace App\Services\Consultas\Eproc;

/**
 * Parser da ficha PÚBLICA do eproc do TJSP — a segunda porta do mesmo tribunal.
 *
 * ## Por que existe
 *
 * O TJSP migrou para o eproc, e o e-SAJ deixou de ver o que nasceu lá. Censo de 2026-09-01 sobre
 * **99 processos reais** do TJSP com movimentação recente (números tirados do DJEN): o `cpopg`
 * público devolve "Não existem informações disponíveis" para **34 deles**, todos com número de
 * sequência `4xxxxxx` — nativos do eproc.
 *
 * 🔴 **E a InfoSimples também não os vê.** Medido com chamada paga real no
 * `4001147-48.2025.8.26.0347`: `code 612` ("a consulta não retornou dados no site de origem"),
 * `billable: true`, R$ 0,20 cobrados. A consulta unificada pública devolve a capa inteira do
 * processo pelo mesmo número. Não é a origem gratuita empatando com a paga — é ela cobrindo o que
 * a paga não cobre e ainda cobra.
 *
 * ## O que a porta pública entrega, e o que NÃO entrega
 *
 * Entrega a capa completa: número, autuação, situação, órgão julgador, magistrado, classe,
 * assuntos (com código), partes por polo com advogados e OAB, e valor da causa.
 *
 * ⚠️ **A janela de eventos é de 10.** O link "Clique aqui para listar todos os eventos" leva à
 * TELA DE LOGIN do eproc — medido em 2026-09-01. Ou seja: aqui não vale a frase que vale para o
 * e-SAJ ("a janela é o processo inteiro"). São os 10 últimos, e o registro declara isso em
 * `janela_movimentacoes` para ninguém acima assumir histórico completo. Ainda assim são 10 contra
 * os 5 do endpoint pago no e-SAJ — e contra os ZERO que a InfoSimples entrega aqui.
 *
 * ## O shape é o mesmo da InfoSimples, de propósito
 *
 * Mesma disciplina do `Esaj\ProcessoParser`: sai `data[0].processos[]` com `ultimas_movimentacoes`
 * como `[{data, movimento}]`, para `ProcessosDeRelacaoSimples` e `PersistenciaProcessos`
 * continuarem funcionando sem uma linha de mudança.
 */
class FichaParser
{
    /** Campos escalares da capa, por `id` do `<dd>` que os contém. */
    private const CAMPOS_CAPA = [
        'processo' => 'txtNumProcesso',
        'distribuicao' => 'txtAutuacao',
        'situacao' => 'txtSituacao',
        'vara' => 'txtOrgaoJulgador',
        'juiz' => 'txtMagistrado',
        'classe' => 'txtClasse',
    ];

    /**
     * A página é a ficha de um processo do eproc?
     *
     * 🔴 **Não basta procurar o `id="txtNumProcesso"`.** Ele existe nas DUAS páginas: na capa é um
     * `<dd>` com o número, e no FORMULÁRIO é o `<input>` onde se digita. Medido em 2026-09-01: a
     * página de captcha recusado — que é o formulário de volta com `200` — passava por ficha.
     * O que separa uma da outra é o número CNJ estar ali como CONTEÚDO.
     *
     * ⚠️ A unificada também responde `200` quando ROTEIA para o e-SAJ (e o e-SAJ diz "não existem
     * informações"). Nenhuma dessas páginas pode virar registro.
     */
    public function reconhecida(string $html): bool
    {
        $numero = $this->porId($html, 'txtNumProcesso');

        return $numero !== null && preg_match('/^\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}$/', $numero) === 1;
    }

    /**
     * O erro que o eproc esconde num `<textarea>` invisível, ou `null`.
     *
     * 🔴 Medido em 2026-09-01, e custou uma tentativa: `instancia=1` devolve o FORMULÁRIO de volta
     * com `200`, e a única pista é `<textarea id="txaInfraValidacao" style="display:none">Instância
     * inválida</textarea>`. Sem ler o textarea, a resposta parece "não achei nada". Os códigos
     * corretos são `SP` (1º grau), `TJSP` (2º) e `TUR` (turma recursal). O captcha recusado aparece
     * pelo mesmo caminho, como "Código da imagem (captcha) incorreto.".
     */
    public function erroDeclarado(string $html): ?string
    {
        if (! preg_match('/<textarea[^>]*id="txaInfraValidacao"[^>]*>(.*?)<\/textarea>/si', $html, $m)) {
            return null;
        }

        $texto = $this->texto($m[1]);

        return $texto === '' ? null : $texto;
    }

    /**
     * A ficha, no shape de um registro da relação da InfoSimples.
     *
     * @return array<string, mixed>
     */
    public function ficha(string $html): array
    {
        $registro = [];

        foreach (self::CAMPOS_CAPA as $nosso => $id) {
            if (($valor = $this->porId($html, $id)) !== null) {
                $registro[$nosso] = $valor;
            }
        }

        // O eproc manda "23/10/2025 11:15:05"; o resto do sistema espera "dd/mm/aaaa às HH:MM",
        // como o e-SAJ. Normalizar aqui evita que `DataBr::parse` receba dois formatos.
        if (isset($registro['distribuicao'])) {
            $registro['distribuicao'] = preg_replace(
                '/^(\d{2}\/\d{2}\/\d{4})\s+(\d{2}:\d{2}):\d{2}$/',
                '$1 às $2',
                $registro['distribuicao'],
            );
        }

        $registro += $this->assunto($html);
        $registro += $this->valorDaCausa($html);

        $partes = $this->partes($html);
        $registro += $partes;
        $registro['partes_rotulos'] = array_keys($partes);

        $registro['ultimas_movimentacoes'] = $this->eventos($html);

        // ⚠️ Declarado, não deduzido: a porta pública do eproc mostra os 10 últimos eventos e o
        // resto está atrás de login. Quem consome precisa saber que esta janela é RASA — assumir
        // "histórico inteiro" aqui produziria a mesma cegueira que a janela de 5 da fonte paga
        // produzia no e-SAJ, só que sem ninguém desconfiar.
        if ($registro['ultimas_movimentacoes'] !== []) {
            $registro['janela_movimentacoes'] = 'ultimos_10_eventos_publicos';

            // 🔴 O eproc NUMERA os eventos, e o número já vinha sendo lido — só era usado como
            // guarda de validação e jogado fora. Guardá-lo troca "não sei o que falta" por uma
            // conta: o maior número visto É o total de eventos do processo, então "10 de 71" é
            // afirmação verificável, e não estimativa.
            //
            // Serve a duas coisas que a data sozinha não resolve:
            //  - o marco de HORIZONTE na trilha diz quantos atos ficaram do lado invisível;
            //  - a LACUNA entre varreduras vira exata. Viu até o 71, voltou e o topo é 83? Faltam
            //    os eventos 72 a 82, nomeados. O diff por hash só sabia dizer "todos são novos".
            $numeros = array_filter(array_column($registro['ultimas_movimentacoes'], 'evento'));

            if ($numeros !== []) {
                $registro['eventos_janela'] = [
                    'maior' => max($numeros),
                    'menor' => min($numeros),
                    'visiveis' => count($numeros),
                    // O maior número É o total: o eproc numera de 1 em diante, sem buraco.
                    'total' => max($numeros),
                ];
            }
        }

        return array_filter($registro, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Assunto principal — o eproc lista vários, com um marcado "Sim" na coluna `Principal`.
     *
     * O campo `assunto` do acervo é UM texto; escolher o principal é o que faz a linha bater com
     * a que a fonte paga entregava. Os demais ficam em `assuntos`, preservados em `extras`.
     *
     * @return array<string, mixed>
     */
    private function assunto(string $html): array
    {
        $tabela = $this->tabelaDaSecao($html, 'Assuntos');

        if ($tabela === null) {
            return [];
        }

        $assuntos = [];
        $principal = null;

        foreach ($this->linhas($tabela) as $celulas) {
            if (count($celulas) < 3) {
                continue;
            }

            [$codigo, $descricao, $ehPrincipal] = [$celulas[0], $celulas[1], $celulas[2]];

            if ($descricao === '') {
                continue;
            }

            $assuntos[] = ['codigo' => $codigo, 'descricao' => $descricao, 'principal' => $ehPrincipal];

            if ($principal === null && mb_strtolower($ehPrincipal) === 'sim') {
                $principal = $descricao;
            }
        }

        return array_filter([
            'assunto' => $principal ?? ($assuntos[0]['descricao'] ?? null),
            'assuntos' => $assuntos,
        ], fn ($v) => $v !== null && $v !== []);
    }

    /**
     * Partes por POLO, com o cabeçalho da coluna virando a chave (`autor`, `reu`, `exequente`…).
     *
     * O eproc põe um polo por COLUNA, e dentro da célula empilha a parte, o CPF mascarado e os
     * advogados com OAB. Mantemos a célula inteira em uma string, como a InfoSimples faz no e-SAJ
     * ("Fulano Advogado: Beltrano") — é o que faz `chavesPolo()` continuar reconhecendo os lados.
     *
     * @return array<string, string>
     */
    private function partes(string $html): array
    {
        $tabela = $this->tabelaDaSecao($html, 'Partes e Representantes');

        if ($tabela === null) {
            return [];
        }

        preg_match_all('/<th[^>]*>(.*?)<\/th>/si', $tabela, $cabecalhos);

        $rotulos = array_map(fn (string $t) => $this->chaveDoRotulo($this->texto($t)), $cabecalhos[1]);

        $partes = [];
        foreach ($this->linhas($tabela) as $celulas) {
            foreach ($celulas as $i => $celula) {
                $rotulo = $rotulos[$i] ?? '';

                if ($rotulo === '' || $celula === '') {
                    continue;
                }

                // Uma coluna pode trazer litisconsortes; empilhar em vez de sobrescrever, pela
                // mesma razão do e-SAJ: perder o segundo réu é perder metade do polo.
                $partes[$rotulo] = isset($partes[$rotulo]) ? $partes[$rotulo].' | '.$celula : $celula;
            }
        }

        return $partes;
    }

    /** "Valor da Causa: 73.613,00" — o número mora num `<label>` depois do rótulo. */
    private function valorDaCausa(string $html): array
    {
        if (! preg_match('/Valor da Causa:\s*<\/label>\s*<\/td>\s*<td[^>]*>\s*<label[^>]*>(.*?)<\/label>/si', $html, $m)) {
            return [];
        }

        $formatado = $this->texto($m[1]);

        if ($formatado === '') {
            return [];
        }

        // Ponto é milhar e vírgula é decimal. Inverter a regra leria R$ 73.613,00 como 73,00.
        $numero = (float) str_replace(',', '.', str_replace('.', '', $formatado));

        return ['valor_acao' => 'R$ '.$formatado, 'normalizado_valor_acao' => $numero];
    }

    /**
     * Os eventos, do mais novo para o mais antigo, no shape `[{data, movimento}]` do e-SAJ.
     *
     * A tabela de eventos é a única com a primeira coluna NUMÉRICA (o número do evento) e cinco
     * colunas — é assim que ela se distingue das de assuntos e partes sem depender de um `id`, que
     * o eproc não dá.
     *
     * @return list<array{data: string, movimento: string}>
     */
    private function eventos(string $html): array
    {
        preg_match_all('/<tr class="infraTr(?:Clara|Escura)"[^>]*>(.*?)<\/tr>/si', $html, $linhas, PREG_SET_ORDER);

        $eventos = [];
        foreach ($linhas as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $linha[0], $celulas);

            if (count($celulas[1]) < 4) {
                continue;
            }

            $numero = $this->texto($celulas[1][0]);
            $data = $this->texto($celulas[1][1]);
            $descricao = $this->texto($celulas[1][2]);

            if (! preg_match('/^\d+$/', $numero) || $descricao === '') {
                continue;
            }

            // "31/08/2026 05:00:07" => "31/08/2026". A hora não entra: `DataBr::parse` recebe o
            // mesmo `dd/mm/aaaa` do e-SAJ, e o motor de diff compara datas, não horários.
            if (! preg_match('/^(\d{2}\/\d{2}\/\d{4})/', $data, $dm)) {
                continue;
            }

            $evento = ['data' => $dm[1], 'movimento' => $descricao, 'evento' => (int) $numero];

            // 🔴 O LINK DO DOCUMENTO PÚBLICO — o teor do ato, que a porta pública entrega sem
            // login. Medido em 2026-09-02 no evento 65 do `4001147-48.2025.8.26.0347`: dois saltos
            // (`acessar_documento_publico` e depois `acessar_documento_implementacao`) devolvem o
            // DESPACHO/DECISÃO íntegro, assinado, com código verificador.
            //
            // ⚠️ O `hash` desta URL é preso à SESSÃO (fora dela: "Código de segurança inválido"),
            // então quem for buscar tem de fazê-lo na mesma cadeia de cookies da consulta. Por
            // isso o parser só COLHE o endereço — quem decide buscar é o provider.
            if (isset($celulas[1][4]) && preg_match('/href="(controlador\.php\?acao=acessar_documento_publico[^"]+)"/i', $celulas[1][4], $dl)) {
                $evento['documento_url'] = html_entity_decode($dl[1]);
            }

            $eventos[] = $evento;
        }

        return $eventos;
    }

    /** A `<table>` que segue a `<legend>` da seção informada. */
    private function tabelaDaSecao(string $html, string $secao): ?string
    {
        $padrao = '/<legend[^>]*>\s*'.preg_quote($secao, '/').'\s*<\/legend>(.*?)<\/table>/si';

        return preg_match($padrao, $html, $m) ? $m[1] : null;
    }

    /**
     * Células de cada linha de dados da tabela, já em texto.
     *
     * @return list<list<string>>
     */
    private function linhas(string $tabela): array
    {
        preg_match_all('/<tr[^>]*>(.*?)<\/tr>/si', $tabela, $linhas, PREG_SET_ORDER);

        $saida = [];
        foreach ($linhas as $linha) {
            preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $linha[0], $celulas);

            if ($celulas[1] === []) {
                continue;
            }

            $saida[] = array_map(fn (string $c) => $this->texto($c), $celulas[1]);
        }

        return $saida;
    }

    /**
     * Conteúdo textual do elemento de `id` informado.
     *
     * 🔴 O casador de atributos NÃO é `[^>]*`. O eproc põe HTML dentro de atributo — o
     * `txtOrgaoJulgador` carrega um `onmouseover="…infraTooltipMostrar('<div>Fone: …</div>'…)"` —
     * e `[^>]*` para no primeiro `>` de DENTRO da aspas, fazendo a captura começar no meio do
     * tooltip. Medido em 2026-09-01: o órgão julgador saía como `Fone: (16) 3221-1907`. Aqui o
     * padrão consome aspas inteiras antes de aceitar o `>` que fecha a tag.
     */
    private function porId(string $html, string $id): ?string
    {
        if (! preg_match('/id="'.preg_quote($id, '/').'"(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>(.*?)<\/(?:dd|span|div|td|label)>/si', $html, $m)) {
            return null;
        }

        $valor = $this->texto($m[1]);

        return $valor === '' ? null : $valor;
    }

    /** "RÉU" => `reu`; sem acento e sem pontuação, para casar com `chavesPolo()`. */
    private function chaveDoRotulo(string $rotulo): string
    {
        $limpo = rtrim(trim($rotulo), ':');
        $semAcento = @iconv('UTF-8', 'ASCII//TRANSLIT', $limpo);

        return strtolower(preg_replace('/[^a-zA-Z]/', '', $semAcento === false ? $limpo : $semAcento) ?? '');
    }

    /** HTML => texto corrido. `<br>` vira espaço para a célula de partes não colar nomes. */
    private function texto(string $html): string
    {
        $semTag = preg_replace('/<[^>]+>/', ' ', $html) ?? '';

        $decodificado = html_entity_decode($semTag, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // `&nbsp;` decodifica para U+00A0, que `\s` do PCRE só reconhece com `/u`.
        return trim(preg_replace('/\s+/u', ' ', $decodificado) ?? '');
    }
}
