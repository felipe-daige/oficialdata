<?php

namespace App\Services\Monitoramento;

use App\Models\MovimentacaoRotulo;
use App\Models\ProcessoMovimentacao;
use App\Support\DataBr;

/**
 * Classifica uma movimentação processual em CRÍTICO / RELEVANTE / RUÍDO e extrai os sinais
 * estruturados que vivem dentro do texto.
 *
 * Spec: docs/produtos/monitoramento-processos/filtro-movimentacoes.md
 *
 * **Fail-open é a regra dura.** O default é NOTIFICAR: só o ruído explicitamente reconhecido é
 * silenciado. A razão está medida no corpus — 109 rótulos distintos num único tribunal, dos quais
 * **64 aparecem uma vez só**, e é justamente na cauda que moram `Trânsito em Julgado`,
 * `Julgada Procedente a Ação` e `Indeferido o pedido`. Whitelist derrubaria essa cauda em silêncio;
 * blacklist erra alertando demais, que é o erro recuperável.
 *
 * Ordem de resolução:
 *   1. override do admin (tabela `movimentacao_rotulos`) — reclassificação sem deploy;
 *   2. seed em PHP (constantes abaixo) — código versionado e testável;
 *   3. desconhecido ⇒ RELEVANTE + registro na fila de triagem.
 *
 * O seed vive em PHP e não em seeder de propósito: é regra de negócio, não dado de instalação —
 * precisa existir mesmo em banco recém-criado, sem depender de `db:seed` ter rodado.
 */
class ClassificadorMovimentacao
{
    /**
     * Separadores que dividem o RÓTULO (prefixo estável) do detalhe variável. Foi assim que 735
     * textos colapsaram em 109 rótulos.
     */
    private const SEPARADORES = [
        'relacao:', 'relacao :', 'teor do ato:', 'certidao -', 'prazo referente',
        'vistos.', 'no do documento', 'documento:', 'no protocolo:', 'intime-se',
        'processo digital', 'certifico', 'mandado no:', 'juntada de ar', 'data da publicacao',
        'disponibilizado em', 'apenso o processo', 'seq.:',

        // Caudas medidas no corpus de produção (2026-08-10). Sem elas, o "rótulo" carregava o
        // detalhe variável de cada movimentação e NUNCA convergia: 17 rótulos gravados, 17
        // distintos, 17 inéditos — a fila de triagem virava lista de ocorrências, e classificar
        // uma linha não classificava nenhuma outra. Rótulo tem de ser o TIPO do ato, não o ato.
        'tipo de local de destino', 'especificacao do local de destino',
        'nos termos da portaria', 'o presente feito foi', 'determinacao judicial (',
        '(movimentacao exclusiva', 'em relacao ao', 'homologo o', 'corrigida a classe',
        'para o(a) ', 'motivo:', 'observacao:', 'nome:',

        // Marcadores de dado pessoal de terceiro. Cortar aqui é o que tira CPF/RG/matrícula/OAB de
        // um rótulo que vai para uma tabela e para a tela do operador.
        'cpf:', 'cpf ', 'cnpj:', 'rg:', 'mtr:', 'oab',
    ];

    /** Acima disto o texto é detalhe, não tipo de ato: nenhum padrão do seed passa de 60 chars. */
    private const ROTULO_MAX = 80;

    /**
     * CRÍTICO — gera prazo, decide ou encerra fase. E-mail no mesmo dia.
     *
     * ⚠️ `processo suspenso` (crítico, decisão judicial) é vizinho textual de `suspensao do prazo`
     * (ruído, tabela de feriados). O casamento é por PREFIXO ancorado, nunca por substring: um
     * `LIKE '%suspens%'` colapsaria os dois e silenciaria uma suspensão determinada pelo juízo.
     */
    private const CRITICO = [
        'certidao de publicacao expedida',
        'remetido ao dje',
        'decisao',
        'proferidas outras decisoes',
        'indeferido o pedido',
        'proferido despacho',
        'ato ordinatorio - intimacao',
        'extinto o processo',
        'arquivado definitivamente',
        'baixa definitiva',
        'decurso de prazo',
        'transito em julgado',
        'certidao de transito em julgado',
        'processo suspenso',
        'inicio da execucao juntado',
        'execucao/cumprimento de sentenca iniciada',
        'recebidos os autos do tribunal de justica',
        'julgada procedente',
        'julgada improcedente',
        'julgada parcialmente procedente',
        'mandado de citacao expedido',
        'mandado expedido',
        'mandado devolvido',
        'mandado de levantamento expedido',
        'determinada a manifestacao',
        'conclusos para sentenca',
        'determinado o cancelamento da distribuicao',
        'concedida a dilacao de prazo',
        'processo desarquivado',
        'reativacao do processo',
        'incidente processual instaurado',
        // AR negativo = citação NÃO cumprida: o prazo do autor para providenciar corre a partir daí.
        'ar negativo juntado',
        'sentenca',
        'audiencia designada',
        'penhora',
        'bloqueio',
    ];

    /** RELEVANTE — informa, não acorda. Digest diário + resumo semanal. */
    private const RELEVANTE = [
        // Não gera prazo, mas antecipa decisão — é o sinal mais útil do tier.
        'conclusos para decisao',
        'conclusos para despacho',
        'conclusos',
        'peticao juntada',
        'contrarrazoes juntada',
        'pedido de habilitacao juntado',
        'replica juntada',
        'contestacao juntada',
        'especificacao de provas juntada',
        'apelacao/razoes juntada',
        'embargos de declaracao juntados',
        'pedido de prazo juntada',
        'certidao de cartorio expedida',
        'certidao juntada',
        'arquivado provisoriamente',
        'documento juntado',
        'oficio juntado',
        'mensagem eletronica',
        'remetidos os autos para o tribunal de justica',
        'expedicao de documento',
        'certidao de objeto e pe expedida',
        'apensado ao processo',
        'realizado calculo de custas',
        'carta expedida',
        'agravo de instrumento',
        'ar positivo juntado',
        'recebidos os autos do distribuidor local',
        // Minúsculo e SEM "- Intimação": é o ato administrativo, não a intimação da parte.
        'ato ordinatorio (nao gera intimacao',
        'ato ordinatorio trata-se',
    ];

    /**
     * RUÍDO — administrativo interno. Aparece na timeline, nunca notifica. 43% do corpus.
     *
     * Vários trazem a própria confissão no texto: "movimentação exclusiva do distribuidor",
     * "Prazo ... alterado devido à alteração da tabela de feriados".
     */
    private const RUIDO = [
        'certidao de nao consulta ao teor da informacao',
        'remetidos os autos para o cartorio distribuidor local',
        'redistribuido por direcionamento',
        'certidao de remessa da intimacao para o portal eletronico',
        'suspensao do prazo',
        'autos no prazo',
        'remetidos os autos para outra vara',
        'remetidos os autos ao cartorio',
        'mudanca de magistrado',
        'tema 51',
        'tema s1264',
        'tema ',
    ];

    /**
     * Classifica UMA movimentação.
     *
     * @return array{rotulo: string, tier: string, prazo_inicio_em: ?string, relacao: ?string}
     */
    public function classificar(string $texto, ?string $data = null): array
    {
        $rotulo = $this->rotulo($texto);
        $prazoInicio = $this->dataInicioPrazo($texto, $data);

        return [
            'rotulo' => $rotulo,
            'tier' => $this->tier($rotulo, $texto, $prazoInicio !== null),
            'prazo_inicio_em' => $prazoInicio,
            // Chave de agrupamento do par DJE + Certidão de Publicação: são o MESMO ato, ligados
            // pelo número da relação. Alertar duas vezes é ruído auto-infligido.
            'relacao' => $this->relacao($texto),
        ];
    }

    /**
     * Prefixo estável do texto: sem acento, minúsculo, espaços colapsados e cortado no primeiro
     * separador conhecido. É a chave de classificação e da fila de triagem.
     */
    public function rotulo(string $texto): string
    {
        $t = $this->normalizar($texto);

        foreach (self::SEPARADORES as $sep) {
            if (($pos = mb_strpos($t, $sep)) !== false && $pos > 0) {
                $t = mb_substr($t, 0, $pos);
            }
        }

        // Rede de segurança para o detalhe que passou por todos os separadores: sequência longa de
        // dígitos é sempre identificador (CPF, RG, matrícula, número de processo), nunca tipo de
        // ato. Trunca ali — o casamento é por PREFIXO, então nada do seed é perdido, e o que ia
        // para a tabela deixa de carregar dado pessoal de terceiro.
        if (preg_match('/\d[\d.\-\/]{4,}/', $t, $m, PREG_OFFSET_CAPTURE) === 1 && $m[0][1] > 0) {
            $t = mb_substr($t, 0, mb_strlen(substr($t, 0, $m[0][1])));
        }

        $t = trim($t, " \t\n\r\0\x0B,;:-(");

        // Corta em palavra inteira: um rótulo cortado no meio da palavra vira chave ilegível na
        // fila de triagem, e duas movimentações do mesmo tipo cortariam em pontos diferentes.
        if (mb_strlen($t) > self::ROTULO_MAX) {
            $corte = mb_strrpos(mb_substr($t, 0, self::ROTULO_MAX + 1), ' ');
            $t = mb_substr($t, 0, $corte !== false && $corte > 0 ? $corte : self::ROTULO_MAX);
        }

        // De novo depois do corte: truncar no limite deixa pontuação órfã na ponta
        // ("... contagem de prazo do ato -"), e ela entraria na chave de classificação.
        return trim($t, " \t\n\r\0\x0B,;:-(");
    }

    /**
     * O MESMO corte do `rotulo()`, mas preservando caixa e acentuação — é o que vai para a tela.
     *
     * `rotulo` nunca foi texto de interface: é chave de classificação, e por isso nasce minúsculo
     * e sem acento ("certidao de nao consulta ao teor da informacao"). O painel do advogado o
     * exibia cru, e o resultado era português quebrado numa tela que o usuário lê com pressa.
     * Aqui o corte é o mesmo (mesma lista de separadores, mesmo teto) e o texto é o original do
     * tribunal, que já vem em caixa correta ("Certidão de Não Consulta ao Teor da Informação").
     *
     * O casamento com os separadores é feito num ESPELHO do texto normalizado caractere a
     * caractere — nunca com `iconv//TRANSLIT`, que pode devolver mais de um caractere por acento
     * ("é" → "'e" em alguns locales) e desalinharia os índices entre espelho e original, cortando
     * a frase no lugar errado.
     */
    public function titulo(string $texto): string
    {
        $original = trim(preg_replace('/\s+/', ' ', $texto) ?? $texto);
        $espelho = $this->espelhoNormalizado($original);

        foreach (self::SEPARADORES as $sep) {
            if (($pos = mb_strpos($espelho, $sep)) !== false && $pos > 0) {
                $original = mb_substr($original, 0, $pos);
                $espelho = mb_substr($espelho, 0, $pos);
            }
        }

        // Mesma rede de segurança do rótulo: sequência longa de dígitos é identificador (protocolo,
        // CPF, número de processo), nunca tipo de ato — e é dado de terceiro que não precisa ir
        // para o painel.
        if (preg_match('/\d[\d.\-\/]{4,}/u', $original, $m, PREG_OFFSET_CAPTURE) === 1 && $m[0][1] > 0) {
            $original = mb_substr($original, 0, mb_strlen(substr($original, 0, $m[0][1])));
        }

        $original = trim($original, " \t\n\r\0\x0B,;:-(");

        if (mb_strlen($original) > self::ROTULO_MAX) {
            $corte = mb_strrpos(mb_substr($original, 0, self::ROTULO_MAX + 1), ' ');
            $original = mb_substr($original, 0, $corte !== false && $corte > 0 ? $corte : self::ROTULO_MAX);
        }

        return trim($original, " \t\n\r\0\x0B,;:-(");
    }

    /**
     * Cópia minúscula e sem acento do texto com o MESMO número de caracteres do original, para que
     * uma posição encontrada aqui possa fatiar o original direto.
     */
    private function espelhoNormalizado(string $texto): string
    {
        return strtr(mb_strtolower($texto), self::ACENTOS);
    }

    /** Substituições 1 caractere → 1 caractere. Acrescentar só o que preserva o comprimento. */
    private const ACENTOS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n', 'º' => 'o', 'ª' => 'a',
    ];

    private function tier(string $rotulo, string $texto, bool $iniciaPrazo = false): string
    {
        // 1. Override do admin vence tudo — é o que permite corrigir uma classificação sem deploy.
        if (($override = MovimentacaoRotulo::tierDe($rotulo)) !== null) {
            return $override;
        }

        // 2. CRÍTICO tem precedência sobre RUÍDO: se um padrão de ruído largo demais engolir algo
        // importante, o crítico ainda ganha. Errar para o lado do alerta é o erro recuperável.
        if ($this->casa($rotulo, self::CRITICO)) {
            return ProcessoMovimentacao::TIER_CRITICO;
        }

        // 3. Invariante da definição do tier: "CRÍTICO — gera prazo". Movimentação da qual saiu
        // um `prazo_inicio_em` é crítica por construção, venha o rótulo de onde vier. Sem isto a
        // `Certidão de Não Consulta ao Teor` (RUÍDO pelo prefixo) inicia prazo em silêncio —
        // aparece na agenda e nunca notifica. Fica ABAIXO do override: silenciar continua sendo
        // prerrogativa do admin.
        //
        // Resolve DEPOIS da triagem: retornar aqui deixaria o rótulo inédito que gera prazo fora
        // da fila do admin, e é o pior candidato possível a ficar de fora — tribunal novo traz
        // vocabulário novo, e o override que esta mesma função promete como escape hatch não se
        // aplica a um rótulo que o admin nunca vê.
        $conhecido = $this->casa($rotulo, self::RUIDO) || $this->casa($rotulo, self::RELEVANTE);

        // 4. Desconhecido: NOTIFICA (fail-open) e entra na fila de triagem do admin. Rótulo novo
        // nunca fica cego enquanto espera classificação — tribunal novo traz vocabulário novo, e
        // silenciá-lo por default seria perder prazo em silêncio.
        if (! $conhecido) {
            MovimentacaoRotulo::registrarDesconhecido($rotulo, $texto);
        }

        if ($iniciaPrazo) {
            return ProcessoMovimentacao::TIER_CRITICO;
        }

        if ($this->casa($rotulo, self::RUIDO)) {
            return ProcessoMovimentacao::TIER_RUIDO;
        }

        return ProcessoMovimentacao::TIER_RELEVANTE;
    }

    /**
     * Casa por PREFIXO, com o padrão mais longo vencendo. Prefixo e não substring: `arquivado
     * definitivamente` (crítico) e `arquivado provisoriamente` (relevante) só se distinguem
     * assim, e `suspensao do prazo` jamais pode casar dentro de `processo suspenso`.
     */
    private function casa(string $rotulo, array $padroes): bool
    {
        foreach ($padroes as $p) {
            if (str_starts_with($rotulo, $p)) {
                return true;
            }
        }

        return false;
    }

    private function normalizar(string $texto): string
    {
        $t = mb_strtolower(trim($texto));
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $t);
        $t = $ascii !== false ? $ascii : $t;

        return preg_replace('/\s+/', ' ', $t) ?? $t;
    }

    /**
     * Data em que o prazo COMEÇA a correr. Duas vias de intimação, dois formatos.
     *
     * A publicação no DJE é a via anunciada e tem precedência: quando o texto traz a data, ela é
     * a resposta, e é FUTURA. O decurso da leitura eletrônica só entra quando não há publicação
     * nenhuma no mesmo texto.
     */
    private function dataInicioPrazo(string $texto, ?string $referencia = null): ?string
    {
        if (($publicacao = $this->dataPublicacao($texto)) !== null) {
            return $publicacao;
        }

        if (($declarada = $this->contagemDeclarada($texto)) !== null) {
            return $declarada;
        }

        return $this->decursoDaLeitura($texto, $referencia);
    }

    /**
     * `Data inicial da contagem do prazo: dd/mm/aaaa hh:mm:ss` — o eproc DECLARA o início.
     *
     * 🔴 As duas vias acima são do vocabulário do e-SAJ, e por isso `lacunas-cobertura.md` §1
     * registrava que fora dele a agenda de prazos ficava VAZIA. No eproc não é preciso inferir
     * nada: o evento da intimação eletrônica escreve a data inicial, o prazo em dias e a data
     * final. Medido em 2026-09-14 no TJMG — 20 movimentações num processo de 1º grau e 69 num de
     * 2º grau trazem a frase.
     *
     * ⚠️ Ancorado na frase INTEIRA, e isso é o que evita o falso prazo: o mesmo processo tem
     * `Juntada de certidão - alteração do prazo - Motivo: FERIADO JUSTIÇA ESTADUAL em 14/08/2025`,
     * que carrega uma data e não inicia prazo nenhum — é feriado. Pegar "a primeira data perto da
     * palavra prazo" poria 14/08 na agenda do cliente como começo de prazo.
     *
     * ⚠️ `Decorrido prazo - Refer. aos Eventos: …` também não casa, pelo mesmo motivo que
     * `Decurso de Prazo` não casa no e-SAJ: ali o prazo TERMINOU.
     *
     * A data é registrada mesmo com `Status:FECHADO`, como no e-SAJ: `prazo_inicio_em` é quando o
     * prazo COMEÇOU, um fato do passado, e quem decide o que ainda importa é a agenda — que já
     * filtra por janela de data.
     */
    private function contagemDeclarada(string $texto): ?string
    {
        if (! preg_match('/data\s+inicial\s+da\s+contagem\s+do\s+prazo\s*:?\s*(\d{2}\/\d{2}\/\d{4})/ui', $texto, $m)) {
            return null;
        }

        return DataBr::parse($m[1])?->toDateString();
    }

    /**
     * `Data da Publicação: dd/mm/aaaa` — presente em 81 dos 735 movimentos do corpus e **futura**
     * em relação à movimentação (visto: movimentação de 31/07 anunciando publicação em 03/08).
     * É a data que inicia o prazo, então dá para avisar ANTES de ele começar a correr.
     */
    private function dataPublicacao(string $texto): ?string
    {
        if (! preg_match('/data\s+da\s+publica[cç][aã]o\s*:?\s*(\d{2}\/\d{2}\/\d{4})/ui', $texto, $m)) {
            return null;
        }

        // DataBr::parse e não Carbon::parse: dd/mm/aaaa lido como m/d/Y transformaria 03/08 em
        // 8 de março e o "prazo começa em" apareceria no passado.
        return DataBr::parse($m[1])?->toDateString();
    }

    /**
     * Intimação pelo portal eletrônico: o prazo começa por DECURSO da leitura, não por publicação.
     *
     * A parte é intimada no portal; se não consulta o teor em 10 dias corridos, a intimação é
     * havida por realizada no termo do prazo (Lei 11.419/2006, art. 5º, §3º). O e-SAJ registra
     * esse termo com a `Certidão de Não Consulta ao Teor da Informação — Contagem de Prazo do Ato`,
     * expedida no próprio dia em que o decêndio se esgota. **A data do início do prazo é, portanto,
     * a data da movimentação** — não há data futura anunciada no texto, ao contrário da publicação.
     *
     * Ancorado em `contagem de prazo do ato` e não em `certidão de não leitura`: é a expressão que
     * afirma o efeito processual, e é ela que separa esta certidão da mera
     * `Certidão de Remessa da Intimação para o Portal Eletrônico` — a remessa apenas ABRE o
     * decêndio e não inicia prazo nenhum (14 no corpus; nenhuma deve virar compromisso).
     * `Decurso de Prazo` também não casa: ali o prazo TERMINOU.
     *
     * Sem `$referencia` não há o que devolver — sem data da movimentação, não há termo.
     */
    private function decursoDaLeitura(string $texto, ?string $referencia): ?string
    {
        if ($referencia === null || ! preg_match('/contagem\s+de\s+prazo\s+do\s+ato/ui', $texto)) {
            return null;
        }

        return DataBr::parse($referencia)?->toDateString();
    }

    /** `Relação: 0567/2026` — liga o `Remetido ao DJE` à `Certidão de Publicação` do mesmo ato. */
    private function relacao(string $texto): ?string
    {
        return preg_match('/rela[cç][aã]o\s*:?\s*(\d{3,5}\/\d{4})/ui', $texto, $m) ? $m[1] : null;
    }
}
