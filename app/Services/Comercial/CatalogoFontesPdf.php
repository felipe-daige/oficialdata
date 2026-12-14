<?php

namespace App\Services\Comercial;

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\FonteRegistry;
use App\Support\EsferaFonte;
use App\Support\Marca;
use App\Support\PdfReport;
use App\Support\SiglaFonte;

/** Catálogo de fontes para integração: sem preços, planos ou promessa de endpoint por fonte. */
final class CatalogoFontesPdf
{
    public function __construct(
        private readonly CatalogoFontesAvulsas $catalogo,
        private readonly CatalogoApisProprias $apis,
        private readonly FonteRegistry $registry,
    ) {}

    public function dados(string $destinatario): array
    {
        $apis = [];
        $publicas = $this->apis->publicas();
        // 🔴 A spec CANÔNICA da chave (ver `CatalogoApisProprias::canonicas()`): dezessete endpoints
        // por UF dividem `cnd_estadual` desde 10/11/2026, e este PDF precisa nomear a unificada.
        foreach ($this->apis->canonicas() as $chave => $spec) {
            if (! isset($publicas[$spec->slug()])) {
                continue;
            }

            $apis[$chave] = [
                'nome' => $spec->nome(), 'slug' => $spec->slug(),
                'integravel' => $spec->integravel(), 'estado' => $spec->estado(),
            ];
        }
        $grupos = [];
        $vistos = [];
        foreach ($this->catalogo->grupos() as $id => $grupo) {
            $fontes = [];
            foreach ($grupo['fontes'] as $fonte) {
                $chave = $fonte['chave'];
                if (isset($vistos[$chave]) || ! EsferaFonte::publicavel($chave) || $this->registry->get($chave)?->provider() === 'skynet') {
                    continue;
                }
                $vistos[$chave] = true;
                $disponivel = $fonte['estado'] === 'disponivel';
                $api = $apis[$chave] ?? null;
                $canal = ! $disponivel ? 'Sob consulta' : (($api['integravel'] ?? false) ? 'API · '.$api['estado'] : 'Plataforma');
                // Whitelist: dados de conta, custos e preços não entram nem no snapshot.
                $fontes[] = [
                    'chave' => $chave, 'nome' => $fonte['nome'],
                    'orgao' => $fonte['orgao_nome'] ?? '',
                    'sigla' => SiglaFonte::de($chave, $fonte['nome']),
                    'alvos' => implode(' / ', (array) ($fonte['tipos_pessoa'] ?: ($fonte['tipos_pessoa_planejados'] ?? []))),
                    'disponivel' => $disponivel, 'estado' => $fonte['estado_label'],
                    'canal' => $canal, 'api_slug' => ($api['integravel'] ?? false) ? $api['slug'] : null,
                ];
            }
            if ($fontes !== []) {
                usort($fontes, fn ($a, $b) => $b['disponivel'] <=> $a['disponivel']);
                $grupos[$id] = ['nome' => $grupo['label'], 'fontes' => $fontes];
            }
        }
        $ordem = array_flip(['imoveis_registro', 'imoveis_rural', 'ambiental', 'patrimonio', 'judicial', 'processual', 'fiscal', 'societaria_licencas', 'integridade', 'passivo', 'pessoa_fisica', 'credito']);
        uksort($grupos, fn ($a, $b) => ($ordem[$a] ?? 99) <=> ($ordem[$b] ?? 99));
        $fontes = array_merge(...array_column(array_values($grupos), 'fontes'));
        $integracoes = array_values(array_filter($apis, fn ($api) => $api['integravel']));
        $mt = array_values(array_filter($fontes, fn ($f) => $f['disponivel'] && (str_starts_with($f['chave'], 'tjmt_processos') || str_starts_with($f['chave'], 'certidao_tjmt_'))));

        return [
            'destinatario' => $destinatario, 'data' => now()->format('d/m/Y'),
            'grupos' => $grupos, 'total' => count($fontes),
            'disponiveis' => count(array_filter($fontes, fn ($f) => $f['disponivel'])),
            'sobConsulta' => count(array_filter($fontes, fn ($f) => ! $f['disponivel'])),
            'integracoes' => $integracoes, 'novasTjmt' => $mt,
            'contato' => [
                'nome' => Marca::nome(), 'site' => Marca::url(), 'api' => Marca::urlApi(),
                'guia' => Marca::urlApi('/guia'), 'email' => Marca::emailContato(),
                'telefone' => config('support.comercial_telefone'), 'whatsapp' => config('support.comercial_whatsapp_url'),
                'cnpj' => Marca::cnpj(), 'razao' => 'F. D. D. SERVICOS LTDA',
            ],
            'marcaDagua' => false,
        ];
    }

    public function render(array $dados): string
    {
        $titulos = [1 => 'Capa', 2 => 'Sumário'];
        $primeiro = PdfReport::render('reports.catalogo-fontes-integracao', $dados);
        $primeiro->getDomPDF()->setCallbacks([[
            'event' => 'begin_frame',
            'f' => function ($frame, $canvas) use (&$titulos): void {
                $node = $frame->get_node();
                if ($node instanceof \DOMElement && $node->tagName === 'h1' && $node->hasAttribute('data-sumario')) {
                    $titulos[$canvas->get_page_number()] = $node->getAttribute('data-sumario');
                }
            },
        ]]);
        $primeiro->render();
        $sumario = [];
        $ultimo = '';
        for ($p = 1; $p <= $primeiro->getDomPDF()->getCanvas()->get_page_count(); $p++) {
            $ultimo = $titulos[$p] ?? $ultimo;
            $sumario[$p] = $ultimo;
        }
        unset($primeiro);
        $pdf = PdfReport::render('reports.catalogo-fontes-integracao', $dados + ['sumario' => $sumario]);
        $pdf->render();
        if ($pdf->getDomPDF()->getCanvas()->get_page_count() !== count($sumario)) {
            throw new \RuntimeException('O sumário mudou a paginação do catálogo de fontes.');
        }
        $pdf->getDomPDF()->getCanvas()->page_script(function ($numero, $total, $canvas, $fontes) use ($dados): void {
            $canvas->add_named_dest('pagina-'.$numero);
            if ($numero !== $total) {
                return;
            }
            $c = $dados['contato'];
            $canvas->filled_rectangle(0, 0, $canvas->get_width(), $canvas->get_height(), [0.985, 0.985, 0.98]);
            $regular = $fontes->getFont('Inter', 'normal');
            $bold = $fontes->getFont('InterXB', 'normal');
            $navy = [0.024, 0.067, 0.133];
            $cinza = [0.32, 0.38, 0.45];
            $canvas->filled_rectangle(42, 55, 31, 31, $navy);
            $canvas->image(PdfReport::simboloDataUri(), 47, 60, 21, 21);
            $canvas->text(84, 58, $c['nome'], $bold, 20, $navy);
            $canvas->line(42, 275, 90, 275, [0.65, 0.50, 0.19], 1.2);
            $canvas->text(42, 305, 'Vamos integrar.', $bold, 31, $navy);
            $canvas->text(42, 357, 'Fontes e documentos para a sua aplicação.', $regular, 11, $cinza);
            foreach ([
                [42, 460, 'E-mail comercial', $c['email'], 'mailto:'.$c['email']],
                [318, 460, 'Telefone e WhatsApp', $c['telefone'], $c['whatsapp']],
                [42, 532, 'Site oficial', $c['site'], $c['site']],
                [318, 532, 'API', $c['api'], $c['api']],
            ] as [$x, $y, $label, $valor, $url]) {
                $canvas->text($x, $y, $label, $regular, 9, $cinza);
                $canvas->text($x, $y + 19, $valor, $regular, 11, $navy);
                $canvas->add_link($url, $x, $y + 17, $fontes->getTextWidth($valor, $regular, 11), 18);
            }
            $canvas->text(318, 578, 'Guia: '.$c['guia'], $regular, 9, $cinza);
            $canvas->add_link($c['guia'], 318, 576, 230, 16);
            $canvas->line(42, 723, 552, 723, [0.84, 0.86, 0.88], 0.5);
            $canvas->text(42, 746, $c['razao'].' · CNPJ '.$c['cnpj'], $regular, 9, $cinza);
            $canvas->text(42, 774, 'Fontes e integrações · '.$dados['data'], $regular, 9, $cinza);
        });

        return $pdf->output();
    }
}
