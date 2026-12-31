<?php

namespace App\Models;

use App\Support\Consultas\FontesRetiradas;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonitoramentoAssinatura extends Model
{
    protected static function booted(): void
    {
        // Quem ativou o monitoramento, para a trilha admin: a requisição do membro roda como dono.
        static::created(fn (self $alvo) => \App\Support\Trilha\AutoriaMonitoramento::registrar($alvo));
    }

    use HasFactory;

    protected $table = 'monitoramento_assinaturas';

    /**
     * Motivo de pausa aplicado automaticamente na reconciliação de downgrade: o tier novo
     * comporta menos CNPJs monitorados que os ativos. Diferente de 'manual'|'saldo'|'falhas':
     * NÃO ocupa slot do cap (o usuário escolheu quais manter ativos), mas os dados ficam
     * preservados pra reativação quando houver folga/upgrade.
     */
    public const MOTIVO_DOWNGRADE = 'downgrade_auto';

    /** Hora (UTC) da varredura recorrente em `routes/console.php`. A tela diz quando ela roda. */
    public const HORA_VARREDURA_RECORRENTE = '04:00';

    /** Agenda por `frequencia_dias` — tudo o que existia antes de 2026-10-14. */
    public const MODO_FREQUENCIA = 'frequencia';

    /**
     * Renovação de certidão: UMA fonte, e a próxima execução sai da validade da certidão
     * (`AgendaRenovacao`). Roda em horário comercial, fora da varredura das 04:00.
     * Spec: docs/produtos/consulta-cnpj/monitoramento-continuo/renovacao-certidoes.md
     */
    public const MODO_VENCIMENTO = 'vencimento';

    /** Default em memória igual ao do banco: `create()` sem `modo` não deixa o atributo nulo. */
    protected $attributes = ['modo' => self::MODO_FREQUENCIA];

    protected $fillable = [
        'user_id',
        'participante_id',
        'cliente_id',
        'grupo_id',
        'plano_id',
        'fontes',
        'modo',
        'tentativas_desde',
        'status',
        'pausada_motivo',
        'frequencia_dias',
        'proxima_execucao_em',
        'ultima_execucao_em',
        // Declaração LGPD congelada na contratação: é ela que permite manter fonte sensível na
        // repetição. Ver `finalidadeSensivelVigente()`.
        'sensivel_finalidade',
        'sensivel_base_legal',
        'sensivel_declarado_em',
    ];

    protected $casts = [
        'fontes' => 'array',
        'frequencia_dias' => 'integer',
        'proxima_execucao_em' => 'datetime',
        'tentativas_desde' => 'datetime',
        'ultima_execucao_em' => 'datetime',
        'sensivel_declarado_em' => 'datetime',
    ];

    /**
     * A declaração de finalidade (LGPD art. 11) que ainda vale para os ciclos desta assinatura,
     * ou null.
     *
     * 🔴 É o que autoriza fonte SENSÍVEL na repetição. O texto é o mesmo declarado na contratação,
     * congelado: o disparo agendado não tem humano digitando, e sem uma finalidade registrada por
     * execução a consulta sensível rodaria sem base declarada.
     *
     * `advocacia.sensivel.monitoramento_validade_dias` fecha a janela: finalidade tem prazo de
     * validade porque o art. 6º, III (necessidade) não aceita "declarei uma vez em 2026" como
     * autorização perpétua — encerrado o processo que a justificava, a consulta perde o motivo.
     * `0` (padrão) = sem expiração, e a decisão de ligar o prazo é de quem responde pela conta.
     */
    public function finalidadeSensivelVigente(): ?string
    {
        $finalidade = trim((string) $this->sensivel_finalidade);

        if ($finalidade === '') {
            return null;
        }

        $validade = (int) config('advocacia.sensivel.monitoramento_validade_dias', 0);

        if ($validade > 0) {
            $declaradoEm = $this->sensivel_declarado_em;

            // Sem data não há como provar que está dentro do prazo: vale como vencida.
            if ($declaradoEm === null || $declaradoEm->addDays($validade)->isPast()) {
                return null;
            }
        }

        return $finalidade;
    }

    /**
     * Assinatura à la carte (migração por-fonte, backward-compat): a seleção de fontes vive em
     * `fontes` e o plano é null. Legado (escada) usa `plano_id` e `fontes` fica null.
     */
    public function usaAlaCarte(): bool
    {
        // O modo vem da seleção original. Retirar a última fonte não contrata um plano.
        return ! empty($this->fontes);
    }

    /**
     * Fontes à la carte válidas (chaves), ou lista vazia no legado por plano.
     *
     * @return list<string>
     */
    public function fontesSelecionadas(): array
    {
        return FontesRetiradas::filtrar(array_filter((array) $this->fontes));
    }

    public function temFonteRetirada(): bool
    {
        return array_intersect((array) $this->fontes, FontesRetiradas::CHAVES) !== [];
    }

    /**
     * O que este ciclo pode REALMENTE consultar agora.
     *
     * Difere de `fontesSelecionadas()` só num ponto: fonte sensível (LGPD art. 11) sai enquanto
     * não houver finalidade vigente para acompanhá-la. Uma declaração vencida não derruba a
     * assinatura inteira — quem contratou seis fontes continua recebendo as outras cinco.
     *
     * 🔴 É esta lista que `custoCiclo()` precifica. Precificar a seleção cheia cobraria a fonte
     * sensível que o disparo não vai rodar.
     *
     * @return list<string>
     */
    public function fontesDoCiclo(): array
    {
        $fontes = \App\Support\Monitoramento\LeituraProcessos::durante(fn () => array_values(array_filter(
            $this->fontesSelecionadas(), fn (string $chave) => ! \App\Support\FonteSensivel::exigeLiberacao($chave)
                || \App\Support\FonteSensivel::liberadaPara($this->user, $chave),
        )));

        if ($fontes === [] || $this->finalidadeSensivelVigente() !== null) {
            return $fontes;
        }

        return array_values(array_diff(
            $fontes,
            app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->chavesSensiveis(),
        ));
    }

    /**
     * Converte frequencia_dias para texto legível.
     */
    public function getFrequenciaAttribute(): string
    {
        return match (true) {
            $this->frequencia_dias <= 1 => 'diario',
            $this->frequencia_dias <= 7 => 'semanal',
            $this->frequencia_dias <= 15 => 'quinzenal',
            default => 'mensal',
        };
    }

    /**
     * Usuário dono da assinatura.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Participante monitorado.
     */
    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }

    /**
     * Cliente monitorado (alternativa ao participante).
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    /**
     * Grupo monitorado (3º tipo de alvo — dinâmico: cada ciclo consulta os membros atuais).
     */
    public function grupo(): BelongsTo
    {
        return $this->belongsTo(ParticipanteGrupo::class, 'grupo_id');
    }

    /**
     * Tipo do alvo monitorado: 'grupo', 'cliente' ou 'participante'.
     */
    public function alvoTipo(): string
    {
        if ($this->grupo_id) {
            return 'grupo';
        }

        return $this->cliente_id ? 'cliente' : 'participante';
    }

    /**
     * Membros ATUAIS do grupo monitorado (dinâmico), só CNPJ. Vazia quando o alvo não é grupo.
     */
    public function membrosDoGrupo(): \Illuminate\Support\Collection
    {
        if (! $this->grupo_id || ! $this->grupo) {
            return collect();
        }

        return $this->grupo->participantes()->somenteCnpj()->get();
    }

    /**
     * Custo de UM ciclo desta assinatura. Grupo = N membros atuais × custo do plano — é este
     * valor que o freio §6.2 e a checagem de saldo avaliam antes do disparo.
     */
    public function custoCiclo(): float
    {
        $unit = $this->custoUnitarioCiclo();

        if ($this->grupo_id) {
            return round($this->membrosDoGrupo()->count() * $unit, 2);
        }

        return round($unit, 2);
    }

    /** Preço de um alvo, compartilhado pelo executor e pela projeção da carteira. */
    public function custoUnitarioCiclo(?\App\Services\Advocacia\CatalogoFontesAvulsas $catalogo = null): float
    {
        // À la carte: custo unitário = total da seleção precificada (com kit/preset do dono),
        // fonte única de verdade que o disparo e o estorno também usam. Legado: custo do plano,
        // com o MESMO desconto do plano de assinatura que o à la carte já levava (2026-08-22) —
        // sem isso quem assina um tier pago ficava preso pagando cheio pra sempre numa assinatura
        // de monitoramento aberta antes da migração à la carte.
        if (! $this->usaAlaCarte()) {
            return app(\App\Services\Entitlements\EntitlementService::class)
                ->comDesconto($this->user, (float) ($this->plano->custo_creditos ?? 0));
        }

        $fontes = $this->fontesDoCiclo();

        return $fontes === [] ? 0.0 : (float) ($catalogo ?? app(\App\Services\Advocacia\CatalogoFontesAvulsas::class))
            ->precificar($fontes, (int) $this->user_id)['total'];
    }

    /**
     * Modelo monitorado (Cliente ou Participante), de forma genérica.
     */
    public function alvo(): ?\Illuminate\Database\Eloquent\Model
    {
        return $this->cliente_id ? $this->cliente : $this->participante;
    }

    /**
     * Nome de quem é monitorado, para exibição — grupo pelo nome, alvo individual pela razão
     * social. Vive aqui pelo mesmo motivo de `Processo::nomeDaParte()`: o ternário
     * `grupo_id ? grupo->nome : alvo()->razao_social` estava copiado no painel e voltaria a ser
     * copiado em cada bloco novo da tela, divergindo no primeiro que esquecesse o grupo.
     */
    public function nomeDoAlvo(): string
    {
        if ($this->grupo_id) {
            return (string) ($this->grupo?->nome ?? '-');
        }

        return (string) ($this->alvo()?->razao_social ?? '-');
    }

    /**
     * Plano de monitoramento.
     */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(MonitoramentoPlano::class, 'plano_id');
    }

    /**
     * Consultas realizadas por esta assinatura.
     */
    public function consultas(): HasMany
    {
        return $this->hasMany(MonitoramentoConsulta::class, 'assinatura_id');
    }

    /**
     * Verifica se a assinatura está ativa.
     */
    public function isAtiva(): bool
    {
        return $this->status === 'ativo';
    }

    /**
     * Verifica se está pendente de execução.
     */
    public function isPendenteExecucao(): bool
    {
        return $this->isAtiva()
            && $this->proxima_execucao_em
            && $this->proxima_execucao_em->isPast();
    }

    /**
     * Agenda próxima execução.
     */
    public function agendarProximaExecucao(): void
    {
        $this->update([
            'ultima_execucao_em' => now(),
            'proxima_execucao_em' => now()->addDays($this->frequencia_dias),
        ]);
    }

    /**
     * Pausa a assinatura registrando o motivo: 'manual' | 'saldo' | 'falhas'.
     * Cap de consumo estourado NÃO pausa (freio §6.2 v2 adia o disparo).
     */
    public function pausar(string $motivo = 'manual'): void
    {
        $this->update(['status' => 'pausado', 'pausada_motivo' => $motivo]);
    }

    /**
     * Reativa a assinatura.
     */
    public function reativar(): void
    {
        $this->update([
            'status' => 'ativo',
            'pausada_motivo' => null,
            'proxima_execucao_em' => now(),
        ]);
    }

    /**
     * Cancela a assinatura.
     */
    public function cancelar(): void
    {
        $this->update(['status' => 'cancelado']);
    }

    public function ehRenovacao(): bool
    {
        return $this->modo === self::MODO_VENCIMENTO;
    }

    /**
     * Assinaturas pendentes de execução, baratas primeiro: o cap do freio §6.2 cobre o
     * máximo de alvos e um grupo caro não bloqueia a fila (custo de grupo é dinâmico —
     * membros atuais × custo do plano — por isso o sort é em PHP, não no SQL).
     */
    public static function pendentesExecucao(string $modo = self::MODO_FREQUENCIA)
    {
        return static::where('status', 'ativo')
            ->where('modo', $modo)
            ->whereNotNull('proxima_execucao_em')
            ->where('proxima_execucao_em', '<=', now())
            ->get()
            ->sortBy(fn (self $a) => $a->custoCiclo())
            ->values();
    }
}
