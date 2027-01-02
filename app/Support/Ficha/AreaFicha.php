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
 * da conta. CPF e CNPJ de terceiro não saem daqui; os motivos do semáforo podem citar o vendedor pelo
 * nome, como o PDF que o mesmo link baixa.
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
        'Crédito e certidões' => 'Consultando crédito e certidões',
        'Processos' => 'Consultando processos',
        'Cartório' => 'Aguardando o cartório',
        'Conferência' => 'Conferindo se o vendedor é o dono',
        'Primeira consulta' => 'Consultando processos e protestos do vendedor',
        'Começo da vigia' => 'Ligando o acompanhamento',
        'Certidões do vendedor' => 'Emitindo as certidões do vendedor',
    ];

    private const ROTULO_BENS = [
        'imovel_matriculado' => ['imóvel matriculado', 'imóveis matriculados'],
        'imovel_rural' => ['imóvel rural', 'imóveis rurais'],
        'imovel_uniao' => ['imóvel da União', 'imóveis da União'],
        'imovel_iptu' => ['imóvel no IPTU', 'imóveis no IPTU'],
        'credito' => ['crédito a receber', 'créditos a receber'],
        'marca' => ['marca registrada', 'marcas registradas'],
    ];

    public function __construct(private AssinaturaFicha $assinaturas) {}

    /** Nome do mês na tela, sem depender do idioma do servidor. */
    private const MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    /**
     * Um pedido como a área mostra: na lista e aberto.
     *
     * @return array<string, mixed>
     */
    public function cartao(FichaPedido $p, ?User $quemVe = null): array
    {
        $produto = (string) $p->produto;
        $modo = PedidoFichaService::modoDe($produto) ?? 'compra';
        $bens = $modo === 'bens';
        $d = (array) $p->dados;
        $doc = $modo === 'documento' ? DocumentosFicha::doProduto($produto) : null;
        // Pesquisa prévia avulsa: é por pessoa e estado, como a busca de bens.
        $porPessoa = $bens || isset($d['pessoa']);
        $r = $this->relatorio($p, $modo);
        $temPdf = filled($p->pdf());
        $estado = match (true) {
            $p->status === FichaPedido::AGUARDANDO_PAGAMENTO => 'pix',
            $p->status === FichaPedido::AGUARDANDO_ORCAMENTO => 'orcamento',
            $p->status === FichaPedido::ORCADO => 'orcado',
            // Vigia com a base feita: semanas em produção, com agenda e avisos (de `dados.motor.vigia`).
            $modo === 'vigia' && $p->status === FichaPedido::EM_PRODUCAO && is_array(data_get($d, 'motor.vigia')) => 'vigiando',
            // Monitor da matrícula: acompanhando no período e, no fim, encerrado sem PDF (de `dados.motor.monitor`).
            isset($d['monitor']) && $p->status === FichaPedido::EM_PRODUCAO && filled(data_get($d, 'motor.monitor.protocolo_onr')) => 'monitorando',
            isset($d['monitor']) && $p->status === FichaPedido::PRONTO => 'monitor_fim',
            // e-Protocolo: no cartório, com a situação, e no fim registrado ou encerrado (de `dados.motor.protocolo`).
            isset($d['eprotocolo']) && $p->status === FichaPedido::EM_PRODUCAO && filled(data_get($d, 'motor.protocolo.protocolo_onr')) => 'no_cartorio',
            isset($d['eprotocolo']) && $p->status === FichaPedido::PRONTO => 'ep_fim',
            $p->status === FichaPedido::EM_PRODUCAO => 'producao',
            $p->status === FichaPedido::ATENCAO => 'atencao',
            $p->status === FichaPedido::EXPIRADO => 'expirado',
            $p->status === FichaPedido::PRONTO && $temPdf => 'pronto',
            default => 'apagado',
        };

        $autor = $p->autor;
        $meu = $quemVe !== null && ($p->autor_user_id === $quemVe->id || ($p->autor_user_id === null && $p->user_id === $quemVe->id));
        // Certidão por tipo: o cartório e a cidade estão em `certidao`, e a matrícula só quando é a forma de pedir.
        $cert = isset($d['certidao']) ? (array) $d['certidao'] : null;
        // Busca de bens e pesquisa prévia no Brasil inteiro: vários estados.
        $uf = $bens || isset($d['ufs']) ? implode(', ', (array) ($d['ufs'] ?? [])) : (string) (data_get($d, 'imovel.uf') ?? data_get($d, 'monitor.uf') ?? data_get($d, 'eprotocolo.uf') ?? $cert['uf'] ?? $d['uf'] ?? '');
        // Pesquisa qualificada: por pessoa, mas numa cidade e nos cartórios escolhidos (`qualificada`).
        $qual = isset($d['qualificada']) ? (array) $d['qualificada'] : null;
        $cidade = $porPessoa && $qual === null ? '' : trim(($qual['municipio'] ?? $cert['municipio'] ?? data_get($d, 'imovel.municipio') ?? data_get($d, 'monitor.municipio') ?? data_get($d, 'eprotocolo.municipio')).', '.$uf, ', ');
        $cartorio = trim((string) ($cert['cartorio'] ?? data_get($d, 'imovel.cartorio') ?? data_get($d, 'monitor.cartorio') ?? data_get($d, 'eprotocolo.cartorio')));
        $nomeCertidao = $cert !== null ? (\App\Support\Onr\CertidoesRiTipo::produto((string) ($cert['chave'] ?? ''))['nome'] ?? null) : null;
        $matricula = $cert !== null ? ($cert['campos']['matricula'] ?? null) : (data_get($d, 'imovel.matricula') ?? data_get($d, 'monitor.matricula') ?? data_get($d, 'motor.leitura.imovel.matricula'));
        // "Já tenho a matrícula": o PDF do cliente, sem cartório; o número só depois da leitura.
        $pdfDoCliente = isset($d['leitura']);
        // Certidão de IPTU: da prefeitura, pela inscrição.
        $iptu = isset($d['iptu']) ? (array) $d['iptu'] : null;
        if ($iptu !== null) {
            [$uf, $cidade] = [(string) ($iptu['uf'] ?? ''), trim(($iptu['municipio'] ?? '').', '.($iptu['uf'] ?? ''), ', ')];
        }

        $c = [
            'id' => $p->id,
            'token' => $p->token,
            // `url` é a base do JSON do pedido (situação, feito) e do link do e-mail; `link` é a tela na área.
            'url' => MarcaFicha::url('/pedidos/'.$p->token),
            'link' => $p->naArea(),
            'codigo' => $p->codigo(),
            // Dois tipos, os mesmos do menu: relatório (vários órgãos, explicado) ou consulta (um documento só).
            'tipo' => $modo !== 'documento' ? 'relatorio' : 'consulta',
            'tipoNome' => $modo !== 'documento' ? 'Relatório' : 'Consulta',
            // Na lista, a consulta leva o logo de quem emite; sem órgão, o ícone.
            'logo' => $doc !== null ? (OrgaosFicha::doDocumento($doc['slug'])[0] ?? null) : null,
            'hora' => $this->quandoCompleto($p->created_at),
            'status' => $p->status,
            'estado' => $estado,
            'grupo' => match ($estado) {
                'pix', 'orcado' => 'espera',
                'orcamento' => 'producao',
                'producao', 'atencao', 'vigiando', 'monitorando', 'no_cartorio' => 'producao',
                'pronto', 'monitor_fim', 'ep_fim' => 'prontas',
                default => 'encerradas',
            },
            'ficha' => $nomeCertidao ?? ProdutosFicha::nomeDe($produto) ?? 'Ficha',
            'icone' => ['compra' => 'casa', 'anunciar' => 'chave', 'bens' => 'lupa', 'locacao' => 'perfil', 'escritura' => 'pasta', 'vigia' => 'relogio'][$modo] ?? 'documento',
            'bens' => $bens,
            'modo' => $modo,
            'titulo' => match (true) {
                $modo === 'locacao' => 'Locação em '.$uf,
                $qual !== null => 'Pesquisa em '.$cidade,
                $iptu !== null => 'Inscrição '.($iptu['inscricao'] ?? ''),
                // A busca de processos é no Brasil inteiro: não tem estado.
                $porPessoa => $uf === '' ? 'Busca no Brasil inteiro' : ($bens ? 'Busca em ' : 'Pesquisa em ').$uf,
                $matricula !== null => 'Matrícula '.$matricula,
                $pdfDoCliente => 'Matrícula enviada',
                isset($d['eprotocolo']) => (\App\Services\Consultas\Cartorio\EProtocolo::TIPOS_DOC[(string) data_get($d, 'eprotocolo.tipo_documento')] ?? 'Título').' para registro',
                default => (string) $nomeCertidao,
            },
            'cidade' => $cidade,
            // Coluna "Onde" da lista: a cidade, os estados da busca, ou o Brasil quando a busca não tem estado.
            'local' => $cidade !== '' ? $cidade : ($uf !== '' ? $uf : ($porPessoa ? 'Brasil inteiro' : '')),
            // O nome que o cliente digitou no pedido por pessoa: é como ele reconhece a linha.
            'pessoa' => $porPessoa || $modo === 'locacao' ? (\App\Support\Reports\LaudoImovel::nome(data_get($d, 'pessoa.nome')) ?: null) : null,
            'prefeitura' => $iptu !== null,
            // Documento que o cartório emite: a lista diz onde ele está.
            'noCartorio' => $doc !== null && ! $porPessoa && $iptu === null && ! $pdfDoCliente,
            'pdfDoCliente' => $pdfDoCliente,
            'onde' => $pdfDoCliente ? 'PDF enviado por você' : ($iptu !== null ? 'Prefeitura de '.$cidade : ($modo === 'locacao' ? (isset($d['fiador']) || data_get($d, 'motor.resultado.fiador') !== null ? 'Inquilino e fiador' : 'Inquilino')
                : ($qual !== null ? ($n = count((array) ($qual['cartorios'] ?? []))).' '.($n === 1 ? 'cartório' : 'cartórios').' de registro de imóveis de '.$cidade
                : ($porPessoa ? 'Busca por CPF ou CNPJ, '.max(1, count((array) ($d['ufs'] ?? [$uf]))).' '.(count((array) ($d['ufs'] ?? [$uf])) <= 1 ? 'estado' : 'estados')
                : ($cartorio !== '' ? $cartorio.'º Registro de Imóveis de '.$cidade : $cidade))))),
            'data' => $this->dia($p->created_at),
            'pedidoEm' => $p->created_at?->timezone(self::FUSO)->format('d/m/Y'),
            // Histórico (10/12/2026): agrupado por mês, com o total do pedido na linha.
            'mes' => $p->created_at ? self::MESES[(int) $p->created_at->timezone(self::FUSO)->format('n') - 1].' de '.$p->created_at->timezone(self::FUSO)->format('Y') : '',
            'total' => self::brl((float) $p->valor),
            'meu' => $meu,
            'quem' => $autor ? (trim($autor->name.' '.$autor->sobrenome) ?: $autor->email) : null,
            'iniciais' => $this->iniciais($autor),
            'pedirDeNovo' => MarcaFicha::url(($doc !== null ? '/app/certidoes/'.$doc['slug'] : '/app/relatorios/'.$produto).'/pedir'.($bens ? '' : ($uf !== '' ? '?uf='.$uf : ''))),
            'rotuloPagamento' => match ($estado) {
                'orcamento', 'orcado' => 'Orçamento',
                'pix' => 'Total do pedido',
                'expirado' => 'Nada cobrado',
                default => $p->devolvido > 0 ? 'Custo final' : 'Total do pedido',
            },
            'custoFinal' => match ($estado) {
                'orcamento' => 'A definir',
                'expirado' => self::brl(0),
                default => self::brl(max(0, round((float) $p->valor - (float) $p->devolvido, 2))),
            },
            'resumoPagamento' => $this->valores($p, $estado),
            'tom' => 'info',
            'selo' => '',
            'nota' => '',
        ];

        return match ($estado) {
            'pix' => $this->comPix($c, $p),
            'orcamento' => array_merge($c, ['tom' => 'info', 'selo' => 'Esperando o cartório', 'nota' => 'O cartório informa o valor em até 3 dias úteis']),
            'orcado' => $this->orcado($c, $p),
            'producao' => $doc !== null ? $this->documentoEmProducao($c) : $this->emProducao($c, $r),
            'vigiando' => $this->vigiando($c, (array) data_get($d, 'motor.vigia')) + ['monitorVigia' => $this->monitorDoVigia($p)],
            'no_cartorio' => array_merge($c, match ((string) data_get($d, 'motor.protocolo.situacao', 'andamento')) {
                'exigencia' => ['tom' => 'amarelo', 'selo' => 'Exigência', 'nota' => 'O cartório pediu uma correção. Nossa equipe fala com você'],
                'pagamento' => ['tom' => 'amarelo', 'selo' => 'Custas a pagar', 'nota' => 'O cartório calculou o registro. Nossa equipe fala com você'],
                'devolvido' => ['tom' => 'amarelo', 'selo' => 'Devolvido', 'nota' => 'O cartório devolveu o título. Nossa equipe fala com você'],
                default => ['tom' => 'info', 'selo' => 'No cartório', 'nota' => 'Prenotado, protocolo '.data_get($d, 'motor.protocolo.protocolo_onr').'. O cartório analisa o título'],
            }),
            'ep_fim' => data_get($d, 'motor.protocolo.situacao') === 'registrado'
                ? array_merge($c, ['tom' => 'verde', 'selo' => 'Registrado', 'nota' => 'O cartório registrou o título. Peça a matrícula atualizada'])
                : array_merge($c, ['tom' => 'neutro', 'selo' => 'Encerrado', 'nota' => 'O cartório encerrou sem registrar. Nossa equipe fala com você']),
            'monitorando' => array_merge($c, ['tom' => 'info', 'selo' => 'Acompanhando',
                'nota' => 'Até '.(data_get($d, 'motor.monitor.termino') ?: 'o fim do período').'. Avisamos por e-mail se a matrícula mudar']),
            'monitor_fim' => data_get($d, 'motor.monitor.encerramento') === 'ocorrencia'
                ? array_merge($c, ['tom' => 'amarelo', 'selo' => 'Mudou', 'nota' => 'O cartório registrou um ato novo. Peça a matrícula atualizada'])
                : array_merge($c, ['tom' => 'verde', 'selo' => 'Sem mudança', 'nota' => 'Nada mudou na matrícula no período']),
            'pronto' => $doc !== null ? $this->documentoPronto($c, $p) : $this->pronto($c, $p, $r, $modo),
            'atencao' => array_merge($c, ['tom' => 'info', 'selo' => 'Em análise', 'nota' => 'Nossa equipe está cuidando do pedido']),
            'expirado' => array_merge($c, ['tom' => 'neutro', 'selo' => 'Expirou', 'nota' => $p->pagamento_id === null && $modo === 'documento'
                ? 'O orçamento venceu sem aprovação, ou o cartório cancelou' : 'O Pix não foi pago em 24 horas']),
            default => array_merge($c, ['tom' => 'neutro', 'selo' => 'Apagado', 'nota' => 'O PDF passou dos 6 meses e foi apagado']),
        };
    }

    /**
     * A situação na lista de Meus pedidos. O relatório pronto diz o resultado que o pedido já guarda; o resto diz em
     * que pé está.
     *
     * @param  array<string, mixed>  $c  `cartao()`
     */
    public static function situacao(array $c): string
    {
        if ($c['estado'] === 'producao') {
            return $c['noCartorio'] ? 'No cartório' : 'Processando';
        }
        if ($c['estado'] !== 'pronto') {
            return $c['estado'] === 'pix' ? 'Falta o Pix' : (string) $c['selo'];
        }
        $n = count($c['motivos'] ?? []) + (int) ($c['mais'] ?? 0);

        return match ($c['modo']) {
            'compra', 'anunciar' => match ($c['tom']) {
                RelatorioPedido::SEMAFORO_VERDE => 'Sem apontamentos',
                RelatorioPedido::SEMAFORO_AMARELO => $n > 0 ? $n.($n === 1 ? ' ponto a resolver' : ' pontos a resolver') : 'Pontos a resolver',
                RelatorioPedido::SEMAFORO_VERMELHO => 'Impedimento grave',
                default => 'Pronto',
            },
            'locacao', 'bens' => (string) ($c['carimbo'] ?? '') ?: 'Pronto',
            default => 'Pronto',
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
            'iniciais' => $this->iniciais($user),
            'plano' => $resumo['ativa'] ? $resumo['plano']?->nome : null,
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
        $desconto = (int) ($plano?->margemRelatorios()['valor'] ?? 0);
        $precos = PrecosVitrine::todos();
        $valores = array_map(fn ($produto) => $produto['base'], $precos);
        $cabe = fn (string $slug) => PrecosVitrine::quantidade($resumo['credito'], $valores[$slug], $desconto);

        // A régua precisa de tudo desde o último crédito do plano; a tabela mostra isso ou os 20 últimos.
        $inicio = SaldoTransacao::where('user_id', $owner->id)->where('type', 'credito_campanha')->max('id');
        $transacoes = SaldoTransacao::where('user_id', $owner->id)->latest('id')
            ->limit(max(20, $inicio ? SaldoTransacao::where('user_id', $owner->id)->where('id', '>=', $inicio)->count() : 0))->get();
        // O débito aponta para o relatório (mesmo banco) ou direto para o pedido da Ficha (papel ficha).
        $porRelatorio = FichaPedido::where('user_id', $owner->id)
            ->whereIn('relatorio_pedido_id', $transacoes->where('source_type', RelatorioPedido::class)->pluck('source_id')->filter()->all())
            ->get()->keyBy('relatorio_pedido_id');
        $diretos = FichaPedido::where('user_id', $owner->id)
            ->whereIn('id', $transacoes->where('source_type', FichaPedido::class)->pluck('source_id')->filter()->all())->get()->keyBy('id');

        $movimentos = $transacoes->map(function (SaldoTransacao $t) use ($porRelatorio, $diretos) {
            [$credito, $saldo] = $this->partes($t);
            $pedido = match ($t->source_type) {
                RelatorioPedido::class => $porRelatorio->get($t->source_id),
                FichaPedido::class => $diretos->get($t->source_id),
                default => null,
            };

            return [
                'id' => $t->id,
                'data' => $t->created_at?->timezone(self::FUSO)->format('d/m'),
                'oque' => $pedido ? ((float) $t->amount > 0 ? 'Devolução: ' : '').$pedido->descricao() : $this->rotuloMovimento($t),
                'curto' => $pedido ? $this->curto($pedido) : null,
                'credito' => $credito,
                'saldo' => $saldo,
            ];
        })->values();

        // A régua começa no último crédito do plano: cada ficha paga com ele é um pedaço.
        $doCiclo = $inicio ? $movimentos->where('id', '>', $inicio) : collect();
        $pedacos = $doCiclo->filter(fn ($m) => $m['credito'] < 0)->reverse()->values();

        return [
            'resumo' => $resumo,
            'plano' => $plano,
            'desconto' => $desconto,
            'comprar' => $cabe('posso-comprar'),
            'anunciar' => $cabe('pronto-para-anunciar'),
            'pedacos' => $pedacos,
            // O que há hoje menos tudo que entrou e saiu do crédito depois dele (a devolução conta).
            'inicioRegua' => $inicio ? round($resumo['credito'] - $doCiclo->sum('credito'), 2) : null,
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

    /** Troca CPF e CNPJ, com ou sem pontuação, por um texto neutro. */
    public static function semDocumento(string $texto): string
    {
        return (string) preg_replace('#\b(?:\d{3}\.?\d{3}\.?\d{3}-?\d{2}|[A-Z\d]{2}\.?[A-Z\d]{3}\.?[A-Z\d]{3}/?[A-Z\d]{4}-?\d{2})\b#', '(documento no PDF)', $texto);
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

    /**
     * O relatório como a área precisa dele: do mesmo banco, ou do que a API contou e ficou no pedido
     * (`dados.motor`, papel ficha).
     *
     * @return array{etapa: ?string, pronto: bool, semaforo: ?string, gatilhos: list<array<string, mixed>>, termometro: array<string, mixed>, iptu_negativa: bool, paginas: ?int, concluido: ?CarbonInterface, rotulos: array<string, string>}
     */
    private function relatorio(FichaPedido $p, string $modo): array
    {
        $r = $p->relatorio;
        $m = (array) data_get($p->dados, 'motor', []);
        $rotulos = ($r ?? new RelatorioPedido(['tipo' => ['bens' => 'bens', 'locacao' => 'inquilino'][$modo] ?? 'imovel',
            'composicao' => ['opcoes' => ['modo' => $modo]]]))->rotulosEtapas();

        return $r !== null ? [
            'etapa' => $r->etapa, 'pronto' => $r->pronto(), 'semaforo' => $r->semaforo,
            'gatilhos' => array_values((array) data_get($r->achados, 'semaforo.gatilhos', [])), 'termometro' => (array) data_get($r->achados, 'termometro', []),
            'iptu_negativa' => (bool) data_get($r->achados, 'iptu_negativa'),
            'paginas' => $r->paginas ? (int) $r->paginas : null, 'concluido' => $r->concluido_em, 'rotulos' => $rotulos,
            'documentos' => array_values((array) data_get($r->achados, 'documentos', [])),
        ] : [
            'etapa' => $m['etapa'] ?? null, 'pronto' => $p->status === FichaPedido::PRONTO, 'semaforo' => data_get($m, 'resultado.semaforo'),
            'gatilhos' => array_values((array) data_get($m, 'resultado.gatilhos', [])), 'termometro' => (array) data_get($m, 'resultado.termometro', []),
            'iptu_negativa' => (bool) data_get($m, 'resultado.iptu_negativa'),
            'paginas' => data_get($m, 'resultado.paginas') ? (int) data_get($m, 'resultado.paginas') : null, 'concluido' => $p->avisado_pronto_em, 'rotulos' => $rotulos,
            // Posso alugar?: o veredito do inquilino, o parecer do fiador e a garantia sugerida.
            'rotulo' => data_get($m, 'resultado.rotulo'), 'fiador' => (array) data_get($m, 'resultado.fiador', []), 'garantia' => data_get($m, 'resultado.garantia'),
            // Kit da escritura: a lista do que saiu e do que faltou, com onde pedir.
            'documentos' => array_values((array) data_get($m, 'resultado.documentos', [])),
        ];
    }

    /**
     * Cadeia dominial orçada: o valor exato (com o desconto do plano), o prazo e o botão do "sim".
     *
     * @param  array<string, mixed>  $c
     */
    private function orcado(array $c, FichaPedido $p): array
    {
        $vence = data_get($p->dados, 'orcamento.vence_em');

        return array_merge($c, ['tom' => 'amarelo', 'selo' => 'Aprove o valor', 'nota' => 'O cartório informou o valor',
            'valorOrcado' => self::brl((float) $p->valor),
            'vence' => $vence ? CarbonImmutable::parse($vence)->timezone(self::FUSO)->format('d/m/Y').' às '.CarbonImmutable::parse($vence)->timezone(self::FUSO)->format('H:i') : null,
            'aprovar' => MarcaFicha::url('/pedidos/'.$p->token.'/aprovar')]);
    }

    /**
     * Documento avulso: o pedido vai ao cartório e volta o PDF dele. Sem etapas de relatório.
     *
     * @param  array<string, mixed>  $c
     */
    private function documentoEmProducao(array $c): array
    {
        $agora = match (true) {
            $c['pdfDoCliente'] => 'Lendo a matrícula. Costuma levar 1 ou 2 minutos',
            $c['prefeitura'] => 'A prefeitura está emitindo a certidão',
            default => 'O cartório está preparando o documento',
        };

        return array_merge($c, ['tom' => 'info', 'selo' => '1 de 2', 'nota' => $agora, 'etapas' => [
            ['n' => 1, 'nome' => match (true) {
                $c['pdfDoCliente'] => 'Lendo o PDF', $c['prefeitura'] => 'Pedido à prefeitura', default => 'Pedido ao cartório'
            }, 'estado' => 'agora', 'texto' => $agora],
            ['n' => 2, 'nome' => 'Documento pronto', 'estado' => 'depois', 'texto' => 'Depois'],
        ]]);
    }

    /**
     * A leitura inclusa na matrícula e no inteiro teor (15/12/2026; canvas "Matrícula explicada"). Nulo em pedido de
     * antes dela ou em outro documento. Sem CPF: a tela mostra só nomes.
     *
     * @return array<string, mixed>|null
     */
    private static function leitura(FichaPedido $p): ?array
    {
        $l = data_get($p->dados, 'motor.leitura');
        if (! is_array($l)) {
            return null;
        }
        if (($l['estado'] ?? null) !== 'concluida') {
            $lendo = ($l['estado'] ?? null) === 'lendo' && ($p->avisado_pronto_em ?? $p->updated_at)?->gt(now()->subMinutes(\App\Services\Ficha\PedidoFichaService::MINUTOS_LEITURA));

            return ['estado' => $lendo ? 'lendo' : 'indisponivel'];
        }
        $vigentes = array_map(fn ($o) => ['titulo' => ($o['tipo'] ?? 'Ônus').' em vigor', 'ato' => $o['ato'] ?? null,
            'texto' => implode(', ', array_filter([$o['credor'] ?? null, $o['valor'] ?? null, filled($o['data'] ?? null) ? 'desde '.$o['data'] : null]))], (array) ($l['onus_vigentes'] ?? []));
        $grave = array_filter((array) ($l['onus_vigentes'] ?? []), fn ($o) => in_array($o['tipo'] ?? '', ['Penhora', 'Arresto', 'Sequestro', 'Indisponibilidade'], true)) !== [];
        $inicial = fn (?string $t) => filled($t) ? mb_strtoupper(mb_substr($t, 0, 1)).mb_substr($t, 1) : null;

        return [
            'estado' => 'concluida',
            'tom' => $grave ? 'vermelho' : ($vigentes !== [] ? 'amarelo' : 'verde'),
            'vigentes' => $vigentes,
            'semOnus' => \App\Services\Cartorio\LeituraMatricula::SEM_ONUS,
            'donos' => array_map(fn ($d) => ['nome' => $d['nome'] ?? 'Nome ilegível', 'fracao' => $d['fracao'] ?? null, 'ato' => $d['ato'] ?? null,
                'estado' => implode(', ', array_filter([
                    trim(($inicial($d['estado_civil'] ?? null) ?? '').(filled(data_get($d, 'conjuge.nome')) ? (filled($d['estado_civil'] ?? null) ? ' com ' : 'Cônjuge: ').$d['conjuge']['nome'] : '')) ?: null,
                    $d['regime_bens'] ?? null]))], (array) ($l['donos'] ?? [])),
            // O que a lista de ônus já mostra não se repete como alerta.
            'alertas' => array_values(array_map(fn ($a) => ['tom' => ($a['nivel'] ?? null) === 'vermelho' ? 'vermelho' : 'amarelo', 'texto' => self::semDocumento((string) ($a['texto'] ?? ''))],
                array_filter((array) ($l['alertas'] ?? []), fn ($a) => ($a['codigo'] ?? null) !== 'onus_sem_cancelamento'))),
            'cancelados' => array_map(fn ($o) => ['texto' => implode(', ', array_filter([$o['tipo'] ?? 'Ônus', $o['credor'] ?? null])), 'ato' => $o['ato_cancelamento'] ?? $o['ato'] ?? null], (array) ($l['onus_cancelados'] ?? [])),
            'ressalva' => (string) ($l['ressalva'] ?? \App\Services\Cartorio\LeituraMatricula::RESSALVA),
            'consultar' => ($produto = ProdutosFicha::buscar('posso-comprar')) !== null && ($produto['disponivel'] ?? false) ? MarcaFicha::url('/app/relatorios/posso-comprar/pedir') : null,
        ];
    }

    /**
     * Documento pronto: sem semáforo nem lista de antes de assinar, que são do relatório.
     *
     * @param  array<string, mixed>  $c
     */
    private function documentoPronto(array $c, FichaPedido $p): array
    {
        $expira = $p->pdfExpiraEm();
        // Localizar pessoa: não é documento de cartório, e achar não é bom nem ruim.
        $consulta = DocumentosFicha::exigeLogin((string) $p->produto) || $p->produto === 'documento-empresas-socio';

        return array_merge($c, [
            'tom' => $consulta ? 'info' : 'verde', 'selo' => 'Pronto', 'carimbo' => 'Pronto', 'nota' => 'Pronto para baixar',
            'pronta' => 'pronto em '.(($p->avisado_pronto_em ?? $p->updated_at)?->timezone(self::FUSO)->format('d/m/Y')),
            'ate' => $expira?->timezone(self::FUSO)->format('d/m/Y'),
            'paginas' => $consulta ? 'PDF da consulta' : ($c['pdfDoCliente'] ? 'O PDF que você enviou' : ($c['prefeitura'] ? 'PDF da prefeitura' : 'PDF do cartório')),
            'pdf' => MarcaFicha::url('/pedidos/'.$p->token.'/documento'),
            'feitos' => [], 'motivos' => [], 'mais' => 0,
            'leitura' => self::leitura($p),
            'resumo' => $consulta ? 'A consulta está pronta. O resultado está no PDF.' : ($c['prefeitura'] ? 'A certidão da prefeitura está pronta.' : 'O documento do cartório está pronto.'),
            'tituloFazer' => '', 'fazer' => [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $r  AreaFicha::relatorio()
     */
    private function emProducao(array $c, array $r): array
    {
        $nomes = array_values($r['rotulos']);
        if ($c['modo'] === 'anunciar') {
            $nomes = array_map(fn ($n) => $n === 'Vendedores e prefeitura' ? 'Dono e prefeitura' : $n, $nomes);
        }
        $achou = array_search($r['etapa'], array_keys($r['rotulos']), true);
        $agora = $r['pronto'] ? count($nomes) - 1 : ($achou === false ? 0 : (int) $achou);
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

    /**
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $r  AreaFicha::relatorio()
     */
    private function pronto(array $c, FichaPedido $p, array $r, string $modo): array
    {
        $expira = $p->pdfExpiraEm();
        $c = array_merge($c, [
            'pronta' => 'pronta em '.(($r['concluido'] ?? $p->updated_at)?->timezone(self::FUSO)->format('d/m/Y')),
            'ate' => $expira?->timezone(self::FUSO)->format('d/m/Y'),
            'paginas' => $r['paginas'] ? 'PDF de '.$r['paginas'].' páginas' : 'PDF pronto',
            'pdf' => MarcaFicha::url('/pedidos/'.$p->token.'/documento'),
            'feitos' => array_map('intval', (array) data_get($p->dados, 'feitos', [])),
            'motivos' => [],
            'mais' => 0,
        ]);

        if ($modo === 'bens') {
            $faixa = (string) ($r['termometro']['faixa'] ?? '');
            $contagens = (array) ($r['termometro']['contagens'] ?? []);
            $motivos = [];
            foreach (self::ROTULO_BENS as $tipo => [$um, $varios]) {
                if (($n = (int) ($contagens[$tipo] ?? 0)) > 0) {
                    $motivos[] = ['tom' => 'info', 'texto' => $n.' '.($n === 1 ? $um : $varios)];
                }
            }
            $rotulo = TermometroBens::rotulo($faixa ?: null);
            $temMatricula = (int) ($contagens['imovel_matriculado'] ?? 0) > 0;

            return array_merge($c, [
                'tom' => $faixa === 'localizados' ? 'verde' : ($faixa === 'indicios' ? 'amarelo' : 'info'),
                // Na lista o selo é curto; o carimbo da ficha aberta diz por extenso.
                'selo' => ['localizados' => 'Localizados', 'indicios' => 'Indícios', 'nada' => 'Nada'][$faixa] ?? 'Inconclusivo',
                'carimbo' => $rotulo,
                'nota' => $motivos !== [] ? 'Achamos '.$motivos[0]['texto'] : $rotulo,
                'resumo' => match ($faixa) {
                    'localizados' => $temMatricula ? 'A pessoa aparece em cartórios dos estados pesquisados. É indício: só a matrícula confirma quem é o dono.'
                        : 'Achamos bens em nome da pessoa nas bases consultadas. Os detalhes estão no PDF.',
                    'indicios' => 'Não achamos bem registrado em nome da pessoa, mas há sinais de patrimônio, como empresas. Veja o PDF.',
                    'nada' => 'Nada localizado em nome da pessoa nos estados pesquisados.',
                    default => 'Nem todas as fontes responderam. O PDF mostra o que foi consultado.',
                },
                'motivos' => $motivos,
                'tituloFazer' => 'Para confirmar',
                'fazer' => $temMatricula ? self::FAZER_BENS : [],
            ]);
        }

        if ($modo === 'locacao') {
            return $this->prontoLocacao($c, $r);
        }

        if ($modo === 'escritura') {
            return $this->prontoKit($c, $r);
        }

        if ($modo === 'vigia') {
            return $this->prontoVigia($c, (array) data_get($p->dados, 'motor.vigia', []));
        }

        $cor = (string) $r['semaforo'];
        // Sem nome conferido, o motivo traz o documento no lugar: na tela ele não aparece.
        $gatilhos = array_map(fn ($g) => ['cor' => $g['cor'] ?? null, 'texto' => self::semDocumento((string) ($g['texto'] ?? ''))], $r['gatilhos']);
        $anuncia = $modo === 'anunciar';
        $lista = MontarRelatorioImovel::checklist($modo, $r['iptu_negativa']);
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
                $n > 0 => $gatilhos[0]['texto'],
                default => 'Pronta para baixar',
            },
            'resumo' => match ($cor) {
                RelatorioPedido::SEMAFORO_VERDE => SemaforoImovel::TEXTO_VERDE,
                RelatorioPedido::SEMAFORO_AMARELO => $anuncia ? 'Há pontos para resolver antes de anunciar.' : 'Há pontos que pedem atenção antes de fechar negócio.',
                RelatorioPedido::SEMAFORO_VERMELHO => $anuncia ? 'Há impedimento grave para vender. Fale com um advogado antes de anunciar.' : 'Há impedimento grave. Não pague nada antes de falar com um advogado.',
                default => 'O relatório está pronto. Os detalhes estão no PDF.',
            },
            'motivos' => array_map(fn ($g) => ['tom' => in_array($g['cor'] ?? null, ['verde', 'amarelo', 'vermelho'], true) ? $g['cor'] : 'amarelo', 'texto' => $g['texto']], array_slice($gatilhos, 0, 5)),
            'mais' => max(0, $n - 5),
            'tituloFazer' => $anuncia ? 'Antes de anunciar, tenha em mãos' : ($cor === RelatorioPedido::SEMAFORO_VERMELHO ? 'Antes de qualquer pagamento' : 'Antes de assinar, peça'),
            'fazer' => $cor === RelatorioPedido::SEMAFORO_VERMELHO && ! $anuncia ? array_merge([self::ADVOGADO], $lista) : $lista,
        ]);
    }

    /**
     * Posso alugar? pronto: o veredito do inquilino, os motivos dele, o parecer do fiador e a garantia.
     *
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $r  AreaFicha::relatorio()
     */
    private function prontoLocacao(array $c, array $r): array
    {
        $cores = [RelatorioPedido::SEMAFORO_VERDE, RelatorioPedido::SEMAFORO_AMARELO, RelatorioPedido::SEMAFORO_VERMELHO];
        $tom = fn ($cor) => in_array($cor, $cores, true) ? $cor : 'amarelo';
        $cor = (string) $r['semaforo'];
        $selo = ['verde' => 'Verde', 'amarelo' => 'Amarelo', 'vermelho' => 'Vermelho'][$cor] ?? 'Pronta';
        $rotulo = filled($r['rotulo'] ?? null) ? (string) $r['rotulo'] : $selo;
        $motivos = array_map(fn ($g) => ['tom' => $tom($g['cor'] ?? null), 'texto' => self::semDocumento((string) ($g['texto'] ?? ''))], $r['gatilhos']);
        $fiador = (array) ($r['fiador'] ?? []);
        if ($fiador !== []) {
            $motivos[] = ['tom' => $tom($fiador['cor'] ?? null), 'texto' => (string) ($fiador['rotulo'] ?? 'Fiador')];
            foreach ((array) ($fiador['gatilhos'] ?? []) as $g) {
                $motivos[] = ['tom' => $tom($g['cor'] ?? null), 'texto' => 'Fiador: '.self::semDocumento((string) ($g['texto'] ?? ''))];
            }
        }

        return array_merge($c, [
            'tom' => in_array($cor, $cores, true) ? $cor : 'info',
            'selo' => $selo,
            'carimbo' => $rotulo,
            'nota' => $rotulo,
            'resumo' => filled($r['garantia'] ?? null) ? (string) $r['garantia'] : match ($cor) {
                RelatorioPedido::SEMAFORO_VERDE => 'Nada que desaconselhe a locação nas bases consultadas.',
                RelatorioPedido::SEMAFORO_VERMELHO => 'Há risco alto para a locação. Veja os motivos no PDF.',
                default => 'Há pontos que pedem atenção antes de assinar. Veja os motivos no PDF.',
            },
            'motivos' => array_slice($motivos, 0, 6),
            'mais' => max(0, count($motivos) - 6),
            'tituloFazer' => '',
            'fazer' => [],
        ]);
    }

    /**
     * Kit da escritura pronto: sem semáforo (não é parecer). Diz quantos documentos saíram e, para
     * cada um que faltou, onde pedir.
     *
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $r  AreaFicha::relatorio()
     */
    private function prontoKit(array $c, array $r): array
    {
        $docs = array_map(fn ($d) => (array) $d, (array) ($r['documentos'] ?? []));
        $total = count($docs);
        $faltam = array_values(array_filter($docs, fn ($d) => empty($d['emitida'])));
        $saiu = $total - count($faltam);
        $conta = $total > 0 ? $saiu.' de '.$total.' '.($total === 1 ? 'documento emitido' : 'documentos emitidos') : 'Kit pronto';
        $motivos = array_map(fn ($d) => ['tom' => 'amarelo', 'texto' => self::semDocumento(trim(
            ($d['documento'] ?? 'Documento').(filled($d['pessoa'] ?? null) ? ' de '.$d['pessoa'] : '').' não saiu.'
            .(filled($d['orientacao'] ?? null) ? ' '.$d['orientacao'] : '')
        ))], $faltam);

        return array_merge($c, [
            'tom' => $faltam === [] ? 'verde' : 'info',
            'selo' => 'Pronto',
            'carimbo' => 'Pronto',
            'nota' => $conta,
            'paginas' => $r['paginas'] ? 'PDF de '.$r['paginas'].' páginas' : 'PDF do kit',
            'resumo' => $faltam === [] ? $conta.'. Todos estão no PDF, na ordem em que o cartório de notas pede.'
                : $conta.'. Os que faltaram estão abaixo, com onde pedir.',
            'motivos' => array_slice($motivos, 0, 8),
            'mais' => max(0, count($motivos) - 8),
            'tituloFazer' => '',
            'fazer' => [],
        ]);
    }

    /**
     * Vigia acompanhando: até quando, a próxima consulta, os avisos e a linha do tempo das consultas.
     *
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $v  `vigia` da API
     */
    /**
     * Monitor do cartório junto do Vigia (Felipe, 09/12/2026: opcional, pelo preço do avulso). Com um monitor pedido
     * a partir deste Vigia, a situação dele; sem, o endereço do pedido já preenchido com o imóvel, quando o estado
     * do imóvel está no mapa do monitor. `null` quando não há nada a mostrar.
     *
     * @return array{situacao?: string, url: string, incluir: bool}|null
     */
    private function monitorDoVigia(FichaPedido $p): ?array
    {
        $doc = DocumentosFicha::buscar('monitor-registral');
        $imovel = (array) data_get($p->dados, 'imovel', []);
        if ($doc === null || ! $doc['disponivel']) {
            return null;
        }
        $mon = FichaPedido::where('user_id', $p->user_id)->where('produto', $doc['produto'])->where('dados->vigia', $p->id)->latest('id')->first();
        if ($mon !== null) {
            $m = (array) data_get($mon->dados, 'motor.monitor', []);

            return ['incluir' => false, 'url' => $mon->naArea(), 'situacao' => match (true) {
                $mon->status === FichaPedido::AGUARDANDO_PAGAMENTO => 'Esperando o Pix',
                $mon->status === FichaPedido::EM_PRODUCAO && filled($m['protocolo_onr'] ?? null) => 'Acompanhando até '.($m['termino'] ?? 'o fim do período'),
                $mon->status === FichaPedido::EM_PRODUCAO => 'Ativando no cartório',
                $mon->status === FichaPedido::PRONTO => ($m['encerramento'] ?? null) === 'ocorrencia' ? 'A matrícula mudou' : 'Sem mudança no período',
                default => 'Não ativado',
            }];
        }
        if (! in_array(strtoupper((string) ($imovel['uf'] ?? '')), \App\Services\Consultas\Cartorio\MonitorRegistral::UFS, true)) {
            return null;
        }

        return ['incluir' => true, 'url' => MarcaFicha::url('/app/certidoes/monitor-registral/pedir?'.http_build_query([
            'uf' => strtoupper((string) $imovel['uf']), 'municipio' => (string) ($imovel['municipio'] ?? ''), 'cartorio' => (string) ($imovel['cartorio'] ?? ''),
            'matricula' => (string) ($imovel['matricula'] ?? ''), 'vigia' => $p->token]))];
    }

    private function vigiando(array $c, array $v): array
    {
        $alertas = $this->alertasVigia($v);
        $n = count($alertas);
        $ate = \App\Support\Relatorios\TextoVigia::data((string) ($v['escritura_em'] ?? ''));

        return array_merge($c, [
            'tom' => $n > 0 ? 'amarelo' : 'info',
            'selo' => $n === 0 ? 'Vigiando' : ($n === 1 ? '1 aviso' : $n.' avisos'),
            'nota' => 'Vigiando até '.$ate,
            'vigia' => [
                'ate' => $ate,
                'proxima' => filled($v['proxima_rodada'] ?? null) ? $this->diaIso((string) $v['proxima_rodada']) : null,
                'vespera' => filled($v['vespera_em'] ?? null) ? $this->diaIso((string) $v['vespera_em']) : null,
                'alertas' => $alertas,
                'rodadas' => array_map(fn (array $r, int $i) => [
                    'data' => filled($r['data'] ?? null) ? $this->diaIso((string) $r['data']) : '',
                    'rotulo' => $i === 0 ? 'Primeira consulta' : 'Consulta semanal',
                    'nao' => $this->naoResponderam((array) ($r['nao_conferidas'] ?? [])),
                ], array_values((array) ($v['rodadas'] ?? [])), array_keys(array_values((array) ($v['rodadas'] ?? [])))),
            ],
        ]);
    }

    /**
     * Vigia pronto: o relatório final, com os avisos do acompanhamento.
     *
     * @param  array<string, mixed>  $c
     * @param  array<string, mixed>  $v
     */
    private function prontoVigia(array $c, array $v): array
    {
        $alertas = $this->alertasVigia($v);
        $n = count($alertas);
        $conta = $n === 0 ? 'Nenhuma novidade no acompanhamento' : ($n === 1 ? '1 aviso no acompanhamento' : $n.' avisos no acompanhamento');

        return array_merge($c, [
            'tom' => $n > 0 ? 'amarelo' : 'verde',
            'selo' => 'Pronto',
            'carimbo' => 'Pronto',
            'nota' => $conta,
            'resumo' => $conta.'. O relatório final traz as consultas, os avisos e a matrícula.',
            'motivos' => array_map(fn ($a) => ['tom' => 'amarelo', 'texto' => $a['texto']], array_slice($alertas, 0, 8)),
            'mais' => max(0, $n - 8),
            'tituloFazer' => '',
            'fazer' => [],
        ]);
    }

    /** @return list<array{data: string, texto: string}> */
    private function alertasVigia(array $v): array
    {
        return array_values(array_map(fn ($a) => ['data' => filled($a['data'] ?? null) ? $this->diaIso((string) $a['data']) : '',
            'texto' => self::semDocumento((string) ($a['texto'] ?? ''))], array_filter((array) ($v['alertas'] ?? []), 'is_array')));
    }

    /** "Protestos não respondeu", "TJMG / eproc e Protestos não responderam"; vazio quando tudo respondeu. */
    private function naoResponderam(array $fontes): string
    {
        $nomes = array_values(array_unique(array_map(fn ($f) => $f === 'protestos' ? 'Protestos'
            : trim(explode(':', \App\Support\NomeFonte::de((string) $f))[0]), $fontes)));
        if ($nomes === []) {
            return '';
        }
        $lista = count($nomes) === 1 ? $nomes[0] : implode(', ', array_slice($nomes, 0, -1)).' e '.end($nomes);

        return $lista.(count($nomes) === 1 ? ' não respondeu' : ' não responderam').'; repetimos no dia seguinte.';
    }

    private function diaIso(string $iso): string
    {
        return \Carbon\CarbonImmutable::parse($iso)->setTimezone(self::FUSO)->format('d/m/Y');
    }

    /** @return list<array{0: string, 1: string}> rótulo e valor, para "Pagamento e dados do pedido" */
    private function valores(FichaPedido $p, string $estado): array
    {
        if (in_array($estado, ['expirado', 'orcamento'], true)) {
            return [];
        }

        $linhas = [];
        $emolumento = (float) $p->emolumento;
        if ($emolumento > 0) {
            $linhas[] = [PedidoFichaService::modoDe((string) $p->produto) === 'documento' ? 'Documento' : 'Ficha', self::brl((float) $p->valor - $emolumento)];
            $linhas[] = ['Emolumento', self::brl($emolumento)];
        }
        if ($estado === 'orcado') {
            return $linhas;
        }
        if ($p->devolvido > 0) {
            $linhas[] = ['Valor original', self::brl((float) $p->valor)];
            $linhas[] = ['Devolvido', self::brl((float) $p->devolvido)];
        }
        if ($estado === 'pix') {
            $linhas[] = ['Pix a pagar', self::brl((float) ($p->pagamento?->valor ?? $p->valor))];

            return $linhas;
        }
        if ($p->pagamento && round((float) $p->pagamento->valor, 2) !== round((float) $p->valor, 2)) {
            $linhas[] = ['No Pix', self::brl((float) $p->pagamento->valor)];
        } elseif (! $p->pagamento_id) {
            $linhas[] = ['Pago com', 'Crédito do plano e saldo da conta'];
        } elseif ($p->pagamento) {
            $linhas[] = ['Pago com', 'Pix'];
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
            $t->type === 'purchase' => 'Pix recebido',
            (float) $t->amount > 0 => 'Entrada no saldo',
            default => 'Débito',
        };
    }

    /** Nome curto do pedido na régua: o número da matrícula ou os estados da busca. */
    private function curto(FichaPedido $p): string
    {
        $d = (array) $p->dados;

        return match (true) {
            ($d['tipo'] ?? null) === 'bens', isset($d['pessoa'], $d['ufs']) => implode(', ', (array) ($d['ufs'] ?? [])),
            isset($d['pessoa']) => (string) ($d['uf'] ?? ''),
            isset($d['certidao']) => (string) ($d['certidao']['campos']['matricula'] ?? $d['certidao']['uf'] ?? ''),
            isset($d['iptu']) => (string) ($d['iptu']['inscricao'] ?? ''),
            isset($d['monitor']) => (string) data_get($d, 'monitor.matricula'),
            isset($d['eprotocolo']) => (string) data_get($d, 'motor.protocolo.protocolo_onr', ''),
            default => (string) data_get($d, 'imovel.matricula'),
        };
    }

    /** "Hoje, 14:40", "Ontem, 09:12" ou "14/12, 17:05". */
    private function quandoCompleto(?CarbonInterface $quando): string
    {
        return $quando === null ? '' : $this->dia($quando).', '.CarbonImmutable::parse($quando)->timezone(self::FUSO)->format('H:i');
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
