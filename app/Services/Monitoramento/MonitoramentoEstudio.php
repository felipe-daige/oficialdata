<?php

namespace App\Services\Monitoramento;

use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Services\Consultas\Fontes\CadastroFonte;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\Monitoramento\RenovacaoCertidao;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MonitoramentoEstudio
{
    public function __construct(private MudancasEstudio $mudancas, private CadastroFonte $cadastro) {}

    public function painel(int $conta, int $ator, Collection $modelos, Collection $fichas, array $certidoes, float $limite): array
    {
        $fontes = $modelos->mapWithKeys(fn ($a) => [$a->id => $this->fontes($a)])->all();
        $dados = $this->mudancas->carteira($conta, $fontes, $certidoes);
        $leituras = DB::table('monitoramento_leituras')->where('user_id', $ator)
            ->whereIntegerInRaw('assinatura_id', array_keys($fontes))
            ->get(['assinatura_id', 'mudanca'])->groupBy('assinatura_id')
            ->map(fn ($grupo) => $grupo->keyBy('mudanca'));
        // O ciclo em andamento ainda não tem executado_em. Preserve separadamente a última leitura.
        $estados = MonitoramentoConsulta::where('user_id', $conta)->whereIntegerInRaw('assinatura_id', array_keys($fontes))
            ->distinct('assinatura_id')->orderBy('assinatura_id')->orderByDesc('id')
            ->get(['assinatura_id', 'status'])->pluck('status', 'assinatura_id');

        $avisos = [];
        $fichas = $fichas->map(function ($ficha) use ($dados, $fontes, $estados, $leituras, &$avisos) {
            $historico = $itens = [];
            $verificando = $comAviso = false;
            foreach ($ficha['renovacoes'] ?? [$ficha] as $linha) {
                $id = $linha['id'];
                $leitura = $dados[$id] ?? [];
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
                    $itens[$chave] = [
                        'chave' => $chave, 'nome' => $this->mudancas->nome($chave),
                        'icone' => $this->icone($chave),
                    ];
                }
            }
            $pausa = $ficha['status'] === 'pausado';
            $ficha['estado'] = match (true) {
                $pausa => 'pausa',
                $verificando => 'verificando',
                $comAviso || $ficha['aguardando_ciclo'] => 'alerta',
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
            $ficha['proxima'] = $pausa ? 'Nenhuma' : ($ficha['proxima_em'] ?? 'A Agendar');
            $ficha['mensal'] = $pausa ? 'Sem Custo' : Dinheiro::brl($ficha['custo_mes']);
            $ficha['historico'] = collect($historico)->sortByDesc('quando')->values();
            $ficha['itens'] = $itens;

            return $ficha;
        })->sortBy([['com_aviso', 'desc'], ['status', 'asc']])->values();

        $ativas = $fichas->where('status', 'ativo');
        $proxima = $modelos->where('status', 'ativo')->min('proxima_execucao_em');
        $mensal = round($ativas->sum('custo_mes'), 2);

        return [
            'fichas' => $fichas, 'avisos' => collect($avisos)->sortByDesc('quando')->values(),
            'ativas' => $ativas->count(), 'pausadas' => $fichas->count() - $ativas->count(),
            'comAviso' => $fichas->where('com_aviso', true)->count(),
            'proxima' => $proxima?->format('d/m/Y'),
            'mensal' => $mensal, 'limite' => $limite, 'restante' => round($limite - $mensal, 2),
        ];
    }

    /** Um plano pode ter vários atributos cadastrais fornecidos pela mesma consulta. */
    private function fontes(MonitoramentoAssinatura $assinatura): array
    {
        $fontes = $assinatura->usaAlaCarte() ? $assinatura->fontesSelecionadas()
            : ($assinatura->plano?->resolvedConsultasIncluidas() ?? []);
        $cadastro = $this->cadastro->fornece();

        return array_values(array_unique(array_map(fn ($chave) => in_array($chave, $cadastro, true)
            ? 'cadastro' : RenovacaoCertidao::chaveVendida($chave), $fontes)));
    }

    private function icone(string $chave): string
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
