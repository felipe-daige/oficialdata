<?php

namespace App\Services\Monitoramento;

use App\Actions\Monitoramento\AvaliarMudancaSituacao;
use App\Models\Alerta;
use App\Models\Certidao;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Services\AlertaCentralService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Relatorios\ChavesVigia;
use App\Services\Relatorios\LeitorResultados;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Monitoramento\RenovacaoCertidao;
use App\Support\NomeFonte;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Lê os ciclos já concluídos. O Estúdio nunca dispara uma consulta para montar a carteira. */
class MudancasEstudio
{
    public const SEM_DATA = 'Data Não Informada pela Fonte';

    public function __construct(
        private ChavesVigia $vigia,
        private LeitorResultados $leitor,
    ) {}

    /** Dias de ciclos que o painel lê ({@see config/monitoramento.php}). */
    public static function janela(): int
    {
        return (int) config('monitoramento.estudio.janela_dias');
    }

    public function carteira(int $conta, array $fontes, array $certidoes, Collection $leituras): array
    {
        if (! $fontes) {
            return [];
        }

        $ids = array_keys($fontes);
        $desde = now()->subDays(self::janela());
        $sucesso = fn () => MonitoramentoConsulta::where('user_id', $conta)
            ->whereIntegerInRaw('assinatura_id', $ids)->where('status', 'sucesso');
        // Antes da janela entra só o último ciclo de cada assinatura. Ele é a base da comparação
        // e mantém a última leitura de uma fonte parada, mas não volta ao histórico.
        $bases = $sucesso()->where('executado_em', '<', $desde)->distinct('assinatura_id')
            ->orderBy('assinatura_id')->orderByDesc('executado_em')->orderByDesc('id')->pluck('id', 'assinatura_id')->all();
        $alertas = Alerta::doUsuario($conta)
            ->where('categoria', 'monitoramento')
            ->whereIn('detalhes->monitoramento_consulta_id', $sucesso()->where('executado_em', '>=', $desde)->selectRaw('id::text'))
            ->get(['tipo', 'titulo', 'hash', 'detalhes', 'created_at'])
            ->groupBy('detalhes.monitoramento_consulta_id');

        // FinalizarCicloMonitoramento guarda uma cópia do resultado no ciclo. Para ciclos antigos
        // sem cópia, use apenas o lote da mesma conta e o alvo que efetivamente foi monitorado.
        $ciclos = MonitoramentoConsulta::from('monitoramento_consultas as m')
            ->where('m.user_id', $conta)->whereIntegerInRaw('m.assinatura_id', $ids)
            ->where('m.status', 'sucesso')
            ->where(fn ($q) => $q->where('m.executado_em', '>=', $desde)->orWhereIntegerInRaw('m.id', $bases))
            ->select(['m.id', 'm.user_id', 'm.assinatura_id', 'm.cliente_id', 'm.participante_id', 'm.pessoa_id',
                'm.executado_em', 'm.proxima_validade', 'm.situacao_geral'])
            ->selectRaw('COALESCE(m.resultado::jsonb, (
                SELECT r.resultado_dados::jsonb FROM consulta_resultados r
                JOIN consulta_lotes l ON l.id = r.consulta_lote_id AND l.user_id = m.user_id
                WHERE r.consulta_lote_id = m.consulta_lote_id AND
                    CASE WHEN m.pessoa_id IS NOT NULL AND r.pessoa_id IS NOT NULL THEN r.pessoa_id = m.pessoa_id
                         WHEN m.cliente_id IS NOT NULL THEN r.cliente_id = m.cliente_id
                         WHEN m.participante_id IS NOT NULL THEN r.participante_id = m.participante_id
                         ELSE m.pessoa_id IS NULL END
                ORDER BY r.id LIMIT 1
            )) AS resultado')
            ->lazyById(100, 'm.id', 'id');

        $carteira = $anteriores = [];
        foreach ($ciclos as $ciclo) {
            $id = $ciclo->assinatura_id;
            $dados = $ciclo->resultado ?? [];
            $titulos = $this->titulos($dados);
            $eventos = ($bases[$id] ?? null) === $ciclo->id ? []
                : $this->doCiclo($ciclo, $alertas->get($ciclo->id, collect()), $dados, $anteriores[$id] ?? null, $titulos);
            $carteira[$id]['recortado'] = isset($bases[$id]);
            $carteira[$id]['eventos'] ??= [];
            $carteira[$id]['eventos'] += $eventos;
            $carteira[$id]['mudaram'] = array_column($eventos, 'chave');
            $carteira[$id]['ultimo'] = $ciclo->id;
            if ($titulos !== null) {
                $anteriores[$id] = $titulos;
            }

            $itens = [];
            foreach ($fontes[$id] as $chave) {
                $bloco = $this->leitor->bloco($dados, $chave);
                if (! $bloco || ! $this->respondeu($bloco)) {
                    continue;
                }
                $itens[$chave] = $this->item($chave, $bloco, $ciclo);
            }
            if ($ciclo->proxima_validade && ! $this->temValidade($itens)) {
                $chaves = array_filter($fontes[$id], self::certidao(...));
                $chave = count($chaves) === 1 ? reset($chaves) : 'certidao';
                $itens[$chave]['validade'] = $ciclo->proxima_validade;
                $itens[$chave]['quando'] = $ciclo->executado_em;
                $itens[$chave]['ciclo'] = $ciclo->id;
            }
            foreach ($itens as $chave => $item) {
                $this->registrarItem($carteira[$id], $chave, $item);
            }
        }

        $hoje = today('America/Sao_Paulo')->shiftTimezone('UTC');
        // A certidão usada para ligar a renovação pode anteceder o primeiro ciclo.
        foreach ($certidoes as $id => $certidao) {
            $carteira[$id] ??= [];
            $chave = RenovacaoCertidao::chaveVendida($certidao->tipo);
            $this->registrarItem($carteira[$id], $chave, $this->itemRenovacao($certidao));
        }
        foreach ($leituras as $id => $grupo) {
            foreach ($grupo as $leitura) {
                if (! $leitura->vencimento || isset($carteira[$id]['eventos'][$leitura->mudanca])) {
                    continue;
                }
                $item = json_decode($leitura->vencimento, true, flags: JSON_THROW_ON_ERROR);
                $item['validade'] = $this->data($item['validade']);
                $item['quando'] = $item['quando'] ? CarbonImmutable::parse($item['quando']) : null;
                $aviso = $this->vencimento($item['chave'], $item, $hoje);
                if ($aviso && $aviso['id'] === $leitura->mudanca) {
                    $carteira[$id]['eventos'][$aviso['id']] = $aviso;
                }
            }
        }
        foreach ($carteira as $id => $linha) {
            foreach ($linha['itens'] ?? [] as $chave => $item) {
                $aviso = $this->vencimento($chave, $item, $hoje);
                if ($aviso) {
                    $carteira[$id]['eventos'][$aviso['id']] = $aviso;
                }
            }
        }

        return $carteira;
    }

    private function itemRenovacao(Certidao $certidao): array
    {
        return [
            'validade' => $certidao->valida_ate,
            'resultado' => $certidao->status,
            'quando' => $certidao->updated_at,
        ];
    }

    /** A renovação sobrescreve a certidão em mãos. Guarde só a ocorrência lida, sem documento ou PDF. */
    public function vencimentoLido(MonitoramentoAssinatura $assinatura, string $mudanca): ?string
    {
        if (! $assinatura->ehRenovacao()) {
            return null;
        }
        $certidao = app(RenovacaoCertidao::class)->certidaoDa($assinatura);
        if (! $certidao) {
            return null;
        }
        $chave = RenovacaoCertidao::chaveVendida($certidao->tipo);
        $item = $this->itemRenovacao($certidao);
        $aviso = $this->vencimento($chave, $item, today('America/Sao_Paulo')->shiftTimezone('UTC'));
        if (($aviso['id'] ?? null) !== $mudanca) {
            return null;
        }

        $item['validade'] = $item['validade']->toDateString();

        return json_encode(['chave' => $chave] + $item, JSON_THROW_ON_ERROR);
    }

    /** Uma renovação não apaga a ocorrência anterior nem cria aviso de um prazo substituído a tempo. */
    private function registrarItem(array &$linha, string $chave, array $item): void
    {
        $anterior = $linha['itens'][$chave] ?? null;
        if (isset($item['ciclo'])) {
            $item['comparado'] = $anterior !== null;
        } elseif ($anterior) {
            $item += $anterior;
        }
        if (isset($anterior['validade'])) {
            if (isset($item['validade']) && $anterior['validade']->isSameDay($item['validade'])) {
                $item['encontrado'] = $anterior['encontrado'] ?? $anterior['quando'];
            } elseif ($item['quando']) {
                $dia = $item['quando']->copy()->timezone('America/Sao_Paulo')->startOfDay()->shiftTimezone('UTC');
                $aviso = $this->vencimento($chave, $anterior, $dia);
                if ($aviso) {
                    $linha['eventos'][$aviso['id']] = $aviso;
                }
            }
        }
        $linha['itens'][$chave] = $item;
    }

    /** null indica que a fonte não respondeu. Uma lista vazia é uma leitura válida, sem títulos. */
    private function titulos(array $dados): ?array
    {
        $bloco = $dados['protestos'] ?? null;
        if (! is_array($bloco) || ! $this->respondeu($bloco)) {
            return null;
        }
        $situacao = $this->leitor->situacao($dados, 'protestos');
        if (! in_array($situacao, [LeitorResultados::POSITIVA, LeitorResultados::NEGATIVA], true)) {
            return null;
        }
        foreach ((array) ($bloco['registros'] ?? []) as $i => $titulo) {
            if (is_array($titulo)) {
                $dados['protestos']['registros'][$i]['data_protesto'] = $this->data($titulo['data_protesto'] ?? null)?->format('d/m/Y');
                $dados['protestos']['registros'][$i]['valor_protestado'] = $this->valor($titulo['valor_protestado'] ?? null);
            }
        }

        $titulos = $this->vigia->protestos($dados)['chaves'];
        if (! $titulos && $situacao === LeitorResultados::POSITIVA) {
            // Uma resposta antiga pode trazer só o veredito. Nem a data do ciclo nem um total
            // de vários títulos substituem os dados individuais que faltaram.
            $titulos['sem-titulo'] = ['data' => null, 'valor' => null, 'quantidade' => 1];
        }

        return $titulos;
    }

    private function respondeu(array $bloco): bool
    {
        return in_array($bloco['status_consulta'] ?? 'SUCESSO', ['SUCESSO', 'NAO_ENCONTRADO'], true);
    }

    private static function certidao(string $chave): bool
    {
        return (bool) preg_match('/^(cnd|certidao|crf_fgts)/', $chave);
    }

    private function temValidade(array $itens): bool
    {
        return collect($itens)->contains(fn ($item) => isset($item['validade']));
    }

    private function item(string $chave, array $bloco, MonitoramentoConsulta $ciclo): array
    {
        $status = $chave === 'cadastro' ? ($bloco['situacao_cadastral'] ?? null) : ($bloco['status'] ?? null);
        $quantidade = $bloco[ResultadoDetalhePresenter::campoContagem($chave) ?? 'total_registros'] ?? null;
        $resultado = is_string($status) ? trim($status) : '';
        if ($resultado === '' && is_numeric($quantidade)) {
            $resultado = $quantidade.((int) $quantidade === 1 ? ' Registro' : ' Registros');
        }
        $item = [
            'ciclo' => $ciclo->id, 'quando' => $ciclo->executado_em,
            'resultado' => $resultado ?: 'Consulta Concluída',
            'validade' => self::certidao($chave) ? $this->data($bloco['data_validade'] ?? null) : null,
        ];
        if ($chave === 'protestos') {
            $registros = array_filter((array) ($bloco['registros'] ?? []), 'is_array');
            if ($registros || $this->leitor->situacao(['protestos' => $bloco], 'protestos') === LeitorResultados::POSITIVA) {
                $item['protestos'] = array_map($this->protesto(...), array_values($registros) ?: [[]]);
            }
        }

        return $item;
    }

    private function data(mixed $valor): ?CarbonInterface
    {
        $data = is_string($valor) ? DataBr::formatar($valor) : null;
        if (! preg_match('#^(\d{2})/(\d{2})/(\d{4})$#D', $data ?? '', $m) || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return DataBr::parse($data);
    }

    private function valor(mixed $valor): ?float
    {
        if (is_string($valor) && preg_match('/^(?:R\$\s*)?[\d.]+,\d\d$/uD', $valor)) {
            return Dinheiro::deBrl($valor);
        }

        return is_numeric($valor) ? (float) $valor : null;
    }

    private function protesto(array $titulo): array
    {
        $valor = $this->valor($titulo['valor_protestado'] ?? null);

        return [
            'Data do Protesto' => $this->data($titulo['data_protesto'] ?? null)?->format('d/m/Y') ?? self::SEM_DATA,
            'Valor' => $valor !== null ? Dinheiro::brl($valor) : 'Não Informado',
        ];
    }

    /** A Central pode emitir um resumo e um alerta por fonte para a mesma ocorrência. */
    private function doCiclo(MonitoramentoConsulta $ciclo, Collection $alertas, array $dados, ?array $anteriores, ?array $novos): array
    {
        $eventos = [];
        $porFonte = $alertas->whereIn('tipo', ['monitoramento_fonte_piorou', 'monitoramento_fonte_melhorou', 'monitoramento_contagem_mudou']);
        $protestoAvisado = false;
        foreach ($porFonte as $alerta) {
            $chave = $this->fonteDoAlerta($alerta, $ciclo, $dados);
            $bloco = $this->leitor->bloco($dados, $chave) ?? [];
            if ($chave === 'protestos' && $alerta->tipo === 'monitoramento_fonte_piorou' && $this->leitor->situacao($dados, $chave) === LeitorResultados::POSITIVA) {
                $protestoAvisado = true;

                continue;
            }
            $certidao = self::certidao($chave);
            $campos = $certidao ? [
                'Situação' => $bloco['status'] ?? 'Não Informada',
                'Validade' => $this->data($bloco['data_validade'] ?? null)?->format('d/m/Y') ?? 'Não Informada',
            ] : [
                'Fonte' => $this->nome($chave),
                'Mudança' => explode(': ', $alerta->titulo, 2)[1] ?? $alerta->titulo,
            ];
            $eventos[$alerta->hash] = [
                'id' => $alerta->hash, 'ciclo' => $ciclo->id, 'chave' => $chave,
                'titulo' => $this->nome($chave).' Mudou', 'quando' => $ciclo->executado_em ?? $alerta->created_at,
                'cor' => match ($alerta->tipo) {
                    'monitoramento_fonte_piorou' => 'red', 'monitoramento_fonte_melhorou' => 'green', default => 'sub',
                },
                'icone' => $certidao ? 'certificate' : 'bell', 'campos' => $campos,
                'acao' => $certidao ? 'Ver Certidão' : 'Ver Detalhes',
            ];
        }
        // O veredito pode continuar positivo e entrar um título novo. Compare os próprios
        // títulos, preservando a multiplicidade e sem tratar falha ou linha de base como novidade.
        if ($novos !== null && ($anteriores !== null || $protestoAvisado)) {
            foreach ($novos as $chave => $titulo) {
                for ($n = $anteriores[$chave]['quantidade'] ?? 0; $n < $titulo['quantidade']; $n++) {
                    $id = hash('sha256', "protestos:{$ciclo->id}:{$chave}:{$n}");
                    $eventos[$id] = [
                        'id' => $id, 'ciclo' => $ciclo->id, 'chave' => 'protestos',
                        'titulo' => 'Protesto Novo', 'quando' => $ciclo->executado_em,
                        'cor' => 'red', 'icone' => 'registro', 'acao' => 'Ver Protesto',
                        'campos' => $this->protesto(['data_protesto' => $titulo['data'], 'valor_protestado' => $titulo['valor']]),
                    ];
                }
            }
        }
        if (! $eventos && ($resumo = $alertas->whereIn('tipo', ['monitoramento_situacao_piorou', 'monitoramento_situacao_melhorou', 'monitoramento_pendencias_surgiram'])->first())) {
            $eventos[$resumo->hash] = [
                'id' => $resumo->hash, 'ciclo' => $ciclo->id, 'chave' => 'cadastro',
                'titulo' => 'Situação Alterada', 'quando' => $ciclo->executado_em ?? $resumo->created_at,
                'cor' => $resumo->tipo === 'monitoramento_situacao_melhorou' ? 'green' : 'amber',
                'icone' => 'bell', 'acao' => 'Ver Detalhes',
                'campos' => [
                    'Situação' => match ($ciclo->situacao_geral) {
                        'regular' => 'Regular', 'atencao' => 'Atenção', 'irregular' => 'Irregular', default => 'Não Informada',
                    },
                    'Mudança' => match ($resumo->tipo) {
                        'monitoramento_situacao_piorou' => 'Situação Piorou',
                        'monitoramento_situacao_melhorou' => 'Situação Melhorou',
                        default => 'Novas Pendências',
                    },
                ],
            ];
        }

        return $eventos;
    }

    private function fonteDoAlerta(Alerta $alerta, MonitoramentoConsulta $ciclo, array $dados): string
    {
        $prefixo = $alerta->tipo === 'monitoramento_contagem_mudou' ? 'contagem:' : 'fonte:';
        $chaves = ['cadastro' => true];
        foreach ($dados as $chave => $bloco) {
            if (is_array($bloco)) {
                $chaves[$chave] = $chaves[RenovacaoCertidao::chaveVendida($chave)] = true;
            }
        }
        foreach (array_keys($chaves) as $chave) {
            if ($alerta->hash === AlertaCentralService::hashMonitoramento([
                'user_id' => $ciclo->user_id, 'tipo' => $alerta->tipo,
                'cliente_id' => $ciclo->cliente_id, 'participante_id' => $ciclo->participante_id,
                'monitoramento_consulta_id' => $ciclo->id, 'dedup_extra' => $prefixo.$chave,
            ])) {
                return RenovacaoCertidao::chaveVendida($chave);
            }
        }

        return 'consulta';
    }

    private function vencimento(string $chave, array $item, CarbonInterface $hoje): ?array
    {
        $validade = $item['validade'] ?? null;
        if (! $validade || $validade->gt($hoje->copy()->addDays(AvaliarMudancaSituacao::JANELA_VALIDADE_DIAS))) {
            return null;
        }
        $data = $validade->format('d/m/Y');

        return [
            'id' => hash('sha256', "validade:{$chave}:{$data}"), 'chave' => $chave, 'ciclo' => $item['ciclo'] ?? null,
            'titulo' => $this->nome($chave).($validade->lt($hoje) ? ' Vencida' : ' Vencendo'),
            'quando' => $item['encontrado'] ?? $item['quando'] ?? null, 'cor' => $validade->lt($hoje) ? 'red' : 'amber',
            'icone' => 'certificate', 'acao' => 'Ver Certidão',
            'campos' => ['Situação' => $item['resultado'] ?? 'Não Informada', 'Validade' => $data],
        ];
    }

    public function nome(string $chave): string
    {
        return match ($chave) {
            'cndt' => 'Certidão Trabalhista',
            'crf_fgts' => 'Certificado do FGTS',
            'cnd_federal' => 'Certidão Federal',
            'cnd_estadual' => 'Certidão Estadual',
            'cnd_municipal' => 'Certidão Municipal',
            'cadastro' => 'Cadastro da Receita Federal',
            'protestos' => 'Protestos',
            default => str_replace([" \u{00B7} ", " \u{2014} ", " \u{2022} "], ', ', NomeFonte::de($chave)),
        };
    }
}
