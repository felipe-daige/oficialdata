<?php

namespace App\Support\Monitoramento;

use App\Models\Certidao;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\FonteSemVeredito;
use App\Support\NomeFonte;
use App\Support\TelaOrigemConsulta;
use Illuminate\Support\Facades\DB;

/**
 * Renovação automática de certidão: o que pode, como liga, como desliga e o que a tela mostra.
 *
 * É o modo `vencimento` da `MonitoramentoAssinatura` à la carte — uma fonte, um alvo. Cobrança,
 * disparo e estorno são os do monitoramento; aqui mora só o que é próprio da renovação.
 * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
 */
class RenovacaoCertidao
{
    public const ALERTA_RENOVADA = 'certidao_renovada';

    public const ALERTA_PAUSADA = 'certidao_renovacao_pausada';

    /** Aviso ANTES: renovação prevista nos próximos dias, ou saldo/teto que não a cobre. */
    public const ALERTA_PREVISTA = 'certidao_renovacao_prevista';

    /** Tipos que NUNCA saem em e-mail imediato: vão juntos no resumo das 18h. */
    public const TIPOS_ALERTA = [self::ALERTA_RENOVADA, self::ALERTA_PAUSADA, self::ALERTA_PREVISTA];

    public const MOTIVOS = [
        'sem_validade' => 'A origem não informa validade para esta certidão.',
        'alvo_proprio' => 'Esta certidão é pedida por matrícula e cartório, dados que a renovação automática ainda não guarda.',
        'sem_veredito' => 'Esta fonte não emite certidão com prazo de validade.',
        'sem_alvo' => 'O cadastro desta pessoa ou empresa foi removido.',
        'indisponivel' => 'A fonte está fora do ar ou fora do seu plano neste momento.',
        'sensivel' => 'Fonte com dado sensível: a renovação automática ainda não está disponível para ela.',
        'requer_dados' => 'A fonte precisa de um dado do alvo que a renovação automática ainda não guarda.',
        'repasse' => 'Paga emolumento de cartório a cada ciclo. Faça a consulta quando precisar.',
        'pedido' => 'O pedido ao tribunal não foi concluído e o valor voltou ao saldo. Peça de novo pela consulta.',
        'nao_emitida' => 'Só dá para acompanhar a emissão de certidão que a origem deixou de emitir.',
        'falha' => 'A consulta não chegou a uma resposta da origem. Consulte de novo.',
    ];

    /** Motivo da pausa em frase de gente, para o controle da tela. */
    public const MOTIVOS_PAUSA = [
        'saldo' => 'faltou saldo',
        'falhas' => 'a origem não emitiu',
        MonitoramentoAssinatura::MOTIVO_DOWNGRADE => 'limite do plano',
        'manual' => 'pausada por você',
    ];

    /** @var array<string, ?string> motivo do catálogo por "tipo|PJ/PF" — a tela pergunta N vezes */
    private array $motivoCatalogo = [];

    public function __construct(
        private AgendaRenovacao $agenda,
        private CatalogoFontesAvulsas $catalogo,
    ) {}

    public function motivoInelegivel(Certidao $c): ?string
    {
        // 🔴 Pela chave VENDIDA: `certidoes.tipo` guarda a que RODOU (`certidao_stj_direta`), e o
        // catálogo não conhece a do caminho direto — a certidão do robô próprio sairia "fora do ar".
        $vendida = self::chaveVendida((string) $c->tipo);

        if (FonteSemVeredito::inclui($vendida)) {
            return 'sem_veredito';
        }
        // Sem validade só fica de fora quando não há apontamento: com apontamento a agenda conta
        // da emissão (CND Estadual recusada não traz validade e é justo a que o cliente quer seguir).
        if ($this->agenda->dataAlvo($c) === null) {
            return 'sem_validade';
        }
        if (in_array($vendida, (array) config('certidoes.alvo_proprio', []), true)) {
            return 'alvo_proprio';
        }
        if ($this->alvoId($c) === null) {
            return 'sem_alvo';
        }

        $tipoPessoa = strlen((string) $c->alvo_documento) === 14 ? 'PJ' : 'PF';
        $chave = $vendida.'|'.$tipoPessoa;

        if (! array_key_exists($chave, $this->motivoCatalogo)) {
            $this->motivoCatalogo[$chave] = $this->catalogo->motivoNaoMonitoravel($vendida, $tipoPessoa, false, MonitoramentoAssinatura::MODO_VENCIMENTO);
        }

        return $this->motivoCatalogo[$chave];
    }

    public function ligar(Certidao $c): MonitoramentoAssinatura
    {
        $motivo = $this->motivoInelegivel($c);
        if ($motivo !== null) {
            throw new \DomainException(self::MOTIVOS[$motivo] ?? 'Esta certidão não pode ser renovada automaticamente.');
        }

        return DB::transaction(function () use ($c) {
            $dados = [
                'status' => 'ativo',
                'pausada_motivo' => null,
                'frequencia_dias' => $this->agenda->cicloDias($c),
                'proxima_execucao_em' => $this->agenda->proximaExecucao($c),
                // Marco do contador de tentativas: religar depois de uma pausa por falhas recomeça
                // a conta — senão as 3 tentativas antigas pausariam de novo na hora.
                'tentativas_desde' => now(),
            ];

            // Guarda de ESTADO, não de lock: ligar de novo (duplo clique, aba e resultado) reaproveita.
            $existente = $this->assinaturaDe($c);
            if ($existente !== null) {
                $existente->update($dados);

                return $existente->fresh();
            }

            return MonitoramentoAssinatura::create($dados + [
                'user_id' => $c->user_id,
                'participante_id' => $c->alvo_tipo === 'participante' ? $c->participante_id : null,
                'cliente_id' => $c->alvo_tipo === 'cliente' ? $c->cliente_id : null,
                // O PRODUTO vendido: o disparo resolve o caminho (direto ou revenda) na hora.
                'fontes' => [self::chaveVendida((string) $c->tipo)],
                'modo' => MonitoramentoAssinatura::MODO_VENCIMENTO,
            ]);
        });
    }

    public function desligar(MonitoramentoAssinatura $a): void
    {
        $a->cancelar();
    }

    /**
     * Reativar uma renovação pausada (painel do monitoramento). Agenda pela validade, nunca por
     * `frequencia_dias` — que aqui é a duração da certidão e jogaria a renovação para depois do
     * vencimento, com o aviso de "vence em" calado porque a assinatura voltou a ficar ativa.
     */
    public function religar(MonitoramentoAssinatura $a): MonitoramentoAssinatura
    {
        $c = $this->certidaoDa($a);
        $a->update([
            'status' => 'ativo',
            'pausada_motivo' => null,
            'proxima_execucao_em' => ($c !== null ? $this->agenda->proximaExecucao($c) : null) ?? now(),
            'tentativas_desde' => now(),
        ]);

        return $a->fresh();
    }

    public function assinaturaDe(Certidao $c, array $status = ['ativo', 'pausado']): ?MonitoramentoAssinatura
    {
        return $this->assinaturaDoAlvo((int) $c->user_id, (string) $c->alvo_tipo, $this->alvoId($c), (string) $c->tipo, $status);
    }

    /** A renovação de um produto para um alvo — com ou sem certidão em mãos (acompanhar até emitir). */
    public function assinaturaDoAlvo(int $userId, string $alvoTipo, ?int $alvoId, string $tipo, array $status = ['ativo', 'pausado']): ?MonitoramentoAssinatura
    {
        if ($alvoId === null) {
            return null;
        }

        return MonitoramentoAssinatura::where('user_id', $userId)
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->whereIn('status', $status)
            ->where($alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id', $alvoId)
            ->whereJsonContains('fontes', self::chaveVendida($tipo))
            ->latest('id')
            ->first();
    }

    public function certidaoDa(MonitoramentoAssinatura $a): ?Certidao
    {
        $tipo = $a->fontesSelecionadas()[0] ?? null;
        if ($tipo === null) {
            return null;
        }

        // As duas chaves do produto: renovar pela revenda e emitir pelo robô (ou o contrário) grava
        // linhas diferentes, e a certidão em mãos é a emitida por último — o RESULTADO dela decide
        // entre acompanhar e renovar. Empate na emissão: a de validade maior.
        return Certidao::where('user_id', $a->user_id)
            ->whereIn('tipo', self::chavesDoProduto($tipo))
            ->when(
                $a->cliente_id,
                fn ($q) => $q->where('alvo_tipo', 'cliente')->where('cliente_id', $a->cliente_id),
                fn ($q) => $q->where('alvo_tipo', 'participante')->where('participante_id', $a->participante_id),
            )
            ->orderByRaw('emitida_em DESC NULLS LAST, valida_ate DESC NULLS LAST, id DESC')
            ->first();
    }

    /**
     * Mesmo produto e desempate de certidaoDa(), em lote. Nunca agrupar titular e participante pelo ID sozinho.
     *
     * @return array<int, Certidao> por assinatura
     */
    public function daCarteira(int $userId, iterable $assinaturas): array
    {
        $indice = $tipos = $clientes = $participantes = [];
        foreach ($assinaturas as $a) {
            if (! $a->ehRenovacao() || (int) $a->user_id !== $userId) {
                continue;
            }
            $tipo = $a->fontesSelecionadas()[0] ?? null;
            if ($tipo === null) {
                continue;
            }
            if ($a->cliente_id) {
                $clientes[] = $a->cliente_id;
                $alvo = 'cliente:'.$a->cliente_id;
            } elseif ($a->participante_id) {
                $participantes[] = $a->participante_id;
                $alvo = 'participante:'.$a->participante_id;
            } else {
                continue;
            }
            foreach (self::chavesDoProduto($tipo) as $chave) {
                $tipos[$chave] = true;
                $indice[$alvo][$chave][] = $a->id;
            }
        }
        if ($indice === []) {
            return [];
        }

        $certidoes = Certidao::where('user_id', $userId)->whereIn('tipo', array_keys($tipos))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('alvo_tipo', 'cliente')->whereIntegerInRaw('cliente_id', $clientes))
                ->orWhere(fn ($q) => $q->where('alvo_tipo', 'participante')->whereIntegerInRaw('participante_id', $participantes)))
            ->orderByRaw('emitida_em DESC NULLS LAST, valida_ate DESC NULLS LAST, id DESC')
            ->get(['id', 'tipo', 'status', 'valida_ate', 'alvo_tipo', 'cliente_id', 'participante_id', 'created_at']);
        $porAssinatura = [];
        foreach ($certidoes as $c) {
            $alvo = $this->refDe($c);
            foreach ($indice[$alvo][$c->tipo] ?? [] as $id) {
                $porAssinatura[$id] ??= $c;
            }
        }

        return $porAssinatura;
    }

    /** Mesmo critério do {@see certidaoDa()}, em memória: a emitida por último, depois a de validade maior. */
    private static function maisAtual(Certidao $a, Certidao $b): Certidao
    {
        $chave = fn (Certidao $c) => [
            $c->emitida_em?->format('Y-m-d') ?? '',
            $c->valida_ate?->format('Y-m-d') ?? '',
            (int) $c->id,
        ];

        return $chave($b) > $chave($a) ? $b : $a;
    }

    /** @return array{certidao_id:int, elegivel:bool, acompanhamento:bool, motivo:?string, ativa:bool, pausada:bool, assinatura_id:?int, proxima:?string, prevista:?string, pausa_motivo:?string} */
    public function estado(Certidao $c, ?MonitoramentoAssinatura $a): array
    {
        $motivo = $this->motivoInelegivel($c);

        return [
            'certidao_id' => (int) $c->id,
            // Identificador do controle na tela e nos endpoints: o id da certidão, ou
            // "resultado:chave" quando ainda não há certidão (acompanhar até emitir).
            'ref' => (string) $c->id,
            'emissao' => false,
            'elegivel' => $motivo === null,
            // Com apontamento o controle fala de "acompanhar até regularizar", não de renovar.
            'acompanhamento' => $this->agenda->acompanhando($c),
            'motivo' => $motivo !== null ? (self::MOTIVOS[$motivo] ?? null) : null,
            // Quando ela RODARIA se ligada agora — o botão diz o que vai acontecer antes do clique.
            'prevista' => $motivo === null
                ? $this->agenda->proximaExecucao($c)?->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
        ] + $this->estadoDaAssinatura($a);
    }

    /**
     * Acompanhar até EMITIR: a origem respondeu e não emitiu (INDETERMINADO), e ainda não há
     * certidão em mãos. O controle vive no RESULTADO — `ref` = "resultado:chave".
     */
    public function estadoEmissao(ConsultaResultado $r, string $chave, ?MonitoramentoAssinatura $a): array
    {
        $motivo = $this->motivoInelegivelEmissao($r, $chave);

        return [
            'certidao_id' => null,
            'ref' => $r->id.':'.$chave,
            'emissao' => true,
            'elegivel' => $motivo === null,
            'acompanhamento' => true,
            'motivo' => $motivo !== null ? (self::MOTIVOS[$motivo] ?? null) : null,
            'prevista' => $motivo === null
                ? $this->agenda->proximaTentativaEmissao()->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
        ] + $this->estadoDaAssinatura($a);
    }

    /** @return array{ativa:bool, pausada:bool, assinatura_id:?int, proxima:?string, pausa_motivo:?string} */
    private function estadoDaAssinatura(?MonitoramentoAssinatura $a): array
    {
        return [
            'ativa' => $a?->status === 'ativo',
            'pausada' => $a?->status === 'pausado',
            'assinatura_id' => $a?->id,
            'proxima' => $a?->status === 'ativo'
                ? $a->proxima_execucao_em?->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
            'pausa_motivo' => $a?->status === 'pausado'
                ? (self::MOTIVOS_PAUSA[$a->pausada_motivo] ?? 'pausada')
                : null,
        ];
    }

    /** A origem respondeu e não emitiu — só INDETERMINADO; INDISPONIVEL é falha nossa ou dela, não resposta. */
    public static function semEmissao(?string $status): bool
    {
        return strtoupper(trim((string) $status)) === 'INDETERMINADO';
    }

    /**
     * O BLOCO diz "não emitiu": INDETERMINADO e sem código nem validade. Há resultado antigo de
     * robô gravado INDETERMINADO com a certidão em mãos (código, emissão e validade, lote de
     * 2026-09-04) — chamá-lo de "sem emissão" seria desmentir o documento.
     */
    public static function blocoSemEmissao(array $bloco): bool
    {
        return self::semEmissao($bloco['status'] ?? null)
            && trim((string) ($bloco['certidao_codigo'] ?? '')) === ''
            && trim((string) ($bloco['data_validade'] ?? '')) === '';
    }

    /**
     * 🔴 O INDETERMINADO do bloco também é usado para falha NOSSA sem cobrança ("a emissão direta
     * na Receita não concluiu desta vez", TJTO que caiu no requerimento manual). Quem separa é o
     * status do provedor gravado em `_fontes_meta`: `indeterminado` (o 611) e `sucesso` (o CJF que
     * informa que não gera) são resposta da origem; `retry`/`fatal` não. Meta ausente (resultado
     * antigo) conta como resposta.
     */
    /**
     * A fonte EMITE certidão — o mesmo gate que grava em `certidoes` (`FonteDocumentoVigente` +
     * `documentoComVigencia()` no `ProcessarConsultaJob`). Busca de processos e fonte de lista
     * também dizem INDETERMINADO, mas lá quer dizer "não dá para afirmar", não "não emitiu".
     * Duas etapas ENTRAM: o documento chega horas depois do pedido, mas a antecedência assíncrona
     * (8 dias úteis, `AgendaRenovacao`) cobre esse atraso, e o fechamento (pedido, conclusão,
     * estorno, documento provisório) é do `CertidaoPedidoService`, não do ciclo. Deixá-las de fora
     * mandava um documento com vigência para a frequência, que reemite por calendário.
     */
    public static function fonteEmiteCertidao(string $chave): bool
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

        return $fonte instanceof \App\Services\Consultas\Contracts\FonteDocumentoVigente
            && $fonte->documentoComVigencia();
    }

    public static function origemRespondeu(?string $statusResposta): bool
    {
        return $statusResposta === null || in_array(strtolower($statusResposta), ['indeterminado', 'sucesso'], true);
    }

    public function motivoInelegivelEmissao(ConsultaResultado $r, string $chave): ?string
    {
        $dados = (array) $r->resultado_dados;
        $bloco = $dados[$chave] ?? null;
        if (! is_array($bloco) || ! self::blocoSemEmissao($bloco)) {
            return 'nao_emitida';
        }
        if (! self::origemRespondeu($dados['_fontes_meta'][$chave]['status'] ?? null)) {
            return 'falha';
        }

        $vendida = self::chaveVendida($chave);
        if (FonteSemVeredito::inclui($vendida)) {
            return 'sem_veredito';
        }
        if (in_array($vendida, (array) config('certidoes.alvo_proprio', []), true)) {
            return 'alvo_proprio';
        }
        // Duas etapas: ali o INDETERMINADO é o pedido que o tribunal não concluiu, já estornado.
        $registro = app(\App\Services\Consultas\FonteRegistry::class);
        foreach ([$vendida, $chave] as $k) {
            if ($registro->get($k) instanceof \App\Services\Consultas\Contracts\FonteDuasEtapas) {
                return 'pedido';
            }
        }
        if (! self::fonteEmiteCertidao($chave) && ! self::fonteEmiteCertidao($vendida)) {
            return 'sem_veredito';
        }

        $documento = $this->documentoDoResultado($r);
        if ($documento === null) {
            return 'sem_alvo';
        }

        $tipoPessoa = strlen($documento) === 14 ? 'PJ' : 'PF';
        $memo = $vendida.'|'.$tipoPessoa;
        if (! array_key_exists($memo, $this->motivoCatalogo)) {
            $this->motivoCatalogo[$memo] = $this->catalogo->motivoNaoMonitoravel($vendida, $tipoPessoa, false, MonitoramentoAssinatura::MODO_VENCIMENTO);
        }

        return $this->motivoCatalogo[$memo];
    }

    /**
     * Liga o acompanhamento até emitir a partir do resultado. O status é relido do resultado
     * gravado — o botão não decide nada. Com certidão em mãos, é a renovação de sempre.
     */
    public function ligarEmissao(ConsultaResultado $r, string $chave): MonitoramentoAssinatura
    {
        $motivo = $this->motivoInelegivelEmissao($r, $chave);
        if ($motivo !== null) {
            throw new \DomainException(self::MOTIVOS[$motivo] ?? 'Esta certidão não pode ser acompanhada.');
        }

        $r->loadMissing('lote:id,user_id');
        $userId = (int) $r->lote->user_id;
        [$alvoTipo, $alvoId] = $r->participante_id ? ['participante', (int) $r->participante_id] : ['cliente', (int) $r->cliente_id];
        $vendida = self::chaveVendida($chave);

        $emMaos = Certidao::where('user_id', $userId)
            ->where('alvo_tipo', $alvoTipo)
            ->where($alvoTipo === 'cliente' ? 'cliente_id' : 'participante_id', $alvoId)
            ->whereIn('tipo', self::chavesDoProduto($vendida))
            ->orderByRaw('emitida_em DESC NULLS LAST, valida_ate DESC NULLS LAST, id DESC')
            ->first();
        if ($emMaos !== null) {
            return $this->ligar($emMaos);
        }

        return DB::transaction(function () use ($userId, $alvoTipo, $alvoId, $vendida) {
            $dados = [
                'status' => 'ativo',
                'pausada_motivo' => null,
                'frequencia_dias' => $this->agenda->acompanhamentoDias(),
                'proxima_execucao_em' => $this->agenda->proximaTentativaEmissao(),
                'tentativas_desde' => now(),
            ];

            $existente = $this->assinaturaDoAlvo($userId, $alvoTipo, $alvoId, $vendida);
            if ($existente !== null) {
                $existente->update($dados);

                return $existente->fresh();
            }

            return MonitoramentoAssinatura::create($dados + [
                'user_id' => $userId,
                'participante_id' => $alvoTipo === 'participante' ? $alvoId : null,
                'cliente_id' => $alvoTipo === 'cliente' ? $alvoId : null,
                'fontes' => [$vendida],
                'modo' => MonitoramentoAssinatura::MODO_VENCIMENTO,
            ]);
        });
    }

    /** @return array<string, mixed> mesmo formato da {@see previa()} */
    public function previaEmissao(ConsultaResultado $r, string $chave): array
    {
        $r->loadMissing(['lote:id,user_id', 'participante:id,razao_social,documento', 'cliente:id,razao_social,nome,documento']);
        $custo = round((float) ($this->catalogo->precificar([self::chaveVendida($chave)], (int) $r->lote->user_id)['total'] ?? 0), 2);

        return [
            'fonte' => NomeFonte::de($chave),
            'alvo' => (string) ($r->participante?->razao_social ?? $r->cliente?->razao_social ?? $r->cliente?->nome
                ?? Documento::formatar((string) $this->documentoDoResultado($r)) ?? ''),
            'status' => 'Sem emissão online',
            'acompanhamento' => true,
            'emissao' => true,
            'intervalo_dias' => $this->agenda->acompanhamentoDias(),
            'valida_ate' => null,
            'data_prevista' => $this->agenda->proximaTentativaEmissao()->setTimezone('America/Sao_Paulo')->format('d/m/Y'),
            'antecedencia' => 0,
            'max_tentativas' => (int) config('certidoes.renovacao.max_tentativas', 3),
            'custo' => $custo,
            'custo_label' => $custo > 0
                ? Dinheiro::brl($custo).' por tentativa, pela sua tabela do dia em que ela rodar'
                : 'Sem custo pela sua tabela de hoje',
        ];
    }

    private function documentoDoResultado(ConsultaResultado $r): ?string
    {
        $r->loadMissing(['participante:id,documento', 'cliente:id,documento']);
        $doc = Documento::normalizar((string) ($r->participante?->documento ?? $r->cliente?->documento ?? ''));

        return $doc !== null && $doc !== '' ? $doc : null;
    }

    /**
     * Estado de renovação de cada certidão dos alvos de uma página de resultado, em 2 queries.
     *
     * @param  iterable<array{participante_id?: ?int, cliente_id?: ?int}>  $resultados
     * @return array<string, array<string, array>> "participante:ID" => [tipo => estado]
     */
    public function estadosDoLote(int $userId, iterable $resultados): array
    {
        $participantes = [];
        $clientes = [];
        foreach ($resultados as $r) {
            if (! empty($r['participante_id'])) {
                $participantes[] = (int) $r['participante_id'];
            } elseif (! empty($r['cliente_id'])) {
                $clientes[] = (int) $r['cliente_id'];
            }
        }
        if ($participantes === [] && $clientes === []) {
            return [];
        }

        // Sem filtro de validade: a certidão com apontamento sem validade também tem controle.
        $certidoes = Certidao::where('user_id', $userId)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('alvo_tipo', 'participante')->whereIn('participante_id', $participantes ?: [0]))
                ->orWhere(fn ($q) => $q->where('alvo_tipo', 'cliente')->whereIn('cliente_id', $clientes ?: [0])))
            ->get();

        $indice = $this->indiceAssinaturas($userId);

        // Uma certidão por produto (a mesma do `certidaoDa`), respondendo pelas duas chaves: o card
        // do resultado pode vir com a vendida ou com a que rodou.
        $porProduto = [];
        foreach ($certidoes as $c) {
            $k = $this->refDe($c).'|'.self::chaveVendida((string) $c->tipo);
            $porProduto[$k] = isset($porProduto[$k]) ? self::maisAtual($porProduto[$k], $c) : $c;
        }

        $estados = [];
        foreach ($porProduto as $c) {
            $ref = $this->refDe($c);
            $estado = $this->estado($c, $indice[$ref][$c->tipo] ?? null);
            foreach (self::chavesDoProduto((string) $c->tipo) as $chave) {
                $estados[$ref][$chave] = $estado;
            }
        }

        // Acompanhar até EMITIR: bloco que a origem não emitiu e cujo produto não tem certidão em
        // mãos. O status sai do resultado GRAVADO (3ª query), escopado à conta — nunca da tela.
        $ids = [];
        foreach ($resultados as $r) {
            if (! empty($r['colaboracao_resultado_id'])) {
                $ids[] = (int) $r['colaboracao_resultado_id'];
            }
        }
        if ($ids !== []) {
            $daConta = ConsultaResultado::whereIn('id', $ids)
                ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
                ->get(['id', 'consulta_lote_id', 'participante_id', 'cliente_id', 'resultado_dados']);
            foreach ($daConta as $r) {
                $ref = $r->participante_id ? 'participante:'.$r->participante_id : ($r->cliente_id ? 'cliente:'.$r->cliente_id : null);
                if ($ref === null) {
                    continue;
                }
                foreach ((array) $r->resultado_dados as $chave => $bloco) {
                    if (! is_array($bloco) || ! self::blocoSemEmissao($bloco) || isset($estados[$ref][$chave])) {
                        continue;
                    }
                    $estado = $this->estadoEmissao($r, (string) $chave, $indice[$ref][$chave] ?? null);
                    foreach (self::chavesDoProduto((string) $chave) as $k) {
                        $estados[$ref][$k] ??= $estado;
                    }
                }
            }
        }

        return $estados;
    }

    /** @return array<string, array<string, MonitoramentoAssinatura>> */
    public function indiceAssinaturas(int $userId): array
    {
        $indice = [];
        MonitoramentoAssinatura::where('user_id', $userId)
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->whereIn('status', ['ativo', 'pausado'])
            ->get()
            ->each(function (MonitoramentoAssinatura $a) use (&$indice) {
                $ref = $a->cliente_id ? 'cliente:'.$a->cliente_id : 'participante:'.$a->participante_id;
                foreach ($a->fontesSelecionadas() as $tipo) {
                    foreach (self::chavesDoProduto($tipo) as $chave) {
                        $indice[$ref][$chave] = $a;
                    }
                }
            });

        return $indice;
    }

    /** @return array{fonte:string, alvo:string, status:?string, acompanhamento:bool, intervalo_dias:int, valida_ate:?string, data_prevista:?string, antecedencia:int, custo:float, custo_label:string} */
    public function previa(Certidao $c): array
    {
        $custo = round((float) ($this->catalogo->precificar([$c->tipo], (int) $c->user_id)['total'] ?? 0), 2);
        $prevista = $this->agenda->proximaExecucao($c);
        $acompanhamento = $this->agenda->acompanhando($c);

        return [
            'fonte' => NomeFonte::de((string) $c->tipo),
            'alvo' => $this->nomeDoAlvo($c),
            'status' => $c->status,
            'acompanhamento' => $acompanhamento,
            'intervalo_dias' => $this->agenda->acompanhamentoDias(),
            'valida_ate' => $c->valida_ate?->format('d/m/Y'),
            'data_prevista' => $prevista?->setTimezone('America/Sao_Paulo')->format('d/m/Y'),
            'antecedencia' => $this->agenda->antecedenciaDiasUteis((string) $c->tipo),
            'custo' => $custo,
            'custo_label' => $custo > 0
                ? Dinheiro::brl($custo).($acompanhamento ? ' por consulta' : ' por renovação').', pela sua tabela do dia em que ela rodar'
                : 'Sem custo pela sua tabela de hoje',
        ];
    }

    public function nomeDoAlvo(Certidao $c): string
    {
        $c->loadMissing(['participante:id,razao_social', 'cliente:id,razao_social,nome']);

        return (string) ($c->participante?->razao_social
            ?? $c->cliente?->razao_social
            ?? $c->cliente?->nome
            ?? Documento::formatar((string) $c->alvo_documento)
            ?? $c->alvo_documento);
    }

    /** Mesma convenção do `ResultadoDetalhePresenter`: id do arquivo = base64url do path. */
    public function urlDoPdf(Certidao $c): ?string
    {
        $path = trim((string) $c->arquivo_path);

        return $path === ''
            ? null
            : route('app.arquivos.download', ['arquivo' => rtrim(strtr(base64_encode($path), '+/', '-_'), '=')]);
    }

    /**
     * Chamado pelo escritor único de `certidoes` (`CertidaoRegistro`) a cada certidão emitida.
     * Cobre os três caminhos (na hora, duas etapas, por e-mail) e a reemissão manual: certidão
     * nova move a próxima renovação para a validade nova, sem cobrar nada a mais.
     */
    public function aoRegistrar(Certidao $c, int $loteId): void
    {
        // Segunda via não zera tentativas nem muda a agenda. Mudança de regularidade
        // é avisada independentemente da validade e do avanço da próxima data.
        // A data-alvo no futuro não basta: numa execução ADIANTADA ela já estava lá, e a mesma CRF
        // virava "renovada" (alerta 1388, 2026-10-16). Quem avisa a mesma certidão é o desfecho
        // do lote (`AvisosRenovacao`).
        $nova = self::certidaoNova($c);
        $antes = $c->getPrevious();
        $mudouSituacao = array_key_exists('status', $antes)
            && self::temApontamento($antes['status']) !== self::temApontamento($c->status);
        if (! $nova && ! $mudouSituacao) {
            return;
        }

        $alvo = $this->agenda->dataAlvo($c);
        $ativa = $this->assinaturaDe($c, ['ativo']);
        // Avanço da agenda e mudança de situação são independentes: um apontamento novo
        // precisa ser avisado mesmo com a mesma validade ou com data-alvo já passada.
        if ($ativa !== null && $alvo !== null && $alvo->isFuture()) {
            $ativa->update([
                'proxima_execucao_em' => $this->agenda->proximaExecucao($c),
                'frequencia_dias' => $this->agenda->cicloDias($c),
                'tentativas_desde' => now(),
            ]);
        }

        if (self::loteEhRenovacao($loteId)) {
            $this->avisarRenovada($c);
        }
    }

    /**
     * O `updateOrCreate` do `CertidaoRegistro` trouxe certidão NOVA: primeira do produto, ou a
     * validade mudou. Sem validade (apontamento), a emissão. A emissão sozinha não serve quando há
     * validade: origem sem `emissao_data` grava a data da consulta, e a mesma certidão mudaria de
     * emissão todo dia.
     */
    public static function certidaoNova(Certidao $c): bool
    {
        if ($c->wasRecentlyCreated) {
            return true;
        }
        $antes = $c->getPrevious();

        return array_key_exists('valida_ate', $antes)
            || ($c->valida_ate === null && array_key_exists('emitida_em', $antes))
            || ($c->certidao_codigo !== null && array_key_exists('certidao_codigo', $antes)
                && $antes['certidao_codigo'] !== null);
    }

    /**
     * O que a próxima execução faz com a certidão em mãos — a mesma escolha do painel e do aviso
     * de renovação prevista: renovar, acompanhar até regularizar ou tentar emitir.
     */
    public function acaoDe(MonitoramentoAssinatura $a): string
    {
        return self::acaoPara($this->certidaoDa($a));
    }

    /** {@see acaoDe()} para quem já tem a certidão em mãos (`certidaoDa`). */
    public static function acaoPara(?Certidao $c): string
    {
        return match (true) {
            $c === null => 'emitir',
            self::temApontamento($c->status) => 'regularizar',
            default => 'renovar',
        };
    }

    public function avisarRenovada(Certidao $c): void
    {
        $nome = NomeFonte::de((string) $c->tipo);
        $alvo = $this->nomeDoAlvo($c);
        $positiva = self::temApontamento($c->status);
        $validade = $c->valida_ate?->format('d/m/Y');
        // Status de antes do `updateOrCreate` do `CertidaoRegistro` (só existe quando mudou).
        $anterior = $c->getPrevious()['status'] ?? null;
        $regularizou = $anterior !== null && self::temApontamento($anterior) && ! $positiva;
        // Regular que voltou positiva: "segue com apontamento" diria que ela já tinha.
        $passouATer = $anterior !== null && ! self::temApontamento($anterior) && $positiva;
        $proxima = $this->agenda->proximaExecucao($c)?->setTimezone('America/Sao_Paulo')->format('d/m/Y');
        $continuidade = $this->agenda->antecedenciaDiasUteis((string) $c->tipo) < 0
            ? ' A próxima renovação será após o vencimento, quando a origem libera nova certidão.'
            : ' Daqui em diante renovamos antes de vencer.';
        // O que aconteceu, para o resumo das 18h não chamar de "renovada" o que foi acompanhamento.
        $evento = match (true) {
            $c->wasRecentlyCreated => 'emitida',
            $passouATer => 'apontamento_novo',
            $positiva => 'apontamento',
            $regularizou => 'regularizada',
            default => 'renovada',
        };

        [$titulo, $descricao] = match (true) {
            // Primeira certidão do produto: veio do "acompanhar até emitir" — a origem não emitia.
            $c->wasRecentlyCreated => [
                "{$nome} de {$alvo} emitida".($positiva ? ' com apontamento' : ''),
                "A origem emitiu a {$nome} de {$alvo}. Resultado: {$c->status}."
                    .($validade !== null ? " Vale até {$validade}." : '')
                    .($positiva
                        ? ($proxima !== null ? " Consultamos de novo em {$proxima}, até sair sem apontamento." : '')
                        : $continuidade),
            ],
            $passouATer => [
                "{$nome} de {$alvo} passou a ter apontamento",
                "Renovamos a {$nome} de {$alvo} e ela saiu com apontamento. Resultado: {$c->status}."
                    .($validade !== null ? " Vale até {$validade}." : '')
                    .($proxima !== null ? " Consultamos de novo em {$proxima}, até sair sem apontamento." : ''),
            ],
            // Com apontamento a origem pode nem ter emitido (CND Estadual recusada): "renovada" mentiria.
            $positiva => [
                "{$nome} de {$alvo} segue com apontamento",
                "Consultamos de novo a {$nome} de {$alvo}. Resultado: {$c->status}."
                    .($validade !== null ? " Vale até {$validade}." : '')
                    .($proxima !== null ? " Consultamos de novo em {$proxima}, até sair sem apontamento." : ''),
            ],
            $regularizou => [
                "{$nome} de {$alvo} regularizada",
                "Consultamos de novo a {$nome} de {$alvo} e o apontamento saiu. Resultado: {$c->status}."
                    .($validade !== null ? " Vale até {$validade}." : '')
                    .$continuidade,
            ],
            default => [
                "{$nome} de {$alvo} renovada",
                "Emitimos de novo a {$nome} de {$alvo}. Resultado: {$c->status}."
                    .($validade !== null ? " Vale até {$validade}." : ''),
            ],
        };

        app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $c->user_id,
            'tipo' => self::ALERTA_RENOVADA,
            'severidade' => $positiva ? 'alta' : 'baixa',
            'titulo' => $titulo,
            'descricao' => $descricao,
            'participante_id' => $c->participante_id,
            'cliente_id' => $c->cliente_id,
            'dedup_extra' => 'renovada:'.$c->id.':'.$c->emitida_em?->format('Y-m-d').':'.$c->consulta_lote_id,
            'detalhes_extra' => [
                'certidao_id' => (int) $c->id,
                'certidao_tipo' => $c->tipo,
                'certidao_status' => $c->status,
                'evento' => $evento,
                'valida_ate' => $validade,
                'arquivo_url' => $this->urlDoPdf($c),
                // Snapshot imutável do evento: não reler a certidão atual na hora do resumo.
                'arquivo_path' => $c->arquivo_path,
                // O desfecho do lote (`AvisosRenovacao`) procura por aqui: lote já avisado não repete.
                'consulta_lote_id' => $c->consulta_lote_id,
                'certidao_nome' => $nome,
                'alvo_nome' => $alvo,
                'mensagem' => "Resultado: {$c->status}."
                    .($validade !== null ? " Válida até {$validade}." : '')
                    .($proxima !== null ? ($positiva ? ' Próxima consulta: ' : ' Próxima renovação: ').$proxima.'.' : ''),
            ],
        ]);
    }

    public function avisarPausa(MonitoramentoAssinatura $a, ?Certidao $c, string $motivo): void
    {
        $tipo = $a->fontesSelecionadas()[0] ?? '';
        $nome = NomeFonte::de($tipo);
        $alvo = $c !== null ? $this->nomeDoAlvo($c) : $a->nomeDoAlvo();
        $validade = $c?->valida_ate?->format('d/m/Y');

        app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $a->user_id,
            'tipo' => self::ALERTA_PAUSADA,
            'severidade' => 'alta',
            // Sem certidão em mãos não há o que "renovar": era o acompanhamento até emitir.
            'titulo' => $c !== null ? "Não renovamos a {$nome} de {$alvo}" : "Paramos de tentar emitir a {$nome} de {$alvo}",
            'descricao' => $motivo
                .($validade !== null ? " A certidão atual vence em {$validade}." : '')
                .($c !== null
                    ? ' Renove pela consulta ou religue a renovação em Consultas, aba Vencimentos.'
                    : ' Consulte de novo quando a situação for resolvida, ou religue o acompanhamento no Monitoramento.'),
            'participante_id' => $a->participante_id,
            'cliente_id' => $a->cliente_id,
            'dedup_extra' => 'pausa:'.$a->id.':'.now()->format('Y-m-d'),
            'detalhes_extra' => [
                'certidao_id' => $c?->id,
                'certidao_tipo' => $tipo,
                'evento' => $c !== null ? 'nao_renovada' : 'nao_emitida',
                'valida_ate' => $validade,
                'certidao_nome' => $nome,
                'alvo_nome' => $alvo,
                'motivo_pausa' => $a->pausada_motivo,
                'mensagem' => $motivo.' '
                    .($a->pausada_motivo === 'saldo' ? 'Adicione saldo e religue o acompanhamento.' : 'Religue o acompanhamento quando puder tentar novamente.'),
            ],
        ]);
    }

    /**
     * Gate da tela (botão, aba, rotas): flag pública OU ator admin — mesmo desenho do
     * `ConsultaPorAlvo`. Com a flag desligada o admin pilota em produção sem o cliente ver nada.
     * Lê o ATOR: em rota de conta `auth()->user()` é o DONO, e um colaborador herdaria o acesso.
     */
    public static function liberada(): bool
    {
        return self::liberadaPara(app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor()
            : \Illuminate\Support\Facades\Auth::user());
    }

    public static function liberadaPara(?\App\Models\User $user): bool
    {
        return (bool) config('certidoes.renovacao.habilitada') || (bool) $user?->is_admin;
    }

    /** A chave do produto VENDIDO, a partir da que rodou (`certidao_stj_direta` → `certidao_stj`). */
    public static function chaveVendida(string $tipo): string
    {
        $vendida = array_search($tipo, \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS, true);

        return is_string($vendida) ? $vendida : $tipo;
    }

    /** @return list<string> as chaves que o mesmo produto pode ter em `certidoes.tipo` */
    public static function chavesDoProduto(string $tipo): array
    {
        $vendida = self::chaveVendida($tipo);
        $direta = \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$vendida] ?? null;

        return array_values(array_filter([$vendida, $direta]));
    }

    /**
     * Apontamento pelo classificador canônico, não pela palavra "Positiva": o CRF diz
     * "Irregular", outras dizem "Devedor" ou "Inapta". "Positiva com efeitos de negativa" é regular.
     */
    public static function temApontamento(?string $status): bool
    {
        return \App\Support\CertidaoBadge::classificar((string) $status)['hex'] === \App\Support\CertidaoBadge::HEX_IRREGULAR;
    }

    public static function loteEhRenovacao(?int $loteId): bool
    {
        return $loteId !== null && $loteId > 0
            && ConsultaLote::whereKey($loteId)->value('origem') === TelaOrigemConsulta::RENOVACAO_CERTIDAO;
    }

    private function alvoId(Certidao $c): ?int
    {
        $id = $c->alvo_tipo === 'cliente' ? $c->cliente_id : $c->participante_id;

        return $id !== null ? (int) $id : null;
    }

    private function refDe(Certidao $c): string
    {
        return ($c->alvo_tipo === 'cliente' ? 'cliente:' : 'participante:').$this->alvoId($c);
    }
}
