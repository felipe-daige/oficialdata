<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\Fonte;
use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteEsperaCurta;
use App\Services\Consultas\Contracts\FonteNaoIdempotente;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Consultas\Contracts\FonteVendaBloqueada;
use App\Support\Cnpj;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Cpf;
use App\Support\Documento;

/**
 * Pesquisa Prévia do ONR — **achar imóvel pelo CPF/CNPJ do titular**, que nenhuma base pública faz.
 *
 * Devolve a matrícula onde o documento aparece; a matrícula encadeia para a visualização e para a
 * certidão de inteiro teor, que já vendemos. É o elo que faltava entre "quem é o alvo" e "o que
 * está no nome dele".
 *
 * ## O que a separa de todas as outras fontes
 *
 * 1. **Gasta dinheiro nosso no ato**: emolumento do saldo pré-pago no ONR, sem estorno depois do
 *    fato. Por isso vive atrás de `rpa.onr.permitir_protocolo` e de um teto por pedido.
 * 2. **Preço varia 16x por UF** (SP R$ 7,62 · RJ R$ 122,39, medidos na origem em 2026-08-19). Não há
 *    preço de tabela honesto: é `FontePrecoDinamico`, e UF sem preço conhecido não é vendida.
 * 3. **Uma UF por pedido.** Busca nacional é uma cobrança por estado — quem quiser 27 UFs paga 27
 *    emolumentos, e a tela tem de dizer isso antes do clique.
 * 4. **Só registros a partir de 01/01/1976.** Antes disso é transcrição, e fica fora do alcance.
 *
 * ✅ O caminho pago foi provado ponta a ponta em 2026-08-19: o pedido de SP custou R$ 7,62 e
 * devolveu a matrícula 173267 do 4º RI de São Paulo. A fonte continua atrás das travas operacionais
 * de sessão forte, disponibilidade e dinheiro; isso limita quando pode executar, não a capacidade
 * do produto de localizar o imóvel e encadear a prova registral.
 */
class PesquisaPreviaBensFonte implements Fonte, FonteDocumentoEntrega, FonteEsperaCurta, FonteNaoIdempotente, FontePrecoDinamico, FonteVendaBloqueada
{
    /** Chave da fonte como CONST: quem só precisa nomeá-la (tela, recomendação) não instancia. */
    public const CHAVE = 'pesquisa_previa_bens';

    /** Finalidades do contrato oficial do ONR (`ConsultaPesquisaPrevia_v4`, campo `Finalidade`). */
    private const FINALIDADE_CREDITO = 1;

    private const FINALIDADE_INVESTIGACAO = 2;

    private const FINALIDADE_TITULAR = 3;

    public function chave(): string
    {
        return self::CHAVE;
    }

    /** Teto da espera de tela. Ver `config/rpa.php → onr.espera_tela_segundos` para os limites. */
    public function esperaMaximaSegundos(): int
    {
        return max(0, (int) config('rpa.onr.espera_tela_segundos', 180));
    }

    public function esperaIntervaloSegundos(): int
    {
        return max(1, (int) config('rpa.onr.espera_intervalo_segundos', 3));
    }

    /** Minutos de RELÓGIO, não de expediente: o PNB responde de madrugada. */
    public function prazoEntregaMinutos(): int
    {
        return max(1, (int) config('rpa.onr.prazo_resposta_minutos', 5));
    }

    public function mensagemEspera(): string
    {
        return 'o serviço de registro de imóveis está varrendo os cartórios de registro de imóveis do estado, costuma '
            .'responder em cerca de 1 minuto';
    }

    /**
     * 🔴 A fonte se ANUNCIA pela própria chave — exatamente como toda fonte InfoSimples
     * (`FonteInfoSimplesBase::fornece`). Não é detalhe de estilo: `FonteRegistry` indexa por
     * ATRIBUTO, e `fontesDe()` — o que o `ProcessarConsultaJob` itera — resolve só por esse índice.
     *
     * Devolvendo `[]`, a fonte existia em `get()` (o catálogo a listava, precificava e cobrava) e
     * era INVISÍVEL para o motor: o job iterava zero fontes, não chamava provider, não gravava
     * bloco e não pulava por inaplicabilidade. Foi o lote 339 (2026-08-20) — R$ 27,04 cobrados,
     * nenhum pedido no ONR, `consulta_resultados` em `pendente`, lote `concluido` e a tela muda.
     */
    public function fornece(): array
    {
        return [$this->chave()];
    }

    public function provider(): string
    {
        return 'rpa_onr';
    }

    public function slug(): string
    {
        return 'onr/pesquisa-previa';
    }

    public function slugPara(array $alvo): string
    {
        return $this->slug();
    }

    public function params(array $alvo): array
    {
        return [
            'documento' => $this->documento($alvo),
            'nome' => $this->nomeDoAlvo($alvo),
            'uf' => strtoupper((string) ($alvo['uf'] ?? '')),
            // Declaração ao cartório. Sem esta linha o campo era descartado aqui e TODO pedido saía
            // no padrão — mesma classe de defeito do `imovel_finalidade` das duas do RI Digital,
            // corrigida lá em 2026-08-31 e que nesta fonte sobreviveu porque o nome publicado
            // (`finalidade`) colidia com o campo de LGPD e nunca chegava a virar campo de alvo.
            'finalidade' => $this->finalidadeDe($alvo),
            'user_id' => $alvo['user_id'] ?? null,
            'referencia_tipo' => $alvo['referencia_tipo'] ?? null,
            'referencia_id' => $alvo['referencia_id'] ?? null,
        ];
    }

    /** Custo em créditos não se aplica: o custo é emolumento em reais, por UF. */
    public function custoCreditos(): float
    {
        return 0.0;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    /**
     * Pronta = o container está configurado. **Não** amarra na trava de protocolo de propósito: a
     * fonte aparece no catálogo com o preço certo, e quem tenta executar com a trava fechada recebe
     * um "indisponível" explícito em vez de um card que some sem explicação.
     */
    public function pronta(): bool
    {
        return (bool) config('rpa.ativo', false) && is_string(config('rpa.token')) && config('rpa.token') !== '';
    }

    /** Precisa de documento válido e de uma UF com cobertura medida — uma UF por pedido. */
    public function aplicavelPara(array $alvo): bool
    {
        if (\App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)) {
            return false;
        }

        $documento = $this->documento($alvo);
        $valido = strlen($documento) === 14 ? Cnpj::valido($documento) : Cpf::valido($documento);

        return $valido && $this->precoPara($alvo) !== null;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        if (\App\Support\Consultas\ExigeDeposito::bloqueada($this->chave(), isset($alvo['user_id']) ? (int) $alvo['user_id'] : null)) {
            return \App\Support\Consultas\ExigeDeposito::MOTIVO;
        }

        $uf = strtoupper((string) ($alvo['uf'] ?? ''));

        if ($uf === '') {
            return 'A Pesquisa Prévia é por estado: informe a UF do alvo. Cada UF é um pedido e uma cobrança.';
        }

        return "A Pesquisa Prévia não tem preço medido para {$uf}: a origem não publica o emolumento, então a UF fica fora da venda.";
    }

    /**
     * Preço de venda = emolumento medido na UF + taxa por produto/canal (09/10/2026,
     * `PrecoOnr`). `null` quando a UF não tem preço conhecido (inclusive MA, que a origem
     * devolve como R$ 0,00 — zero não é grátis, é desconhecido).
     */
    public function precoPara(array $alvo): ?float
    {
        $emolumento = $this->emolumentoDe((string) ($alvo['uf'] ?? ''));

        if ($emolumento <= 0) {
            return null;
        }

        return \App\Support\Consultas\PrecoOnr::detalhar($this->chave(), $emolumento, alvo: $alvo)['total'];
    }

    /**
     * Preço de venda de TODAS as UFs vendáveis, numa passada — o que uma tela precisa para deixar
     * o usuário ESCOLHER o estado sabendo quanto custa cada um.
     *
     * 🔴 Existe por causa do custo, não por conveniência: `MargemOnrResolver::paraAlvo()` resolve o
     * tier com `User::find` + assinatura, e chamar `precoPara()` 27 vezes para montar um seletor
     * custou **156 queries e 166ms** no dossiê da Busca de Bens (medido em 2026-08-25). Aqui o tier
     * é resolvido UMA vez e a fórmula continua sendo a mesma — a alternativa era a tela repetir
     * `emolumento × (1 + margem)` por fora, que é onde preço de vitrine passa a divergir do cobrado.
     *
     * UF sem emolumento medido fica FORA do mapa, pelo mesmo motivo de `precoPara()` devolver
     * `null`: zero não é grátis, é desconhecido, e o checkout recusaria a venda.
     *
     * @return array<string, float> UF => preço de venda
     */
    public function precosPorUf(array $alvo): array
    {
        $condicao = \App\Support\Consultas\PrecoOnr::condicao($this->chave(), $alvo);
        $precos = [];

        foreach (array_keys((array) config('rpa.onr.cobertura_por_uf', [])) as $uf) {
            $emolumento = $this->emolumentoDe((string) $uf);

            if ($emolumento > 0) {
                $precos[strtoupper((string) $uf)] = \App\Support\Consultas\PrecoOnr::detalhar($this->chave(), $emolumento, condicao: $condicao)['total'];
            }
        }

        return $precos;
    }

    /** Emolumento medido na UF. `0` = não medido (a origem devolve o MA assim) — nunca "grátis". */
    /** Caixa do ONR abaixo do emolumento da UF: recusa antes de cobrar (decisão de 2026-09-25). */
    public function motivoVendaBloqueada(array $alvo): ?string
    {
        // Sem crédito nosso a prévia espera na fila da conta (EsperaCaixaOnr, 11/12/2026); com a espera desligada, recusa.
        if (\App\Services\Consultas\Cartorio\EsperaCaixaOnr::cobre($this->chave())) {
            return null;
        }

        return \App\Services\Consultas\Cartorio\CaixaOnr::recusar($this->emolumentoDe((string) ($alvo['uf'] ?? '')) ?: null, 'pesquisa prévia de bens');
    }

    private function emolumentoDe(string $uf): float
    {
        return (float) (config('rpa.onr.cobertura_por_uf.'.strtoupper(trim($uf)).'.valor') ?? 0);
    }

    /**
     * Piso real: a UF mais barata medida (SP, R$ 7,62) com a taxa de quem está olhando.
     *
     * 🔴 O `$alvo` VAI para o `detalhar`: é nele que viaja o `user_id`, e é por ele que a taxa sai
     * a do plano ou a combinada com a conta. Ignorando o argumento, o card do catálogo anunciava
     * o piso com a taxa de tabela (R$ 30) para todo mundo — R$ 37,62 para a conta que paga R$ 2 —
     * enquanto as irmãs matrícula e inteiro teor já mostravam o número certo.
     */
    public function precoReferencia(array $alvo = []): float
    {
        $ufs = (array) config('rpa.onr.cobertura_por_uf', []);
        $valores = array_filter(array_map(fn ($u) => (float) ($u['valor'] ?? 0), $ufs), fn ($v) => $v > 0);

        return $valores === [] ? 0.0 : \App\Support\Consultas\PrecoOnr::detalhar($this->chave(), min($valores), alvo: $alvo)['total'];
    }

    /**
     * 🔴 Repetir aqui protocola OUTRO pedido e paga OUTRO emolumento. O reteste automático da
     * camada de pendências não pode alcançar esta fonte — e o motivo é medido, não teórico: em
     * 2026-08-19 o portal devolveu erro COM o dinheiro debitado. Um erro daqui é ambíguo por
     * natureza, e a recuperação é a reconciliação (`rpa:reconciliar`), nunca o retry.
     */
    public function motivoSemReteste(): string
    {
        return 'Esta busca protocola um pedido pago no serviço de registro de imóveis, e por isso não é repetida '
            .'automaticamente: o valor foi devolvido e o pedido, se chegou a existir, é conferido '
            .'pela reconciliação. Se quiser tentar de novo, refaça a busca, nenhum pedido ficou '
            .'pela metade.';
    }

    /**
     * @param  array<string,mixed>  $raw  payload cru do PNB
     *
     * 🔴 **`itens[]` NÃO são achados — são os cartórios CONSULTADOS.** Uma pesquisa em SP varre 328
     * serventias e devolve uma linha por serventia; só as com `gerou_ocorrencias: true` trazem
     * matrícula. Contar `itens` como imóveis anunciaria "328 matrículas" para um alvo com uma — o
     * falso positivo mais caro que este produto pode cometer, porque vira decisão de execução.
     *
     * O oposto também é tratado: o "nada consta" só vale o que valem os cartórios consultados. Se
     * algum estava **indisponível** ou com **acervo incompleto**, a ausência é parcial e a tela tem
     * de dizer — ausência na base nunca é "não tem bens".
     */
    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return $this->blocoNaoConsultado($raw, $status);
        }

        // Pedido pago e protocolado que ainda não respondeu no tempo da tela: o cliente continua
        // cobrado (o emolumento JÁ saiu do nosso saldo no ONR) e o card vira acompanhamento, com
        // protocolo e previsão. É o mesmo desfecho da certidão de inteiro teor — a diferença é a
        // unidade do relógio: aqui a espera é de minutos corridos, não de horas úteis de cartório.
        if (($raw['_em_emissao'] ?? false) === true) {
            return $this->blocoEmEmissao($raw);
        }

        $consultados = array_values((array) ($raw['itens'] ?? []));
        $achados = array_values(array_filter($consultados, fn (array $i) => ($i['gerou_ocorrencias'] ?? false) === true));

        // 🔴 LINHA ≠ SERVENTIA, e contar linha como cartório INFLA o alcance da busca.
        //
        // A serventia COM ocorrência volta repetida — uma linha por matrícula achada. Medido no
        // lote 353 (MS): 76 linhas para 59 cartórios (58 sem ocorrência + 1 que respondeu 18
        // matrículas). O relatório oficial do ONR arquivado no MESMO pedido imprime "Total de
        // cartórios pesquisados: 59"; nós mostrávamos 76 na tela e no comprovante. Divergir do
        // documento que o cliente baixa é pior do que não mostrar número nenhum — e num resultado
        // NEGATIVO o alcance inflado é a diferença entre uma ausência auditável e uma mentira.
        //
        // As ressalvas seguem a mesma regra: um cartório com acervo incompleto que devolveu 18
        // matrículas é UM cartório com acervo incompleto, não dezoito.
        $porServentia = [];
        foreach ($consultados as $item) {
            $item = (array) $item;
            $cns = trim((string) ($item['cns'] ?? ''));
            $chaveServentia = $cns !== '' ? 'cns:'.$cns : 'nome:'.trim((string) ($item['cartorio'] ?? ''));

            $porServentia[$chaveServentia] = [
                'indisponivel' => ($porServentia[$chaveServentia]['indisponivel'] ?? false)
                    || (bool) ($item['indisponivel'] ?? false),
                'acervo_incompleto' => ($porServentia[$chaveServentia]['acervo_incompleto'] ?? false)
                    || (bool) ($item['acervo_incompleto'] ?? false),
            ];
        }

        $serventias = count($porServentia);
        $indisponiveis = count(array_filter($porServentia, fn (array $s) => $s['indisponivel']));
        $acervoIncompleto = count(array_filter($porServentia, fn (array $s) => $s['acervo_incompleto']));

        // Conferência de integridade: a origem diz quantas serventias existem; se lemos menos, a
        // paginação falhou e o "nada consta" seria mentira. Melhor declarar do que esconder.
        $totalOrigem = (int) ($raw['total_itens'] ?? count($consultados));
        $parcial = count($consultados) < $totalOrigem;

        // 🔴 `retries_pendentes` = A ORIGEM AINDA NÃO FECHOU A BUSCA.
        //
        // O ONR retenta cartório que não respondeu (o relatório dele diz "sem resposta após 3
        // tentativas"). Enquanto houver retry pendente, o resultado pode mudar — e um NEGATIVO
        // nesse estado não é "nada consta", é resultado provisório. Entregar como definitivo é
        // vender conclusão que a origem ainda não deu, com comprovante e tudo.
        //
        // O campo vinha no payload desde sempre e nunca foi lido — mesma classe de defeito do lote
        // 339, onde o dado estava lá e ninguém olhou.
        $provisorio = (bool) ($raw['retries_pendentes'] ?? false);
        $retriesExecutados = (int) ($raw['quantidade_retries_executados'] ?? 0);

        return $this->bloco([
            'status' => $achados === [] ? 'Negativa' : 'Positiva',
            'status_consulta' => $achados === [] ? 'NAO_ENCONTRADO' : 'SUCESSO',
            // 🔴 Negativa PROVISÓRIA não é "nada consta". `nada_consta` dispara a evidência de
            // ausência e é lido como conclusão; com retry pendente, ainda não há conclusão.
            'nada_consta' => $achados === [] && ! $provisorio,
            // Viaja explícito para card e comprovante poderem avisar, em vez de deduzir.
            'provisorio' => $provisorio,
            'total_registros' => count($achados),
            'protocolo' => $raw['protocolo'] ?? null,
            // O SLUG viaja junto do protocolo: é ele — não o protocolo — que endereça a
            // pesquisa nas rotas do ONR, e é o que o comprovante oficial precisa receber.
            'pesquisa_slug' => $raw['pesquisa_slug'] ?? null,
            // O protocolo também sob `identificadores`: é onde o card procura o número do pedido em
            // TODAS as fontes de cartório. Sem isto o dado existia no banco e não aparecia na tela.
            'identificadores' => ['numero_pedido' => $raw['protocolo'] ?? null],
            'data_pesquisa' => $raw['data_pesquisa'] ?? null,
            // 🔴 QUEM a origem diz ter pesquisado — não quem nós mandamos pesquisar. É a conferência
            // que o cliente precisa poder fazer sozinho: nome trocado ou documento com um dígito
            // diferente invalida a busca inteira, e sem estes dois campos na tela ninguém percebe.
            // O ONR devolve o nome como o cadastro dele grafa ("João Salomão"), que pode divergir
            // do nome do alvo — divergência que só é visível se ambos aparecerem.
            'pesquisado_nome' => $raw['nome_pesquisado'] ?? null,
            'pesquisado_documento' => $this->documentoFormatado((string) ($raw['cpf_cnpj_pesquisado'] ?? '')),
            'solicitante' => $raw['nome_solicitante'] ?? null,
            'uf' => $this->ufDoResultado($consultados),
            'ocorrencia' => $achados !== [],
            // 🔴 INDICIO, nunca CONFIRMADO: a prévia diz que o documento APARECE na matrícula, não
            // a que título. Quem confirma titularidade é a Pesquisa Qualificada, outro produto.
            'confianca' => 'INDICIO',
            // As ressalvas viajam POR IMÓVEL, não só somadas na cobertura: um achado que veio de
            // cartório com acervo incompleto vale menos que um achado de cartório íntegro, e o
            // total agregado não diz de qual dos dois se trata.
            'imoveis' => array_map(fn (array $i) => [
                'matricula' => $i['matricula'] ?? null,
                'cartorio' => $i['cartorio'] ?? null,
                'cns' => $i['cns'] ?? null,
                'uf' => $i['uf'] ?? null,
                'acervo_incompleto' => (bool) ($i['acervo_incompleto'] ?? false),
                'indisponivel' => (bool) ($i['indisponivel'] ?? false),
            ], $achados),
            // A prova de alcance: é o que separa "não tem imóvel" de "procuramos em 328 cartórios".
            'cobertura' => [
                'cartorios_consultados' => $serventias,
                // Linhas, não serventias — é a contagem que a origem pagina e a única contra a qual
                // `leitura_parcial` pode ser conferida. O rótulo diz isso onde ela aparece.
                'linhas_na_origem' => $totalOrigem,
                'cartorios_na_origem' => $totalOrigem,
                'indisponiveis' => $indisponiveis,
                'acervo_incompleto' => $acervoIncompleto,
                'leitura_parcial' => $parcial,
                'retries_pendentes' => $provisorio,
                'retries_executados' => $retriesExecutados,
            ],
            // Proveniência do nome: a origem diz se ele veio da base do CNJ ou foi digitado. Com a
            // divergência conhecida ("Joao Salomão" para um alvo "JOAO PEDRO SCOZZAFAVE SALOMAO"),
            // é o campo que responde QUEM afirmou esse nome — pergunta de auditoria, não detalhe.
            'nome_digitado_manualmente' => (bool) ($raw['nome_pesquisado_digitado_manualmente'] ?? false),
            'status_origem' => $raw['status_pesquisa'] ?? null,
            'mensagem' => $this->mensagem(count($achados), $serventias, $indisponiveis, $acervoIncompleto, $parcial, $provisorio),
        ]);
    }

    /**
     * 🔴 Todo bloco de fonte é indexado pela CHAVE. `PersistenciaCnpj::gravar` faz
     * `array_merge($blob, $dados)`: bloco devolvido cru derramaria `status`, `imoveis` e `cobertura`
     * na RAIZ do `resultado_dados`, colidindo com o que outras fontes gravam ali e sumindo do
     * detalhe — o presenter lê `$dados[$chave]`. A fonte nunca tinha persistido um sucesso, então o
     * defeito não tinha como aparecer.
     *
     * @param  array<string,mixed>  $dados
     * @return array<string,mixed>
     */
    private function bloco(array $dados): array
    {
        return [
            $this->chave() => $dados,
            'consultas_realizadas' => [$this->chave()],
        ];
    }

    /**
     * Desfecho sem consulta na origem (fonte pulada, pré-condição faltando, trava fechada). Nunca
     * devolver vazio: bloco vazio é linha muda no card — o lote 339 fechou como `concluido` com o
     * cliente cobrado e a tela sem uma palavra sobre o que aconteceu.
     */
    private function blocoNaoConsultado(array $raw, string $status): array
    {
        $motivo = trim((string) ($raw['_motivo'] ?? ''));

        return $this->bloco([
            'status' => 'Não consultada',
            'status_consulta' => 'INDISPONIVEL',
            'mensagem' => $motivo !== '' ? $motivo : match ($status) {
                'nao_aplicavel' => 'A Pesquisa Prévia não se aplica a este alvo, nada foi pedido ao serviço de registro de imóveis.',
                default => 'A Pesquisa Prévia não chegou a ser pedida ao serviço de registro de imóveis. Nenhum emolumento foi gasto.',
            },
        ]);
    }

    /**
     * Pedido vivo no ONR além da espera de tela. O que o cliente precisa ler aqui é: o dinheiro
     * comprou um pedido REAL (protocolo), ninguém precisa refazer, e existe hora para a resposta.
     */
    private function blocoEmEmissao(array $raw): array
    {
        $protocolo = trim((string) ($raw['protocolo'] ?? ''));
        $previsao = $raw['previsao_entrega_em'] ?? null;

        return $this->bloco([
            'status' => 'Em andamento',
            'status_consulta' => 'EM_EMISSAO',
            'identificadores' => ['numero_pedido' => $protocolo !== '' ? $protocolo : null],
            // 🔴 É por ele que a entrega tardia reencontra ESTA linha. Sem o id no bloco, o pedido
            // responde no ONR e não há como saber em qual `consulta_resultados` escrever — o
            // cliente pagou, o resultado existe e ninguém o vê.
            'pedido_id' => $raw['pedido_id'] ?? null,
            'preco_cobrado' => $raw['preco_cobrado'] ?? null,
            'consultado_em' => $raw['consultado_em'] ?? null,
            'previsao_entrega_em' => $previsao,
            // Lido pela tela E pela API: sem "tela", sem emoji, e sem afirmar o pagamento — depois de
            // um timeout no pagar ele fica sem confirmação até a origem provar (lote 889).
            // Sem protocolo = ainda na fila da conta, atrás de outros pedidos (vários estados pedidos
            // juntos): não afirmar um protocolo que não existe.
            'mensagem' => ($protocolo !== ''
                ? 'Pedido protocolado no serviço de registro de imóveis sob o protocolo '.$protocolo
                    .'. A varredura dos cartórios do estado costuma responder em poucos minutos, mas '
                    .'desta vez está levando mais tempo.'
                : 'Pedido aceito e na fila do serviço de registro de imóveis, atrás de outros pedidos. '
                    .'Os pedidos saem um de cada vez, e este sai na vez dele.')
                .' Não é preciso fazer nada: o resultado aparece '
                .'aqui assim que chegar, com aviso por e-mail. Não peça de novo, porque cada pedido '
                .'é um emolumento novo de cartório. Se a resposta não vier no prazo, o valor volta '
                .'integralmente para o seu saldo.',
        ]);
    }

    /** O texto que o cliente lê. Ausência SEMPRE vem com o tamanho da busca e as suas falhas. */
    private function mensagem(
        int $achados,
        int $serventias,
        int $indisponiveis,
        int $acervoIncompleto,
        bool $parcial,
        bool $provisorio = false,
    ): string {
        $ressalvas = [];
        if ($provisorio) {
            // Primeira da lista de propósito: muda o STATUS do resultado, não é detalhe de alcance.
            $ressalvas[] = 'a origem ainda tem cartório para retentar, resultado PROVISÓRIO, reconfira antes de concluir';
        }
        if ($indisponiveis > 0) {
            $ressalvas[] = "{$indisponiveis} estava(m) indisponível(is) no momento da busca";
        }
        if ($acervoIncompleto > 0) {
            $ressalvas[] = "{$acervoIncompleto} tem acervo incompleto";
        }
        if ($parcial) {
            $ressalvas[] = 'a leitura do resultado veio incompleta: reconfira antes de concluir';
        }

        $cauda = $ressalvas === [] ? '' : ' Ressalvas: '.implode('; ', $ressalvas).'.';

        if ($achados === 0) {
            return "Nenhuma matrícula com o documento do alvo nos {$serventias} cartórios consultados "
                ."desta UF. É ausência NA BASE consultada, não prova de que o alvo não tem imóveis.{$cauda}";
        }

        // 🔴 A frase tem de matar a leitura "o alvo tem N imóveis" ANTES que ela se forme.
        //
        // O que a Pesquisa Prévia devolve é APONTAMENTO no Indicador Pessoal (Livro nº 5), que por
        // lei é "o repositório dos nomes de todas as pessoas que, individual ou coletivamente,
        // ATIVA OU PASSIVAMENTE, direta ou indiretamente, figurarem nos demais livros" (Lei
        // 6.015/73, art. 180). Nada apaga o nome quando a pessoa vende: ex-proprietário, cônjuge
        // que só deu anuência, fiador, usufrutuário e credor continuam indexados para sempre. O
        // próprio ONR publica isso ("não significa que essa pessoa seja o atual proprietário do
        // imóvel"). Somado a isso, o retorno NÃO traz data de ato — não dá para saber se o
        // apontamento é de 1980 ou de ontem.
        //
        // Caso real: 18 matrículas num alvo cuja família reconhece um imóvel. Ambas as coisas são
        // verdade ao mesmo tempo, e quem lê "18 imóveis" toma decisão errada.
        $plural = $achados === 1 ? 'matrícula' : 'matrículas';

        // Compacta de propósito, e ainda assim auto-suficiente. Na TELA o aviso completo — papéis
        // possíveis, base legal, ausência de data e a saída — mora no alerta âmbar do topo do card
        // (`ResultadoDetalhePresenter::ALERTA_INTERPRETACAO`); repetir os cinco períodos aqui
        // embaixo, em cinza-itálico, era a mesma frase duas vezes no mesmo card — e duas frases
        // iguais ensinam o olho a pular as duas. Nas superfícies sem "abrir" (PDF do lote, API,
        // e-mail) esta frase continua bastando sozinha, e o texto longo segue em
        // `NOTA_FONTE_DADOS` e na especificação da API.
        return "O documento do alvo aparece em {$achados} {$plural}, em {$serventias} cartórios "
            .'consultados. ATENÇÃO: isto NÃO quer dizer que ele seja dono desses imóveis, nem que '
            .'sejam dele hoje, é APONTAMENTO no Indicador Pessoal do cartório, onde o nome fica '
            .'em qualquer papel (inclusive ex-proprietário) e o retorno não traz a data do ato. '
            ."Quem confirma a titularidade atual é a Pesquisa Qualificada ou a certidão de inteiro teor.{$cauda}";
    }

    /** CPF/CNPJ com máscara: 14 dígitos crus na tela são ilegíveis para conferência humana. */
    private function documentoFormatado(string $documento): ?string
    {
        $digitos = Documento::normalizar($documento) ?? '';

        return match (strlen($digitos)) {
            11 => Cpf::formatar($digitos),
            14 => Cnpj::formatar($digitos),
            default => $digitos !== '' ? $digitos : null,
        };
    }

    /** UF efetivamente varrida, lida do resultado — não do que pedimos. */
    private function ufDoResultado(array $consultados): ?string
    {
        foreach ($consultados as $item) {
            $uf = strtoupper(trim((string) ($item['uf'] ?? '')));
            if ($uf !== '') {
                return $uf;
            }
        }

        return null;
    }

    /**
     * O nome que vai ao ONR como `nome_pesquisado` — obrigatório na origem.
     *
     * 🔴 Lotes 904/905 (API, 2026-10-08): CNPJ que a conta ainda não tinha cadastrado saía sem nome,
     * o ONR devolvia `422` ("nome_pesquisado é obrigatório"), o cliente era cobrado e estornado e o
     * pedido ficava parado. Para CNPJ a razão social da Receita é grátis (`MinhaReceitaProvider`) e
     * é o que a origem pede. CPF não tem fonte grátis do nome: a API o exige na entrada.
     */
    private function nomeDoAlvo(array $alvo): ?string
    {
        $nome = trim((string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        if ($nome !== '') {
            return $nome;
        }

        $documento = $this->documento($alvo);
        if (strlen($documento) !== 14) {
            return null;
        }

        try {
            $r = app(\App\Services\Consultas\Providers\MinhaReceitaProvider::class)
                ->consultar('minhareceita', ['cnpj' => $documento]);
        } catch (\Throwable) {
            return null; // Receita fora: segue sem nome, e a origem diz se aceita
        }

        $razao = $r->status === 'sucesso' ? trim((string) ($r->raw['razao_social'] ?? '')) : '';

        return $razao !== '' ? $razao : null;
    }

    private function documento(array $alvo): string
    {
        return Documento::normalizar((string) ($alvo['documento'] ?? $alvo['cpf'] ?? $alvo['cnpj'] ?? '')) ?? '';
    }

    /**
     * A finalidade declarada AO CARTÓRIO, lida do alvo.
     *
     * Mesma regra da {@see \App\Services\Consultas\Fontes\Advocacia\RegistradoresMatriculaFonte}:
     * fora de 1..3 cai no padrão, e o `3` só passa se veio EXPLÍCITO. O `3` afirma que o solicitante
     * é titular de direito real — declaração que o sistema não pode fazer em nome do cliente, e por
     * isso ela nunca sai de um valor omitido ou inválido.
     */
    private function finalidadeDe(array $alvo): int
    {
        $informada = (int) ($alvo['imovel_finalidade'] ?? 0);

        if (in_array($informada, [self::FINALIDADE_CREDITO, self::FINALIDADE_INVESTIGACAO, self::FINALIDADE_TITULAR], true)) {
            return $informada;
        }

        $padrao = (int) config('rpa.onr.finalidade_padrao', self::FINALIDADE_INVESTIGACAO);

        return in_array($padrao, [self::FINALIDADE_CREDITO, self::FINALIDADE_INVESTIGACAO], true)
            ? $padrao
            : self::FINALIDADE_INVESTIGACAO;
    }
}
