<?php

namespace App\Services\Relatorios;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\RelatorioPedido;
use App\Services\Patrimonio\PatrimonioService;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\PdfReport;
use Illuminate\Support\Facades\Storage;

class MontarRelatorioBens
{
    public function __construct(private PatrimonioService $patrimonio, private LeitorResultados $leitor, private TermometroBens $termometro, private LeituraRelatorio $leitura) {}

    public function gerar(RelatorioPedido $pedido): void
    {
        foreach ((array) $pedido->ufs as $uf) {
            app(RelatorioPedidoService::class)->estornarUf($pedido, $uf);
        }
        $dados = $this->dados($pedido);
        $bytes = PdfReport::render('reports.relatorio.bens', $dados)->output();
        $path = "arquivos/{$pedido->user_id}/relatorio-bens-{$pedido->id}.pdf";
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new \RuntimeException('Não foi possível arquivar o relatório de bens.');
        }
        $pedido->update(['status' => 'pronto', 'semaforo' => null, 'achados' => ['termometro' => $dados['termometro']],
            'leitura_ia' => $dados['leitura']['texto'], 'arquivo_path' => $path, 'hash_doc' => $dados['hashDoc'],
            'paginas' => preg_match_all('#/Type\s*/Page[^s]#', $bytes) ?: null, 'concluido_em' => now(), 'erro' => null]);
        app(ExecutarRelatorioBens::class)->reconciliarUfs($pedido);
    }

    public function dados(RelatorioPedido $pedido): array
    {
        $comp = (array) $pedido->composicao;
        $empresas = (array) ($comp['empresas'] ?? []);
        $idsEmpresas = array_column($empresas, 'lote');
        $idsAlvo = array_values(array_diff($pedido->todosLotes(), $idsEmpresas, $pedido->lotesDa('expansao')));
        $dadosAlvo = GerarRelatorioJob::dadosDosLotes(array_merge($pedido->lotesDa('identificacao'), $pedido->lotesDa('principal')));
        $oficiais = $this->bensDosLotes($idsAlvo, $pedido->documento);
        $base = (array) ($comp['base_propria'] ?? []);
        $vistos = [];
        foreach ($oficiais as &$bem) {
            $chave = BaseProprioBens::chave($bem);
            foreach ($base as $antigo) {
                if (BaseProprioBens::chave($antigo) === $chave) {
                    $bem['tambem_visto_em'] = $antigo['consultado_em'];
                    $vistos[$chave] = true;
                }
            }
        }
        unset($bem);
        $base = array_values(array_filter($base, fn ($b) => ! isset($vistos[BaseProprioBens::chave($b)])));
        $todosOficiais = $oficiais;
        foreach ($empresas as &$empresa) {
            $empresa['bens'] = $this->bensDosLotes([(int) $empresa['lote']], Documento::normalizar($empresa['cnpj'] ?? $empresa['documento']));
            $todosOficiais = array_merge($todosOficiais, $empresa['bens']);
            $respostaEmpresa = GerarRelatorioJob::dadosDosLotes([(int) $empresa['lote']]);
            $empresa['fontes'] = [];
            foreach ((array) config('relatorios.bens.fontes_empresas', []) as $chave) {
                $empresa['fontes'][] = ['fonte' => NomeFonte::de($chave), 'situacao' => $this->leitor->situacao($respostaEmpresa, $chave)];
            }
        }
        unset($empresa);
        $fontes = [];
        $completo = true;
        foreach (ConsultaLote::whereIn('id', array_merge($pedido->lotesDa('principal'), $pedido->lotesDa('identificacao')))->get() as $lote) {
            $dados = GerarRelatorioJob::dadosDosLotes([$lote->id]);
            foreach ((array) $lote->fontes_selecionadas as $chave) {
                $situacao = $this->leitor->situacao($dados, $chave);
                $uf = array_search($lote->id, (array) ($comp['lotes_ufs'] ?? []), true);
                $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => $uf ?: null,
                    'situacao' => $situacao, 'texto' => $this->leitor->statusTexto($dados, $chave),
                    'em' => $this->leitor->metaDe($dados, $chave)['em'] ?? null];
                if (in_array($chave, ['pesquisa_previa_bens', 'spu_dados_imoveis', 'spu_certidao_imoveis', 'sigef_parcelas', 'inpi_marcas_titular', 'bcb_valores_receber'], true)
                    && ! in_array($situacao, [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA], true)) {
                    $completo = false;
                }
            }
            foreach ((array) ($dados['_fontes_excluidas'] ?? []) as $chave => $motivo) {
                $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => is_array($motivo) ? ($motivo['motivo'] ?? 'Não consultada') : (string) $motivo];
                $completo = false;
            }
        }
        $naoConsultadas = (array) ($comp['nao_consultadas'] ?? []);
        foreach ((array) ($comp['indisponiveis'] ?? []) as $chave) {
            $naoConsultadas[$chave] = 'Fonte indisponível no momento do pedido.';
        }
        foreach ($naoConsultadas as $chave => $motivo) {
            $fontes[] = ['fonte' => NomeFonte::de($chave), 'chave' => $chave, 'uf' => null, 'situacao' => 'nao_consultada', 'texto' => $motivo];
        }
        foreach (['paginacao_alvo', 'paginacao_empresas'] as $grupo) {
            foreach ((array) ($comp[$grupo] ?? []) as $paginacao) {
                if (($paginacao['restantes'] ?? 0) > 0) {
                    $completo = false;
                }
            }
        }
        foreach (\App\Models\ConsultaResultado::whereIn('consulta_lote_id', $pedido->lotesDa('principal'))->get() as $resultado) {
            foreach (['sigef_parcelas', 'inpi_marcas_titular'] as $chave) {
                $bloco = (array) data_get($resultado->resultado_dados, $chave, []);
                if (! empty($bloco['truncado']) || ! empty($bloco['tem_mais'])) {
                    $completo = false;
                }
            }
        }
        if ($naoConsultadas !== []) {
            $completo = false;
        }
        $jucesp = (array) data_get($dadosAlvo, 'jucesp_nire_socio.empresas', []);
        $indiciosEmpresas = array_merge($empresas, array_values(array_filter((array) data_get($dadosAlvo, 'participacao_societaria.participacoes', []), fn ($e) => in_array(mb_strtoupper((string) ($e['situacao_cadastral'] ?? '')), ['ATIVA', '2', '02'], true))));
        foreach ($jucesp as $empresa) {
            if (mb_strtoupper((string) ($empresa['situacao_cadastral'] ?? $empresa['situacao'] ?? '')) === 'ATIVA') {
                $indiciosEmpresas[] = ['jucesp_ativa' => true];
            }
        }
        $termometro = $this->termometro->avaliar($todosOficiais, $base, $indiciosEmpresas, $completo);
        $nome = $pedido->dados_identificacao['nome'] ?? $pedido->nome_informado ?? 'Alvo';
        $fatos = ['tipo' => 'bens', 'alvo' => ['nome' => $nome], 'termometro' => $termometro,
            'fontes' => $fontes, 'ufs' => $pedido->ufs, 'base_propria' => count($base)];

        return ['pedido' => $pedido, 'nome' => $nome, 'documento' => Documento::formatar($pedido->documento),
            'termometro' => $termometro, 'bens' => $oficiais, 'basePropria' => $base, 'empresas' => $empresas,
            'fontes' => $fontes, 'identificacao' => (array) $pedido->dados_identificacao,
            'jucesp' => $jucesp,
            'vinculos' => (array) data_get($dadosAlvo, 'participacao_societaria.participacoes', []),
            'pgfn' => $this->leitor->bloco($dadosAlvo, 'pgfn_devedores') ?? [],
            'leitura' => $this->leitura->escrever($fatos),
            'hashDoc' => PdfReport::hashDocumento('relatorio', $pedido->id, $pedido->documento),
            'emitidoEm' => \App\Support\HoraBr::agora(), 'marcaDagua' => false,
            'avisoBasePropria' => BaseProprioBens::AVISO];
    }

    private function bensDosLotes(array $ids, string $documento): array
    {
        $bens = [];
        foreach (ConsultaResultado::whereIn('consulta_lote_id', $ids)->orderBy('id')->get() as $r) {
            foreach ($this->patrimonio->extrair((array) $r->resultado_dados, $documento) as $bem) {
                if (! in_array($bem['tipo'], ['imovel_matriculado', 'imovel_uniao', 'imovel_rural', 'marca', 'credito'], true)) {
                    continue;
                }
                $bem['origem'] = $bem['fonte'] === 'pesquisa_previa_bens' ? 'Registro de imóveis (pesquisa)' : 'Fonte oficial';
                $bem['consultado_em'] = $r->consultado_em?->toIso8601String();
                $bem['cartorio'] = data_get($bem, 'detalhes.cartorio');
                $bem['matricula'] = data_get($bem, 'detalhes.matricula');
                $chave = BaseProprioBens::chave($bem);
                $bens[$chave] = isset($bens[$chave]) ? array_replace_recursive($bens[$chave], $bem) : $bem;
            }
        }

        return array_values($bens);
    }
}
