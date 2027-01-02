<?php

namespace App\Services\Monitoramento;

use App\Models\Processo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Progresso vivo da varredura — o que o usuário vê depois de PAGAR o monitoramento.
 *
 * A linha de base nascia como spinner cego: o usuário confirmava a assinatura, caía no detalhe do
 * processo e olhava uma animação por tempo indeterminado, sem saber se o tribunal estava
 * respondendo, se a fila tinha pegado o job ou se aquilo tinha travado. É o mesmo defeito que a
 * busca por documento já tinha corrigido com a strip por tribunal — só que ali o dado existia
 * (`ProcessarConsultaJob` emite `progresso:{user}:{tab}`) e aqui não existia dado nenhum.
 *
 * Este emissor é esse dado. Mesma gramática de etapas do resto do produto (etapa 1 emitida na
 * DECISÃO, antes de qualquer chamada externa, para a strip nunca aparecer vazia):
 *
 *   1. Assinatura confirmada   — `MonitorarProcessoService` ao despachar o job
 *   2. Consultando {tribunal}  — `VarreduraProcessos` antes da chamada paga
 *   3. Registrando movimentações — depois que a origem respondeu
 *
 * O estado terminal é EXPLÍCITO (`concluido`), e é o que resolve o segundo defeito: antes o
 * frontend inferia "acabou" de `movimentacoes > 0`, então varredura que voltava sem movimentação
 * nova deixava o spinner girando até o teto do poll — e o usuário precisava dar F5 para a tela
 * dizer a verdade. Terminar é um fato do job, não uma dedução da tela.
 *
 * Chave por PROCESSO (`varredura:{user_id}:{processo_id}`) porque é por processo que o banner
 * pergunta, e porque a varredura agrupada cobre processos de partes diferentes na mesma passada.
 *
 * Spec: docs/produtos/monitoramento-processos/espera-fora-do-modal.md
 */
class ProgressoVarredura
{
    /** Etapa 1 é emitida na ativação; 2 e 3 no job. */
    public const ETAPA_FILA = 1;

    public const ETAPA_CONSULTA = 2;

    public const ETAPA_REGISTRO = 3;

    public const TOTAL_ETAPAS = 3;

    /**
     * Rótulos da strip, na ordem. O da etapa 2 é genérico aqui e ganha o nome do tribunal quando
     * o job sabe qual é — a strip mostra o rótulo emitido, não este.
     *
     * @var list<string>
     */
    public const ETAPAS = [
        'Assinatura confirmada',
        'Consultando o tribunal',
        'Registrando movimentações',
    ];

    /**
     * TTL maior que o do progresso de consulta (600s) porque a varredura pode ficar na fila atrás
     * de outras: cache vencido no meio da espera devolveria a strip vazia, que é o spinner cego
     * de volta.
     */
    private const TTL = 1800;

    /** Etapa 1: a contratação passou e o job que cobra o ciclo está na fila. */
    public function fila(Collection|array $processos, bool $consultaUnica = false): void
    {
        // A frase não repete o título ("Assinatura confirmada"), que a tela põe logo acima.
        $this->emitir($processos, self::ETAPA_FILA, $consultaUnica ? 'Consulta confirmada' : self::ETAPAS[0], 10,
            'Preparando a primeira consulta ao tribunal, costuma levar alguns segundos.');
    }

    /** Etapa 2: a chamada paga está em curso. */
    public function consultando(Collection|array $processos, string $tribunal): void
    {
        $this->emitir($processos, self::ETAPA_CONSULTA, 'Consultando '.$tribunal, 45,
            'Consultando '.$tribunal.'… A resposta depende do órgão e costuma levar alguns segundos.');
    }

    /** Etapa 3: a origem respondeu e o acervo está sendo gravado. */
    public function registrando(Collection|array $processos): void
    {
        $this->emitir($processos, self::ETAPA_REGISTRO, self::ETAPAS[2], 85,
            'Registrando as movimentações no seu acervo…');
    }

    /**
     * Fim honesto: `movimentacoes` é o que a passada trouxe. Zero é desfecho legítimo (processo
     * sem publicação nova) e precisa parar o spinner do mesmo jeito que dez.
     */
    public function concluir(Collection|array $processos, int $movimentacoes = 0, ?string $mensagem = null): void
    {
        $this->emitir($processos, self::TOTAL_ETAPAS, self::ETAPAS[2], 100,
            $mensagem ?? ($movimentacoes > 0
                ? 'Movimentações coletadas.'
                : 'O tribunal respondeu, mas não havia movimentação para registrar agora.'),
            estado: 'concluido',
        );
    }

    /**
     * Origem fora do ar: terminal para a ESPERA, não para a assinatura — o monitoramento segue
     * ativo e tenta de novo sozinho. Nada foi cobrado por esta tentativa.
     */
    public function indisponivel(Collection|array $processos, string $motivo, ?bool $estornado = null): void
    {
        // Barra fica onde a varredura PAROU (45%), não em 100%: barra cheia num desfecho sem
        // resposta leria como trabalho concluído.
        $this->emitir($processos, self::ETAPA_CONSULTA, 'Tribunal indisponível', 45, $motivo,
            estado: 'indisponivel', estornado: $estornado);
    }

    /**
     * A origem RESPONDEU, mas nenhum sistema consultado tem este número. Não é "sem resposta": dizer
     * que o tribunal calou mandava o cliente esperar por algo que o número, do jeito que foi
     * digitado, não vai trazer (TJRJ/TJMT, conta u583, 19/10/2026). Terminal para a espera.
     */
    public function naoLocalizado(Collection|array $processos, ?bool $estornado = null): void
    {
        $this->emitir($processos, self::ETAPA_CONSULTA, 'Processo não localizado', 45,
            'O tribunal respondeu, mas não localizou este processo no sistema consultado. Confira o número.'
                .($estornado === null ? ' O monitoramento segue ativo e tentamos de novo automaticamente. Nada foi cobrado por esta tentativa.' : ''),
            estado: 'nao_localizado', estornado: $estornado,
        );
    }

    /**
     * A origem RESPONDEU ("não tenho" num sistema ou pelo CNPJ), mas a leitura do número falhou.
     * Dizer "não respondeu" aqui foi o que a conta u583 viu por um mês com o tribunal no ar
     * (20–23/10/2026): o processo estava em outro sistema e o eproc devolvia `retry` ao número.
     * Terminal para a espera; a assinatura continua.
     */
    public function semLeitura(Collection|array $processos, ?bool $estornado = null): void
    {
        $this->emitir($processos, self::ETAPA_CONSULTA, 'Processo não aberto', 45,
            'O tribunal respondeu, mas não abriu este processo no sistema consultado. Ele pode tramitar em outro sistema do tribunal.'
                .($estornado === null ? ' O monitoramento segue ativo e tentamos de novo automaticamente, nada foi cobrado por esta tentativa.' : ''),
            estado: 'sem_leitura', estornado: $estornado,
        );
    }

    /**
     * A origem não respondeu (erro, timeout, resposta inutilizável) ou o job caiu. Terminal para a
     * espera; a assinatura continua e a varredura volta no próximo ciclo.
     */
    public function falhar(Collection|array $processos, ?string $motivo = null, ?bool $estornado = null): void
    {
        $this->emitir($processos, self::ETAPA_CONSULTA, 'Consulta interrompida', 45,
            $motivo ?? 'O tribunal não respondeu a esta consulta. Tentamos de novo '
                .'automaticamente, nada foi cobrado por esta tentativa.',
            estado: 'erro', estornado: $estornado,
        );
    }

    /**
     * Estado da espera de UM processo, ou null quando não há varredura em curso.
     *
     * @return array<string, mixed>|null
     */
    public static function ler(int $userId, int $processoId): ?array
    {
        return self::comIdade(Cache::get(self::chave($userId, $processoId)));
    }

    /**
     * O mesmo que `ler()` para vários processos, numa leitura só do cache (o cache de produção é
     * `database`: uma leitura por processo seria uma consulta por número a cada poll da tela).
     *
     * @param  list<int>  $processoIds
     * @return array<int, array<string, mixed>|null> processo_id => estado (ou null)
     */
    public static function lerVarios(int $userId, array $processoIds): array
    {
        if ($processoIds === []) {
            return [];
        }

        $chaves = [];
        foreach ($processoIds as $id) {
            $chaves[self::chave($userId, (int) $id)] = (int) $id;
        }
        $lidos = Cache::many(array_keys($chaves));

        $saida = [];
        foreach ($chaves as $chave => $id) {
            $saida[$id] = self::comIdade($lidos[$chave] ?? null);
        }

        return $saida;
    }

    /** @return array<string, mixed>|null */
    private static function comIdade(mixed $p): ?array
    {
        if (! is_array($p)) {
            return null;
        }

        // Idade calculada no SERVIDOR: o frontend usa isto para parar de girar quando a varredura
        // emperra sem desfecho (worker derrubado no meio), e comparar timestamp de cache com o
        // relógio do navegador erraria por fuso/atraso da máquina do usuário.
        $p['idade_segundos'] = max(0, now()->timestamp - (int) ($p['atualizado_em'] ?? 0));

        return $p;
    }

    /** @param  Collection<int, Processo>|list<Processo>  $processos */
    private function emitir(
        Collection|array $processos,
        int $etapa,
        string $label,
        int $pct,
        string $mensagem,
        string $estado = 'andamento',
        ?bool $estornado = null,
    ): void {
        foreach ($processos as $processo) {
            Cache::put(self::chave((int) $processo->user_id, (int) $processo->id), [
                'etapa' => $etapa,
                'total_etapas' => self::TOTAL_ETAPAS,
                'etapa_label' => $label,
                'mensagem' => $mensagem.($estornado ? ' O valor voltou ao saldo.' : ''),
                'pct' => $pct,
                'estado' => $estado,
                'estornado' => $estornado,
                // Campo que o frontend usa para PARAR — sem ele a tela voltaria a deduzir o fim
                // da contagem de movimentações, que é justamente o que deixava o spinner girando.
                'concluido' => $estado !== 'andamento',
                'atualizado_em' => now()->timestamp,
            ], self::TTL);
        }
    }

    private static function chave(int $userId, int $processoId): string
    {
        return "varredura:{$userId}:{$processoId}";
    }
}
