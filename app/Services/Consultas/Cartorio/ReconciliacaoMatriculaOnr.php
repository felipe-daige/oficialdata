<?php

namespace App\Services\Consultas\Cartorio;

use App\Models\CartorioDocumentoPedido;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Support\DataBr;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pergunta ao portal do ONR se um pedido de matrícula REALMENTE foi protocolado.
 *
 * É a resposta ao `605` de `registradores/matric/pedido`, que diz apenas que a resposta não chegou
 * no tempo — não que o cartório deixou de processar. Medido duas vezes em produção: 2026-08-11 com
 * timeout de 300 s e 2026-08-21 (lote **#354**) com 540 s, o teto praticável.
 *
 * `registradores/matric/lista` **não protocola ato e não usa saldo do portal**: custa R$ 0,20 de
 * chamada e nenhum emolumento. É por isso que perguntar é sempre mais barato que chutar — chutar
 * "não protocolou" quando protocolou queima o emolumento e deixa o documento órfão; chutar
 * "protocolou" quando não protocolou retém dinheiro do cliente por nada.
 *
 * 🔴 **A conta no portal é UMA, compartilhada por toda a carteira.** Casar frouxo aqui entrega o
 * documento de um cliente a outro. Por isso o casamento exige, ao mesmo tempo:
 *
 * 1. matrícula idêntica (normalizada: só dígitos, sem zeros à esquerda);
 * 2. cartório idêntico (o inteiro do contrato, extraído do rótulo `01º - TAQUARITINGA - SP`);
 * 3. município e UF idênticos, quando o rótulo os traz;
 * 4. data do pedido dentro da janela desta tentativa (hoje/ontem em horário de Brasília);
 * 5. protocolo AINDA NÃO conhecido em `cartorio_documentos_pedidos` — protocolo já registrado
 *    pertence a um pedido que já tem dono.
 *
 * Falhou qualquer uma? Devolve `null`. O desfecho vira estorno, que é o erro barato dos dois.
 */
class ReconciliacaoMatriculaOnr
{
    /** O rótulo do portal: `01º - TAQUARITINGA - SP`. */
    private const REGEX_CARTORIO = '/^\s*(\d+)\s*º?\s*-\s*(.+?)\s*-\s*([A-Z]{2})\s*$/u';

    /**
     * A INTERFACE, não a `InfoSimplesProvider`: o container a resolve já envolvida em
     * `ProviderObservado`, o único ponto que grava `provedor_custos`. Com a classe crua cada chamada
     * paga daqui (R$ 0,15) sumia do ledger — medido em 2026-09-25, nenhuma linha em setembro.
     */
    public function __construct(private ConsultaProvider $provider) {}

    /**
     * O que a origem sabe sobre este imóvel.
     *
     * 🔴 `respondeu` é tão importante quanto `protocolo`. Sem ele, "a lista veio e não tinha nada"
     * e "não deu para consultar a lista" viram a mesma coisa — e o produto passa a afirmar ao
     * cliente que nenhum emolumento foi cobrado em casos onde ninguém conferiu.
     *
     * @param  array{matricula?:string,cartorio?:string|int,municipio?:string,uf?:string}  $imovel
     *                                                                                              o shape de `contextoPedido()`
     * @param  array<string, string>  $credencial  `email`/`senha`/`tipo_login`
     * @return array{respondeu: bool, protocolo: ?string}
     */
    public function protocoloDe(array $imovel, array $credencial, ?CarbonInterface $referencia = null): array
    {
        $mudo = ['respondeu' => false, 'protocolo' => null];

        // Sem matrícula ou sem cartório não há casamento possível — e um casamento por aproximação
        // é exatamente o que este serviço existe para não fazer.
        if ($this->normalizarImovel($imovel) === null || $credencial === []) {
            return $mudo;
        }

        [$respondeu, $pedidos] = $this->listar($credencial);

        if (! $respondeu) {
            return $mudo;
        }

        $casamento = $this->casar($imovel, $pedidos, $referencia);

        // 🔴 Ambiguidade NÃO é "conferimos e nada foi protocolado": havia mais de um candidato e um
        // deles pode ser o nosso. `respondeu: false` mantém o texto que não promete nada sobre o
        // emolumento — a origem falou, mas não sobre um pedido que dê para atribuir.
        return [
            'respondeu' => ! $casamento['ambiguo'],
            'protocolo' => $casamento['protocolo'],
        ];
    }

    /**
     * Casa UM imóvel contra uma lista JÁ carregada — sem tocar na origem.
     *
     * Existe separado de `protocoloDe()` porque a lista é da CONTA INTEIRA: conferir dez pedidos em
     * dúvida custa as mesmas R$ 0,20 de conferir um. O sweep (`consulta:reconciliar-cartorio`)
     * busca a lista uma vez e chama isto N vezes; o motor, no caminho de falha de uma consulta só,
     * usa o `protocoloDe()` acima.
     *
     * @param  list<array<string, mixed>>  $pedidos  `data[0].pedidos[]` do `matric/lista`
     * @param  \Carbon\CarbonInterface|null  $referencia  dia do pedido (default: hoje). O sweep passa a data
     *                                                    do LOTE — a janela de um lote de anteontem não é a de hoje.
     */
    public function casarNaLista(array $imovel, array $pedidos, ?CarbonInterface $referencia = null): ?string
    {
        return $this->casar($imovel, $pedidos, $referencia)['protocolo'];
    }

    /**
     * Expõe o casamento para a listagem própria; ambiguidade não confirma ausência de débito.
     *
     * @return array{respondeu: bool, protocolo: ?string}
     */
    public function resultadoNaLista(array $imovel, array $pedidos, ?CarbonInterface $referencia = null): array
    {
        $casamento = $this->casar($imovel, $pedidos, $referencia);

        return ['respondeu' => ! $casamento['ambiguo'], 'protocolo' => $casamento['protocolo']];
    }

    private function casar(array $imovel, array $pedidos, ?CarbonInterface $referencia = null): array
    {
        $alvo = $this->normalizarImovel($imovel);

        if ($alvo === null || $pedidos === []) {
            return ['protocolo' => null, 'ambiguo' => false];
        }

        $conhecidos = CartorioDocumentoPedido::query()
            ->whereNotNull('numero_pedido')
            ->pluck('numero_pedido')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->all();

        $candidatos = [];

        foreach ($pedidos as $item) {
            $item = (array) $item;
            $protocolo = trim((string) ($item['protocolo'] ?? ($item['numero_pedido'] ?? '')));

            if ($protocolo === '' || in_array($protocolo, $conhecidos, true)) {
                continue;
            }

            if (! $this->casa($alvo, $item) || ! $this->dentroDaJanela($item, $referencia)) {
                continue;
            }

            $candidatos[] = $protocolo;
        }

        // Dois candidatos = ambiguidade real (dois pedidos do mesmo imóvel na janela, nenhum
        // registrado). Escolher um seria sortear de quem é o documento.
        if (count($candidatos) > 1) {
            Log::warning('Reconciliação ONR ambígua: mais de um protocolo candidato', [
                'matricula' => $alvo['matricula'],
                'cartorio' => $alvo['cartorio'],
                'candidatos' => count($candidatos),
            ]);

            return ['protocolo' => null, 'ambiguo' => true];
        }

        return ['protocolo' => $candidatos[0] ?? null, 'ambiguo' => false];
    }

    /**
     * A lista de pedidos da conta, para quem vai casar vários imóveis de uma vez.
     *
     * @return array{0: bool, 1: list<array<string, mixed>>} `[a origem respondeu, pedidos]`
     */
    public function listaDaConta(array $credencial): array
    {
        return $credencial === [] ? [false, []] : $this->listar($credencial);
    }

    /**
     * A lista crua de pedidos da conta.
     *
     * 🔴 Vem ANINHADA em `data[0].pedidos[]`, ao lado de `informacoes_conta`. Ler `data[]` direto
     * devolve um "pedido" sem nenhum campo — e aqui esse engano não vira relatório errado, vira
     * dinheiro: nenhum casamento fecha e todo `605` é estornado como se nada tivesse sido
     * protocolado. Foi o bug que a sonda levou até 2026-08-12 para achar.
     *
     * @return array{0: bool, 1: list<array<string, mixed>>} `[a origem respondeu, pedidos]`
     */
    private function listar(array $credencial): array
    {
        try {
            $r = $this->provider->consultar('registradores/matric/lista', $credencial);
        } catch (\Throwable $e) {
            // Reconciliar é um extra no caminho de falha: se ela mesma falhar, o desfecho volta a
            // ser o de antes (estorno). Nunca pode derrubar o fechamento do lote.
            report($e);

            return [false, []];
        }

        // Só o `200` conta como resposta. Qualquer outro código (login recusado, portal fora,
        // timeout da própria lista) é silêncio: dizer "conferimos" em cima dele seria inventar.
        if ((int) ($r->raw['code'] ?? 0) !== 200) {
            return [false, []];
        }

        return [true, array_values(array_filter(
            (array) ($r->raw['data'][0]['pedidos'] ?? []),
            fn ($i) => is_array($i),
        ))];
    }

    /** @return array{matricula:string,cartorio:string,municipio:?string,uf:?string}|null */
    private function normalizarImovel(array $imovel): ?array
    {
        $matricula = $this->soDigitos((string) ($imovel['matricula'] ?? ''));
        $cartorio = $this->soDigitos((string) ($imovel['cartorio'] ?? ''));

        if ($matricula === '' || $cartorio === '') {
            return null;
        }

        $municipio = trim((string) ($imovel['municipio'] ?? ''));
        $uf = strtoupper(trim((string) ($imovel['uf'] ?? '')));

        return [
            'matricula' => $matricula,
            'cartorio' => $cartorio,
            'municipio' => $municipio === '' ? null : Str::slug($municipio),
            'uf' => $uf === '' ? null : $uf,
        ];
    }

    /**
     * @param  array{matricula:string,cartorio:string,municipio:?string,uf:?string}  $alvo
     * @param  array<string, mixed>  $item
     */
    private function casa(array $alvo, array $item): bool
    {
        if ($this->soDigitos((string) ($item['matricula'] ?? '')) !== $alvo['matricula']) {
            return false;
        }

        $rotulo = trim((string) ($item['cartorio'] ?? ''));

        if (preg_match(self::REGEX_CARTORIO, $rotulo, $m) !== 1) {
            // Rótulo em formato que não conhecemos: não dá para afirmar que é o mesmo cartório, e
            // afirmar por engano entrega o documento errado.
            return false;
        }

        if ($this->soDigitos($m[1]) !== $alvo['cartorio']) {
            return false;
        }

        // Município e UF só reprovam quando os DOIS lados têm o dado. O rótulo é a autoridade sobre
        // a grafia; ausência no nosso contexto não pode virar recusa (o contexto é opcional na
        // etapa 1), mas divergência declarada sim.
        if ($alvo['uf'] !== null && strtoupper($m[3]) !== $alvo['uf']) {
            return false;
        }

        return $alvo['municipio'] === null || Str::slug($m[2]) === $alvo['municipio'];
    }

    /**
     * O pedido é desta tentativa?
     *
     * O portal informa só a DATA (`11/08/2026`), sem hora, e em horário de Brasília — enquanto o
     * Laravel roda em UTC. A janela é hoje-ou-ontem no fuso do portal: fecha a porta para pedidos
     * antigos do mesmo imóvel e ainda cobre a virada do dia no meio de uma espera de 9 minutos.
     */
    private function dentroDaJanela(array $item, ?CarbonInterface $referencia = null): bool
    {
        $data = DataBr::parse(trim((string) ($item['data'] ?? ($item['data_pedido'] ?? ''))));

        if ($data === null) {
            return false;
        }

        // Fuso pelo `ExpedienteCartorio`, que é o default da casa para origem de cartório — repetir
        // o literal 'America/Sao_Paulo' aqui criaria o quinto lugar a manter em sincronia.
        $fuso = ExpedienteCartorio::de((array) config('consultas.registradores.expediente', []))->timezone();

        // A referência é o DIA DO PEDIDO, não o dia de hoje. O motor confere no mesmo minuto (e aí
        // os dois coincidem), mas o sweep confere lotes de horas ou dias atrás: comparar contra hoje
        // faria toda dúvida antiga ser descartada em silêncio — justamente as que mais importam,
        // porque já passaram batido uma vez.
        // IMUTÁVEL nos dois ramos: com um Carbon comum o `subDay()` de baixo mutaria `$ref`, e a
        // regra passaria a depender da ordem em que o PHP avalia os elementos do array.
        $ref = CarbonImmutable::instance($referencia ?? now())->setTimezone($fuso);

        // Comparação por STRING de data, não por instante: o portal manda dia sem hora e o Laravel
        // roda em UTC, então `Carbon` compararia 00:00 UTC contra 00:00 BRT — três horas de
        // diferença num campo que não tem hora nenhuma. O dia anterior entra porque um pedido que
        // começou 23h58 pode ser registrado pelo portal já no dia seguinte.
        return in_array($data->toDateString(), [
            $ref->toDateString(),
            $ref->subDay()->toDateString(),
        ], true);
    }

    private function soDigitos(string $valor): string
    {
        return ltrim((string) preg_replace('/\D/', '', $valor), '0');
    }
}
