<?php

namespace App\Services\Monitoramento;

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Services\Consultas\Fontes\CadastroFonte;
use App\Support\AccountContext;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\NomeFonte;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MonitoramentoEstudio
{
    public function __construct(
        private MudancasEstudio $mudancas,
        private CadastroFonte $cadastro,
        private AccountContext $contexto,
    ) {}

    public function painel(
        int $conta,
        Collection $modelos,
        Collection $fichas,
        Collection $ultimas,
        array $certidoes,
        float $limite,
    ): array {
        $hoje = today('America/Sao_Paulo')->shiftTimezone('UTC');
        $fontes = $modelos->mapWithKeys(fn ($a) => [$a->id => $this->fontes($a)])->all();
        $leituras = $this->leituras($fontes);
        $dados = $this->mudancas->carteira($conta, $fontes, $certidoes, $leituras);
        // O ciclo em andamento ainda não tem executado_em. Preserve separadamente a última leitura.
        $estados = MonitoramentoConsulta::where('user_id', $conta)->whereIntegerInRaw('assinatura_id', array_keys($fontes))
            ->distinct('assinatura_id')->orderBy('assinatura_id')->orderByDesc('id')
            ->get(['assinatura_id', 'status'])->pluck('status', 'assinatura_id');

        $agenda = $modelos->where('status', 'ativo')->pluck('proxima_execucao_em', 'id')
            ->filter()->map(fn ($quando) => $quando->copy()->timezone('America/Sao_Paulo'));
        $avisos = [];
        $fichas = $fichas->map(function ($ficha) use ($dados, $fontes, $estados, $leituras, $ultimas, $agenda, $hoje, &$avisos) {
            $historico = $itens = [];
            $ultima = $proxima = null;
            $verificando = $comAviso = $recortado = false;
            foreach ($ficha['renovacoes'] ?? [$ficha] as $linha) {
                $id = $linha['id'];
                $leitura = $dados[$id] ?? [];
                $recortado = $recortado || ($leitura['recortado'] ?? false);
                $agendada = $agenda->get($id);
                if ($agendada && (! $proxima || $agendada->lt($proxima))) {
                    $proxima = $agendada;
                }
                $execucao = $ultimas->get($id);
                if ($execucao && (! $ultima || $execucao->executado_em->gt($ultima->executado_em))) {
                    $ultima = $execucao;
                }
                $verificando = $verificando || ($linha['status'] === 'ativo'
                    && in_array($estados->get($id), ['pendente', 'processando'], true));
                foreach ($leitura['eventos'] ?? [] as $evento) {
                    $evento['assinatura'] = $id;
                    $evento['ficha'] = $ficha['id'];
                    $evento['nome'] = $ficha['alvo_nome'];
                    $evento['visto'] = isset($leituras[$id][$evento['id']]);
                    $historico[] = $evento;
                    if (! $evento['visto']) {
                        $comAviso = true;
                        $avisos[] = $evento;
                    }
                }
                foreach ($fontes[$id] as $chave) {
                    $item = $leitura['itens'][$chave] ?? [];
                    $suspensa = in_array(NomeFonte::de($chave), $linha['fontes_pausadas'], true);
                    [$selo, $cor] = $this->selo($chave, $item, $leitura, $suspensa, $hoje);
                    $itens[$chave] = [
                        'chave' => $chave, 'nome' => $this->mudancas->nome($chave),
                        'icone' => $this->icone($chave), 'selo' => $selo, 'cor' => $cor,
                        'resultado' => $item['resultado'] ?? ($execucao ? 'Sem Resultado' : 'Aguardando Verificação'),
                        'validade' => ($item['validade'] ?? null)?->format('d/m/Y'),
                        'protestos' => $item['protestos'] ?? [],
                    ];
                }
            }
            $pausa = $ficha['status'] === 'pausado';
            // Só a primeira verificação já na próxima varredura. A contratação antiga marca a
            // primeira para depois de um ciclo inteiro, e não fica "Verificando" por semanas.
            $primeiraPendente = $ultima === null && $proxima?->lte(now()->addDay())
                && ! $ficha['renovacao'] && $ficha['membros'] === null;
            $ficha['estado'] = match (true) {
                $pausa => 'pausa',
                $verificando => 'verificando',
                $comAviso || $ficha['aguardando_ciclo'] => 'alerta',
                $primeiraPendente => 'verificando',
                default => 'ativo',
            };
            $ficha['com_aviso'] = $comAviso || $ficha['aguardando_ciclo'];
            $ficha['tipo'] = match (true) {
                $ficha['membros'] !== null => 'users',
                Documento::ehCnpj($ficha['alvo_doc']) => 'empresa',
                Documento::ehCpf($ficha['alvo_doc']) => 'pessoa',
                default => 'identidade',
            };
            $ficha['documento'] = $ficha['alvo_doc'] ?? ($ficha['membros'] === 1 ? '1 participante' : $ficha['membros'].' participantes');
            $ficha['cadencia'] = $ficha['renovacao'] ? 'Por Validade' : $ficha['frequencia_label'];
            $ficha['proxima'] = $pausa ? 'Nenhuma' : ($proxima?->format('d/m/Y') ?? 'A Agendar');
            $ficha['mensal'] = $pausa ? 'Sem Custo' : Dinheiro::brl($ficha['custo_mes']);
            $ficha['verificada'] = $ultima?->executado_em?->copy()->timezone('America/Sao_Paulo')->format('d/m/Y');
            $ficha['falha'] = $ultima?->status === 'erro';
            $ficha['lote'] = $ultima?->consulta_lote_id;
            $ficha['historico'] = collect($historico)->sortByDesc('quando')->values();
            // Há ciclos anteriores à janela: o fim do Histórico avisa o recorte.
            $ficha['recortado'] = $recortado;
            $ficha['itens'] = $itens;

            return $ficha;
        })->sortBy([['com_aviso', 'desc'], ['status', 'asc']])->values();

        $ativas = $fichas->where('status', 'ativo');
        $mensal = round($ativas->sum('custo_mes'), 2);

        return [
            'fichas' => $fichas, 'avisos' => collect($avisos)->sortByDesc('quando')->values(),
            'ativas' => $ativas->count(), 'pausadas' => $fichas->count() - $ativas->count(),
            'comAviso' => $fichas->where('com_aviso', true)->count(),
            'proxima' => $agenda->min()?->format('d/m/Y'),
            'mensal' => $mensal, 'limite' => $limite, 'restante' => round($limite - $mensal, 2),
            'janela' => MudancasEstudio::janela(),
        ];
    }

    /**
     * As últimas mudanças que quem vê ainda não marcou como vistas, com as regras do painel. O Início
     * mostra estas; o painel, todas.
     *
     * @return list<array{id: string, nome: string, titulo: string, quando: string}>
     */
    public function naoVistas(int $conta, int $quantas): array
    {
        $modelos = MonitoramentoAssinatura::with([
            'participante:id,documento,razao_social,nome_fantasia', 'cliente:id,documento,razao_social,nome', 'grupo:id,nome', 'plano',
        ])->where('user_id', $conta)->whereIn('status', ['ativo', 'pausado'])->get();
        if ($modelos->isEmpty()) {
            return [];
        }
        [$leituras, $dados] = $this->dadosDosAvisos($conta, $modelos);
        $avisos = [];
        foreach ($modelos as $assinatura) {
            $alvo = $assinatura->alvo();
            $nome = $assinatura->grupo_id ? $assinatura->nomeDoAlvo()
                : (string) ($alvo?->razao_social ?? $alvo?->nome ?? $alvo?->nome_fantasia ?? 'Sem nome informado');
            foreach ($dados[$assinatura->id]['eventos'] ?? [] as $evento) {
                if (! isset($leituras[$assinatura->id][$evento['id']])) {
                    $avisos[] = ['id' => $evento['id'], 'nome' => $nome, 'titulo' => $evento['titulo'], 'em' => $evento['quando']];
                }
            }
        }
        $hoje = today('America/Sao_Paulo');

        return collect($avisos)->sortByDesc('em')->take($quantas)->map(function ($aviso) use ($hoje) {
            $dia = $aviso['em']?->copy()->timezone('America/Sao_Paulo');
            $aviso['quando'] = match (true) {
                $dia === null => '',
                $dia->isSameDay($hoje) => 'Hoje',
                $dia->isSameDay($hoje->copy()->subDay()) => 'Ontem',
                default => $dia->format('d/m'),
            };
            unset($aviso['em']);

            return $aviso;
        })->values()->all();
    }

    private function dadosDosAvisos(int $conta, Collection $modelos): array
    {
        $fontes = $modelos->mapWithKeys(fn ($a) => [$a->id => $this->fontes($a)])->all();
        $leituras = $this->leituras($fontes);
        $dados = $this->mudancas->carteira($conta, $fontes, app(RenovacaoCertidao::class)->daCarteira($conta, $modelos), $leituras);

        return [$leituras, $dados];
    }

    /**
     * Uma contagem por documento, seguindo os avisos e as leituras do painel. Pessoas pede a cada carga,
     * busca, filtro e página; a leitura da carteira inteira fica guardada por um minuto para quem vê,
     * e uma marca barata a refaz na hora quando muda uma assinatura, um ciclo ou uma certidão, ou um aviso é lido.
     */
    public function porDocumento(int $conta): array
    {
        $ator = $this->contexto->actor()->id;
        $marca = json_encode(DB::selectOne(<<<'SQL'
            select (select concat(count(*), '.', max(id), '.', max(updated_at)) from monitoramento_assinaturas where user_id = ?) assinaturas,
                (select concat(count(*), '.', max(id), '.', max(updated_at)) from monitoramento_consultas where user_id = ?) ciclos,
                (select concat(count(*), '.', max(id), '.', max(updated_at)) from certidoes where user_id = ?) certidoes,
                (select count(*) from monitoramento_leituras where user_id = ?) lidas
            SQL, [$conta, $conta, $conta, $ator]));
        $chave = "estudio:novidades:$conta:$ator";
        $guardado = Cache::get($chave);
        if (($guardado['marca'] ?? null) === $marca) {
            return $guardado['pessoas'];
        }
        $pessoas = $this->contarPorDocumento($conta);
        Cache::put($chave, ['marca' => $marca, 'pessoas' => $pessoas], 60);

        return $pessoas;
    }

    private function contarPorDocumento(int $conta): array
    {
        $assinaturas = MonitoramentoAssinatura::query()->with([
            'participante:id,documento', 'cliente:id,documento', 'plano',
        ])->where('user_id', $conta)->whereNull('grupo_id')
            ->whereIn('status', ['ativo', 'pausado'])->get();
        if ($assinaturas->isEmpty()) {
            return [];
        }

        [$leituras, $dados] = $this->dadosDosAvisos($conta, $assinaturas);
        $pessoas = [];
        foreach ($assinaturas as $assinatura) {
            $documento = Documento::normalizar($assinatura->alvo()?->documento);
            if ($documento === '') {
                continue;
            }
            $pessoas[$documento] ??= ['novidades' => 0, 'desde' => null];
            foreach ($dados[$assinatura->id]['eventos'] ?? [] as $evento) {
                if (! isset($leituras[$assinatura->id][$evento['id']])) {
                    $pessoas[$documento]['novidades']++;
                }
            }
            if ($assinatura->status === 'ativo' && $assinatura->created_at) {
                $desde = $assinatura->created_at->toDateString();
                $pessoas[$documento]['desde'] = min($desde, $pessoas[$documento]['desde'] ?? $desde);
            }
        }

        return $pessoas;
    }

    /** As leituras são de quem vê: um aviso visto por um usuário continua novo para os outros. */
    private function leituras(array $fontes): Collection
    {
        return DB::table('monitoramento_leituras')->where('user_id', $this->contexto->actor()->id)
            ->whereIntegerInRaw('assinatura_id', array_keys($fontes))
            ->get(['assinatura_id', 'mudanca', 'vencimento'])->groupBy('assinatura_id')
            ->map(fn ($grupo) => $grupo->keyBy('mudanca'));
    }

    /** Um plano pode ter vários atributos cadastrais fornecidos pela mesma consulta. */
    public function fontes(MonitoramentoAssinatura $assinatura): array
    {
        $fontes = $assinatura->usaAlaCarte() ? $assinatura->fontesSelecionadas()
            : ($assinatura->plano?->resolvedConsultasIncluidas() ?? []);
        $cadastro = $this->cadastro->fornece();

        return array_values(array_unique(array_map(fn ($chave) => in_array($chave, $cadastro, true)
            ? 'cadastro' : RenovacaoCertidao::chaveVendida($chave), $fontes)));
    }

    /** O selo descreve a última verificação, mesmo depois da leitura do aviso. */
    private function selo(string $chave, array $item, array $leitura, bool $suspensa, CarbonInterface $hoje): array
    {
        if ($suspensa) {
            return ['Fonte Pausada', 'sub'];
        }
        if (isset($item['validade'])) {
            $dias = (int) $hoje->diffInDays($item['validade'], false);
            if ($dias <= AvaliarMudancaSituacao::JANELA_VALIDADE_DIAS) {
                return match (true) {
                    $dias < 0 => ['Vencida', 'red'],
                    $dias === 0 => ['Vence Hoje', 'amber'],
                    $dias === 1 => ['Vence em 1 Dia', 'amber'],
                    default => ["Vence em {$dias} Dias", 'amber'],
                };
            }
        }
        if (in_array($chave, $leitura['mudaram'] ?? [], true)) {
            return ['Mudou', 'amber'];
        }
        if (isset($leitura['ultimo']) && ($item['ciclo'] ?? null) !== $leitura['ultimo']) {
            return ['Sem Resposta', 'sub'];
        }
        if (! $item) {
            return ['Pendente', 'sub'];
        }

        return ($item['comparado'] ?? false) ? ['Sem Mudança', 'sub'] : ['Primeira Leitura', 'sub'];
    }

    public function icone(string $chave): string
    {
        return match ($chave) {
            'cadastro', 'cadastro_pf', 'cadastro_quod' => 'identidade',
            'protestos', 'cenprot_sp_protestos', 'protestos_resumo' => 'registro',
            'cndt', 'ceat_trt' => 'processo',
            'crf_fgts', 'pgfn_devedores' => 'wallet',
            'cnd_estadual', 'cnd_municipal' => 'pin',
            'participacao_societaria' => 'users',
            default => str_starts_with($chave, 'cnd') || str_starts_with($chave, 'certidao') ? 'certificate' : 'doc',
        };
    }
}
