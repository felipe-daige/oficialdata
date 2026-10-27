<?php

namespace App\Services\Marketing;

use App\Services\Api\PropostaApiPdf;
use App\Support\HoraBr;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * PDFs comerciais gerados no servidor (Felipe, 2026-10-27): propostas da API, portfólio e catálogo,
 * listados para admin e marketing abrirem e baixarem sem terminal.
 *
 * Só as pastas de {@see PASTAS} e só `.pdf`: o caminho chega do navegador e é resolvido com
 * `realpath` dentro da pasta, então `../` e caminho absoluto não saem dela.
 */
final class MateriaisComerciais
{
    /** Pasta (relativa à raiz) => rótulo na tela, na ordem da tela. */
    public const PASTAS = [
        'propostas-api' => 'Propostas da API',
        'portfolio-comercial' => 'Portfólio comercial',
        'catalogo' => 'Catálogo de consultas',
    ];

    public function __construct(private readonly PropostaApiPdf $proposta) {}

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
                    if (strtolower($arquivo->getExtension()) !== 'pdf') {
                        continue;
                    }
                    $subpasta = trim(str_replace('\\', '/', $arquivo->getRelativePath()), '/');
                    $arquivos[] = [
                        'caminho' => $pasta.'/'.($subpasta !== '' ? $subpasta.'/' : '').$arquivo->getFilename(),
                        'nome' => $arquivo->getFilename(),
                        'subpasta' => $subpasta !== '' ? $subpasta : null,
                        'tamanho' => (int) $arquivo->getSize(),
                        'modificado_em' => CarbonImmutable::createFromTimestamp($arquivo->getMTime()),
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
        if ($relativo === '' || ! array_key_exists($pasta, self::PASTAS) || strtolower(pathinfo($relativo, PATHINFO_EXTENSION)) !== 'pdf') {
            return null;
        }

        $base = realpath($this->raiz().'/'.$pasta);
        $alvo = realpath($this->raiz().'/'.$relativo);

        return $base !== false && $alvo !== false && str_starts_with($alvo, $base.'/') && is_file($alvo) ? $alvo : null;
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
