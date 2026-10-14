<?php

namespace App\Support\Monitoramento;

use App\Models\Certidao;
use App\Models\ConsultaLote;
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

    /** Tipos que NUNCA saem em e-mail imediato: vão juntos no resumo das 18h. */
    public const TIPOS_ALERTA = [self::ALERTA_RENOVADA, self::ALERTA_PAUSADA];

    public const MOTIVOS = [
        'sem_validade' => 'A origem não informa validade para esta certidão.',
        'alvo_proprio' => 'Esta certidão é pedida por matrícula e cartório, dados que a renovação automática ainda não guarda.',
        'sem_veredito' => 'Esta fonte não emite certidão com prazo de validade.',
        'sem_alvo' => 'O cadastro desta pessoa ou empresa foi removido.',
        'indisponivel' => 'A fonte está fora do ar ou fora do seu plano neste momento.',
        'sensivel' => 'Fonte com dado sensível: a renovação automática ainda não está disponível para ela.',
        'requer_dados' => 'A fonte precisa de um dado do alvo que a renovação automática ainda não guarda.',
    ];

    /** @var array<string, ?string> motivo do catálogo por "tipo|PJ/PF" — a tela pergunta N vezes */
    private array $motivoCatalogo = [];

    public function __construct(
        private AgendaRenovacao $agenda,
        private CatalogoFontesAvulsas $catalogo,
    ) {}

    public function motivoInelegivel(Certidao $c): ?string
    {
        if ($c->valida_ate === null) {
            return 'sem_validade';
        }
        if (in_array($c->tipo, (array) config('certidoes.alvo_proprio', []), true)) {
            return 'alvo_proprio';
        }
        if (FonteSemVeredito::inclui($c->tipo)) {
            return 'sem_veredito';
        }
        if ($this->alvoId($c) === null) {
            return 'sem_alvo';
        }

        $tipoPessoa = strlen((string) $c->alvo_documento) === 14 ? 'PJ' : 'PF';
        $chave = $c->tipo.'|'.$tipoPessoa;

        if (! array_key_exists($chave, $this->motivoCatalogo)) {
            $this->motivoCatalogo[$chave] = $this->catalogo->motivoNaoMonitoravel((string) $c->tipo, $tipoPessoa);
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
                'fontes' => [$c->tipo],
                'modo' => MonitoramentoAssinatura::MODO_VENCIMENTO,
            ]);
        });
    }

    public function desligar(MonitoramentoAssinatura $a): void
    {
        $a->cancelar();
    }

    public function assinaturaDe(Certidao $c, array $status = ['ativo', 'pausado']): ?MonitoramentoAssinatura
    {
        $alvoId = $this->alvoId($c);
        if ($alvoId === null) {
            return null;
        }

        return MonitoramentoAssinatura::where('user_id', $c->user_id)
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->whereIn('status', $status)
            ->where($c->alvo_tipo === 'cliente' ? 'cliente_id' : 'participante_id', $alvoId)
            ->whereJsonContains('fontes', $c->tipo)
            ->latest('id')
            ->first();
    }

    public function certidaoDa(MonitoramentoAssinatura $a): ?Certidao
    {
        $tipo = $a->fontesSelecionadas()[0] ?? null;
        if ($tipo === null) {
            return null;
        }

        return Certidao::where('user_id', $a->user_id)
            ->where('tipo', $tipo)
            ->when(
                $a->cliente_id,
                fn ($q) => $q->where('alvo_tipo', 'cliente')->where('cliente_id', $a->cliente_id),
                fn ($q) => $q->where('alvo_tipo', 'participante')->where('participante_id', $a->participante_id),
            )
            ->orderByDesc('valida_ate')
            ->first();
    }

    /** @return array{certidao_id:int, elegivel:bool, motivo:?string, ativa:bool, pausada:bool, assinatura_id:?int, proxima:?string} */
    public function estado(Certidao $c, ?MonitoramentoAssinatura $a): array
    {
        $motivo = $this->motivoInelegivel($c);

        return [
            'certidao_id' => (int) $c->id,
            'elegivel' => $motivo === null,
            'motivo' => $motivo !== null ? (self::MOTIVOS[$motivo] ?? null) : null,
            'ativa' => $a?->status === 'ativo',
            'pausada' => $a?->status === 'pausado',
            'assinatura_id' => $a?->id,
            'proxima' => $a?->status === 'ativo'
                ? $a->proxima_execucao_em?->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
        ];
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

        $certidoes = Certidao::where('user_id', $userId)
            ->whereNotNull('valida_ate')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('alvo_tipo', 'participante')->whereIn('participante_id', $participantes ?: [0]))
                ->orWhere(fn ($q) => $q->where('alvo_tipo', 'cliente')->whereIn('cliente_id', $clientes ?: [0])))
            ->get();

        $indice = $this->indiceAssinaturas($userId);
        $estados = [];
        foreach ($certidoes as $c) {
            $ref = $this->refDe($c);
            $estados[$ref][$c->tipo] = $this->estado($c, $indice[$ref][$c->tipo] ?? null);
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
                    $indice[$ref][$tipo] = $a;
                }
            });

        return $indice;
    }

    /** @return array{fonte:string, alvo:string, valida_ate:?string, data_prevista:?string, antecedencia:int, custo:float, custo_label:string} */
    public function previa(Certidao $c): array
    {
        $custo = round((float) ($this->catalogo->precificar([$c->tipo], (int) $c->user_id)['total'] ?? 0), 2);
        $prevista = $this->agenda->proximaExecucao($c);

        return [
            'fonte' => NomeFonte::de((string) $c->tipo),
            'alvo' => $this->nomeDoAlvo($c),
            'valida_ate' => $c->valida_ate?->format('d/m/Y'),
            'data_prevista' => $prevista?->setTimezone('America/Sao_Paulo')->format('d/m/Y'),
            'antecedencia' => $this->agenda->antecedenciaDiasUteis((string) $c->tipo),
            'custo' => $custo,
            'custo_label' => $custo > 0
                ? Dinheiro::brl($custo).' por renovação, pela sua tabela do dia em que ela rodar'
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
        $ativa = $this->assinaturaDe($c, ['ativo']);
        if ($ativa !== null) {
            $ativa->update([
                'proxima_execucao_em' => $this->agenda->proximaExecucao($c),
                'frequencia_dias' => $this->agenda->cicloDias($c),
            ]);
        }

        if (self::loteEhRenovacao($loteId)) {
            $this->avisarRenovada($c);
        }
    }

    public function avisarRenovada(Certidao $c): void
    {
        $nome = NomeFonte::de((string) $c->tipo);
        $alvo = $this->nomeDoAlvo($c);
        $positiva = mb_strtolower(trim((string) $c->status)) === 'positiva';
        $validade = $c->valida_ate?->format('d/m/Y');

        app(\App\Services\AlertaCentralService::class)->registrarAlertaMonitoramento([
            'user_id' => $c->user_id,
            'tipo' => self::ALERTA_RENOVADA,
            'severidade' => $positiva ? 'alta' : 'baixa',
            'titulo' => $positiva ? "{$nome} de {$alvo} renovada com apontamento" : "{$nome} de {$alvo} renovada",
            'descricao' => "Emitimos de novo a {$nome} de {$alvo}. Resultado: {$c->status}."
                .($validade !== null ? " Vale até {$validade}." : ''),
            'participante_id' => $c->participante_id,
            'cliente_id' => $c->cliente_id,
            'dedup_extra' => 'renovada:'.$c->id.':'.$c->emitida_em?->format('Y-m-d').':'.$c->consulta_lote_id,
            'detalhes_extra' => [
                'certidao_id' => (int) $c->id,
                'certidao_tipo' => $c->tipo,
                'certidao_status' => $c->status,
                'valida_ate' => $validade,
                'arquivo_url' => $this->urlDoPdf($c),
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
            'titulo' => "Não renovamos a {$nome} de {$alvo}",
            'descricao' => $motivo
                .($validade !== null ? " A certidão atual vence em {$validade}." : '')
                .' Renove pela consulta ou religue a renovação em Consultas, aba Vencimentos.',
            'participante_id' => $a->participante_id,
            'cliente_id' => $a->cliente_id,
            'dedup_extra' => 'pausa:'.$a->id.':'.now()->format('Y-m-d'),
            'detalhes_extra' => [
                'certidao_id' => $c?->id,
                'certidao_tipo' => $tipo,
                'valida_ate' => $validade,
            ],
        ]);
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
