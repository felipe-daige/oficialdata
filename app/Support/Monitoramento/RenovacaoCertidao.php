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
            $this->motivoCatalogo[$chave] = $this->catalogo->motivoNaoMonitoravel($vendida, $tipoPessoa);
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
        $alvoId = $this->alvoId($c);
        if ($alvoId === null) {
            return null;
        }

        return MonitoramentoAssinatura::where('user_id', $c->user_id)
            ->where('modo', MonitoramentoAssinatura::MODO_VENCIMENTO)
            ->whereIn('status', $status)
            ->where($c->alvo_tipo === 'cliente' ? 'cliente_id' : 'participante_id', $alvoId)
            ->whereJsonContains('fontes', self::chaveVendida((string) $c->tipo))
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
            'elegivel' => $motivo === null,
            // Com apontamento o controle fala de "acompanhar até regularizar", não de renovar.
            'acompanhamento' => $this->agenda->acompanhando($c),
            'motivo' => $motivo !== null ? (self::MOTIVOS[$motivo] ?? null) : null,
            'ativa' => $a?->status === 'ativo',
            'pausada' => $a?->status === 'pausado',
            'assinatura_id' => $a?->id,
            'proxima' => $a?->status === 'ativo'
                ? $a->proxima_execucao_em?->copy()->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
            // Quando ela RODARIA se ligada agora — o botão diz o que vai acontecer antes do clique.
            'prevista' => $motivo === null
                ? $this->agenda->proximaExecucao($c)?->setTimezone('America/Sao_Paulo')->format('d/m/Y')
                : null,
            'pausa_motivo' => $a?->status === 'pausado'
                ? (self::MOTIVOS_PAUSA[$a->pausada_motivo] ?? 'pausada')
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
        // 🔴 Só conta como renovada a certidão que EMPURROU a data-alvo para o futuro. Há origem
        // que devolve a MESMA certidão enquanto ela vale (2ª via da CND Federal, do TJDFT, do
        // CRF): reagendar aí daria "agora + 1 h" e o executor cobraria de hora em hora, e o
        // contador de tentativas zeraria a cada 2ª via. Nesse caso a rede de segurança (próximo
        // dia útil) fica, a tentativa conta, e na 3ª a assinatura pausa com aviso.
        $alvo = $this->agenda->dataAlvo($c);
        if ($alvo === null || ! $alvo->isFuture()) {
            return;
        }

        $ativa = $this->assinaturaDe($c, ['ativo']);
        if ($ativa !== null) {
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

    public function avisarRenovada(Certidao $c): void
    {
        $nome = NomeFonte::de((string) $c->tipo);
        $alvo = $this->nomeDoAlvo($c);
        $positiva = self::temApontamento($c->status);
        $validade = $c->valida_ate?->format('d/m/Y');
        // Status de antes do `updateOrCreate` do `CertidaoRegistro` (só existe quando mudou).
        $anterior = $c->getPrevious()['status'] ?? null;
        $regularizou = $anterior !== null && self::temApontamento($anterior) && ! $positiva;
        $proxima = $this->agenda->proximaExecucao($c)?->setTimezone('America/Sao_Paulo')->format('d/m/Y');

        [$titulo, $descricao] = match (true) {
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
                    .' Daqui em diante renovamos antes de vencer.',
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
