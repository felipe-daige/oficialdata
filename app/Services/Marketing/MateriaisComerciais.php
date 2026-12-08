<?php

namespace App\Services\Marketing;

use App\Services\Api\GuiaApisPdf;
use App\Services\Comercial\PropostaComercialPdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Materiais comerciais no servidor (Felipe, 2026-10-27): proposta comercial, Guia das APIs e catálogo em PDF
 * e, desde 18/11/2026, o vídeo de anúncio — listados para admin e marketing abrirem e baixarem sem terminal.
 *
 * Só as pastas de {@see PASTAS}, cada uma com a sua extensão ({@see EXTENSOES}): o caminho chega do navegador e é resolvido com
 * `realpath` dentro da pasta, então `../` e caminho absoluto não saem dela.
 */
final class MateriaisComerciais
{
    /** Pasta (relativa à raiz) => rótulo na tela, na ordem da tela. */
    public const PASTAS = [
        'propostas-api' => 'Proposta comercial e Guia das APIs',
        // Portfólio comercial (até 28/11/2026): virou a proposta comercial; os arquivos dele ficam
        // em "Versões anteriores".
        'portfolio-comercial' => 'Portfólio comercial (antigo)',
        'catalogo' => 'Catálogo de consultas',
        'videos' => 'Vídeos',
    ];

    /**
     * Extensão aceita por pasta (18/11/2026): `videos/` só `.mp4`, o resto só `.pdf`. A trava é por
     * pasta para que um `.mp4` largado na pasta de propostas (ou um PDF na de vídeos) não apareça
     * nem seja servido.
     */
    private const EXTENSOES = ['videos' => 'mp4'];

    private const MIME = ['pdf' => 'application/pdf', 'mp4' => 'video/mp4'];

    /**
     * Os materiais que a equipe manda a cliente, cada um com UMA versão atual: o PDF mais novo que
     * casa o padrão (27/10/2026). Gerar de novo não exige mexer aqui — a versão nova vira a atual e
     * a de antes desce para "Versões anteriores". Nome legível na tela e no arquivo baixado.
     *
     * @var array<string, array{rotulo: string, descricao: string, padrao: string, arquivo: string}>
     */
    public const MATERIAIS = [
        // Proposta comercial: o PDF CANÔNICO de venda desde 28/11/2026 (planos e Guia das APIs).
        // Substituiu o portfólio, a proposta da API e o guia de cartório. `php artisan
        // comercial:proposta-pdf [--brasil-salomao]` ou o botão desta tela.
        'proposta_comercial' => [
            'rotulo' => 'Proposta comercial',
            'descricao' => 'Planos, investigação e relatórios, e o Guia das APIs com todas as consultas, a logo de cada órgão e os preços.',
            'padrao' => '#^propostas-api/Proposta-Comercial-OficialData-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Proposta comercial OficialData',
        ],
        'proposta_comercial_bs' => [
            'rotulo' => 'Proposta comercial: Brasil Salomão',
            'descricao' => 'A mesma proposta, com a economia e as condições exclusivas da parceria. Uso reservado.',
            'padrao' => '#^propostas-api/Proposta-Comercial-OficialData-Brasil-Salomao-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Proposta comercial OficialData - Brasil Salomao',
        ],
        'guia_apis_com_preco' => [
            'rotulo' => 'Guia das APIs, com preço',
            'descricao' => 'Endpoints e preços de referência para contratar a integração.',
            'padrao' => '#^propostas-api/Guia-APIs-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Guia das APIs OficialData (com precos)',
        ],
        // Guia das APIs sem preço: a cópia para o parceiro que revende a API. `api:guia-pdf --sem-precos`.
        'guia_apis_sem_preco' => [
            'rotulo' => 'Guia das APIs, sem preço',
            'descricao' => 'Só a parte da API, sem valores. Para parceiro que revende.',
            'padrao' => '#^propostas-api/Guia-APIs-sem-precos-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Guia das APIs OficialData (sem precos)',
        ],
        'catalogo_com_preco' => [
            'rotulo' => 'Catálogo de consultas, com preço',
            'descricao' => 'Todas as fontes, com o preço de tabela de cada uma.',
            'padrao' => '#^catalogo/catalogo-consultas-\d{8}\.pdf$#',
            'arquivo' => 'Catalogo de Consultas OficialData',
        ],
        'catalogo_sem_preco' => [
            'rotulo' => 'Catálogo de consultas, sem preço',
            'descricao' => 'A mesma lista, sem valores. Para a primeira conversa.',
            'padrao' => '#^catalogo/sem-preco/catalogo-consultas-\d{8}\.pdf$#',
            'arquivo' => 'Catalogo de Consultas OficialData (sem precos)',
        ],
        // Vídeo final da campanha (18/11/2026), 9:16 com narração e legenda queimada. Versão nova
        // entra como arquivo novo na mesma pasta; a de antes desce para "Versões anteriores".
        'video_anuncio' => [
            'rotulo' => 'Vídeo de anúncio: Reels e Stories',
            'descricao' => '51 s, vertical 9:16, com narração e legenda. Pronto para anúncio e redes.',
            'padrao' => '#^videos/anuncio-reels/[^/]+\.mp4$#',
            'arquivo' => 'Video OficialData - anuncio Reels',
        ],
    ];

    /** O que a tela gera: chave do botão => material. */
    public const GERAVEIS = ['proposta' => 'proposta_comercial', 'proposta_bs' => 'proposta_comercial_bs', 'guia_com_preco' => 'guia_apis_com_preco', 'guia_sem_preco' => 'guia_apis_sem_preco'];

    public function __construct(
        private readonly PropostaComercialPdf $proposta,
        private readonly GuiaApisPdf $guia,
    ) {}

    /**
     * A versão atual de cada material (`null` quando ainda não foi gerado).
     *
     * @return array<string, array{rotulo: string, descricao: string, arquivo: ?array<string, mixed>}>
     */
    public function atuais(): array
    {
        $todos = $this->todosArquivos();
        $out = [];
        foreach (self::MATERIAIS as $chave => $material) {
            $atual = collect($todos)->first(fn (array $a) => preg_match($material['padrao'], $a['caminho']) === 1);
            $out[$chave] = ['rotulo' => $material['rotulo'], 'descricao' => $material['descricao'], 'arquivo' => $atual];
        }

        return $out;
    }

    /**
     * Tudo o que não é versão atual, por pasta — fica recolhido na tela. As propostas por cliente de
     * antes do guia canônico (até 28/11/2026) caem aqui.
     *
     * @return list<array{chave: string, rotulo: string, arquivos: list<array<string, mixed>>}>
     */
    public function anteriores(): array
    {
        $usados = collect($this->atuais())->pluck('arquivo.caminho')->filter()->flip();

        return collect($this->grupos())
            ->map(fn (array $g) => ['arquivos' => array_values(array_filter($g['arquivos'], fn ($a) => ! $usados->has($a['caminho'])))] + $g)
            ->filter(fn (array $g) => $g['arquivos'] !== [])
            ->values()
            ->all();
    }

    /** Nome do arquivo baixado: legível para material atual; o original no resto. */
    public function nomeDownload(string $relativo): string
    {
        $relativo = ltrim(str_replace('\\', '/', trim($relativo)), '/');

        foreach ($this->atuais() as $chave => $material) {
            if (($material['arquivo']['caminho'] ?? null) === $relativo) {
                return self::MATERIAIS[$chave]['arquivo'].' - '.$material['arquivo']['modificado_em']->setTimezone('America/Sao_Paulo')->format('d-m-Y').'.'.$this->extensao($relativo);
            }
        }

        return basename($relativo);
    }

    /** @return list<array<string, mixed>> Todos os PDFs das pastas, do mais novo ao mais velho. */
    private function todosArquivos(): array
    {
        $todos = collect($this->grupos())->flatMap(fn (array $g) => $g['arquivos'])->all();
        usort($todos, fn ($a, $b) => $b['modificado_em'] <=> $a['modificado_em']);

        return $todos;
    }

    /** Raiz das pastas; o teste aponta para um diretório temporário. */
    public function raiz(): string
    {
        return rtrim((string) (config('marketing.materiais.raiz') ?: storage_path('app')), '/');
    }

    /**
     * @return list<array{chave: string, rotulo: string, arquivos: list<array{caminho: string, nome: string, subpasta: ?string, tamanho: int, modificado_em: CarbonImmutable}>}>
     */
    public function grupos(): array
    {
        $grupos = [];
        foreach (self::PASTAS as $pasta => $rotulo) {
            $base = $this->raiz().'/'.$pasta;
            $arquivos = [];
            if (File::isDirectory($base)) {
                foreach (File::allFiles($base) as $arquivo) {
                    if (strtolower($arquivo->getExtension()) !== $this->extensaoDaPasta($pasta)) {
                        continue;
                    }
                    $subpasta = trim(str_replace('\\', '/', $arquivo->getRelativePath()), '/');
                    $arquivos[] = [
                        'caminho' => $pasta.'/'.($subpasta !== '' ? $subpasta.'/' : '').$arquivo->getFilename(),
                        'nome' => $arquivo->getFilename(),
                        'subpasta' => $subpasta !== '' ? $subpasta : null,
                        'tamanho' => (int) $arquivo->getSize(),
                        'modificado_em' => CarbonImmutable::createFromTimestamp($arquivo->getMTime()),
                        'tipo' => $this->extensaoDaPasta($pasta) === 'mp4' ? 'video' : 'pdf',
                    ];
                }
            }
            usort($arquivos, fn ($a, $b) => $b['modificado_em'] <=> $a['modificado_em']);
            $grupos[] = ['chave' => $pasta, 'rotulo' => $rotulo, 'arquivos' => $arquivos];
        }

        return $grupos;
    }

    /** Caminho absoluto de um PDF das pastas, ou `null` se o pedido sair delas. */
    public function resolver(string $relativo): ?string
    {
        $relativo = ltrim(str_replace('\\', '/', trim($relativo)), '/');
        $pasta = Str::before($relativo, '/');
        if ($relativo === '' || ! array_key_exists($pasta, self::PASTAS) || $this->extensao($relativo) !== $this->extensaoDaPasta($pasta)) {
            return null;
        }

        $base = realpath($this->raiz().'/'.$pasta);
        $alvo = realpath($this->raiz().'/'.$relativo);

        return $base !== false && $alvo !== false && str_starts_with($alvo, $base.'/') && is_file($alvo) ? $alvo : null;
    }

    /** Content-Type do arquivo servido (`application/pdf` ou `video/mp4`). */
    public function mime(string $relativo): string
    {
        return self::MIME[$this->extensao($relativo)] ?? 'application/octet-stream';
    }

    private function extensao(string $relativo): string
    {
        return strtolower(pathinfo($relativo, PATHINFO_EXTENSION));
    }

    private function extensaoDaPasta(string $pasta): string
    {
        return self::EXTENSOES[$pasta] ?? 'pdf';
    }

    public function excluir(string $relativo): bool
    {
        $alvo = $this->resolver($relativo);

        return $alvo !== null && File::delete($alvo);
    }

    /**
     * Mesmo PDF do comando (`comercial:proposta-pdf [--brasil-salomao]` ou `api:guia-pdf --sem-precos`),
     * com o mesmo nome de arquivo: a versão nova vira a atual. Renderiza antes de gravar, para uma falha
     * não deixar arquivo pela metade. Devolve o caminho relativo.
     *
     * @param  key-of<self::GERAVEIS>  $versao
     */
    public function gerar(string $versao): string
    {
        // O guia sai SEMPRE em par (Felipe, 08/12/2026): com preço de um dia e sem preço de outro
        // listavam APIs diferentes (208 contra 184). As duas renderizam antes de gravar qualquer uma.
        if (in_array($versao, ['guia_com_preco', 'guia_sem_preco'], true)) {
            $par = [
                'guia_com_preco' => [$this->guia->render(true), GuiaApisPdf::arquivo(true)],
                'guia_sem_preco' => [$this->guia->render(false), GuiaApisPdf::arquivo(false)],
            ];
            foreach ($par as [$pdf, $arquivo]) {
                $this->gravar($pdf, $arquivo);
            }

            return 'propostas-api/'.$par[$versao][1];
        }

        [$pdf, $arquivo] = match ($versao) {
            'proposta' => [$this->proposta->render(false), PropostaComercialPdf::arquivo(false)],
            'proposta_bs' => [$this->proposta->render(true), PropostaComercialPdf::arquivo(true)],
        };

        return $this->gravar($pdf, $arquivo);
    }

    private function gravar(string $pdf, string $arquivo): string
    {
        $relativo = 'propostas-api/'.$arquivo;
        $destino = $this->raiz().'/'.$relativo;
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino.'.tmp', $pdf);
        File::move($destino.'.tmp', $destino);

        return $relativo;
    }
}
