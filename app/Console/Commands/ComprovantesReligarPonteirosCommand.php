<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Arquivos\ArquivoUsuarioService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Religa a Meus Arquivos os comprovantes cujo PONTEIRO se perdeu — o arquivo está no disco e
 * aparece na central, mas sem dizer de que consulta veio.
 *
 * 🔴 Um arquivo só tem origem enquanto ALGUÉM aponta para ele (ver
 * `ComprovanteArquivador::preservarComprovanteAnterior()`). Três defeitos deixaram ponteiro solto,
 * todos já fechados no código — este comando trata o que ficou no banco:
 *
 *  (a) **chave errada**: bloco com `path`/`arquivado_em` no lugar de
 *      `comprovante_arquivo`/`comprovante_arquivado_em`. Consequência: a tela do lote cai na URL da
 *      ORIGEM, que expira em ~7 dias, com o PDF nosso parado no disco.
 *  (b) **só a URL da central**: bloco gravado a partir do bloco de EXIBIÇÃO
 *      (`ResultadoDetalhePresenter::blocoDoRegistro()`, via `certidoes:vincular-orfaos`), que até
 *      2026-09-09 levava `comprovante` e nenhum ponteiro.
 *  (c) **passada anterior**: retentativa que re-arquivou a fonte inteira e substituiu
 *      `origem_paginas` em bloco, largando o jogo da passada anterior sem ponteiro.
 *
 * Só religa o que é CERTO: em (c), rótulo que casa com mais de um bloco é pulado e listado — chutar
 * a consulta de origem de um documento é pior que deixá-lo sem origem. Nada é apagado.
 *
 *   php artisan comprovantes:religar-ponteiros              # ensaio (não grava)
 *   php artisan comprovantes:religar-ponteiros --aplicar
 *   php artisan comprovantes:religar-ponteiros --user=1 --aplicar
 */
class ComprovantesReligarPonteirosCommand extends Command
{
    protected $signature = 'comprovantes:religar-ponteiros'
        .' {--user= : restringe a um usuário}'
        .' {--aplicar : grava (sem isto é ENSAIO, só mostra o que faria)}';

    protected $description = 'Devolve a origem aos comprovantes cujo ponteiro se perdeu no resultado da consulta';

    private bool $aplicar = false;

    public function handle(ArquivoUsuarioService $arquivos): int
    {
        $this->aplicar = (bool) $this->option('aplicar');

        if (! $this->aplicar) {
            $this->warn('ENSAIO — nada será gravado. Use --aplicar para valer.');
        }

        $usuarios = User::query()
            ->when($this->option('user'), fn ($q, $u) => $q->whereKey((int) $u))
            ->orderBy('id')
            ->get();

        $totais = ['chave_errada' => 0, 'url_da_central' => 0, 'passada_anterior' => 0, 'ambiguos' => 0];

        foreach ($usuarios as $user) {
            $totais['chave_errada'] += $this->corrigirChaveErrada($user);
            $totais['url_da_central'] += $this->corrigirUrlDaCentral($user);

            [$religados, $ambiguos] = $this->religarPassadasAnteriores($user, $arquivos);
            $totais['passada_anterior'] += $religados;
            $totais['ambiguos'] += $ambiguos;
        }

        $this->newLine();
        $this->table(['defeito', 'ponteiros'], [
            ['(a) ponteiro na chave errada', $totais['chave_errada']],
            ['(b) só a URL da central', $totais['url_da_central']],
            ['(c) passada anterior religada', $totais['passada_anterior']],
            ['— rótulo ambíguo, deixado como está', $totais['ambiguos']],
        ]);

        return self::SUCCESS;
    }

    /** (a) `path` + `arquivado_em` no lugar do ponteiro canônico. */
    private function corrigirChaveErrada(User $user): int
    {
        $corrigidos = 0;

        foreach ($this->resultadosDo($user) as $resultado) {
            $mudou = false;
            $dados = (array) $resultado->resultado_dados;

            foreach ($dados as $chave => $bloco) {
                if (! is_array($bloco) || str_starts_with((string) $chave, '_')) {
                    continue;
                }

                $path = (string) ($bloco['path'] ?? '');

                if ($path === '' || filled($bloco['comprovante_arquivo'] ?? null) || ! $this->existe($path)) {
                    continue;
                }

                $dados[$chave]['comprovante_arquivo'] = $path;
                $dados[$chave]['comprovante_arquivado_em'] = $bloco['arquivado_em'] ?? null;
                unset($dados[$chave]['path'], $dados[$chave]['arquivado_em']);
                $mudou = true;
                $corrigidos++;
                $this->line("  (a) res#{$resultado->id} {$chave} → ".basename($path));
            }

            $this->gravar($resultado, $dados, $mudou);
        }

        return $corrigidos;
    }

    /** (b) `comprovante` aponta para a nossa central e o ponteiro não foi gravado. */
    private function corrigirUrlDaCentral(User $user): int
    {
        $corrigidos = 0;

        foreach ($this->resultadosDo($user) as $resultado) {
            $mudou = false;
            $dados = (array) $resultado->resultado_dados;

            foreach ($dados as $chave => $bloco) {
                if (! is_array($bloco) || str_starts_with((string) $chave, '_')) {
                    continue;
                }

                if (filled($bloco['comprovante_arquivo'] ?? null)) {
                    continue;
                }

                $path = $this->pathDaUrlDaCentral((string) ($bloco['comprovante'] ?? ''));

                if ($path === null || ! $this->existe($path)) {
                    continue;
                }

                $dados[$chave]['comprovante_arquivo'] = $path;
                $mudou = true;
                $corrigidos++;
                $this->line("  (b) res#{$resultado->id} {$chave} → ".basename($path));
            }

            $this->gravar($resultado, $dados, $mudou);
        }

        return $corrigidos;
    }

    /**
     * (c) Arquivo órfão que é passada anterior de um bloco existente → `comprovantes_anteriores`.
     *
     * @return array{0:int,1:int} religados, ambíguos
     */
    private function religarPassadasAnteriores(User $user, ArquivoUsuarioService $arquivos): array
    {
        $lista = $arquivos->listar($user)->where('origem', 'comprovante');
        $orfaos = $lista->whereNull('origem_ref')->pluck('path');

        if ($orfaos->isEmpty()) {
            return [0, 0];
        }

        // Rótulo → blocos que já endereçam um arquivo daquele mesmo rótulo. É o vínculo mais forte
        // que existe sem chutar: mesmo usuário, mesma fonte, mesmo alvo, mesmo nome de arquivo.
        //
        // 🔴 Rótulo igual NÃO basta. O mesmo par (fonte, alvo) é re-arquivado por todo smoke de
        // linha de comando, e um arquivo de dois dias antes do lote não é "passada anterior" dele
        // — é resíduo de outra corrida. Por isso cada candidato carrega a JANELA em que a consulta
        // rodou: do início do lote (com folga para o relógio) ao último arquivo que ele endereça.
        $candidatos = [];

        foreach ($this->resultadosDo($user) as $resultado) {
            $inicio = ($resultado->lote?->created_at?->timestamp ?? 0) - 300;

            foreach ((array) $resultado->resultado_dados as $chave => $bloco) {
                if (! is_array($bloco) || str_starts_with((string) $chave, '_')) {
                    continue;
                }

                $paths = $this->pathsDoBloco($bloco);
                $fim = 0;

                foreach ($paths as $path) {
                    $fim = max($fim, $this->modificadoEm($path));
                }

                foreach ($paths as $path) {
                    $candidatos[$this->rotulo($path)][$resultado->id.'|'.$chave] = [
                        'resultado' => $resultado->id,
                        'chave' => (string) $chave,
                        'inicio' => $inicio,
                        'fim' => $fim,
                    ];
                }
            }
        }

        $religados = 0;
        $ambiguos = 0;
        $porResultado = [];

        foreach ($orfaos as $path) {
            $quando = $this->modificadoEm($path);

            $donos = array_values(array_filter(
                $candidatos[$this->rotulo($path)] ?? [],
                fn (array $c) => $quando >= $c['inicio'] && $quando <= $c['fim'],
            ));

            if ($donos === []) {
                continue;
            }

            if (count($donos) > 1) {
                $ambiguos++;
                $this->line('  (c) AMBÍGUO, deixado como está: '.basename($path));

                continue;
            }

            $porResultado[$donos[0]['resultado']][$donos[0]['chave']][] = $path;
        }

        foreach ($porResultado as $resultadoId => $porFonte) {
            $resultado = ConsultaResultado::query()->find($resultadoId);

            if ($resultado === null) {
                continue;
            }

            $dados = (array) $resultado->resultado_dados;

            foreach ($porFonte as $chave => $paths) {
                $anteriores = array_values(array_unique(array_merge(
                    array_filter((array) ($dados[$chave]['comprovantes_anteriores'] ?? []), 'is_string'),
                    $paths,
                )));

                $dados[$chave]['comprovantes_anteriores'] = $anteriores;
                $religados += count($paths);
                $this->line("  (c) res#{$resultadoId} {$chave} ← ".count($paths).' arquivo(s) de passada anterior');
            }

            $this->gravar($resultado, $dados, true);
        }

        return [$religados, $ambiguos];
    }

    /** @return \Illuminate\Support\Collection<int, ConsultaResultado> */
    private function resultadosDo(User $user)
    {
        return ConsultaResultado::query()
            ->with('lote')
            ->whereHas('lote', fn ($q) => $q->where('user_id', $user->id))
            ->get();
    }

    /**
     * Todo ponteiro de arquivo que um bloco endereça.
     *
     * @param  array<string, mixed>  $bloco
     * @return list<string>
     */
    private function pathsDoBloco(array $bloco): array
    {
        $paths = [(string) ($bloco['comprovante_arquivo'] ?? '')];

        foreach ((array) ($bloco['comprovantes_anteriores'] ?? []) as $p) {
            $paths[] = is_string($p) ? $p : '';
        }

        foreach ((array) ($bloco['origem_paginas'] ?? []) as $pagina) {
            $paths[] = is_array($pagina) ? (string) ($pagina['arquivo'] ?? '') : '';
        }

        return array_values(array_filter($paths, fn (string $p) => $p !== ''));
    }

    /** Nome do arquivo sem o ULID: é o que identifica "o mesmo documento, outra passada". */
    private function rotulo(string $path): string
    {
        return (string) preg_replace('/__[0-9A-Za-z]{26}\.\w+$/', '', basename($path));
    }

    /** Path embutido numa URL `/app/arquivos/{id}/download` nossa; null se a URL for de terceiro. */
    private function pathDaUrlDaCentral(string $url): ?string
    {
        if ($url === '' || ! preg_match('#/app/arquivos/([A-Za-z0-9_-]+)/(?:download|preview)#', $url, $m)) {
            return null;
        }

        $base64 = strtr($m[1], '-_', '+/');
        $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
        $path = base64_decode($base64, true);

        return is_string($path) && str_starts_with($path, 'comprovantes/') ? $path : null;
    }

    private function existe(string $path): bool
    {
        return Storage::disk('local')->exists($path);
    }

    /** Instante em que o arquivo foi gravado; 0 quando ele não existe mais. */
    private function modificadoEm(string $path): int
    {
        try {
            return (int) Storage::disk('local')->lastModified($path);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * 🔴 Relê o resultado na hora de gravar: a árvore e o banco são compartilhados, e outra fonte
     * do MESMO resultado pode ter sido persistida no meio do caminho. Mesmo cuidado do
     * `BackfillFonteCommand::gravar()`.
     *
     * @param  array<string, mixed>  $dados
     */
    private function gravar(ConsultaResultado $resultado, array $dados, bool $mudou): void
    {
        if (! $mudou || ! $this->aplicar) {
            return;
        }

        $fresco = ConsultaResultado::query()->find($resultado->id);

        if ($fresco === null) {
            return;
        }

        $atual = (array) $fresco->resultado_dados;

        foreach ($dados as $chave => $bloco) {
            if (! is_array($bloco) || ! is_array($atual[$chave] ?? null)) {
                continue;
            }

            foreach (['comprovante_arquivo', 'comprovante_arquivado_em', 'comprovantes_anteriores'] as $campo) {
                if (array_key_exists($campo, $bloco)) {
                    $atual[$chave][$campo] = $bloco[$campo];
                }
            }

            foreach (['path', 'arquivado_em'] as $campo) {
                if (! array_key_exists($campo, $bloco)) {
                    unset($atual[$chave][$campo]);
                }
            }
        }

        $fresco->resultado_dados = $atual;
        $fresco->save();
    }
}
