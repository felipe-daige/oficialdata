<?php

namespace App\Services\Comercial;

use App\Models\SubscriptionPlan;
use App\Services\Api\GuiaApisPdf;
use App\Support\HoraBr;
use App\Support\PdfReport;
use App\Support\Planos\MatrizPlanos;

/**
 * Proposta comercial OficialData: o PDF CANÔNICO de venda (Felipe, 28/11/2026). Parte 1 é a proposta
 * (plataforma, planos jurídicos e Empresarial, investigação, relatórios, equipe); Parte 2 é o Guia
 * das APIs inteiro ({@see GuiaApisPdf}). Substituiu o portfólio comercial, que tinha ainda a API,
 * o cartório e o inventário de fontes: a API e o cartório estão no guia, e a lista de fontes da tela
 * é o Catálogo de consultas.
 *
 * Duas edições do mesmo documento: a geral e a do Brasil Salomão, que soma o resumo da economia e as
 * condições exclusivas da parceria. A cópia sem preço é só o guia (`api:guia-pdf --sem-precos`): a
 * proposta, com planos, não existe sem preço.
 *
 * 🔴 Nenhum número na view: planos de `MatrizPlanos` (vitrine `SubscriptionPlan::CODIGOS_VITRINE`),
 * ofertas de `config/ofertas.php`, relatórios de `config/relatorios.php`, API do guia.
 *
 * Gerado por `php artisan comercial:proposta-pdf [--brasil-salomao]` e pela tela de materiais.
 */
final class PropostaComercialPdf
{
    /** Seções do sumário, na ordem do documento: âncora da view => rótulo. */
    public const SUMARIO = [
        'parceria-resumo' => 'Brasil Salomão: sua economia e as vantagens da parceria',
        'visao' => 'Uma plataforma, três formas de trabalhar',
        'juridicos' => 'Planos jurídicos',
        'empresarial' => 'Empresarial',
        'comparativo' => 'Compare os limites',
        'investigativos' => 'Planos de investigação',
        'investigacao-condicoes' => 'Condições da investigação',
        'relatorios' => 'Relatórios',
        'armazenamento' => 'Usuários e armazenamento',
        'parceria' => 'Brasil Salomão: condições exclusivas',
        'guia' => 'Consultas oficiais no seu sistema e de onde vêm os dados',
        'guia-volume' => 'Desconto por volume: preço por uso',
        'guia-catalogo' => 'Todas as consultas, por área e por órgão',
        'guia-imoveis' => 'Registro de imóveis em detalhe',
        'guia-cobertura' => 'Cobertura de cartório por estado',
        'guia-integrar' => 'Como integrar',
        'guia-cobranca' => 'Quando cobra e quando não cobra',
        'guia-faq' => 'Perguntas frequentes e contato',
    ];

    /** As âncoras da Parte 2; o resto é Parte 1. */
    public const PARTE_2 = 'guia';

    public function __construct(private readonly GuiaApisPdf $guia) {}

    /** Nome do arquivo do dia, o mesmo no comando e na tela de materiais. */
    public static function arquivo(bool $brasilSalomao = false): string
    {
        return 'Proposta-Comercial-OficialData-'.($brasilSalomao ? 'Brasil-Salomao-' : '').HoraBr::agora('Y-m-d').'.pdf';
    }

    /** @return array<string, mixed> */
    public function dados(bool $brasilSalomao = false): array
    {
        // O guia vence nas chaves em comum (hoje, base, e-mail, limites): é a mesma fonte do PDF dele.
        return $this->guia->dados(true) + $this->planos($brasilSalomao);
    }

    /**
     * Duas passadas: a primeira descobre em que página cada seção caiu; a segunda escreve o sumário
     * com esses números. Se o sumário mudar a paginação, recusa (o número publicado estaria errado).
     */
    public function render(bool $brasilSalomao = false): string
    {
        $dados = $this->dados($brasilSalomao);

        $paginas = [];
        $primeiro = PdfReport::render('reports.proposta-comercial', $dados);
        $primeiro->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function ($frame, $canvas) use (&$paginas): void {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && ($id = $node->getAttribute('id')) !== '' && isset(self::SUMARIO[$id])) {
                    $paginas[$id] ??= $canvas->get_page_number();
                }
            },
        ]]);
        $primeiro->render();
        $total = $primeiro->getDomPDF()->getCanvas()->get_page_count();
        unset($primeiro);

        $pdf = PdfReport::render('reports.proposta-comercial', $dados + ['paginas' => $paginas]);
        $pdf->render();
        if ($pdf->getDomPDF()->getCanvas()->get_page_count() !== $total) {
            throw new \RuntimeException('O sumário alterou a paginação; ajustar o espaçamento dele antes de publicar o PDF.');
        }
        $pdf->getDomPDF()->getCanvas()->page_script(function ($numero, $total, $canvas): void {
            $canvas->add_named_dest('pagina-'.$numero);
        });

        return $pdf->output();
    }

    /**
     * Planos da vitrine (jurídicos e de investigação), as ofertas de topo, relatórios e limites de
     * equipe. O Integrador fica de fora daqui: o caminho dele é a Parte 2, o Guia das APIs.
     *
     * @return array<string, mixed>
     */
    private function planos(bool $brasilSalomao): array
    {
        $dados = ['juridicos' => [], 'investigativos' => []];
        foreach (MatrizPlanos::colunas(SubscriptionPlan::allActive()) as $codigo => $coluna) {
            if (! in_array($codigo, SubscriptionPlan::CODIGOS_VITRINE, true)) {
                continue;
            }
            $plano = $coluna['plano'];
            if ($plano->categoria() === SubscriptionPlan::CATEGORIA_INTEGRADOR) {
                continue;
            }
            $categoria = $plano->categoria() === SubscriptionPlan::CATEGORIA_INVESTIGATIVO ? 'investigativos' : 'juridicos';
            $dados[$categoria][] = [
                'codigo' => $codigo, 'nome' => $plano->nome,
                'mensal' => $plano->preco_mensal_centavos / 100,
                'anual' => $plano->preco_anual_centavos / 100,
                'caps' => $plano->capabilities,
                'assentos' => $coluna['valores']['assentos'],
                'armazenamento' => $coluna['valores']['armazenamento'],
            ];
        }
        $dados['empresarial'] = (array) config('ofertas.empresarial');
        $dados['relatorios'] = [
            ['nome' => 'Pessoa ou empresa, Essencial', 'preco' => config('relatorios.precos.essencial'), 'texto' => 'Cadastros, certidões e apontamentos da pessoa ou empresa.'],
            ['nome' => 'Pessoa ou empresa, Completo', 'preco' => config('relatorios.precos.completo'), 'texto' => 'Análise ampliada, com identificação e crédito conforme as bases disponíveis.'],
            ['nome' => 'Busca de bens', 'preco' => config('relatorios.bens.precos.base'), 'texto' => 'Patrimônio rastreável e empresas vinculadas; cartórios à parte.'],
            ['nome' => 'Compra de imóvel', 'preco' => config('relatorios.imovel.precos.base'), 'texto' => 'Imóvel e partes da negociação, conforme orçamento e cobertura.'],
            ['nome' => 'Inquilino, pessoa física', 'preco' => config('relatorios.inquilino.precos.PF'), 'texto' => 'Cadastro, crédito e apontamentos para a locação.'],
            ['nome' => 'Inquilino, pessoa jurídica', 'preco' => config('relatorios.inquilino.precos.PJ'), 'texto' => 'Análise da empresa para apoiar a locação.'],
        ];
        $dados['limitesArquivos'] = array_map(fn ($plano) => [
            'nome' => $plano['nome'], 'usuarios' => $plano['assentos'], 'arquivos' => $plano['armazenamento'],
        ], array_merge($dados['juridicos'], $dados['investigativos']));
        // Condição comercial informada pelo responsável em 15/10/2026 para o material.
        $dados['limitesArquivos'][] = ['nome' => 'Empresarial', 'usuarios' => 'Ilimitados', 'arquivos' => 'Ilimitado'];
        $dados['comBrasilSalomao'] = $brasilSalomao;

        if ($brasilSalomao) {
            // 09/12/2026 (Felipe): o Parceiro é o Comercial da cota diária com o desconto da parceria.
            // As condições saem do plano, como no acordo (`AcordoComercial::condicoesDaOferta`); o
            // "Escritório Especial" (150 por mês) saiu, porque ficou abaixo do próprio Escritório.
            $oferta = (array) config('ofertas.parceiro_brasil_salomao');
            $comercial = collect($dados['juridicos'])->firstWhere('codigo', $oferta['plano']);
            $caps = (array) $comercial['caps'];
            $dados['comercial'] = $comercial;
            $dados['parceiro'] = [
                'rotulo' => $oferta['rotulo'],
                'mensalidade' => (float) $oferta['mensalidade'],
                'desconto_parceria' => (int) $oferta['desconto_parceria'],
                'consultas_dia' => (int) $caps['consultas_inclusas_dia'],
                'cartorio_dia' => (int) ($caps['cartorio_inclusos_dia'] ?? 0),
                'alem_da_cota' => MatrizPlanos::cobrancaConsultas($caps),
                'oabs' => (int) ($caps['oabs_monitoradas'] ?? 0),
                'partes' => (int) ($caps['partes_inclusas'] ?? 0),
                'essencial' => (int) ($caps['relatorios_essencial_inclusos_mes'] ?? 0),
                'completo' => (int) ($caps['relatorios_completo_inclusos_mes'] ?? 0),
                'desconto_relatorios' => (int) ($caps['desconto_relatorios_pct'] ?? 0),
                'usuarios' => $comercial['assentos'],
            ];
            $economiaMensal = $comercial['mensal'] - $dados['parceiro']['mensalidade'];
            $dados['economiaParceria'] = [
                'mensal' => $economiaMensal,
                'doze_meses' => $economiaMensal * 12,
                'percentual' => round($economiaMensal / $comercial['mensal'] * 100, 1),
            ];
            $dados['limitesArquivos'][] = ['nome' => 'Parceiro, Brasil Salomão', 'usuarios' => $comercial['assentos'], 'arquivos' => $comercial['armazenamento']];
        }

        return $dados;
    }
}
