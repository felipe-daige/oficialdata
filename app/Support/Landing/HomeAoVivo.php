<?php

namespace App\Support\Landing;

use App\Models\IntegracaoStatus;
use App\Services\Consultas\StatusIntegracoesService;
use App\Support\Dinheiro;
use App\Support\Planos\MatrizPlanos;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Dados comerciais vivos; apenas os vereditos são roteiro fictício de demonstração. */
final class HomeAoVivo
{
    public static function dados(array $catalogo, Collection $planos): array
    {
        $porChave = array_column($catalogo, null, 'chave');
        $roteiro = [
            ['cadastro', 'Cadastro do CNPJ', 'Receita Federal', 'receita-federal.svg', 'ok', 'Ativa', 'Ltda. aberta em 2012, 2 sócios', 500],
            ['pgfn_devedores', 'Dívida ativa da União', 'PGFN', 'pgfn.png', 'pos', 'Consta na lista', '2 inscrições, R$ 47.210,55', 1100],
            ['cnd_federal', 'CND Federal', 'Receita Federal e PGFN', 'receita-federal.svg', 'pos', 'Certidão positiva', 'Débitos sem exigibilidade suspensa', 2500],
            ['cndt', 'CNDT', 'Tribunal Superior do Trabalho', 'tst.png', 'ok', 'Certidão negativa', 'Nenhum débito trabalhista registrado', 1500],
            ['crf_fgts', 'Regularidade do FGTS', 'Caixa', 'caixa.png', 'ok', 'Regular', 'Certificado de regularidade emitido', 1300],
            ['protestos', 'Protestos', 'Central Nacional de Protesto', 'cenprot.png', 'pos', '2 protestos', 'R$ 18.430,00 em 2 cartórios de SP', 2100],
            ['tjsp_esaj_primeiro_grau', 'Processos no 1º grau', 'TJSP', 'tjsp.png', 'info', '3 processos', 'Inclui 1 execução fiscal', 1800],
            ['certidao_tcu', 'Certidão consolidada', 'Tribunal de Contas da União', 'tcu.png', 'ok', 'Nada consta', 'Inidôneos e inabilitados', 900],
        ];
        $fontes = [];
        foreach ($roteiro as [$chave, $nome, $orgao, $logo, $tom, $resultado, $prova, $tempo]) {
            // Uma fonte retirada do catálogo deixa de ser anunciada, sem inventar preço zero.
            if (! isset($porChave[$chave])) {
                continue;
            }
            $fonte = $porChave[$chave];
            $preco = $fonte['preco'];
            $fontes[] = compact('chave', 'nome', 'orgao', 'tom', 'resultado', 'prova', 'tempo', 'preco') + [
                'logo' => asset('images/orgaos/'.$logo),
                'preco_label' => ($fonte['preco_a_partir_de'] ? 'a partir de ' : '').Dinheiro::brl($preco),
            ];
        }

        $status = null;
        try {
            $status = Cache::remember('landing_home_status_v1', 300, function (): array {
                $linhas = app(StatusIntegracoesService::class)->listar()
                    ->reject(fn ($linha) => (bool) $linha->catalogo_em_desenvolvimento);

                return [
                    'total' => $linhas->count(),
                    'operacionais' => $linhas->where('status', IntegracaoStatus::STATUS_OPERACIONAL)->count(),
                ];
            });
        } catch (Throwable $exception) {
            report($exception);
        }

        $colunas = MatrizPlanos::colunas($planos);
        $investigativos = MatrizPlanos::daCategoria($colunas, 'investigativo');

        return [
            'fontes' => $fontes,
            'total_label' => Dinheiro::brl(array_sum(array_column($fontes, 'preco'))),
            'status' => $status,
            'grupos' => collect($catalogo)->groupBy('grupo')->sortByDesc(fn ($itens) => $itens->count()),
            'catalogo' => array_map(fn ($f) => [
                'n' => $f['nome'], 'o' => $f['orgao_nome'], 'p' => $f['preco'],
                'a' => $f['preco_a_partir_de'], 'g' => $f['grupo'], 'd' => $f['documentos'],
            ], $catalogo),
            'planos' => MatrizPlanos::daCategoria($colunas, 'juridico'),
            'investigacao_desde' => $investigativos ? min(array_column($investigativos, 'preco_mes')) : null,
        ];
    }
}
