<?php

namespace App\Services\Comercial;

use App\Models\SubscriptionPlan;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\PropostaApiPdf;
use App\Services\Consultas\FonteRegistry;
use App\Support\EsferaFonte;
use App\Support\Marca;
use App\Support\PdfReport;
use App\Support\Planos\EscadaPlanos;
use App\Support\Planos\MatrizPlanos;
use App\Support\SiglaFonte;

/**
 * Material comercial canônico: API, planos e inventário sem preços por fonte.
 * docs/comercial/precos-planos/README.md. Somente leitura local; não concede benefícios.
 */
final class PortfolioComercialPdf
{
    public function __construct(
        private readonly PropostaApiPdf $api,
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly FonteRegistry $registry,
    ) {}

    public function dados(): array
    {
        $dados = $this->api->dados();
        // Certidões já estão no inventário completo; seus preços não entram no catálogo.
        unset($dados['certidoes']);
        $colunas = MatrizPlanos::colunas(SubscriptionPlan::allActive());
        $dados['juridicos'] = [];
        $dados['investigativos'] = [];
        foreach ($colunas as $codigo => $coluna) {
            if (! in_array($codigo, SubscriptionPlan::CODIGOS_VITRINE, true)) {
                continue;
            }
            $plano = $coluna['plano'];
            // Integrador (2026-10-30): este deck tem DOIS grupos, jurídicos e investigativos, e o
            // `else` abaixo jogaria a categoria nova em "Planos jurídicos" — anunciando como plano
            // jurídico um plano sem cota, sem OAB e sem tela. O caminho comercial dele é a proposta
            // da API (`PropostaApiPdf`). Seção própria é pendência no backlog.
            if ($plano->categoria() === SubscriptionPlan::CATEGORIA_INTEGRADOR) {
                continue;
            }
            $linha = [
                'codigo' => $codigo, 'nome' => $plano->nome,
                'mensal' => $plano->preco_mensal_centavos / 100,
                'anual' => $plano->preco_anual_centavos / 100,
                'caps' => $plano->capabilities,
                'assentos' => $coluna['valores']['assentos'],
                'armazenamento' => $coluna['valores']['armazenamento'],
            ];
            $categoria = $plano->categoria() === SubscriptionPlan::CATEGORIA_INVESTIGATIVO ? 'investigativos' : 'juridicos';
            $dados[$categoria][] = $linha;
        }
        $dados['empresarial'] = (array) config('ofertas.empresarial');
        $dados['parceiro'] = (array) config('ofertas.parceiro_brasil_salomao');
        // Condição comercial aprovada em 14/10; alternativa ainda não contratada.
        // Não é plano público nem muda assinatura. A referência é a proposta Brasil Salomão.
        $dados['especial'] = [
            'mensalidade' => 297, 'consultas' => 150, 'oabs' => 5, 'partes' => 3,
            'desconto_extras' => 60, 'desconto_relatorios' => 80,
        ];
        $dados['apisAbertas'] = $this->apisAbertas();
        $dados['precoApiPadrao'] = (float) config('api.faixa_propria_avulsa', 0.33);
        $dados['secoesFontes'] = $this->fontes();
        $dados['totalFontes'] = array_sum(array_column($dados['secoesFontes'], 'total'));
        $dados['relatorios'] = [
            ['nome' => 'Pessoa ou empresa · Essencial', 'preco' => config('relatorios.precos.essencial'), 'texto' => 'Cadastros, certidões e apontamentos da pessoa ou empresa.'],
            ['nome' => 'Pessoa ou empresa · Completo', 'preco' => config('relatorios.precos.completo'), 'texto' => 'Análise ampliada, com identificação e crédito conforme as bases disponíveis.'],
            ['nome' => 'Busca de bens', 'preco' => config('relatorios.bens.precos.base'), 'texto' => 'Patrimônio rastreável e empresas vinculadas; cartórios à parte.'],
            ['nome' => 'Compra de imóvel', 'preco' => config('relatorios.imovel.precos.base'), 'texto' => 'Imóvel e partes da negociação, conforme orçamento e cobertura.'],
            ['nome' => 'Inquilino · pessoa física', 'preco' => config('relatorios.inquilino.precos.PF'), 'texto' => 'Cadastro, crédito e apontamentos para a locação.'],
            ['nome' => 'Inquilino · pessoa jurídica', 'preco' => config('relatorios.inquilino.precos.PJ'), 'texto' => 'Análise da empresa para apoiar a locação.'],
        ];
        $dados['relatoriosAcesso'] = config('relatorios.liberado_para');
        $dados['contato'] = [
            'razao_social' => 'F. D. D. SERVICOS LTDA', // Cadastro local do CNPJ conferido em 15/10/2026.
            'cnpj' => Marca::cnpj(), 'email' => Marca::emailContato(),
            'telefone' => (string) config('support.comercial_telefone'),
            'whatsapp' => (string) config('support.comercial_whatsapp_url'),
            'site' => Marca::url(), 'api' => Marca::urlApi('/docs'),
        ];

        return $dados;
    }

    public function preparar(array $dados, bool $comBrasilSalomao = false, bool $comFontesPrivadas = true, bool $comCards = false): array
    {
        if (! $comBrasilSalomao) {
            unset($dados['parceiro'], $dados['especial']);
        }
        if (! $comFontesPrivadas) {
            foreach ($dados['secoesFontes'] as &$secao) {
                $grupos = [];
                foreach ($secao['grupos'] as $grupo) {
                    $grupo['fontes'] = array_values(array_filter($grupo['fontes'], fn ($fonte) => ! $fonte['privada']));
                    if ($grupo['fontes'] !== []) {
                        $grupos[] = $grupo;
                    }
                }
                $secao['grupos'] = $grupos;
                $secao['total'] = array_sum(array_map(fn ($grupo) => count($grupo['fontes']), $grupos));
            }
            unset($secao);
            $dados['totalFontes'] = array_sum(array_column($dados['secoesFontes'], 'total'));
        }
        $dados['limitesArquivos'] = array_map(fn ($plano) => [
            'nome' => $plano['nome'], 'usuarios' => $plano['assentos'], 'arquivos' => $plano['armazenamento'],
        ], array_merge($dados['juridicos'], $dados['investigativos']));
        // Condição comercial informada pelo responsável em 15/10/2026 para o material.
        $dados['limitesArquivos'][] = ['nome' => 'Empresarial', 'usuarios' => 'Ilimitados', 'arquivos' => 'Ilimitado'];
        if ($comBrasilSalomao) {
            $escritorio = collect($dados['juridicos'])->firstWhere('codigo', 'escritorio');
            $economiaMensal = $dados['empresarial']['mensalidade'] - $dados['parceiro']['mensalidade'];
            $consultasExtras = $dados['especial']['consultas'] - $escritorio['caps']['consultas_inclusas_mes'];
            $dados['economiaParceria'] = [
                'mensal' => $economiaMensal,
                'doze_meses' => $economiaMensal * 12,
                'percentual' => round($economiaMensal / $dados['empresarial']['mensalidade'] * 100, 1),
                'consultas_escritorio' => $escritorio['caps']['consultas_inclusas_mes'],
                'consultas_extras' => $consultasExtras,
                'consultas_extras_percentual' => round($consultasExtras / $escritorio['caps']['consultas_inclusas_mes'] * 100),
                'desconto_extras_escritorio' => $escritorio['caps']['margem_avulsa']['valor'],
                'desconto_relatorios_escritorio' => $escritorio['caps']['desconto_relatorios_pct'],
            ];
            $dados['limitesArquivos'][] = ['nome' => 'Escritório Especial · Brasil Salomão', 'usuarios' => 'Ilimitados', 'arquivos' => $escritorio['armazenamento']];
            $dados['limitesArquivos'][] = ['nome' => 'Parceiro · Brasil Salomão', 'usuarios' => 'Ilimitados', 'arquivos' => 'Ilimitado'];
        }

        return array_merge($dados, [
            'comBrasilSalomao' => $comBrasilSalomao,
            'comFontesPrivadas' => $comFontesPrivadas,
            'comCards' => $comCards,
            'marcaDagua' => false,
        ]);
    }

    public function render(array $dados, bool $comBrasilSalomao = false, bool $comFontesPrivadas = true, bool $comCards = false): string
    {
        $dados = $this->preparar($dados, $comBrasilSalomao, $comFontesPrivadas, $comCards);
        $paginas = [];
        $titulos = [1 => 'Capa', 2 => 'Sumário'];
        $gruposPorPagina = [];
        $rotulos = [
            'visao' => 'Soluções para sua operação', 'juridicos' => 'Planos jurídicos',
            'investigativos' => 'Planos investigativos', 'relatorios' => 'Relatórios',
            'armazenamento' => 'Usuários e armazenamento', 'api' => 'API · Acesso e integração',
            'api-precos' => 'API · Preços por estado', 'cartorios' => 'Cartórios · Serviços e taxas',
            'parceria' => 'Brasil Salomão · Planos exclusivos', 'contato' => 'Contato institucional',
            'parceria-resumo' => 'Parceria · Economia e vantagens',
        ];
        $primeiro = PdfReport::render('reports.portfolio-comercial', $dados);
        $primeiro->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function ($frame, $canvas) use (&$paginas, &$titulos, &$gruposPorPagina, $rotulos): void {
                $node = $frame->get_node();
                if (! $node instanceof \DOMElement) {
                    return;
                }
                $numero = $canvas->get_page_number();
                $id = $node->getAttribute('id');
                if ($id !== '') {
                    $paginas[$id] ??= $numero;
                }
                $texto = trim(preg_replace('/\s+/u', ' ', $node->textContent));
                if (($node->tagName === 'h1' && str_contains($node->getAttribute('class'), 'port-title')) || $id === 'contato') {
                    $titulos[$numero] = $rotulos[$id] ?? $texto;
                }
                if ($node->tagName === 'h2' && str_contains($node->getAttribute('class'), 'port-group')) {
                    $gruposPorPagina[$numero][$texto] = $texto;
                }
            },
        ]]);
        $primeiro->render();
        $sumario = [];
        $titulo = '';
        for ($numero = 1; $numero <= $primeiro->getDomPDF()->getCanvas()->get_page_count(); $numero++) {
            $titulo = $titulos[$numero] ?? $titulo;
            $rotulo = rtrim($titulo, '.');
            if (isset($gruposPorPagina[$numero])) {
                $rotulo .= ' · '.implode(' / ', array_slice(array_values($gruposPorPagina[$numero]), 0, 2));
            }
            $sumario[$numero] = $rotulo;
        }
        unset($primeiro);
        $pdf = PdfReport::render('reports.portfolio-comercial', $dados + ['indicePaginas' => $paginas, 'sumarioPaginas' => $sumario]);
        $pdf->render();
        if ($pdf->getDomPDF()->getCanvas()->get_page_count() !== count($sumario)) {
            throw new \RuntimeException('O sumário alterou a paginação; ajustar seu espaçamento antes de publicar o PDF.');
        }
        $contato = $dados['contato'];
        $pdf->getDomPDF()->getCanvas()->page_script(function ($numero, $total, $canvas, $fontes) use ($contato, $dados): void {
            $canvas->add_named_dest('pagina-'.$numero);
            if ($numero !== $total) {
                return;
            }
            $canvas->filled_rectangle(0, 0, $canvas->get_width(), $canvas->get_height(), [0.985, 0.985, 0.98]);
            $regular = $fontes->getFont('Inter', 'normal');
            $bold = $fontes->getFont('InterXB', 'normal');
            $navy = [0.024, 0.067, 0.133];
            $cinza = [0.32, 0.38, 0.45];
            $ouro = [0.65, 0.50, 0.19];
            $canvas->filled_rectangle(42, 55, 31, 31, $navy);
            $canvas->image(PdfReport::simboloDataUri(), 47, 60, 21, 21);
            $canvas->text(84, 58, Marca::nome(), $bold, 20, $navy);
            $canvas->line(42, 275, 90, 275, $ouro, 1.2);
            $canvas->text(42, 305, 'Vamos conversar.', $bold, 31, $navy);
            $canvas->text(42, 357, 'Consultas, investigação e tecnologia para a sua operação.', $regular, 11, $cinza);
            foreach ([
                [42, 460, 'E-mail comercial', $contato['email'], 'mailto:'.$contato['email']],
                [318, 460, 'Telefone e WhatsApp', $contato['telefone'], $contato['whatsapp']],
                [42, 532, 'Site oficial', $contato['site'], $contato['site']],
                [318, 532, 'API', $dados['base'], $dados['base']],
            ] as [$x, $y, $label, $valor, $url]) {
                $tamanho = $label === 'Telefone e WhatsApp' ? 13 : 11;
                $canvas->text($x, $y, $label, $regular, 9, $cinza);
                $canvas->text($x, $y + 19, $valor, $regular, $tamanho, $navy);
                $canvas->add_link($url, $x, $y + 17, $fontes->getTextWidth($valor, $regular, $tamanho), 19);
            }
            $guia = 'Guia: '.$contato['api'];
            $canvas->text(318, 578, $guia, $regular, 9, $cinza);
            $canvas->add_link($contato['api'], 318, 576, $fontes->getTextWidth($guia, $regular, 9), 15);
            $canvas->line(42, 723, 552, 723, [0.84, 0.86, 0.88], 0.5);
            $canvas->text(42, 746, $contato['razao_social'].'  ·  CNPJ '.$contato['cnpj'], $regular, 9, $cinza);
            $canvas->text(42, 774, 'Portfólio de soluções  ·  '.$dados['hoje'], $regular, 9, $cinza);
        });

        return $pdf->output();
    }

    /**
     * APIs com endpoint aberto ao cliente, na ordem do catálogo, com o preço de TABELA do canal
     * (sem conta: a cota do assinante e os acordos ficam no texto). Lido do mesmo catálogo que
     * roteia `/v1/consultas/{slug}` — a lista do papel não envelhece à mão (2026-10-21: o PDF
     * ainda vendia só as 3 de cartório e exigia plano Profissional ou R$ 500 de depósito).
     *
     * @return list<array{nome: string, slug: string, minimo: ?float, maximo: ?float, repasse: bool}>
     */
    private function apisAbertas(): array
    {
        $out = [];
        foreach (app(\App\Services\Api\CatalogoApisProprias::class)->publicas() as $slug => $spec) {
            if (! $spec->integravel()) {
                continue;
            }
            $precos = array_filter($spec->precos(), fn ($v) => is_numeric($v) && $v > 0);
            $out[] = [
                'nome' => $spec->nome(), 'slug' => $slug,
                'minimo' => $precos === [] ? null : (float) min($precos),
                'maximo' => $precos === [] ? null : (float) max($precos),
                // Cartório: emolumento varia por UF/cartório, o número é piso ("a partir de").
                'repasse' => $this->registry->get((string) $spec->chaveFonte()) instanceof \App\Services\Consultas\Contracts\FontePrecoDinamico,
            ];
        }

        return $out;
    }

    private function fontes(): array
    {
        $secoes = [
            'ordinarias' => ['titulo' => 'Fontes ordinárias', 'grupos' => [], 'total' => 0],
            'extraordinarias' => ['titulo' => 'Fontes extraordinárias', 'grupos' => [], 'total' => 0],
            'pausadas' => ['titulo' => 'Fontes sob consulta ou em preparação', 'grupos' => [], 'total' => 0],
        ];
        $vistas = [];
        foreach ($this->catalogo->grupos() as $grupo) {
            $grupos = [];
            foreach ($grupo['fontes'] as $fonte) {
                $chave = $fonte['chave'];
                if (isset($vistas[$chave])) {
                    continue;
                }
                $vistas[$chave] = true;
                $ordinaria = EscadaPlanos::ordinaria($chave);
                $secao = $fonte['estado'] === 'disponivel' ? ($ordinaria ? 'ordinarias' : 'extraordinarias') : 'pausadas';
                $privada = ! EsferaFonte::publicavel($chave) || $this->registry->get($chave)?->provider() === 'skynet';
                // Whitelist de campos: nenhum preço, custo ou dado de conta no inventário exportado.
                $grupos[$secao][] = [
                    'chave' => $chave, 'nome' => $fonte['nome'],
                    'sigla' => SiglaFonte::de($chave, $fonte['nome']),
                    'privada' => $privada, 'ordinaria' => $ordinaria,
                    'alvos' => implode(' / ', array_map('strtoupper', (array) ($fonte['tipos_pessoa'] ?: $fonte['tipos_pessoa_planejados']))),
                    'estado' => $fonte['estado_label'],
                    'logo' => $this->logo($fonte['orgao_logo'] ?? null),
                ];
                $secoes[$secao]['total']++;
            }
            foreach ($grupos as $secao => $fontes) {
                $secoes[$secao]['grupos'][] = ['nome' => $grupo['label'], 'fontes' => $fontes];
            }
        }

        return $secoes;
    }

    private function logo(?string $caminho): ?string
    {
        if (! $caminho) {
            return null;
        }
        // SVGs institucionais com bitmaps internos quebram o php-svg-lib. Usar a cópia PNG
        // local de impressão; sem cópia, conservar a sigla em vez de perder o documento.
        if (strtolower(pathinfo($caminho, PATHINFO_EXTENSION)) === 'svg') {
            $caminho = 'images/comercial/fontes-pdf/'.sha1($caminho).'.png';
        }
        $real = realpath(public_path(ltrim($caminho, '/')));
        if ($real === false || ! str_starts_with($real, realpath(public_path()).DIRECTORY_SEPARATOR)) {
            return null;
        }
        $mime = match (strtolower(pathinfo($real, PATHINFO_EXTENSION))) {
            'png' => 'image/png', 'jpg', 'jpeg' => 'image/jpeg', default => null,
        };

        return $mime === null ? null : 'data:'.$mime.';base64,'.base64_encode(file_get_contents($real));
    }
}
