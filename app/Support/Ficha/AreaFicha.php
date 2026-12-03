<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\MontarRelatorioImovel;
use App\Services\Relatorios\SemaforoImovel;
use App\Services\Relatorios\TermometroBens;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * O que a área logada da Ficha mostra de cada pedido, do plano e da equipe. Só leitura: lê o que o
 * pedido e o relatório já guardam (`semaforo`, `achados`, `etapa`, `paginas`, retenção) e o extrato
 * da conta. Nenhum dado pessoal de terceiro (CPF, nome do vendedor) sai daqui.
 */
class AreaFicha
{
    public const FUSO = 'America/Sao_Paulo';

    /** O que fazer depois do vermelho, antes da lista de sempre. */
    private const ADVOGADO = ['Leve o PDF a um advogado', 'O impedimento pode alcançar o imóvel depois da venda.'];

    private const FAZER_BENS = [['Confira cada matrícula no PDF', 'A pessoa pode ser dona, antiga dona ou outra parte do registro.']];

    /** Texto da etapa em andamento, pelo nome que o relatório dá a ela. */
    private const AGORA = [
        'Matrícula' => 'Pedindo a matrícula ao cartório',
        'Leitura' => 'Lendo e traduzindo os registros',
        'Vendedores e prefeitura' => 'Consultando processos e prefeitura',
        'Dono e prefeitura' => 'Consultando processos e prefeitura',
        'Identificação' => 'Conferindo o CPF ou CNPJ',
        'Patrimônio' => 'Pesquisando nos cartórios',
        'Aprofundamento' => 'Aprofundando o que apareceu',
        'Montagem' => 'Montando o PDF',
    ];

    private const ROTULO_BENS = [
        'imovel_matriculado' => ['imóvel matriculado', 'imóveis matriculados'],
        'imovel_rural' => ['imóvel rural', 'imóveis rurais'],
        'imovel_uniao' => ['imóvel da União', 'imóveis da União'],
        'credito' => ['crédito a receber', 'créditos a receber'],
        'marca' => ['marca registrada', 'marcas registradas'],
    ];

    public function __construct(private AssinaturaFicha $assinaturas) {}

    /** @return Collection<int, FichaPedido> os pedidos da conta, do mais novo para o mais velho */
    public function pedidos(User $user): Collection
    {
        return FichaPedido::with(['autor', 'relatorio', 'pagamento'])->where('user_id', $user->accountOwner()->id)->latest('id')->limit(100)->get();
    }

    /**
     * A tela de pedidos: a lista e a ficha aberta. Sem `$abertoId`, abre a que espera um Pix ou a
     * mais nova (no computador a ficha aparece ao lado; no celular, só a lista).
     *
     * @return array{cartoes: list<array<string, mixed>>, sel: ?array<string, mixed>, aberto: bool, equipe: bool}
     */
    public function telaPedidos(User $user, ?int $abertoId = null): array
    {
        $cartoes = $this->pedidos($user)->map(fn (FichaPedido $p) => $this->cartao($p, $user))->values()->all();
        $sel = collect($cartoes)->firstWhere('id', $abertoId)
            ?? collect($cartoes)->firstWhere('grupo', 'espera')
            ?? ($cartoes[0] ?? null);

        return [
            'cartoes' => $cartoes,
            'sel' => $sel,
            'aberto' => $abertoId !== null,
            // O filtro "Só os meus" só faz sentido quando há pedido de outra pessoa da equipe.
            'equipe' => collect($cartoes)->contains(fn (array $c) => ! $c['meu']),
        ];
    }

    /**
     * Um pedido como a área mostra: na lista e aberto.
     *
     * @return array<string, mixed>
     */
    public function cartao(FichaPedido $p, ?User $quemVe = null): array
    {
        $produto = (string) $p->produto;
        $modo = PedidoFichaService::PRODUTOS[$produto] ?? 'compra';
        $bens = $modo === 'bens';
        $d = (array) $p->dados;
        $r = $p->relatorio;
        $temPdf = filled($r?->arquivo_path);
        $estado = match (true) {
            $p->status === FichaPedido::AGUARDANDO_PAGAMENTO => 'pix',
            $p->status === FichaPedido::EM_PRODUCAO => 'producao',
            $p->status === FichaPedido::ATENCAO => 'atencao',
            $p->status === FichaPedido::EXPIRADO => 'expirado',
            $p->status === FichaPedido::PRONTO && $temPdf => 'pronto',
            default => 'apagado',
        };

        $autor = $p->autor;
        $meu = $quemVe !== null && ($p->autor_user_id === $quemVe->id || ($p->autor_user_id === null && $p->user_id === $quemVe->id));
        $uf = $bens ? implode(', ', (array) ($d['ufs'] ?? [])) : (string) data_get($d, 'imovel.uf');
        $cidade = $bens ? '' : trim(data_get($d, 'imovel.municipio').', '.$uf, ', ');
        $cartorio = trim((string) data_get($d, 'imovel.cartorio'));

        $c = [
            'id' => $p->id,
            'token' => $p->token,
            'url' => MarcaFicha::url('/pedidos/'.$p->token),
            'status' => $p->status,
            'estado' => $estado,
            'grupo' => match ($estado) {
                'pix' => 'espera',
                'producao', 'atencao' => 'producao',
                'pronto' => 'prontas',
                default => 'encerradas',
            },
            'ficha' => ProdutosFicha::buscar($produto)['nome'] ?? 'Ficha',
            'icone' => ['compra' => 'casa', 'anunciar' => 'chave', 'bens' => 'lupa'][$modo] ?? 'documento',
            'bens' => $bens,
            'modo' => $modo,
            'titulo' => $bens ? 'Busca em '.$uf : 'Matrícula '.data_get($d, 'imovel.matricula'),
            'cidade' => $cidade,
            'onde' => $bens ? 'Busca por CPF ou CNPJ, '.count((array) ($d['ufs'] ?? [])).' '.(count((array) ($d['ufs'] ?? [])) === 1 ? 'estado' : 'estados')
                : ($cartorio !== '' ? $cartorio.'º Registro de Imóveis de '.$cidade : $cidade),
            'data' => $this->dia($p->created_at),
            'pedidoEm' => $p->created_at?->timezone(self::FUSO)->format('d/m/Y'),
            'meu' => $meu,
            'quem' => $autor ? (trim($autor->name.' '.$autor->sobrenome) ?: $autor->email) : null,
            'iniciais' => $this->iniciais($autor),
            'pedirDeNovo' => MarcaFicha::url('/produtos/'.$produto.'/pedir'.($bens ? '' : ($uf !== '' ? '?uf='.$uf : ''))),
            'valores' => $this->valores($p),
            'tom' => 'info',
            'selo' => '',
            'nota' => '',
        ];

        return match ($estado) {
            'pix' => $this->comPix($c, $p),
            'producao' => $this->emProducao($c, $r),
            'pronto' => $this->pronto($c, $p, $r, $modo),
            'atencao' => array_merge($c, ['tom' => 'info', 'selo' => 'Em análise', 'nota' => 'Nossa equipe está cuidando do pedido']),
            'expirado' => array_merge($c, ['tom' => 'neutro', 'selo' => 'Expirou', 'nota' => 'O Pix não foi pago em 24 horas']),
            default => array_merge($c, ['tom' => 'neutro', 'selo' => 'Apagado', 'nota' => 'O PDF passou dos 6 meses e foi apagado']),
        };
    }

    /**
     * Menu lateral: quem está, crédito e saldo da conta, e quantos pedidos esperam um Pix.
     *
     * @return array<string, mixed>
     */
    public function menu(User $user): array
    {
        $resumo = $this->assinaturas->resumo($user);
        $owner = $user->accountOwner();
        $mensal = (float) ($resumo['plano']?->creditos_inclusos ?? 0);

        return [
            'nome' => trim($user->name.' '.$user->sobrenome) ?: $user->email,
            'email' => $user->email,
            'plano' => $resumo['plano'] && $resumo['ativa'],
            'credito' => $resumo['credito'],
            'saldo' => $resumo['saldo'],
            // A barra é o que resta do crédito de um mês do plano (a sobra do mês anterior enche a barra).
            'barra' => $mensal > 0 ? (int) round(min(1, $resumo['credito'] / $mensal) * 100) : 0,
            'esperando' => FichaPedido::where('user_id', $owner->id)->where('status', FichaPedido::AGUARDANDO_PAGAMENTO)->count(),
        ];
    }

    /**
     * Plano e crédito: a frase do que o crédito ainda paga, a régua do mês e os movimentos.
     *
     * @return array<string, mixed>
     */
    public function plano(User $user): array
    {
        $owner = $user->accountOwner();
        $resumo = $this->assinaturas->resumo($user);
        $plano = $resumo['ativa'] ? $resumo['plano'] : null;
        $desconto = $plano ? (int) ($plano->capability('margem_avulsa')['valor'] ?? 0) : 0;
        $precos = PrecosVitrine::todos();
        $cabe = fn (string $slug) => (int) floor($resumo['credito'] / max(0.01, round($precos[$slug]['base'] * (1 - $desconto / 100), 2)));

        $transacoes = SaldoTransacao::where('user_id', $owner->id)->latest('id')->limit(30)->get();
        $pedidos = FichaPedido::where('user_id', $owner->id)->whereNotNull('relatorio_pedido_id')
            ->whereIn('relatorio_pedido_id', $transacoes->where('source_type', RelatorioPedido::class)->pluck('source_id')->filter()->all())
            ->get()->keyBy('relatorio_pedido_id');

        $movimentos = $transacoes->take(20)->map(function (SaldoTransacao $t) use ($pedidos) {
            [$credito, $saldo] = $this->partes($t);
            $pedido = $t->source_type === RelatorioPedido::class ? $pedidos->get($t->source_id) : null;

            return [
                'id' => $t->id,
                'data' => $t->created_at?->timezone(self::FUSO)->format('d/m'),
                'oque' => $pedido?->descricao() ?? $this->rotuloMovimento($t),
                'curto' => $pedido ? $this->curto($pedido) : null,
                'credito' => $credito,
                'saldo' => $saldo,
            ];
        })->values();

        // A régua começa no último crédito do plano: cada ficha paga com ele é um pedaço.
        $inicio = $transacoes->firstWhere('type', 'credito_campanha');
        $pedacos = $inicio ? $movimentos->filter(fn ($m) => $m['id'] > $inicio->id && $m['credito'] < 0)->reverse()->values() : collect();

        return [
            'resumo' => $resumo,
            'plano' => $plano,
            'desconto' => $desconto,
            'comprar' => $cabe('posso-comprar'),
            'anunciar' => $cabe('pronto-para-anunciar'),
            'pedacos' => $pedacos,
            'inicioRegua' => $inicio ? round($pedacos->sum(fn ($m) => -$m['credito']) + $resumo['credito'], 2) : null,
            'movimentos' => $movimentos,
        ];
    }

    /**
     * Quanto cada pessoa da equipe pediu no mês, em reais e em fichas. Pix vencido não conta.
     *
     * @return array<int, array{valor: float, fichas: int}> user_id => uso
     */
    public function usoDoMes(User $user): array
    {
        $inicio = CarbonImmutable::now(self::FUSO)->startOfMonth()->utc();

        return FichaPedido::where('user_id', $user->accountOwner()->id)->where('created_at', '>=', $inicio)
            ->whereIn('status', [FichaPedido::EM_PRODUCAO, FichaPedido::PRONTO, FichaPedido::ATENCAO])->get()
            ->groupBy(fn (FichaPedido $p) => (int) ($p->autor_user_id ?? $p->user_id))
            ->map(fn (Collection $l) => ['valor' => round((float) $l->sum('valor'), 2), 'fichas' => $l->count()])->all();
    }

    public static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    /** Valor com sinal, para o extrato: "- R$ 50,15", "+ R$ 499,00". Zero fica vazio. */
    public static function sinal(float $v): string
    {
        return abs($v) < 0.005 ? '' : ($v < 0 ? '- ' : '+ ').self::brl(abs($v));
    }

    public function iniciais(?User $u): string
    {
        if ($u === null) {
            return '?';
        }
        $partes = preg_split('/\s+/', trim($u->name.' '.$u->sobrenome)) ?: [];
        $partes = array_values(array_filter($partes));
        if ($partes === []) {
            return mb_strtoupper(mb_substr((string) $u->email, 0, 2));
        }

        return mb_strtoupper(mb_substr($partes[0], 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : mb_substr($partes[0], 1, 1)));
    }

    /** @param  array<string, mixed>  $c */
    private function comPix(array $c, FichaPedido $p): array
    {
        $valor = (float) ($p->pagamento?->valor ?? $p->valor);
        $vale = $p->created_at ? CarbonImmutable::parse($p->created_at)->addHours(PedidoFichaService::HORAS_EXPIRA)->timezone(self::FUSO) : null;
        $amanha = $vale && $vale->isSameDay(CarbonImmutable::now(self::FUSO)->addDay());

        return array_merge($c, [
            'tom' => 'amarelo',
            'selo' => 'Pix',
            'nota' => 'Falta um Pix de '.self::brl($valor),
            'pix' => (array) data_get($p->pagamento?->payload, 'pix', []),
            'valorPix' => self::brl($valor),
            'cobreParte' => $p->pagamento && round($valor, 2) < round((float) $p->valor, 2),
            'prazo' => $vale ? 'Vale até '.($amanha ? 'amanhã, ' : ($vale->isToday() ? 'hoje, ' : $vale->format('d/m').', ')).'às '.$vale->format('H\hi').'.' : '',
        ]);
    }

    /** @param  array<string, mixed>  $c */
    private function emProducao(array $c, ?RelatorioPedido $r): array
    {
        $nomes = $r ? array_values($r->rotulosEtapas()) : array_values(RelatorioPedido::ETAPAS);
        if ($c['modo'] === 'anunciar') {
            $nomes = array_map(fn ($n) => $n === 'Vendedores e prefeitura' ? 'Dono e prefeitura' : $n, $nomes);
        }
        $chaves = $r ? array_keys($r->rotulosEtapas()) : array_keys(RelatorioPedido::ETAPAS);
        $agora = $r === null ? 0 : ($r->pronto() ? count($nomes) - 1 : max(0, (int) array_search($r->etapa, $chaves, true)));
        $etapas = [];
        foreach ($nomes as $i => $nome) {
            $etapas[] = [
                'n' => $i + 1,
                'nome' => $nome,
                'estado' => $i < $agora ? 'feita' : ($i === $agora ? 'agora' : 'depois'),
                'texto' => $i < $agora ? 'Feito' : ($i === $agora ? (self::AGORA[$nome] ?? 'Em andamento') : 'Depois'),
            ];
        }

        return array_merge($c, ['tom' => 'info', 'selo' => ($agora + 1).' de '.count($nomes), 'nota' => self::AGORA[$nomes[$agora]] ?? 'Em andamento', 'etapas' => $etapas]);
    }

    /** @param  array<string, mixed>  $c */
    private function pronto(array $c, FichaPedido $p, RelatorioPedido $r, string $modo): array
    {
        $expira = data_get($r->composicao, 'retencao.expira_em');
        $c = array_merge($c, [
            'pronta' => 'pronta em '.(($r->concluido_em ?? $p->updated_at)?->timezone(self::FUSO)->format('d/m/Y')),
            'ate' => $expira ? CarbonImmutable::parse($expira)->timezone(self::FUSO)->format('d/m/Y') : null,
            'paginas' => $r->paginas ? 'PDF de '.$r->paginas.' páginas' : 'PDF pronto',
            'pdf' => MarcaFicha::url('/pedidos/'.$p->token.'/documento'),
            'feitos' => array_map('intval', (array) data_get($p->dados, 'feitos', [])),
            'motivos' => [],
            'mais' => 0,
        ]);

        if ($modo === 'bens') {
            $faixa = (string) data_get($r->achados, 'termometro.faixa');
            $contagens = (array) data_get($r->achados, 'termometro.contagens', []);
            $motivos = [];
            foreach (self::ROTULO_BENS as $tipo => [$um, $varios]) {
                if (($n = (int) ($contagens[$tipo] ?? 0)) > 0) {
                    $motivos[] = ['tom' => 'info', 'texto' => $n.' '.($n === 1 ? $um : $varios)];
                }
            }
            $rotulo = TermometroBens::rotulo($faixa ?: null);

            return array_merge($c, [
                'tom' => $faixa === 'localizados' ? 'verde' : ($faixa === 'indicios' ? 'amarelo' : 'info'),
                // Na lista o selo é curto; o carimbo da ficha aberta diz por extenso.
                'selo' => ['localizados' => 'Localizados', 'indicios' => 'Indícios', 'nada' => 'Nada'][$faixa] ?? 'Inconclusivo',
                'carimbo' => $rotulo,
                'nota' => $motivos !== [] ? 'Aparece em '.$motivos[0]['texto'] : $rotulo,
                'resumo' => match ($faixa) {
                    'localizados' => 'A pessoa aparece em cartórios dos estados pesquisados. É indício: só a matrícula confirma quem é o dono.',
                    'indicios' => 'Não achamos bem registrado em nome da pessoa, mas há sinais de patrimônio, como empresas. Veja o PDF.',
                    'nada' => 'Nada localizado em nome da pessoa nos estados pesquisados.',
                    default => 'Nem todas as fontes responderam. O PDF mostra o que foi consultado.',
                },
                'motivos' => $motivos,
                'tituloFazer' => 'Para confirmar',
                'fazer' => $faixa === 'localizados' ? self::FAZER_BENS : [],
            ]);
        }

        $cor = (string) $r->semaforo;
        $gatilhos = array_values((array) data_get($r->achados, 'semaforo.gatilhos', []));
        $anuncia = $modo === 'anunciar';
        $lista = $anuncia ? MontarRelatorioImovel::CHECKLIST_ANUNCIAR : MontarRelatorioImovel::CHECKLIST;
        $tom = in_array($cor, [RelatorioPedido::SEMAFORO_VERDE, RelatorioPedido::SEMAFORO_AMARELO, RelatorioPedido::SEMAFORO_VERMELHO], true) ? $cor : 'info';
        $selo = ['verde' => 'Verde', 'amarelo' => 'Amarelo', 'vermelho' => 'Vermelho'][$cor] ?? 'Pronta';
        $n = count($gatilhos);

        return array_merge($c, [
            'tom' => $tom,
            'selo' => $selo,
            'carimbo' => $selo,
            'nota' => match (true) {
                $cor === RelatorioPedido::SEMAFORO_VERDE => 'Nenhum impedimento encontrado',
                $n > 1 && $cor !== RelatorioPedido::SEMAFORO_VERMELHO => $n.' pontos de atenção',
                $n > 0 => (string) ($gatilhos[0]['texto'] ?? ''),
                default => 'Pronta para baixar',
            },
            'resumo' => match ($cor) {
                RelatorioPedido::SEMAFORO_VERDE => SemaforoImovel::TEXTO_VERDE,
                RelatorioPedido::SEMAFORO_AMARELO => $anuncia ? 'Há pontos para resolver antes de anunciar.' : 'Há pontos que pedem atenção antes de fechar negócio.',
                RelatorioPedido::SEMAFORO_VERMELHO => $anuncia ? 'Há impedimento grave para vender. Fale com um advogado antes de anunciar.' : 'Há impedimento grave. Não pague nada antes de falar com um advogado.',
                default => 'O relatório está pronto. Os detalhes estão no PDF.',
            },
            'motivos' => array_map(fn ($g) => ['tom' => in_array($g['cor'] ?? null, ['verde', 'amarelo', 'vermelho'], true) ? $g['cor'] : 'amarelo', 'texto' => (string) ($g['texto'] ?? '')], array_slice($gatilhos, 0, 5)),
            'mais' => max(0, $n - 5),
            'tituloFazer' => $cor === RelatorioPedido::SEMAFORO_VERMELHO ? 'Antes de qualquer pagamento' : ($anuncia ? 'Antes de anunciar, tenha em mãos' : 'Antes de assinar, peça'),
            'fazer' => $cor === RelatorioPedido::SEMAFORO_VERMELHO && ! $anuncia ? array_merge([self::ADVOGADO], $lista) : $lista,
        ]);
    }

    /** @return list<array{0: string, 1: string}> rótulo e valor, para "Pagamento e dados do pedido" */
    private function valores(FichaPedido $p): array
    {
        $emolumento = (float) $p->emolumento;
        $linhas = [['Ficha', self::brl((float) $p->valor - $emolumento)]];
        if ($emolumento > 0) {
            $linhas[] = ['Taxa do cartório', self::brl($emolumento)];
        }
        $linhas[] = ['Total', self::brl((float) $p->valor)];
        if ($p->pagamento && round((float) $p->pagamento->valor, 2) !== round((float) $p->valor, 2)) {
            $linhas[] = ['No Pix', self::brl((float) $p->pagamento->valor)];
        } elseif (! $p->pagamento_id) {
            $linhas[] = ['Pago com', 'Crédito do plano e saldo da conta'];
        }

        return $linhas;
    }

    /** @return array{0: float, 1: float} a parte do crédito do plano e a do saldo, com sinal */
    private function partes(SaldoTransacao $t): array
    {
        $valor = (float) $t->amount;
        if ($t->type === 'credito_campanha' || $t->type === 'credito_campanha_expiracao') {
            return [$valor, 0.0];
        }
        $credito = ($valor < 0 ? -1 : 1) * (float) $t->valor_campanha;

        return [round($credito, 2), round($valor - $credito, 2)];
    }

    private function rotuloMovimento(SaldoTransacao $t): string
    {
        return match (true) {
            $t->type === 'credito_campanha' => 'Crédito do plano',
            $t->type === 'credito_campanha_expiracao' => 'Crédito do plano que venceu',
            $t->type === 'relatorio' => 'Ficha',
            str_contains((string) $t->type, 'estorno') || str_contains((string) $t->type, 'refund') => 'Devolução',
            (float) $t->amount > 0 => 'Pix recebido',
            default => 'Débito',
        };
    }

    /** Nome curto do pedido na régua: o número da matrícula ou os estados da busca. */
    private function curto(FichaPedido $p): string
    {
        $d = (array) $p->dados;

        return ($d['tipo'] ?? null) === 'bens' ? implode(', ', (array) ($d['ufs'] ?? [])) : (string) data_get($d, 'imovel.matricula');
    }

    private function dia(?CarbonInterface $quando): string
    {
        if ($quando === null) {
            return '';
        }
        $q = CarbonImmutable::parse($quando)->timezone(self::FUSO);

        return $q->isToday() ? 'Hoje' : ($q->isYesterday() ? 'Ontem' : $q->format('d/m'));
    }
}
