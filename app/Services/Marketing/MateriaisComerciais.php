<?php

namespace App\Services\Marketing;

use App\Services\Api\PropostaApiPdf;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Materiais comerciais no servidor (Felipe, 2026-10-27): propostas da API, portfólio e catálogo em PDF
 * e, desde 18/11/2026, o vídeo de anúncio — listados para admin e marketing abrirem e baixarem sem terminal.
 *
 * Só as pastas de {@see PASTAS}, cada uma com a sua extensão ({@see EXTENSOES}): o caminho chega do navegador e é resolvido com
 * `realpath` dentro da pasta, então `../` e caminho absoluto não saem dela.
 */
final class MateriaisComerciais
{
    /** Pasta (relativa à raiz) => rótulo na tela, na ordem da tela. */
    public const PASTAS = [
        'propostas-api' => 'Propostas da API',
        'portfolio-comercial' => 'Portfólio comercial',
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
        'proposta_api' => [
            'rotulo' => 'Proposta da API',
            'descricao' => 'Integração, taxas e plano Integrador. Proposta geral, sem destinatário.',
            'padrao' => '#^propostas-api/Proposta-API-comercial-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Proposta API OficialData',
        ],
        // Guia das APIs (27/11/2026): todas as APIs abertas, com preço. `php artisan api:guia-pdf`.
        'guia_apis' => [
            'rotulo' => 'Guia das APIs',
            'descricao' => 'Todas as consultas por API, com preço, cobertura de cartório e integração. Pode ser repassado.',
            'padrao' => '#^propostas-api/Guia-APIs-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Guia das APIs OficialData',
        ],
        // Guia de cartório (25/11/2026): `php artisan api:guia-cartorio-pdf [--sem-precos]`.
        'guia_cartorio' => [
            'rotulo' => 'Guia das APIs de cartório',
            'descricao' => 'Serviços, preços, cobertura por estado e integração. Pode ser repassado.',
            'padrao' => '#^propostas-api/Guia-Cartorio-API-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Guia APIs de Cartorio OficialData',
        ],
        'guia_cartorio_sem_preco' => [
            'rotulo' => 'Guia das APIs de cartório, sem preço',
            'descricao' => 'O mesmo guia, sem valores. Para parceiro que revende.',
            'padrao' => '#^propostas-api/Guia-Cartorio-API-sem-precos-\d{4}-\d{2}-\d{2}\.pdf$#',
            'arquivo' => 'Guia APIs de Cartorio OficialData (sem precos)',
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
        'portfolio_geral' => [
            'rotulo' => 'Portfólio: geral',
            'descricao' => 'Planos, API, cartórios e fontes oficiais. Sem fontes privadas.',
            'padrao' => '#^portfolio-comercial/[^/]+/GERAL__SEM-FONTES-PRIVADAS__[^/]+\.pdf$#',
            'arquivo' => 'Portfolio OficialData',
        ],
        'portfolio_geral_privadas' => [
            'rotulo' => 'Portfólio: geral, com fontes privadas',
            'descricao' => 'Inclui crédito, renda presumida e localização. Só para quem pediu.',
            'padrao' => '#^portfolio-comercial/[^/]+/GERAL__COM-FONTES-PRIVADAS__[^/]+\.pdf$#',
            'arquivo' => 'Portfolio OficialData (com fontes privadas)',
        ],
        'portfolio_bs' => [
            'rotulo' => 'Portfólio: Brasil Salomão',
            'descricao' => 'Com as condições exclusivas da parceria. Sem fontes privadas.',
            'padrao' => '#^portfolio-comercial/[^/]+/BRASIL-SALOMAO__SEM-FONTES-PRIVADAS__[^/]+\.pdf$#',
            'arquivo' => 'Portfolio OficialData - Brasil Salomao',
        ],
        'portfolio_bs_privadas' => [
            'rotulo' => 'Portfólio: Brasil Salomão, com fontes privadas',
            'descricao' => 'Condições da parceria e as fontes privadas.',
            'padrao' => '#^portfolio-comercial/[^/]+/BRASIL-SALOMAO__COM-FONTES-PRIVADAS__[^/]+\.pdf$#',
            'arquivo' => 'Portfolio OficialData - Brasil Salomao (com fontes privadas)',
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

    /** Proposta gerada por {@see gerarPropostaApi()}: `Proposta-API-{cliente}-{AAAA-MM-DD}.pdf`. */
    private const PADRAO_PROPOSTA = '#^propostas-api/Proposta-API-(.+)-(\d{4}-\d{2}-\d{2})\.pdf$#';

    public function __construct(private readonly PropostaApiPdf $proposta) {}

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
     * Propostas da API, uma por cliente, com o nome legível do cliente.
     *
     * @return list<array<string, mixed>>
     */
    public function propostas(): array
    {
        return collect($this->todosArquivos())
            ->filter(fn (array $a) => preg_match(self::PADRAO_PROPOSTA, $a['caminho']) === 1)
            ->reject(fn (array $a) => preg_match(self::MATERIAIS['proposta_api']['padrao'], $a['caminho']) === 1)
            ->map(fn (array $a) => $a + ['rotulo' => 'Proposta da API: '.$this->clienteDaProposta($a['caminho'])])
            ->values()
            ->all();
    }

    /**
     * Tudo o que não é versão atual nem proposta, por pasta — fica recolhido na tela.
     *
     * @return list<array{chave: string, rotulo: string, arquivos: list<array<string, mixed>>}>
     */
    public function anteriores(): array
    {
        $usados = collect($this->atuais())->pluck('arquivo.caminho')->filter()
            ->merge(collect($this->propostas())->pluck('caminho'))
            ->flip();

        return collect($this->grupos())
            ->map(fn (array $g) => ['arquivos' => array_values(array_filter($g['arquivos'], fn ($a) => ! $usados->has($a['caminho'])))] + $g)
            ->filter(fn (array $g) => $g['arquivos'] !== [])
            ->values()
            ->all();
    }

    /** Nome do arquivo baixado: legível para material atual e proposta; o original no resto. */
    public function nomeDownload(string $relativo): string
    {
        $relativo = ltrim(str_replace('\\', '/', trim($relativo)), '/');

        if (preg_match(self::PADRAO_PROPOSTA, $relativo) === 1
            && preg_match(self::MATERIAIS['proposta_api']['padrao'], $relativo) !== 1) {
            return 'Proposta API OficialData - '.$this->clienteDaProposta($relativo).'.pdf';
        }

        foreach ($this->atuais() as $chave => $material) {
            if (($material['arquivo']['caminho'] ?? null) === $relativo) {
                return self::MATERIAIS[$chave]['arquivo'].' - '.$material['arquivo']['modificado_em']->setTimezone('America/Sao_Paulo')->format('d-m-Y').'.'.$this->extensao($relativo);
            }
        }

        return basename($relativo);
    }

    private function clienteDaProposta(string $relativo): string
    {
        preg_match(self::PADRAO_PROPOSTA, $relativo, $m);

        return Str::title(str_replace('-', ' ', $m[1] ?? 'cliente'));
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
     * Mesmo PDF do `php artisan api:proposta-pdf`, com o mesmo nome de arquivo. Renderiza antes de
     * gravar, para uma falha não deixar arquivo pela metade. Devolve o caminho relativo.
     */
    public function gerarPropostaApi(string $para, ?string $testeAte = null): string
    {
        $pdf = $this->proposta->render($para, $testeAte);
        $relativo = 'propostas-api/Proposta-API-'.(Str::slug($para) ?: 'comercial').'-'.HoraBr::agora('Y-m-d').'.pdf';
        $destino = $this->raiz().'/'.$relativo;
        File::ensureDirectoryExists(dirname($destino));
        File::put($destino.'.tmp', $pdf);
        File::move($destino.'.tmp', $destino);

        return $relativo;
    }
}
