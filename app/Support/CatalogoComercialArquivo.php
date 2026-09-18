<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Onde está o catálogo comercial em PDF — fonte ÚNICA para quem gera, quem serve e quem oferece.
 *
 * Três pontas precisam da mesma resposta: o `catalogo:pdf`, que escreve; o
 * `CatalogoComercialController`, que entrega; e a vitrine, que decide se desenha o botão. Se cada
 * uma apontasse para um caminho próprio, a tela ofereceria um download que a rota não tem — 404 no
 * clique, que é pior do que não oferecer.
 *
 * 🔴 **Caminho ABSOLUTO, e não o disco `local` do Laravel.** Desde o Laravel 11 aquele disco tem
 * root em `storage/app/private`, e o catálogo mora em `storage/app/catalogo` — que é o volume
 * compartilhado com o contêiner de RPA, montado como `/dados/app/catalogo` lá. Escrever pelo disco
 * `local` poria o arquivo onde o Chrome de lá não enxerga; lê-lo pelo disco não acharia nada.
 *
 * ⚠️ Foi exatamente esse o defeito da primeira versão, e ele passou por seis testes verdes: o
 * `Storage::fake('local')` cria um disco temporário próprio e mascara a divergência de root. Só a
 * conferência em produção mostrou `existe() === false` com o PDF no lugar certo. Fake de disco não
 * prova caminho — por isso os testes daqui escrevem em pasta de verdade, apontada por config.
 */
final class CatalogoComercialArquivo
{
    /** Nome com que o arquivo chega ao cliente — estável, sem a data que o nome do servidor carrega. */
    public const NOME_DOWNLOAD = 'catalogo-consultas-oficialdata.pdf';

    /** A pasta compartilhada com o contêiner de RPA. `config` existe para o teste apontar noutro lugar. */
    public static function pasta(): string
    {
        // ⚠️ `config('x', default)` só usa o default quando a CHAVE não existe. Com a chave
        // presente e vazia (env em branco, ou `config:set` do teste) o default é ignorado e a
        // pasta viraria string vazia — que `File::isDirectory('')` aceita como diretório atual.
        $pasta = trim((string) config('catalogo.pasta'));

        return $pasta !== '' ? $pasta : storage_path('app/catalogo');
    }

    /**
     * O caminho absoluto da geração mais recente, ou `null` quando ainda não há nenhuma.
     *
     * Ordem alfabética é ordem cronológica: o nome termina em AAAAMMDD. O filtro por `.pdf` não é
     * zelo — o HTML de 5 MB e o `imprimir.js` moram na MESMA pasta, porque o contêiner de RPA
     * precisa dos três lado a lado.
     */
    public static function atual(): ?string
    {
        $pasta = self::pasta();

        if (! File::isDirectory($pasta)) {
            return null;
        }

        return collect(File::files($pasta))
            ->filter(fn ($arquivo) => strtolower($arquivo->getExtension()) === 'pdf')
            ->map(fn ($arquivo) => $arquivo->getPathname())
            ->sort()
            ->last();
    }

    public static function existe(): bool
    {
        return self::atual() !== null;
    }
}
