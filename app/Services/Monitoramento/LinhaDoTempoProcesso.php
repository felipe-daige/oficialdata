<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use App\Support\DataBr;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Monta a linha do tempo de um processo: uma trilha única, ordenada, com tudo que se sabe dele.
 *
 * Existe porque o dado do processo chega em quatro formatos diferentes e antes era exibido em
 * quatro blocos separados (movimentações, petições, audiências, e nada para as alterações). O
 * advogado não pensa em "coleções da resposta" — pensa em "o que aconteceu neste processo, em
 * ordem". Reunir é a feature; separar era a limitação da fonte vazando na tela.
 *
 * Fontes de evento:
 *  - `processo_movimentacoes` — atos do tribunal, com tier do ClassificadorMovimentacao
 *  - `processo_alteracoes`    — diff cadastral observado entre varreduras (vara, juiz, valor…)
 *  - `extras.peticoes_diversas` / `extras.audiencias` / `extras.historico_classes` — vêm de graça
 *    na mesma chamada paga e trazem histórico ANTERIOR ao monitoramento
 *  - marcos: distribuição e o dia em que passamos a acompanhar
 *
 * Spec: docs/produtos/monitoramento-processos/linha-do-tempo.md
 */
class LinhaDoTempoProcesso
{
    /**
     * Grupos do filtro da tela. A ordem aqui é a ordem dos chips.
     *
     * Cor inline por regra dura do design system (Tailwind v4 compila cor para `oklch()` e badge
     * não renderiza em todos os browsers) — hex de docs/plataforma/design-system/README.md.
     */
    public const GRUPOS = [
        'prazo' => ['label' => 'Prazos e decisões', 'cor' => '#b45309'],
        'andamento' => ['label' => 'Andamentos', 'cor' => '#4338ca'],
        'alteracao' => ['label' => 'Alterações', 'cor' => '#0f766e'],
        'audiencia' => ['label' => 'Audiências', 'cor' => '#7c3aed'],
        'peticao' => ['label' => 'Petições', 'cor' => '#374151'],
        'interno' => ['label' => 'Atos internos', 'cor' => '#9ca3af'],
        'marco' => ['label' => 'Marcos', 'cor' => '#1f2937'],
    ];

    /**
     * Cor exclusiva do marco "começamos a acompanhar" — emerald-700, a mesma do badge "Monitorado".
     *
     * Fica fora de `GRUPOS` de propósito: é cor de UM evento, não do grupo `marco` (a distribuição
     * continua cinza). O chip do filtro segue mostrando a cor do grupo.
     */
    public const COR_ACOMPANHAMENTO = '#047857';

    /**
     * Cor da TRAVA — vermelho crítico do produto (`#b91c1c`, o mesmo de `RiskScoreService`).
     *
     * Vermelho e não âmbar: âmbar é "atenção, confira", e a trava não pede conferência — ela diz
     * que a trilha ESTÁ INTERROMPIDA. É a mesma gravidade de um risco crítico, e usar o tom mais
     * brando faria a fronteira se misturar com os avisos que o usuário aprende a rolar por cima.
     *
     * Fica fora de `GRUPOS`: a trava não é um tipo de evento do processo, é o estado comercial
     * vazando para dentro da trilha de propósito, no único lugar onde ele muda a leitura do que
     * está (e do que não está) ali.
     */
    public const COR_TRAVA = '#b91c1c';

    /**
     * Cards que falam do CONTRATO, não do processo — a fronteira (`trava`) e a oferta do que está
     * atrás do paywall (`travado`).
     *
     * Existe como lista para que quem consome a trilha fora da tela do assinante tenha UM lugar
     * para filtrar. O relatório em PDF é o caso: ele sai com a marca do escritório e é repassado
     * ao cliente final do advogado, então um "Assine para ver" ali seria upsell do OficialData
     * dentro do entregável alheio — e ainda contaria ao cliente que o caso não está sendo
     * acompanhado. Já aconteceu duas vezes: com `trava` em 2026-08-03 e com `travado` logo depois,
     * porque o filtro do controller nomeava um tipo só. Card comercial novo entra AQUI.
     */
    public const TIPOS_COMERCIAIS = ['trava', 'travado'];

    /**
     * Janelas que as origens declaram, traduzidas para a frase que o advogado lê.
     *
     * Mapa explícito e não um `preg_match` no identificador: a frase precisa dizer o que fazer com
     * a informação ("exige login"), e isso não sai de um número extraído da string. Janela nova sem
     * entrada aqui cai numa frase genérica — declara o corte, que é o essencial, sem inventar
     * detalhe que não se mediu.
     */
    private const JANELAS = [
        'eventos_publicos_parciais' => 'A consulta pública retornou uma sequência parcial de eventos. '
            .'Há números de eventos não apresentados pelo tribunal; o histórico exibido pode estar incompleto.',
        'ultimos_10_eventos_publicos' => 'A consulta pública do eproc mostra só os 10 eventos mais '
            .'recentes. O que veio antes existe, mas o tribunal só o entrega mediante login no '
            .'processo — não é ausência de movimentação.',
    ];

    /** Tier da movimentação → grupo do filtro. */
    private const TIER_GRUPO = [
        'CRITICO' => 'prazo',
        'RELEVANTE' => 'andamento',
        'RUIDO' => 'interno',
    ];

    /**
     * Última visita do usuário a este processo, para decidir o que é NOVO na trilha.
     *
     * Vive como estado do método (e não como parâmetro carregado até o fundo) porque quatro
     * montadores de evento precisam dele e só dois o usam hoje.
     */
    private ?CarbonInterface $vistoEm = null;

    /**
     * Havia novidade travada nesta montagem?
     *
     * `marcos()` precisa saber para NÃO emitir a trava: com o cartão travado na tela, a trava vira
     * um segundo card vermelho dizendo quase a mesma coisa, com um segundo botão para a MESMA
     * compra. No render de verificação eram duas ofertas empilhadas — o usuário para de ler e
     * começa a procurar a diferença entre elas. O cartão absorve a ressalva da carona no texto.
     */
    private bool $temTravadas = false;

    /**
     * Instante da assinatura, quando ela ainda não foi vista — ver `revelacaoRecente()`.
     *
     * Enquanto vale, tudo que estava atrás da trava comercial conta como NOVO, mesmo tendo sido
     * detectado antes da última visita: o usuário esteve na tela, mas não leu o que estava tapado.
     */
    private ?CarbonInterface $revelacao = null;

    /**
     * @param  CarbonInterface|null  $vistoEm  última abertura da tela; null ⇒ nada é marcado como novo
     * @return Collection<int, array<string,mixed>> eventos do mais recente ao mais antigo
     */
    public function montar(Processo $processo, ?int $limite = 500, ?CarbonInterface $vistoEm = null): Collection
    {
        $this->vistoEm = $vistoEm;
        $this->temTravadas = false;
        $this->revelacao = $this->revelacaoRecente($processo);

        $eventos = collect()
            ->concat($this->movimentacoes($processo))
            ->concat($this->alteracoes($processo))
            ->concat($this->apensamentos($processo))
            ->concat($this->deExtras($processo))
            ->concat($this->marcos($processo))
            ->filter(fn ($e) => $e['data'] instanceof CarbonInterface);

        // Ordena por DIA (não por timestamp): movimentação é data pura e alteração tem hora, então
        // comparar timestamp jogaria toda alteração acima das movimentações do mesmo dia por puro
        // acidente de precisão. Dentro do dia manda a relevância — prazo/decisão no topo, ato
        // interno no fim.
        $ordenados = $eventos
            ->sort(function ($a, $b) {
                $dia = strcmp($b['data']->format('Y-m-d'), $a['data']->format('Y-m-d'));

                return $dia !== 0 ? $dia : ($this->peso($a) <=> $this->peso($b));
            })
            ->values();

        // A fronteira do acompanhamento entra DEPOIS da ordenação: ela não se posiciona pela data
        // do ato, e sim pelo que já era conhecido quando o usuário assinou. Ver o método.
        $ordenados = $this->posicionarAcompanhamento($processo, $ordenados);

        // A trava também não se posiciona pela data. Ver o método.
        $ordenados = $this->posicionarTravado($ordenados);

        // `$limite = null` devolve a trilha inteira. Serve a quem vai FILTRAR depois (o recorte
        // do PDF por grupo/período): truncar antes do filtro faria um relatório de "últimos 30
        // dias" perder eventos desse período só porque outros 500 mais recentes vieram na frente —
        // um documento que promete cobrir a janela e não cobre.
        return $limite === null ? $ordenados : $ordenados->take($limite);
    }

    /** Contagem por grupo, para os chips do filtro mostrarem quanto cada um esconde. */
    public function contagens(Collection $eventos): array
    {
        return collect(self::GRUPOS)
            ->map(fn ($_, $grupo) => $eventos->where('grupo', $grupo)->count())
            ->all();
    }

    private function peso(array $evento): int
    {
        // Peso explícito vence o do grupo — é como a trava sobe ao topo do próprio dia sem
        // precisar de um grupo só dela nos chips do filtro.
        if (isset($evento['peso'])) {
            return (int) $evento['peso'];
        }

        return match ($evento['grupo']) {
            'prazo' => 0,
            'alteracao' => 1,
            'audiencia' => 2,
            'andamento' => 3,
            'peticao' => 4,
            'interno' => 5,
            default => 6,
        };
    }

    /**
     * Põe o marco "Começamos a acompanhar" na FRONTEIRA REAL — não na posição que a data dele
     * teria dentro do próprio dia.
     *
     * A trilha é ordenada pela data do ATO; a assinatura é um instante de DETECÇÃO. Dentro do
     * mesmo dia os dois eixos não se comparam, e o desempate por relevância (`peso()`) resolvia a
     * favor do ato. Resultado no processo 155: a certidão de publicação do dia 19, lida às 20h de
     * carona, aparecia ACIMA do marco assinado às 23h26 do MESMO dia. A leitura inevitável é "o
     * monitoramento pegou esta certidão" — e ela já estava aqui antes de o usuário pagar. Creditar
     * ao produto o que ele não entregou é a pior mentira que esta tela pode contar, porque é a que
     * vende.
     *
     * Regra: descendo a lista, o marco entra antes do primeiro evento que já era conhecido quando
     * a assinatura foi feita — ou no fim do próprio dia, se todos os daquele dia chegaram depois.
     * Como a varredura só pula dias mais antigos, o marco nunca sai do lugar que a data lhe dá:
     * a coluna de datas continua monotônica.
     *
     * Evento sem `conhecido_em` (petição, audiência, apensamento, marcos — a fonte não data a
     * leitura) conta como JÁ CONHECIDO: na dúvida o produto não se credita.
     *
     * Ato antigo que só chegou numa varredura posterior segue no lugar da data dele, abaixo do
     * marco — quem o atribui ao monitoramento é a marca "Nova", não a posição. Posição responde
     * *quando aconteceu*; a marca responde *quando chegou*.
     *
     * @param  Collection<int, array<string,mixed>>  $ordenados
     * @return Collection<int, array<string,mixed>>
     */
    private function posicionarAcompanhamento(Processo $processo, Collection $ordenados): Collection
    {
        $marco = $this->acompanhamento($processo);

        if ($marco === null) {
            return $ordenados;
        }

        $assinatura = $processo->monitorado_desde;
        $dia = $assinatura->format('Y-m-d');

        $indice = $ordenados->search(function (array $ev) use ($assinatura, $dia) {
            $doDia = $ev['data']->format('Y-m-d');

            // Já passamos do dia da assinatura sem achar evento conhecido: o lugar é aqui.
            if (strcmp($doDia, $dia) < 0) {
                return true;
            }

            if ($doDia !== $dia) {
                return false;
            }

            $conhecido = $ev['conhecido_em'] ?? null;

            return ! $conhecido instanceof CarbonInterface || ! $conhecido->greaterThan($assinatura);
        });

        $lista = $ordenados->all();
        array_splice($lista, $indice === false ? count($lista) : $indice, 0, [$marco]);

        return collect($lista);
    }

    /**
     * A fronteira INFERIOR da trilha: até onde a origem deixa enxergar.
     *
     * 🔴 **Só existe quando a origem DECLARA janela** (`extras.janela_movimentacoes`). Origem que
     * devolve o processo inteiro — o `cpopg` do e-SAJ — não tem horizonte: a movimentação mais
     * antiga dela É a distribuição, e inventar um marco ali seria afirmar um corte que não houve.
     *
     * ⚠️ **Por que isto NÃO levanta `possivel_lacuna`**, que era o conserto anotado no doc:
     * `MonitorarProcessoService` força varredura DIÁRIA enquanto a lacuna estiver de pé, passando
     * por cima do período que o cliente escolheu e pagou. A lacuna é um buraco que varrer mais
     * vezes FECHA. Este corte é estrutural — a janela continua sendo de 10 por mais que se
     * consulte, e o "listar todos os eventos" leva à tela de login. Marcar como lacuna prenderia
     * todo processo do eproc em varredura diária para sempre, cobrando ~R$ 0,01 por vez, para
     * perseguir um histórico que a origem não vai entregar nunca. Declarar é o conserto; varrer
     * não é.
     *
     * @return array<string,mixed>|null
     */
    private function horizonte(Processo $processo): ?array
    {
        $janela = ($processo->extras ?? [])['janela_movimentacoes'] ?? null;

        if (! is_string($janela) || $janela === '') {
            return null;
        }

        $maisAntiga = $processo->movimentacoes
            ->pluck('data')
            ->filter(fn ($d) => $d instanceof CarbonInterface)
            ->min();

        if (! $maisAntiga instanceof CarbonInterface) {
            return null;
        }

        // Sem distribuição conhecida não há como provar que falta coisa: pode ser um processo novo
        // cujos eventos cabem todos na janela. Afirmar corte sem a fronteira de baixo seria
        // inventar buraco — o mesmo defeito, do outro lado.
        if (! $processo->distribuicao_em || ! $maisAntiga->greaterThan($processo->distribuicao_em)) {
            return null;
        }

        // 🔴 Os números do eproc tornam o corte AUDITÁVEL. O portal numera os eventos, então o
        // maior número visto é o total do processo: "10 de 71, faltam 61" é conferível na tela do
        // tribunal, enquanto "mostra só os mais recentes" pede fé.
        $contagem = ($processo->extras ?? [])['eventos_janela'] ?? null;
        $frase = self::JANELAS[$janela] ?? 'A consulta pública desta origem mostra apenas os atos mais recentes.';

        if (is_array($contagem) && ($contagem['total'] ?? 0) > ($contagem['visiveis'] ?? 0)) {
            $faltam = (int) $contagem['total'] - (int) $contagem['visiveis'];

            $frase = sprintf(
                'O tribunal registra %d atos neste processo e a consulta pública mostra %d. '
                .'%s %s',
                $contagem['total'],
                $contagem['visiveis'],
                $faltam === 1 ? 'O ato restante existe' : "Os {$faltam} atos restantes existem",
                'e não são ausência de movimentação — o tribunal só os entrega mediante login.',
            );
        }

        return [
            'tipo' => 'horizonte',
            'grupo' => 'marco',
            'data' => $maisAntiga,
            'titulo' => 'Antes daqui o tribunal não publica',
            'texto' => $frase,
            'cor' => self::COR_TRAVA,
            'badge' => 'Limite da origem',
            // 🔴 ÚLTIMO do próprio dia, e o raciocínio contrário já esteve aqui (peso -1).
            //
            // A trilha é do mais novo para o mais antigo, então "abaixo" é "mais atrás no tempo".
            // O horizonte marca onde a vista ACABA indo para trás — tudo acima dele é visível.
            // Com peso -1 ele saía ACIMA do ato mais antigo do mesmo dia, e o desenho dizia que
            // aquele ato estava do lado invisível, quando ele é justamente o último que se vê.
            // Peso alto o joga para o fim do dia, imediatamente antes da distribuição.
            'peso' => 99,
            'nova' => false,
        ];
    }

    /**
     * O processo SAIU do sistema que lemos — declarar, porque silêncio aqui parece inércia.
     *
     * 🔴 Medido em 06/11/2026 no TJAM `0635409-07.2017.8.04.0001`: a trilha do e-SAJ termina no
     * próprio ato "Processo transferido para o PROJUDI" (31/10/2025, 119 movimentações) e o
     * DataJud do CNJ tem o mesmo auto até **29/10/2026**, com 214. Sem este marco a tela mostra
     * um feito imóvel há doze meses, e a leitura honesta dela é "nada aconteceu" — a mesma
     * afirmação proibida que o `movimentacoes_nao_servidas` e o horizonte existem para evitar.
     *
     * ⚠️ Quem decide se houve corte é o PARSER (`ProcessoParser::migracao()`), que só declara
     * quando a transferência é o ato mais novo da trilha. Aqui não se adivinha nada: sem o campo,
     * sem marco.
     *
     * @return array<string,mixed>|null
     */
    private function migracao(Processo $processo): ?array
    {
        $migrado = ($processo->extras ?? [])['sistema_migrado'] ?? null;

        if (! is_array($migrado)) {
            return null;
        }

        $sistema = trim((string) ($migrado['sistema'] ?? ''));
        $data = DataBr::parse((string) ($migrado['data'] ?? ''));

        if ($sistema === '' || $data === null) {
            return null;
        }

        return [
            'tipo' => 'migracao',
            'grupo' => 'marco',
            'data' => $data,
            'titulo' => 'Daqui em diante o processo corre no '.$sistema,
            'texto' => 'O tribunal transferiu este processo para o '.$sistema.' nesta data, então a '
                .'trilha desta origem não cresce mais — a ausência de atos novos aqui não é '
                .'ausência de movimentação. O histórico seguinte existe no sistema novo e na base '
                .'do CNJ (DataJud), que publica o processo inteiro por número.',
            'cor' => self::COR_TRAVA,
            'badge' => 'Mudou de sistema',
            // 🔴 `trava` é o TRATAMENTO de fronteira em `_evento-linha`, não uma trava comercial —
            // o botão de assinatura daquele partial exige `numero_cnj` no evento, que este marco
            // não carrega. Sem a marca, duas coisas quebravam, e as duas foram vistas no render
            // dos dois temas em 06/11/2026:
            //   1. o texto tem ~400 caracteres e caía no `<details>` "Ler o teor completo" — o
            //      partial proíbe isso por escrito para card de fronteira, porque esconde
            //      justamente a frase que explica o corte e promete um teor que não existe;
            //   2. o `<li>` nascia sem `data-trava` e sumia ao filtrar por "Prazos e decisões",
            //      devolvendo uma lista vazia num processo que apenas MUDOU DE SISTEMA.
            // De quebra é o que dá tarja cheia e cartão tingido por token (`--ui-tint-red-*`), que
            // é o que faz o marco se distinguir do andamento vizinho no modo escuro.
            'trava' => true,
            // PRIMEIRO do próprio dia: o ato de transferência é o último que esta origem publica,
            // e o marco precisa aparecer ACIMA dele para dizer que dali para cima não há vista.
            'peso' => -99,
            'nova' => false,
        ];
    }

    /**
     * Põe a trava no TOPO, fora da ordem cronológica.
     *
     * 🔴 O cartão não é um evento — é uma FAIXA. Ele substitui dezenas de atos espalhados por
     * meses, mas era datado na mais recente delas e ordenado junto com o resto. Consequência
     * medida no `1045383-47.2025.8.26.0506`: o cartão de 48 atos (02/10/2025 a 14/08/2026) caía na
     * 8ª posição, com seis movimentações abertas acima dele — as da descoberta, que o usuário
     * pagou e por isso continuam com teor. A trava funcionava e parecia furada.
     *
     * Mesmo princípio de `posicionarAcompanhamento()`: quem não se posiciona pela data do ato é
     * inserido DEPOIS da ordenação. Aqui é mais simples — o lugar é sempre o primeiro.
     */
    private function posicionarTravado(Collection $ordenados): Collection
    {
        $indice = $ordenados->search(fn (array $ev) => ($ev['tipo'] ?? '') === 'travado');

        if ($indice === false || $indice === 0) {
            return $ordenados;
        }

        $lista = $ordenados->all();
        $cartao = $lista[$indice];
        unset($lista[$indice]);

        return collect(array_merge([$cartao], array_values($lista)));
    }

    /**
     * Petições de `extras` que ficam atrás da trava.
     *
     * 🔴 Elas NUNCA passaram por cobertura, e isso era defensável enquanto `extras` só era escrito
     * na descoberta — o docblock do topo ainda diz que elas "vêm de graça na mesma chamada paga".
     * Deixou de ser verdade: com a fonte gratuita, TODA varredura reescreve `extras`, inclusive a
     * de carona num processo sem assinatura. Petição nova passaria a aparecer aberta ao lado de um
     * cartão que trava a movimentação equivalente.
     *
     * ⚠️ Petição não tem `detectada_em` — `extras` é um retrato reescrito inteiro, sem histórico
     * por item. O proxy é a DATA do ato contra o fim da cobertura efetiva, e ele é deliberadamente
     * conservador: petição anterior ao corte pode ter vindo na descoberta (que foi paga) e fica
     * aberta; só a posterior, que não teria como estar ali antes, entra na trava. Errar para o
     * lado de mostrar demais o que já foi pago é melhor que esconder o que o usuário comprou.
     *
     * @return list<array<string,mixed>>
     */
    private function peticoesTravadas(Processo $processo): array
    {
        if ($processo->monitorado) {
            return [];
        }

        $corte = $processo->monitorado_ate ?? $processo->primeira_vez_em;

        if (! $corte instanceof CarbonInterface) {
            return [];
        }

        $travadas = [];

        foreach (($processo->extras ?? [])['peticoes_diversas'] ?? [] as $peticao) {
            if (! is_array($peticao)) {
                continue;
            }

            $data = $this->data($peticao['data'] ?? null);

            if ($data instanceof CarbonInterface && $data->greaterThan($corte)) {
                $travadas[] = $peticao;
            }
        }

        return $travadas;
    }

    /**
     * O marco da assinatura, ou `null` em processo sem monitoramento.
     *
     * Fora de `marcos()` porque não é ordenado como os outros: quem o insere é
     * `posicionarAcompanhamento()`, depois da ordenação.
     *
     * @return array<string,mixed>|null
     */
    private function acompanhamento(Processo $processo): ?array
    {
        if (! $processo->monitorado || ! $processo->monitorado_desde) {
            return null;
        }

        return [
            'tipo' => 'marco',
            'grupo' => 'marco',
            'data' => $processo->monitorado_desde,
            'conhecido_em' => $processo->monitorado_desde,
            'titulo' => 'Começamos a acompanhar este processo',
            // A segunda frase é o que a posição sozinha não garante: dentro do mesmo dia a
            // diferença entre "chegou pela varredura" e "já estava aqui" é de horas, e ninguém lê
            // hora numa trilha datada por dia.
            'texto' => 'A partir daqui o tribunal é reconsultado e toda movimentação nova entra '
                .'nesta trilha. O que aparece abaixo já estava no processo quando você assinou.',
            // Verde do badge "Monitorado" (#047857), não o cinza dos demais marcos: amarrar à
            // cor do estado de monitoramento faz a tela dizer a mesma coisa em dois lugares.
            'cor' => self::COR_ACOMPANHAMENTO,
            'badge' => 'Início do acompanhamento',
            'destaque' => true,
            'nova' => false,
        ];
    }

    /**
     * A assinatura acabou de REVELAR o que estava travado?
     *
     * Sem assinatura, o teor das movimentações posteriores à descoberta vive dentro de um cartão
     * só — o usuário nunca leu nenhuma delas. `visto_em` prova que ele ESTEVE na tela, não que
     * leu o que estava tapado, então o critério normal de "novo" (chegou depois da última visita)
     * apagava o destaque justamente na volta que a compra pagou: no processo 155, seis atos
     * apareceram de uma vez, todos cinzas, indistinguíveis do histórico que já estava ali.
     *
     * Vale UMA volta: `show()` carimba `visto_em` a cada render, então no próximo ele já é
     * posterior à assinatura e o destaque some — como some qualquer "novo" depois de lido.
     */
    private function revelacaoRecente(Processo $processo): ?CarbonInterface
    {
        if (! $processo->monitorado || $processo->monitorado_desde === null || $this->vistoEm === null) {
            return null;
        }

        return $this->vistoEm->lessThan($processo->monitorado_desde) ? $processo->monitorado_desde : null;
    }

    /**
     * Este evento estava atrás da trava comercial até a assinatura desta volta?
     *
     * A pergunta é a mesma da trava (`Processo::foraDaCobertura()`), e é por isso que ela é feita
     * lá: numa RE-assinatura, o que já estava aberto desde a assinatura anterior não pode voltar
     * marcado como novidade — o usuário já leu.
     *
     * @param  bool  $travavel  o tipo do evento chega a travar (ato de RUÍDO nunca travou, então
     *                          nunca esteve escondido — marcá-lo de novo seria destaque falso)
     */
    private function reveladaPelaAssinatura(Processo $processo, mixed $detectadaEm, bool $travavel): bool
    {
        return $this->revelacao !== null
            && $travavel
            && $processo->foraDaCobertura($detectadaEm);
    }

    /** @return list<array<string,mixed>> */
    private function movimentacoes(Processo $processo): array
    {
        // TRAVA COMERCIAL: em processo sem assinatura, o que chegou DEPOIS da descoberta não tem o
        // teor exibido — vira um cartão só, com a contagem e a oferta.
        //
        // O produto é UM processo. A consulta é por parte e devolve até 25 pelo mesmo preço, então
        // sem esta trava o cliente que assina 3 lê a movimentação dos 29 e não tem motivo para
        // assinar o resto: o dado de carona competia com a coisa vendida. O que veio na descoberta
        // continua aberto (foi entregue pela busca que ele já pagou) — só a varredura é paga.
        $travadas = $this->travadas($processo);
        $alteracoesTravadas = $this->alteracoesTravadas($processo);
        $peticoesTravadas = $this->peticoesTravadas($processo);

        // ⚠️ A condição olha os TRÊS. Com só `$travadas`, um processo cuja única novidade fosse
        // petição teria as petições rejeitadas por `deExtras()` e NENHUM cartão para representá-las
        // — sumiriam da tela em silêncio, que é pior que mostrá-las de graça.
        if ($travadas !== [] || $alteracoesTravadas !== [] || $peticoesTravadas !== []) {
            // Sinaliza a `marcos()`, que roda DEPOIS na composição de `montar()`, para suprimir a
            // trava. A ordem das chamadas é o que faz esta flag funcionar sem parâmetro extra.
            $this->temTravadas = true;

            return array_merge(
                [$this->cartaoTravado($processo, $travadas, $alteracoesTravadas, $peticoesTravadas)],
                $this->abertas($processo, $travadas),
            );
        }

        return $this->abertas($processo, []);
    }

    /**
     * Alterações cadastrais que entram na trava pelo mesmo critério das movimentações.
     *
     * Ficam no MESMO cartão, e não num segundo: "mudou de vara" é o tipo de fato que a fonte
     * frequentemente não publica como movimento, então travar um e deixar o outro aberto seria
     * fechar a porta e esquecer a janela — o cliente leria a redistribuição de graça.
     *
     * @return list<\App\Models\ProcessoAlteracao>
     */
    private function alteracoesTravadas(Processo $processo): array
    {
        if ($processo->monitorado) {
            return [];
        }

        return $processo->alteracoes
            ->filter(fn ($alt) => $processo->foraDaCobertura($alt->detectada_em))
            ->values()
            ->all();
    }

    /**
     * Movimentações cujo teor fica escondido: processo sem assinatura, chegada fora de toda
     * cobertura paga e fora do ruído (ato interno não é o que a assinatura vende, e travá-lo faria
     * a oferta prometer conteúdo que não interessa).
     *
     * "Fora de cobertura" tem DUAS bordas — descoberta e `monitorado_ate`. Ver
     * `ProcessoMovimentacao::foraDaCobertura()`: parar de monitorar não retoma o que a assinatura
     * já entregou.
     *
     * @return list<\App\Models\ProcessoMovimentacao>
     */
    private function travadas(Processo $processo): array
    {
        if ($processo->monitorado) {
            return [];
        }

        return $processo->movimentacoes
            ->filter(fn ($mov) => $mov->tier !== \App\Models\ProcessoMovimentacao::TIER_RUIDO
                && $mov->foraDaCobertura($processo))
            ->values()
            ->all();
    }

    /**
     * O cartão único que substitui as travadas.
     *
     * Datado na MAIS RECENTE delas: é a data que responde "andou quando?", que é a pergunta que faz
     * o advogado assinar. Sem data real ele não distingue movimento de ontem de um de seis meses.
     *
     * @param  list<\App\Models\ProcessoMovimentacao>  $travadas
     * @param  list<\App\Models\ProcessoAlteracao>  $alteracoes
     * @param  list<array<string,mixed>>  $peticoes  petições de `extras` fora da cobertura
     * @return array<string,mixed>
     */
    private function cartaoTravado(Processo $processo, array $travadas, array $alteracoes = [], array $peticoes = []): array
    {
        $datas = array_filter(array_column($travadas, 'data'));

        // A faixa cobre TUDO que o cartão representa — petição travada também datou o período.
        foreach ($peticoes as $peticao) {
            if (($data = $this->data($peticao['data'] ?? null)) instanceof CarbonInterface) {
                $datas[] = $data;
            }
        }

        $maisRecente = $datas === [] ? $processo->ultima_verificacao_em : max($datas);
        $maisAntiga = $datas === [] ? null : min($datas);
        $quantas = count($travadas) + count($alteracoes) + count($peticoes);

        // Palavra honesta pelo que o cartão realmente esconde: "movimentações" quando são só atos
        // do tribunal, "novidades" quando entra alteração cadastral no meio. Contar alteração como
        // movimentação seria descrever errado o que o usuário vai encontrar depois de pagar.
        $rotulo = $alteracoes === [] && $peticoes === []
            ? ($quantas === 1 ? 'movimentação nova' : 'movimentações novas')
            : ($quantas === 1 ? 'novidade' : 'novidades');

        // Prazo é o que dói: se alguma das travadas abre prazo, a oferta diz isso SEM dizer qual
        // nem quando. É a informação que converte, e esconder que existe seria vender mal e
        // deixar o usuário perder prazo por não saber que havia um.
        $temPrazo = collect($travadas)->contains(fn ($m) => $m->prazo_inicio_em !== null);

        return [
            'tipo' => 'travado',
            // Fica no grupo do que ele esconde para não sumir no filtro "Prazos e decisões" —
            // é justamente ali que a ausência engana mais.
            'grupo' => $temPrazo ? 'prazo' : 'andamento',
            'data' => $maisRecente,
            'titulo' => $quantas.' '.$rotulo.' neste processo',
            // 🔴 A FAIXA que o cartão cobre, e a razão de ela existir: ele substitui atos
            // espalhados por meses, mas era datado só na mais recente deles e ordenado como
            // evento pontual. No `1045383-47.2025.8.26.0506` isso o punha no MEIO da trilha, com
            // seis movimentações ABERTAS (as da descoberta, legitimamente pagas) acima dele —
            // e a leitura virava "o cartão não segurou o que está em volta". Ele segurava; só
            // parecia um evento de um dia só. Ver `posicionarTravado()`.
            // ⚠️ `faixa_*` e NÃO `de`/`para`: essas duas chaves já são do cartão de ALTERAÇÃO
            // cadastral ("de X para Y"), e a view as renderiza como string com `Str::limit`.
            // Reaproveitá-las mandaria um Carbon para aquele bloco e quebraria a linha.
            'faixa_de' => $maisAntiga,
            'faixa_ate' => $maisRecente,
            // Frase CURTA: com as tarjas carregando o peso visual, três frases empilhadas viravam
            // parede e empurravam o botão para fora da primeira leitura. A ressalva da carona sai
            // daqui e vira `ressalva` — texto pequeno, depois do botão.
            'texto' => $temPrazo
                ? 'Uma delas abre PRAZO. Assine para ver o que aconteceu, a data do prazo e receber '
                    .'aviso das próximas.'
                : 'Assine para ver o que aconteceu e receber aviso das próximas.',
            // A trava não é emitida quando este cartão existe, e ela era o único lugar que explicava
            // por que a trilha continua andando num processo sem assinatura. A explicação não pode
            // desaparecer junto — mas também não é a manchete.
            'ressalva' => $processo->lidoDeCarona()
                ? 'Este processo não tem monitoramento próprio. Ele vem sendo relido de carona com '
                    .'outro processo monitorado da mesma parte, e essa leitura para sem aviso quando '
                    .'o outro parar.'
                : 'Este processo não tem monitoramento — o tribunal não é relido por conta dele.',
            'cor' => self::COR_TRAVA,
            'badge' => 'Assine para ver',
            'travado' => true,
            'quantas' => $quantas,
            'tem_prazo' => $temPrazo,
            // O número alimenta o mesmo `data-monitorar` do cabeçalho e da trava.
            'numero_cnj' => $processo->numero_cnj,
            // Primeiro do dia, como a trava: a novidade escondida é a manchete da tela.
            'peso' => -2,
            'nova' => false,
            'previa' => $this->previaTarjada($travadas, $alteracoes),
        ];
    }

    /**
     * Prévia TARJADA das novidades escondidas — o corpo visual do cartão.
     *
     * Só texto na oferta ficava pobre: "9 novidades" não dá ao advogado nada para julgar se vale
     * R$ 15. Aqui cada novidade ganha uma linha com a **data real**, o **tipo do ato** e uma **barra
     * no lugar do texto** — a mesma silhueta que a trilha desenharia se estivesse aberta.
     *
     * O que entra é metadado, nunca conteúdo:
     *  - **data do ato** — responde "andou quando?", que é a pergunta que faz assinar. Não é o teor,
     *    e não é a data do PRAZO (`prazo_inicio_em` continua fora: essa é a informação que vale).
     *  - **tipo** — a categoria do grupo (Prazo, Andamento, Alteração), não o que aconteceu.
     *  - **largura da barra** — derivada do tamanho do texto, só para a silhueta não ficar uniforme
     *    e artificial. Comprimento não é informação recuperável.
     *
     * ⚠️ O TEXTO NUNCA VAI PARA O DOM. Blur em CSS seria falso: o teor estaria no HTML e qualquer
     * um leria pelo "ver código-fonte". A tarja é a ausência do dado, não o dado escondido.
     *
     * Teto de 4 linhas: acima disso a oferta vira parede e some o botão abaixo da dobra do card.
     *
     * @param  list<\App\Models\ProcessoMovimentacao>  $travadas
     * @param  list<\App\Models\ProcessoAlteracao>  $alteracoes
     * @return array{linhas: list<array{data: ?CarbonInterface, tipo: string, cor: string, largura: int}>, restantes: int}
     */
    private function previaTarjada(array $travadas, array $alteracoes): array
    {
        $itens = [];

        foreach ($travadas as $mov) {
            $grupo = self::TIER_GRUPO[$mov->tier ?? ''] ?? 'andamento';

            $itens[] = [
                'quando' => $mov->data,
                'data' => $mov->data,
                'tipo' => self::GRUPOS[$grupo]['label'],
                'cor' => self::GRUPOS[$grupo]['cor'],
                'largura' => $this->larguraDaTarja(mb_strlen((string) $mov->texto)),
            ];
        }

        foreach ($alteracoes as $alt) {
            $itens[] = [
                'quando' => $alt->detectada_em,
                // Alteração cadastral não tem data de ATO — a fonte só devolve o estado atual, e a
                // trilha aberta também exibe a data da detecção. Repetir aqui o que a tela faria
                // depois de pagar mantém a prévia fiel.
                'data' => $alt->detectada_em,
                'tipo' => self::GRUPOS['alteracao']['label'],
                'cor' => self::GRUPOS['alteracao']['cor'],
                'largura' => $this->larguraDaTarja(mb_strlen((string) $alt->rotulo()) + 40),
            ];
        }

        // Mais recente primeiro, como a trilha. `quando` e não `data` porque os dois tipos usam
        // campos diferentes e ordenar por um deles deixaria metade fora de ordem.
        usort($itens, fn ($a, $b) => ($b['quando']?->timestamp ?? 0) <=> ($a['quando']?->timestamp ?? 0));

        return [
            'linhas' => array_map(
                fn (array $i) => \Illuminate\Support\Arr::except($i, 'quando'),
                array_slice($itens, 0, 4),
            ),
            'restantes' => max(0, count($itens) - 4),
        ];
    }

    /** Largura da tarja em %, entre 35 e 95 — silhueta, não medida. */
    private function larguraDaTarja(int $tamanhoTexto): int
    {
        return max(35, min(95, (int) round($tamanhoTexto / 1.6)));
    }

    /**
     * @param  list<\App\Models\ProcessoMovimentacao>  $travadas
     * @return list<array<string,mixed>>
     */
    private function abertas(Processo $processo, array $travadas): array
    {
        $idsTravados = array_column($travadas, 'id');

        return $processo->movimentacoes
            ->reject(fn ($mov) => in_array($mov->id, $idsTravados, true))
            ->map(function ($mov) use ($processo) {
                $grupo = self::TIER_GRUPO[$mov->tier ?? ''] ?? 'andamento';
                $revelada = $this->reveladaPelaAssinatura(
                    $processo,
                    $mov->detectada_em,
                    ! $mov->historica && $mov->tier !== \App\Models\ProcessoMovimentacao::TIER_RUIDO,
                );

                return [
                    'tipo' => 'movimentacao',
                    'grupo' => $grupo,
                    'data' => $mov->data,
                    // Quando ESTA leitura soube do ato — o eixo em que a fronteira do
                    // acompanhamento é comparada. Não é a data do ato.
                    'conhecido_em' => $mov->detectada_em,
                    'titulo' => $this->tituloDoTexto($mov->texto),
                    'texto' => $mov->texto,
                    'cor' => self::GRUPOS[$grupo]['cor'],
                    'badge' => self::GRUPOS[$grupo]['label'],
                    // Chegou depois da última vez que o usuário abriu o processo — OU acabou de
                    // sair de trás da trava comercial, que ele nunca leu.
                    //
                    // Era `notificada_em === null`, que o notificador zera na varredura das 6h: quando
                    // o e-mail das 18h finalmente trazia o usuário até aqui, NADA na trilha estava
                    // realçado. O marcador some quando o usuário lê, não quando o robô avisa.
                    'nova' => ! $mov->historica && ($revelada || $this->ehNova($mov->detectada_em)),
                    'nova_por_assinatura' => $revelada,
                    'prazo_em' => $mov->prazo_inicio_em,
                ];
            })
            ->values()
            ->all();
    }

    /** @return list<array<string,mixed>> */
    private function alteracoes(Processo $processo): array
    {
        // As travadas já foram contadas no cartão de `movimentacoes()`; deixá-las aqui também
        // mostraria o `de → para` que o cartão existe para esconder.
        $idsTravados = array_column($this->alteracoesTravadas($processo), 'id');

        return $processo->alteracoes
            ->reject(fn ($alt) => in_array($alt->id, $idsTravados, true))
            ->map(function ($alt) use ($processo) {
                // Alteração cadastral trava por inteiro (não tem tier), então o `travavel` é fixo.
                $revelada = $this->reveladaPelaAssinatura($processo, $alt->detectada_em, true);

                return $alt->exibicao() + [
                    'tipo' => 'alteracao',
                    'grupo' => 'alteracao',
                    // A data é a da DETECÇÃO, não a do ato: quando o tribunal mudou é inobservável por
                    // esta fonte. A tela declara isso em vez de fingir precisão.
                    'data' => $alt->detectada_em,
                    'conhecido_em' => $alt->detectada_em,
                    'data_e_deteccao' => true,
                    'titulo' => $alt->rotulo().' mudou',
                    'cor' => self::GRUPOS['alteracao']['cor'],
                    'badge' => 'Alteração',
                    'nova' => $revelada || $this->ehNova($alt->detectada_em),
                    'nova_por_assinatura' => $revelada,
                ];
            })
            ->values()
            ->all();
    }

    /** Evento posterior à última leitura do usuário. Sem `visto_em`, nada se destaca. */
    private function ehNova(mixed $quando): bool
    {
        return $this->vistoEm !== null
            && $quando instanceof CarbonInterface
            && $quando->greaterThan($this->vistoEm);
    }

    /**
     * Apensamento como evento datado.
     *
     * O bloco "Processos ligados" mostra o vínculo como ESTADO ("hoje este processo tem um
     * apenso"); a trilha mostra o FATO ("no dia tal os autos passaram a correr juntos"). São
     * leituras diferentes do mesmo dado, e é a segunda que explica por que o feito mudou de rumo
     * naquela semana. Grupo `alteracao` porque é o mesmo tipo de mudança que muda vara ou classe.
     *
     * Vínculo sem `vinculado_em` não vira evento — `montar()` descarta data nula. Correto: o que
     * não tem data não tem lugar numa trilha ordenada, e chutar a data da captura poria o
     * apensamento no dia errado.
     *
     * @return list<array<string,mixed>>
     */
    private function apensamentos(Processo $processo): array
    {
        return $processo->vinculos->map(function ($vinculo) {
            $detalhes = array_filter([
                $vinculo->numeroFormatado(),
                $vinculo->classe,
                $vinculo->motivo,
            ], fn ($p) => trim((string) $p) !== '');

            return [
                'tipo' => 'apensamento',
                'grupo' => 'alteracao',
                'data' => $vinculo->vinculado_em,
                'titulo' => $vinculo->tipo === \App\Models\ProcessoVinculo::TIPO_APENSADO_A
                    ? 'Este processo foi apensado a outro'
                    : 'Outro processo foi apensado a este',
                'texto' => implode(' · ', $detalhes),
                'cor' => self::GRUPOS['alteracao']['cor'],
                'badge' => 'Apensamento',
                'nova' => false,
            ];
        })->all();
    }

    /** @return list<array<string,mixed>> */
    private function deExtras(Processo $processo): array
    {
        $extras = $processo->extras ?? [];
        $eventos = [];

        // As que o cartão já representa não podem aparecer abertas embaixo dele.
        $travadas = $this->peticoesTravadas($processo);

        foreach ($extras['peticoes_diversas'] ?? [] as $peticao) {
            if (! is_array($peticao)) {
                continue;
            }

            if (in_array($peticao, $travadas, true)) {
                continue;
            }

            $eventos[] = [
                'tipo' => 'peticao',
                'grupo' => 'peticao',
                'data' => $this->data($peticao['data'] ?? null),
                'titulo' => trim((string) ($peticao['tipo'] ?? 'Petição')) ?: 'Petição',
                'cor' => self::GRUPOS['peticao']['cor'],
                'badge' => 'Petição',
                'nova' => false,
            ];
        }

        foreach ($extras['audiencias'] ?? [] as $audiencia) {
            if (! is_array($audiencia)) {
                continue;
            }

            $eventos[] = [
                'tipo' => 'audiencia',
                'grupo' => 'audiencia',
                'data' => $this->data($audiencia['data'] ?? null),
                'titulo' => trim((string) ($audiencia['audiencia'] ?? 'Audiência')) ?: 'Audiência',
                'texto' => trim((string) ($audiencia['situacao'] ?? '')) ?: null,
                'cor' => self::GRUPOS['audiencia']['cor'],
                'badge' => 'Audiência',
                'nova' => false,
            ];
        }

        // Histórico de classes: o próprio tribunal datando reclassificações do feito — é a mesma
        // natureza de `processo_alteracoes`, só que retroativa e já pronta na resposta.
        foreach ($extras['historico_classes'] ?? [] as $historico) {
            if (! is_array($historico)) {
                continue;
            }

            $motivo = trim((string) ($historico['motivo'] ?? ''));

            $eventos[] = [
                'tipo' => 'classe',
                'grupo' => 'alteracao',
                'data' => $this->data($historico['data'] ?? null),
                'titulo' => trim((string) ($historico['tipo'] ?? 'Classe')).' de classe',
                'texto' => trim((string) ($historico['classe'] ?? ''))
                    .($motivo !== '' && $motivo !== '-' ? " — {$motivo}" : ''),
                'cor' => self::GRUPOS['alteracao']['cor'],
                'badge' => 'Classe',
                'nova' => false,
            ];
        }

        return $eventos;
    }

    /** @return list<array<string,mixed>> */
    private function marcos(Processo $processo): array
    {
        $marcos = [];

        if ($processo->distribuicao_em) {
            $marcos[] = [
                'tipo' => 'marco',
                'grupo' => 'marco',
                'data' => $processo->distribuicao_em,
                'titulo' => 'Distribuição do processo',
                'texto' => trim(implode(' · ', array_filter([$processo->foro, $processo->vara]))) ?: null,
                'cor' => self::GRUPOS['marco']['cor'],
                'badge' => 'Marco',
                'nova' => false,
            ];
        }

        // HORIZONTE — a fronteira INFERIOR: antes daqui a origem não publica.
        //
        // 🔴 É o espelho da trava. A trava diz "a partir daqui não acompanhamos"; este diz "antes
        // daqui não ENXERGAMOS". Sem ele, um processo lido pela porta do eproc mostra a
        // distribuição em 23/10/2025, o evento mais antigo em 02/07/2026 e NADA entre os dois — e
        // a leitura honesta dessa tela é "ficou oito meses parado", que é falso.
        if (($horizonte = $this->horizonte($processo)) !== null) {
            $marcos[] = $horizonte;
        }

        // MIGRAÇÃO — a fronteira SUPERIOR, e o espelho do horizonte: dali para frente a origem
        // que lemos não publica mais nada sobre este processo, porque ele saiu dela.
        if (($migracao = $this->migracao($processo)) !== null) {
            $marcos[] = $migracao;
        }

        // DESCOBERTA — sempre. É o dia em que a busca paga trouxe este processo para o acervo, e
        // não tem nada a ver com monitorar: processo descoberto e nunca assinado tem descoberta e
        // não tem acompanhamento. Eram a MESMA linha até 2026-08-03, e por isso todo processo do
        // acervo exibia "Começamos a acompanhar" — mentira em cima do estado que mais importa.
        //
        // O texto é POSIÇÃO-AGNÓSTICO de propósito: a captura costuma ser mais recente que as
        // movimentações da janela, então este marco frequentemente aparece no TOPO — dizer "a
        // partir daqui" seria falso metade das vezes.
        if ($processo->primeira_vez_em) {
            $marcos[] = [
                'tipo' => 'marco',
                'grupo' => 'marco',
                'data' => $processo->primeira_vez_em,
                'titulo' => 'Encontramos este processo',
                // ⚠️ Dizia "vieram da janela de 5 da fonte" — verdade da InfoSimples, aposentada
                // em 2026-09-01. A profundidade passou a ser da ORIGEM: o e-SAJ devolve o processo
                // inteiro numa captura, o eproc devolve 10 e declara. Descrever a janela aqui
                // voltaria a envelhecer na próxima origem; o que não envelhece é dizer que tudo
                // abaixo veio de UMA leitura, e deixar o limite para o marco que o mede.
                'texto' => 'Veio da busca no tribunal. Tudo abaixo chegou nesta primeira leitura — '
                    .'movimentações, petições e classes.',
                'cor' => self::GRUPOS['marco']['cor'],
                'badge' => 'Descoberta',
                'nova' => false,
            ];
        }

        // ACOMPANHAMENTO — só quando existe assinatura. É a fronteira entre o que herdamos da
        // fonte numa leitura única e o que passamos a GARANTIR, releitura após releitura. Vive em
        // `acompanhamento()` e é inserido por `posicionarAcompanhamento()`, DEPOIS da ordenação:
        // fronteira que se ordena pela data do ato acaba abaixo de ato que ela não cobriu.

        // TRAVA — o oposto exato do marco acima, e só existe enquanto ele não existe.
        //
        // Sem assinatura a trilha não continua: o tribunal não é relido, e o que falta não aparece
        // como falta. Uma linha do tempo que simplesmente PARA é indistinguível de um processo sem
        // movimento — e essa confusão é a mais cara do produto, porque o advogado conclui "não
        // aconteceu nada" quando o certo é "ninguém foi olhar".
        //
        // Ancorada na última leitura (e não em `now()`): a trava marca até ONDE se sabe, que é uma
        // data real. `now()` faria a fronteira andar sozinha todo dia, fingindo leitura que não
        // houve.
        // `temTravadas` suprime a trava: o cartão travado já é um card vermelho com a mesma oferta e
        // a mesma explicação, e dois deles em sequência é ruído auto-infligido — ver a flag.
        if (! $processo->monitorado && ! $this->temTravadas) {
            $lido = $processo->ultima_verificacao_em ?? $processo->primeira_vez_em;

            // CARONA: sem assinatura, mas ainda assim relido — a consulta por documento de um irmão
            // monitorado da mesma parte devolve este processo pelo mesmo preço.
            //
            // Precisa de texto PRÓPRIO porque o texto padrão ("o tribunal não é reconsultado desde
            // esta leitura") é FALSO aqui: ele é reconsultado, a data anda sozinha e a trilha
            // continua andando — só que por acidente. O usuário lê isso como cobertura, e não é: a
            // leitura morre no dia em que o irmão deixa de ser monitorado, e ninguém avisa. Chamar
            // carona de cobertura é o mesmo defeito que `apensosDescobertos()` existe para expor.
            $carona = $processo->lidoDeCarona();

            if ($lido) {
                $marcos[] = [
                    'tipo' => 'trava',
                    'grupo' => 'marco',
                    'data' => $lido,
                    'titulo' => $carona
                        ? 'Daqui em diante é carona, não cobertura'
                        : 'A trilha para aqui',
                    'texto' => $carona
                        ? 'Este processo NÃO tem monitoramento próprio. Ele vem sendo relido de '
                            .'carona junto com outro processo monitorado da mesma parte neste '
                            .'tribunal — por isso a trilha continua. Essa leitura não é garantida: '
                            .'ela para no dia em que o outro processo deixar de ser monitorado, '
                            .'sem aviso, e por isso não emitimos alerta de movimentação daqui. '
                            .'Ative o monitoramento para ter cobertura própria e ser avisado.'
                        : 'Este processo não está sendo monitorado: o tribunal não é '
                            .'reconsultado desde esta leitura, então movimentação, prazo e audiência '
                            .'novos não aparecem — e a ausência deles aqui não significa que não '
                            .'existam. Ative o monitoramento para a trilha continuar.',
                    'cor' => self::COR_TRAVA,
                    'badge' => $carona ? 'Sem alerta próprio' : 'Sem monitoramento',
                    // O número viaja no evento para o card poder oferecer a assinatura sem que a
                    // view precise alcançar o `$processo` — o mesmo `data-monitorar` do cabeçalho.
                    'numero_cnj' => $processo->numero_cnj,
                    // Primeiro do seu dia: a trava é a fronteira do conhecido, e fronteira que
                    // aparece DEPOIS do que ela delimita não delimita nada. Vence até o `prazo`.
                    'peso' => -1,
                    'trava' => true,
                    'nova' => false,
                ];
            }
        }

        return $marcos;
    }

    /**
     * Primeira frase do teor como título da linha — o rótulo do ato vem colado ao teor num campo
     * só (`Remetido ao DJE Relação: 0246/2026 Teor do ato: Vistos…`), e sem o corte a trilha vira
     * um paredão de texto onde nada se distingue.
     */
    private function tituloDoTexto(string $texto): string
    {
        $texto = preg_replace('/\s+/u', ' ', trim($texto));

        foreach ([' Relação:', ' Teor do ato:', ' Data da Publicação:'] as $marcador) {
            $pos = mb_strpos($texto, $marcador);

            if ($pos !== false && $pos > 0) {
                $texto = mb_substr($texto, 0, $pos);
            }
        }

        return mb_strlen($texto) > 120 ? mb_substr($texto, 0, 120).'…' : $texto;
    }

    /** Data no formato do e-SAJ (`dd/mm/aaaa`), tolerante a lixo. */
    private function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor) || trim($valor) === '') {
            return null;
        }

        try {
            return Carbon::createFromFormat('d/m/Y', trim($valor))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
