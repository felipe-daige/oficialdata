<?php

namespace App\Services\Arquivos;

use App\Models\User;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Entitlements\EntitlementService;
use App\Support\Cnpj;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ArquivoUsuarioService
{
    private const DISK = 'local';

    public function __construct(private EntitlementService $entitlements) {}

    /**
     * @return Collection<int, array{
     *   id:string,path:string,nome:string,nome_download:string,previewavel:bool,historico_url:?string,origem_ref:?string,dono_documento:?string,dono_nome:?string,origem:string,origem_label:string,
     *   extensao:string,mime_type:string,tamanho_bytes:int,tamanho_formatado:string,
     *   modificado_em:Carbon,pode_excluir:bool
     * }>
     */
    public function listar(User $user): Collection
    {
        $disk = Storage::disk(self::DISK);
        $arquivos = collect();
        $origens = $this->origensPorPath($user);
        $judiciaisRestritos = array_flip($this->judiciaisRestritos($user));

        foreach ($this->raizesDoUsuario($user) as $origem => $raiz) {
            // A listagem da raiz fica FORA do try por arquivo de propósito: em 2026-08-01 uma falha
            // transitória de I/O em `comprovantes/{id}` derrubou a central inteira em 500. Uma origem
            // indisponível (ou inexistente — usuário que nunca gerou comprovante) degrada para
            // "sem arquivos desta origem"; as outras continuam listando.
            try {
                $paths = $disk->allFiles($raiz);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Falha ao listar raiz de arquivos do usuário', [
                    'user_id' => $user->id,
                    'origem' => $origem,
                    'raiz' => $raiz,
                    'erro' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($paths as $path) {
                if (isset($judiciaisRestritos[$path]) || ! $this->pathPermitido($path, $user) || ! $disk->exists($path)) {
                    continue;
                }

                try {
                    $tamanho = max(0, (int) $disk->size($path));
                    $timestamp = (int) $disk->lastModified($path);
                    $mime = (string) ($disk->mimeType($path) ?: 'application/octet-stream');
                } catch (\Throwable) {
                    continue;
                }

                $extensao = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
                $modificadoEm = Carbon::createFromTimestamp($timestamp);

                $nome = $origem === 'upload'
                    ? basename($path)
                    : $this->nomeComprovante($path, $modificadoEm, $extensao);

                $arquivos->push([
                    'id' => $this->identificador($path),
                    'path' => $path,
                    'nome' => $nome,
                    'nome_download' => $this->nomeDownload($nome, $extensao, $origem),
                    'previewavel' => $this->previewContentType($extensao) !== null,
                    'baixavel' => true,
                    'historico_url' => $origens[$path]['url'] ?? null,
                    // Referência do arquivo: de qual consulta/fonte ele saiu. Upload não tem
                    // origem para citar (o próprio usuário subiu); comprovante sem referência é
                    // órfão — a consulta que o gerou não existe mais — e a tela diz isso, em vez
                    // de deixar a coluna muda.
                    'origem_ref' => $origens[$path]['ref'] ?? null,
                    'origem_lote_id' => $origens[$path]['lote_id'] ?? null,
                    // Chave da fonte: documento de cartório sai pela cópia sem o requerente.
                    'fonte' => $origens[$path]['fonte'] ?? null,
                    'dono_documento' => $this->donoDocumento($origens[$path] ?? null, $origem, $path),
                    'dono_nome' => $origens[$path]['nome'] ?? null,
                    'origem' => $origem,
                    'origem_label' => $origem === 'upload' ? 'Enviado por você' : 'Gerado pelo sistema',
                    'extensao' => $extensao !== '' ? strtoupper($extensao) : 'ARQUIVO',
                    'mime_type' => $mime,
                    'tamanho_bytes' => $tamanho,
                    'tamanho_formatado' => $this->formatarBytes($tamanho),
                    'modificado_em' => $modificadoEm,
                    // Comprovante passou a ser excluível em 2026-08-22. Antes a central travava a
                    // exclusão "para preservar a trilha fiscal" — mas quem paga pelo espaço é o
                    // cliente, e uma matrícula digitalizada de 47 MB come 19% da cota do plano Free
                    // sem que ele possa fazer nada. A trilha continua de pé pela LÁPIDE que
                    // `marcarExcluido()` grava na origem: some o arquivo, fica o registro de que
                    // existiu, quem apagou e quando.
                    'pode_excluir' => $origem !== 'importacao',
                    // Apagar recibo é reversível (reconsulta refaz); apagar a matrícula não é — a
                    // origem só reemite cobrando outro emolumento. A tela avisa por causa disto.
                    'entrega' => (bool) ($origens[$path]['entrega'] ?? false),
                ]);
            }
        }

        return $arquivos
            ->merge($this->itensImportacao($user))
            ->sortByDesc(fn (array $arquivo) => $arquivo['modificado_em']->timestamp)
            ->values();
    }

    /**
     * Itens virtuais das importações EFD/XML (vivem no banco, não no disco).
     * EFD guarda o SPED bruto em `arquivo_base64` e é baixável; do XML só restam
     * os metadados (o job apaga os originais após processar) — lista sem download.
     * O peso de ambos conta na quota do plano.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function itensImportacao(User $user): Collection
    {
        $efds = \App\Models\EfdImportacao::query()
            ->where('user_id', $user->id)
            ->select('id', 'filename', 'tipo_efd', 'cnpj', 'cliente_id', 'created_at')
            // Peso real do arquivo (base64 infla 33%); nunca carregar o blob aqui.
            ->selectRaw('COALESCE(FLOOR(LENGTH(arquivo_base64) * 3 / 4), 0)::bigint AS tamanho_estimado')
            ->get();

        $xmls = \App\Models\XmlImportacao::query()
            ->where('user_id', $user->id)
            ->get(['id', 'filename', 'tipo_documento', 'tamanho_total_bytes', 'total_xmls', 'cliente_id', 'created_at']);

        $clientes = \App\Models\Cliente::query()
            ->where('user_id', $user->id)
            ->whereIn('id', $efds->pluck('cliente_id')->merge($xmls->pluck('cliente_id'))->filter()->unique()->all())
            ->get(['id', 'documento', 'nome', 'razao_social'])
            ->keyBy('id');

        $itens = collect();

        foreach ($efds as $efd) {
            $cliente = $clientes[$efd->cliente_id] ?? null;
            $itens->push($this->itemImportacao(
                pseudoPath: "importacao/efd/{$efd->id}",
                nome: (string) ($efd->filename ?: "Importação EFD #{$efd->id}"),
                tipoLabel: (string) ($efd->tipo_efd ?: 'EFD'),
                tamanho: (int) $efd->tamanho_estimado,
                criadoEm: $efd->created_at ?? now(),
                historicoUrl: route('app.importacao.efd.detalhes', $efd->id),
                origemRef: 'Importação EFD #'.$efd->id,
                documento: $cliente?->documento ?? ($efd->cnpj ?: null),
                donoNome: $cliente?->razao_social ?? $cliente?->nome,
                baixavel: $efd->tamanho_estimado > 0,
                extensaoPadrao: 'TXT',
            ));
        }

        foreach ($xmls as $xml) {
            $cliente = $clientes[$xml->cliente_id] ?? null;
            $notas = (int) $xml->total_xmls;
            $itens->push($this->itemImportacao(
                pseudoPath: "importacao/xml/{$xml->id}",
                nome: (string) ($xml->filename ?: "Importação XML #{$xml->id}"),
                tipoLabel: 'Lote XML '.($xml->tipo_documento ?: 'NFE').($notas > 0 ? " · {$notas} nota(s)" : ''),
                tamanho: max(0, (int) $xml->tamanho_total_bytes),
                criadoEm: $xml->created_at ?? now(),
                historicoUrl: route('app.importacao.xml.detalhes', $xml->id),
                origemRef: 'Importação XML #'.$xml->id,
                documento: $cliente?->documento,
                donoNome: $cliente?->razao_social ?? $cliente?->nome,
                baixavel: false,
                extensaoPadrao: 'XML',
            ));
        }

        return $itens;
    }

    /** @return array<string, mixed> */
    private function itemImportacao(
        string $pseudoPath,
        string $nome,
        string $tipoLabel,
        int $tamanho,
        Carbon $criadoEm,
        string $historicoUrl,
        string $origemRef,
        ?string $documento,
        ?string $donoNome,
        bool $baixavel,
        string $extensaoPadrao,
    ): array {
        $extensao = strtoupper((string) pathinfo($nome, PATHINFO_EXTENSION)) ?: $extensaoPadrao;
        $documento = $documento !== null && $documento !== '' ? Cnpj::formatar($documento) : null;

        return [
            'id' => $this->identificador($pseudoPath),
            'path' => $pseudoPath,
            'nome' => $nome,
            'nome_download' => $this->nomeDownload($nome, '', 'importacao'),
            'previewavel' => false,
            'baixavel' => $baixavel,
            'historico_url' => $historicoUrl,
            'origem_ref' => $origemRef,
            'dono_documento' => $documento,
            'dono_nome' => $donoNome,
            'origem' => 'importacao',
            'origem_label' => 'Importado por você',
            'extensao' => $extensao,
            'mime_type' => $tipoLabel,
            'tamanho_bytes' => $tamanho,
            'tamanho_formatado' => $this->formatarBytes($tamanho),
            'modificado_em' => Carbon::instance($criadoEm),
            'pode_excluir' => false,
            'entrega' => false,
        ];
    }

    /**
     * Zera o cache do {@see self::usoAproximado()}.
     *
     * Chamado onde o número MUDA por ação do próprio usuário — apagar 47 MB para calar o aviso e o
     * aviso continuar lá por cinco minutos é a plataforma dizendo que ele não conseguiu.
     */
    private function esquecerUso(User $user): void
    {
        \Illuminate\Support\Facades\Cache::forget('arquivos:uso-aproximado:'.$user->id);
    }

    /**
     * Uso do armazenamento para AVISO, não para decisão de cobrança.
     *
     * O `resumo()` é exato e caro: varre o disco inteiro e cruza os comprovantes com as origens no
     * banco. Isso é o certo em `/app/arquivos`, onde os arquivos estão listados logo abaixo e um
     * número velho seria visivelmente errado. Numa tela de COMPRA seria peso morto no caminho
     * crítico de quem só quer executar uma consulta.
     *
     * 🔴 Cache de 5 min é aceitável aqui porque este número nunca decide nada: entrega paga grava
     * mesmo com a conta estourada — cota é limite de PLANO, documento é COMPRA. O aviso existe para
     * o cliente poder liberar espaço ou contratar o pacote extra ANTES de gastar, não para barrar a
     * venda depois que o dinheiro saiu. Se ele estiver 5 minutos desatualizado, ninguém perde nada.
     *
     * @return array{usado_formatado:string,quota_formatada:string,disponivel_formatado:string,percentual:float,ilimitado:bool}
     */
    public function usoAproximado(User $user): array
    {
        return \Illuminate\Support\Facades\Cache::remember(
            'arquivos:uso-aproximado:'.$user->id,
            300,
            function () use ($user) {
                $resumo = $this->resumo($user);

                return [
                    'usado_formatado' => (string) $resumo['usado_formatado'],
                    'quota_formatada' => (string) $resumo['quota_formatada'],
                    'disponivel_formatado' => (string) $resumo['disponivel_formatado'],
                    'percentual' => (float) $resumo['percentual'],
                    'ilimitado' => $resumo['quota_bytes'] === null,
                ];
            },
        );
    }

    /** @return array<string, int|float|string|null> */
    public function resumo(User $user, ?Collection $arquivos = null): array
    {
        $arquivos ??= $this->listar($user);
        $usado = (int) $arquivos->sum('tamanho_bytes');
        // O gate administrativo restringe leitura, sem liberar artificialmente espaço da conta.
        foreach ($this->judiciaisRestritos($user) as $path) {
            if (Storage::disk(self::DISK)->exists($path)) {
                $usado += max(0, (int) Storage::disk(self::DISK)->size($path));
            }
        }
        // Anexos individuais contam na quota, mas não aparecem na central compartilhada.
        foreach (Storage::disk(self::DISK)->allFiles('arquivos/'.$user->id.'/mensagens-privadas') as $path) {
            $usado += max(0, (int) Storage::disk(self::DISK)->size($path));
        }
        $quota = $this->quotaBytes($user);
        $percentual = $quota === null || $quota <= 0
            ? 0.0
            : min(100, round(($usado / $quota) * 100, 1));

        return [
            'usado_bytes' => $usado,
            'usado_formatado' => $this->formatarBytes($usado),
            'quota_bytes' => $quota,
            'quota_formatada' => $quota === null ? 'Ilimitado' : $this->formatarBytes($quota),
            'disponivel_bytes' => $quota === null ? null : max(0, $quota - $usado),
            'disponivel_formatado' => $quota === null ? 'Ilimitado' : $this->formatarBytes(max(0, $quota - $usado)),
            'percentual' => $percentual,
            'total_arquivos' => $arquivos->count(),
            'total_uploads' => $arquivos->where('origem', 'upload')->count(),
            'total_comprovantes' => $arquivos->where('origem', 'comprovante')->count(),
            'total_importados' => $arquivos->where('origem', 'importacao')->count(),
        ];
    }

    /**
     * Bloqueia gravação/importação que estoure a quota do plano. Compartilhado
     * entre upload manual, importação EFD e importação XML — quota cheia trava
     * os três até o usuário liberar espaço ou subir de plano.
     *
     * @throws ValidationException
     */
    public function garantirEspaco(User $user, int $bytesNovos, string $campo = 'arquivos'): void
    {
        $resumo = $this->resumo($user);
        $quota = $resumo['quota_bytes'];

        if ($quota !== null && ((int) $resumo['usado_bytes'] + $bytesNovos) > $quota) {
            $faltam = ((int) $resumo['usado_bytes'] + $bytesNovos) - $quota;

            throw ValidationException::withMessages([
                $campo => 'Este envio ultrapassa o espaço do seu plano em '
                    .$this->formatarBytes($faltam).'. Remova uploads ou aumente seu armazenamento.',
            ]);
        }
    }

    /**
     * @param  array<int, UploadedFile>  $uploads
     * @return array<int, string> paths gravados
     */
    public function armazenar(User $user, array $uploads, bool $conversaPrivada = false): array
    {
        return Cache::lock("arquivos:upload:{$user->id}", 15)->block(5, function () use ($user, $uploads, $conversaPrivada) {
            $bytesNovos = array_sum(array_map(
                fn (UploadedFile $arquivo) => max(0, (int) $arquivo->getSize()),
                $uploads,
            ));
            $this->garantirEspaco($user, $bytesNovos);

            $gravados = [];

            try {
                foreach ($uploads as $arquivo) {
                    $agora = now();
                    $diretorio = sprintf(
                        'arquivos/%d/%s/%s/%s',
                        $user->id,
                        $agora->format('Y'),
                        $agora->format('m'),
                        Str::ulid(),
                    );
                    if ($conversaPrivada) {
                        $diretorio = str_replace('arquivos/'.$user->id.'/', 'arquivos/'.$user->id.'/mensagens-privadas/', $diretorio);
                    }
                    $nome = $this->sanitizarNome($arquivo->getClientOriginalName());
                    $path = Storage::disk(self::DISK)->putFileAs($diretorio, $arquivo, $nome);

                    if (! is_string($path) || $path === '') {
                        throw new RuntimeException('O storage recusou a gravação do arquivo.');
                    }

                    $gravados[] = $path;
                }
            } catch (\Throwable $e) {
                foreach ($gravados as $path) {
                    Storage::disk(self::DISK)->deleteDirectory(dirname($path));
                }

                throw $e;
            }

            $this->esquecerUso($user);

            return $gravados;
        });
    }

    /**
     * @return array{id:string,path:string,nome:string,nome_download:string,previewavel:bool,historico_url:?string,origem_ref:?string,dono_documento:?string,dono_nome:?string,origem:string,origem_label:string,
     *   extensao:string,mime_type:string,tamanho_bytes:int,tamanho_formatado:string,
     *   modificado_em:Carbon,pode_excluir:bool}|null
     */
    public function localizar(User $user, string $id): ?array
    {
        $path = $this->pathDoIdentificador($id);
        if ($path === null) {
            return null;
        }

        // Pseudo-path de importação (importacao/efd/{id} | importacao/xml/{id}):
        // o escopo por usuário já vem do listar — id de outro usuário não aparece.
        if (! preg_match('#^importacao/(efd|xml)/\d+$#', $path) && ! $this->pathPermitido($path, $user)) {
            return null;
        }

        return $this->listar($user)->firstWhere('path', $path);
    }

    /**
     * Download do SPED bruto de uma importação EFD (vive em arquivo_base64).
     * Só chega aqui item já localizado/escopado pelo listar do próprio usuário.
     *
     * @param  array<string, mixed>  $item
     */
    public function downloadImportacaoEfd(User $user, array $item): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        if (! preg_match('#^importacao/efd/(\d+)$#', (string) $item['path'], $m)) {
            abort(404, 'Arquivo não encontrado.');
        }

        $base64 = \App\Models\EfdImportacao::query()
            ->where('user_id', $user->id)
            ->where('id', (int) $m[1])
            ->value('arquivo_base64');
        abort_if($base64 === null || $base64 === '', 404, 'O arquivo original desta importação não está disponível.');

        return response()->streamDownload(
            function () use ($base64) {
                echo base64_decode($base64);
            },
            $item['nome_download'],
            ['Content-Type' => 'text/plain; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff'],
        );
    }

    /**
     * Apaga um arquivo da central — upload manual OU comprovante/documento gerado pelo sistema.
     *
     * 🔴 O comprovante deixa LÁPIDE, o upload não. Um upload é do usuário e nunca esteve na trilha;
     * um comprovante é o que prova que uma consulta paga aconteceu, e sumir sem registro
     * transformaria "eu apaguei" e "nunca existiu" na mesma coisa diante de uma auditoria. Por isso
     * a origem guarda quem apagou e quando, no lugar exato onde o ponteiro do arquivo vivia.
     *
     * Ordem importa: a lápide é gravada ANTES do `delete()`. Invertido, uma falha de escrita no
     * banco deixaria o arquivo apagado e a origem ainda apontando para ele — link morto sem
     * explicação, que é pior do que qualquer um dos dois estados inteiros.
     */
    public function excluir(User $user, string $id, ?User $ator = null): bool
    {
        $arquivo = $this->localizar($user, $id);
        if ($arquivo === null || ! $arquivo['pode_excluir']) {
            return false;
        }

        if (($arquivo['origem'] ?? null) === 'comprovante') {
            $this->marcarExcluido($user, (string) $arquivo['path'], $ator ?? $user);
        }

        $apagado = Storage::disk(self::DISK)->delete($arquivo['path']);
        if ($apagado) {
            $this->limparDiretorioVazio(dirname($arquivo['path']));
            $this->esquecerUso($user);
        }

        return $apagado;
    }

    /**
     * Remove o diretório APENAS se ele ficou vazio.
     *
     * 🔴 Era `deleteDirectory(dirname($path))` direto, e `deleteDirectory` é RECURSIVO: apagar um
     * comprovante levava junto TODOS os outros do mesmo mês, porque comprovante mora em
     * `comprovantes/{user}/{ano}/{mes}/` — pasta compartilhada por dezenas de arquivos. Em
     * 2026-08-22 isso apagou a pasta inteira da conta 1 (208 arquivos, entre eles a matrícula de
     * 46 MB que custou emolumento) numa exclusão de um arquivo só.
     *
     * Upload não sofria: cada um recebe um diretório ULID próprio, e ali o diretório É o arquivo.
     */
    private function limparDiretorioVazio(string $diretorio): void
    {
        $disk = Storage::disk(self::DISK);

        if ($disk->files($diretorio) === [] && $disk->directories($diretorio) === []) {
            $disk->deleteDirectory($diretorio);
        }
    }

    /**
     * Lápide do comprovante: troca o ponteiro do arquivo pelo registro de que ele existiu.
     *
     * Mora onde o ponteiro morava — `resultado_dados[fonte]` da consulta, `payload` do snapshot
     * DF-e — porque assim a tela que mostrava o botão é a mesma que passa a explicar o sumiço, sem
     * tabela nova e sem junção. `certidao_pedidos` e `certidoes` só perdem o ponteiro: manter path
     * apagado ali faria o alerta de vencimento oferecer download de um arquivo que não existe mais.
     *
     * O ator é quem CLICOU, nunca o dono da conta: numa conta com equipe, "a Renata apagou" e "a
     * conta apagou" são respostas diferentes para a mesma pergunta da auditoria.
     */
    private function marcarExcluido(User $user, string $path, User $ator): void
    {
        $lapide = [
            'comprovante_excluido_em' => now()->toIso8601String(),
            'comprovante_excluido_por' => $ator->id,
            'comprovante_excluido_por_nome' => (string) ($ator->name ?? ''),
        ];

        $resultados = \App\Models\ConsultaResultado::query()
            ->whereHas('lote', fn ($q) => $q->where('user_id', $user->id))
            ->whereRaw('resultado_dados::text LIKE ?', ['%'.$path.'%'])
            ->get(['id', 'consulta_lote_id', 'resultado_dados']);

        foreach ($resultados as $resultado) {
            $dados = (array) $resultado->resultado_dados;
            $alterado = false;

            foreach ($dados as $chave => $bloco) {
                if (! is_array($bloco)) {
                    continue;
                }

                // Versão anterior apagada pelo cliente: some do histórico de ponteiros, senão a
                // central continuaria listando um arquivo que não existe mais.
                $guardados = (array) ($bloco['comprovantes_anteriores'] ?? []);
                $anteriores = array_values(array_filter($guardados, fn ($guardado) => $guardado !== $path));
                if (count($anteriores) !== count($guardados)) {
                    if ($anteriores === []) {
                        unset($dados[$chave]['comprovantes_anteriores']);
                    } else {
                        $dados[$chave]['comprovantes_anteriores'] = $anteriores;
                    }
                    $alterado = true;
                }

                if (($bloco['comprovante_arquivo'] ?? null) !== $path) {
                    continue;
                }

                $dados[$chave]['comprovante_arquivo'] = null;
                $dados[$chave] = $dados[$chave] + $lapide;
                $alterado = true;
            }

            if ($alterado) {
                $resultado->resultado_dados = $dados;
                $resultado->save();
            }
        }

        \App\Models\CertidaoPedido::where('user_id', $user->id)
            ->where('arquivo_path', $path)
            ->update(['arquivo_path' => null]);

        \App\Models\Certidao::where('user_id', $user->id)
            ->where('arquivo_path', $path)
            ->update(['arquivo_path' => null]);

        foreach ([\App\Models\NfeConsulta::class, \App\Models\CteConsulta::class] as $model) {
            foreach ($model::query()->where('user_id', $user->id)
                ->whereRaw('payload::text LIKE ?', ['%'.$path.'%'])->get() as $snapshot) {
                $payload = (array) $snapshot->payload;
                $arquivos = (array) ($payload['comprovantes_arquivos'] ?? []);
                $excluidos = (array) ($payload['comprovantes_excluidos'] ?? []);
                $alterado = false;

                foreach ($arquivos as $tipo => $guardado) {
                    if ($guardado !== $path) {
                        continue;
                    }

                    unset($arquivos[$tipo]);
                    $excluidos[$tipo] = $lapide;
                    $alterado = true;
                }

                if ($alterado) {
                    $payload['comprovantes_arquivos'] = $arquivos;
                    $payload['comprovantes_excluidos'] = $excluidos;
                    $snapshot->payload = $payload;
                    $snapshot->save();
                }
            }
        }
    }

    /**
     * Mapa path do comprovante => origem: URL da tela (lote de consulta CNPJ,
     * resultado da busca avulsa ou do lote clearance) + CNPJ/nome do titular do
     * documento. Comprovante sem referência no banco (órfão/legado) fica de fora.
     *
     * @return array<string, array{url:?string,ref:string,documento:?string,nome:?string,entrega?:bool}>
     */
    private function origensPorPath(User $user): array
    {
        $mapa = [];

        $resultados = \App\Models\ConsultaResultado::query()
            ->with(['participante:id,documento,razao_social', 'cliente:id,documento,nome,razao_social'])
            ->whereHas('lote', fn ($q) => $q->where('user_id', $user->id))
            // `origem_paginas` também: a página crua da origem é arquivada ANTES do comprovante, e
            // um PDF que falhe no meio deixaria o HTML no disco sem nenhuma linha apontando p/ ele.
            ->whereRaw("(resultado_dados::text LIKE '%comprovante_arquivo%' OR resultado_dados::text LIKE '%origem_paginas%')")
            ->get(['id', 'consulta_lote_id', 'participante_id', 'cliente_id', 'resultado_dados']);
        foreach ($resultados as $resultado) {
            $origem = [
                'documento' => $resultado->participante?->documento ?? $resultado->cliente?->documento,
                'nome' => $resultado->participante?->razao_social
                    ?? $resultado->cliente?->razao_social
                    ?? $resultado->cliente?->nome,
                // Lote de origem: é por ele que o comprovante de um relatório se agrupa no PDF.
                'lote_id' => (int) $resultado->consulta_lote_id,
            ];
            foreach ((array) $resultado->resultado_dados as $chaveFonte => $bloco) {
                if (! is_array($bloco)) {
                    continue;
                }

                // Arquivo que um fluxo posterior substituiu (sintético trocado pelo oficial da
                // Pesquisa Prévia, recibo do portal trocado pela matrícula, retry da fonte). Ele
                // continua no disco e conta na cota — então tem origem, com o rótulo dizendo que
                // não é a versão vigente. Ver ComprovanteArquivador::preservarComprovanteAnterior().
                foreach ((array) ($bloco['comprovantes_anteriores'] ?? []) as $anterior) {
                    if (is_string($anterior) && $anterior !== '') {
                        $mapa[$anterior] = $origem + [
                            'url' => $this->urlLoteFonte((int) $resultado->consulta_lote_id, (string) $chaveFonte),
                            'fonte' => (string) $chaveFonte,
                            'fonte' => (string) $chaveFonte,
                            'ref' => $this->refConsulta((int) $resultado->consulta_lote_id, (string) $chaveFonte)
                                .' (versão anterior)',
                            'entrega' => false,
                        ];
                    }
                }

                // Página CRUA da origem (CETESB, SIAM/MG): a fonte não emite documento, então o
                // HTML que ela devolveu é arquivado junto e o SHA-256 dele vai impresso no
                // comprovante. Sem esta entrada o arquivo pesava na cota e aparecia na central sem
                // dizer de onde veio — o mesmo defeito de `comprovantes_anteriores`.
                foreach ((array) ($bloco['origem_paginas'] ?? []) as $pagina) {
                    $path = is_array($pagina) ? (string) ($pagina['arquivo'] ?? '') : '';

                    if ($path !== '') {
                        $mapa[$path] = $origem + [
                            'url' => $this->urlLoteFonte((int) $resultado->consulta_lote_id, (string) $chaveFonte),
                            'fonte' => (string) $chaveFonte,
                            'fonte' => (string) $chaveFonte,
                            'ref' => $this->refConsulta((int) $resultado->consulta_lote_id, (string) $chaveFonte)
                                .' (página da origem)',
                            'entrega' => false,
                        ];
                    }
                }

                if (! empty($bloco['comprovante_arquivo'])) {
                    $mapa[(string) $bloco['comprovante_arquivo']] = $origem + [
                        // A URL é POR FONTE, não por lote: uma consulta entrega vários arquivos (um
                        // por fonte consultada) e todos apontavam para o topo da mesma tela. Quem
                        // clicava caía num mosaico de cards fechados e tinha de procurar de qual
                        // deles o arquivo saiu. O `?fonte=` abre e rola até aquele card.
                        'url' => $this->urlLoteFonte((int) $resultado->consulta_lote_id, (string) $chaveFonte),
                        'fonte' => (string) $chaveFonte,
                        'ref' => $this->refConsulta((int) $resultado->consulta_lote_id, (string) $chaveFonte),
                        // Matrícula, certidão de inteiro teor e pesquisa prévia: o arquivo é a
                        // compra, não o recibo dela. A tela de exclusão precisa saber.
                        'entrega' => \App\Services\Consultas\ComprovanteArquivador::ehDocumentoEntrega((string) $chaveFonte),
                    ];
                }
            }
        }

        $mapa = $this->comOrigensDeCertidao($user, $mapa);

        $snapshots = collect();
        foreach ([\App\Models\NfeConsulta::class, \App\Models\CteConsulta::class] as $model) {
            $snapshots = $snapshots->merge(
                $model::query()
                    ->where('user_id', $user->id)
                    ->whereNotNull('consulta_lote_id')
                    ->whereRaw("payload::text LIKE '%comprovantes_arquivos%'")
                    ->get(['id', 'chave_acesso', 'tipo_documento', 'consulta_lote_id', 'emit_cnpj', 'emit_nome', 'payload']),
            );
        }
        if ($snapshots->isEmpty()) {
            return $mapa;
        }

        // fluxo_origem do lote decide a tela: busca avulsa × clearance em lote (legado null = lote).
        $fluxos = \App\Models\ConsultaLote::query()
            ->whereIn('id', $snapshots->pluck('consulta_lote_id')->unique()->all())
            ->pluck('resultado_resumo', 'id')
            ->map(fn ($resumo) => is_array($resumo) ? ($resumo['fluxo_origem'] ?? 'lote') : 'lote');

        foreach ($snapshots as $snapshot) {
            $origem = [
                'url' => $fluxos[$snapshot->consulta_lote_id] === 'avulsa'
                    ? route('app.clearance.buscar.resultado', $snapshot->consulta_lote_id).'?'.http_build_query([
                        'chave_acesso' => $snapshot->chave_acesso,
                        'tipo_documento' => $snapshot->tipo_documento ?: 'NFE',
                    ])
                    : route('app.clearance.notas.resultado', $snapshot->consulta_lote_id),
                // Emitente do documento; fallback = CNPJ embutido na chave (pos. 7-20).
                'documento' => $snapshot->emit_cnpj ?: $this->documentoDoRotulo((string) $snapshot->chave_acesso),
                'nome' => $snapshot->emit_nome,
                'ref' => 'Clearance · '.(strtoupper((string) $snapshot->tipo_documento) === 'CTE' ? 'CT-e' : 'NF-e')
                    .' final '.substr((string) $snapshot->chave_acesso, -6),
            ];

            foreach ((array) data_get($snapshot->payload, 'comprovantes_arquivos', []) as $path) {
                if (is_string($path) && $path !== '') {
                    $mapa[$path] = $origem;
                }
            }
        }

        return $mapa;
    }

    /**
     * Comprovante cujo ponteiro só sobreviveu em `certidoes` / `certidao_pedidos`.
     *
     * Acontece na trilha de 2 etapas (protocolo e e-mail): o PDF é arquivado ANTES de o card do
     * lote ser atualizado, e um erro entre um passo e outro deixa o pedido com `arquivo_path` e o
     * `resultado_dados` sem `comprovante_arquivo`. O arquivo aparecia em Meus Arquivos sem
     * nenhuma referência de onde veio — que é exatamente o que esta tela não pode fazer.
     *
     * @param  array<string, array<string, mixed>>  $mapa
     * @return array<string, array<string, mixed>>
     */
    private function comOrigensDeCertidao(User $user, array $mapa): array
    {
        $fontes = [
            ['tabela' => 'certidao_pedidos', 'rotulo' => 'Pedido de certidão'],
            ['tabela' => 'certidoes', 'rotulo' => 'Certidão'],
        ];

        foreach ($fontes as $fonte) {
            $linhas = \Illuminate\Support\Facades\DB::table($fonte['tabela'])
                ->where('user_id', $user->id)
                ->whereNotNull('arquivo_path')
                ->get(['tipo', 'arquivo_path', 'alvo_documento', 'consulta_lote_id']);

            foreach ($linhas as $linha) {
                $path = (string) $linha->arquivo_path;
                if ($path === '' || isset($mapa[$path])) {
                    continue;
                }

                $loteId = $linha->consulta_lote_id !== null ? (int) $linha->consulta_lote_id : null;
                $mapa[$path] = [
                    'url' => $loteId !== null ? $this->urlLoteFonte($loteId, (string) $linha->tipo) : null,
                    'fonte' => (string) $linha->tipo,
                    'ref' => $loteId !== null
                        ? $this->refConsulta($loteId, (string) $linha->tipo)
                        : $fonte['rotulo'].' · '.$this->nomeFonte((string) $linha->tipo),
                    'documento' => $linha->alvo_documento ?? null,
                    'nome' => null,
                    'lote_id' => $loteId,
                    'entrega' => \App\Services\Consultas\ComprovanteArquivador::ehDocumentoEntrega((string) $linha->tipo),
                ];
            }
        }

        return $mapa;
    }

    /** Resultado do lote já aberto na fonte que gerou o arquivo (o mosaico nasce fechado). */
    private function urlLoteFonte(int $loteId, string $chaveFonte): string
    {
        return route('app.consulta.lote.show', $loteId).'?'.http_build_query(['fonte' => $chaveFonte]);
    }

    /** Referência humana do arquivo: "Consulta #351 · CND Federal". */
    private function refConsulta(int $loteId, string $chaveFonte): string
    {
        return 'Consulta #'.$loteId.' · '.$this->nomeFonte($chaveFonte);
    }

    /** Nome da fonte pelo mesmo mapa que a tela do lote usa; fallback = rótulo do comprovante. */
    private function nomeFonte(string $chave): string
    {
        return (string) config(
            "consultas.fonte_nome.{$chave}",
            ComprovanteArquivador::rotuloFonte($chave),
        );
    }

    /**
     * CNPJ formatado do titular do documento: origem no banco vence; comprovante
     * sem registro cai no parse do rótulo do filename. Upload não tem titular.
     *
     * @param  array{url:?string,documento:?string,nome:?string}|null  $origemInfo
     */
    private function donoDocumento(?array $origemInfo, string $origem, string $path): ?string
    {
        $documento = $origemInfo['documento'] ?? null;
        if ($documento === null && $origem === 'comprovante') {
            $documento = $this->documentoDoRotulo(ComprovanteArquivador::rotuloDePath($path));
        }

        return $documento !== null && $documento !== '' ? Cnpj::formatar($documento) : null;
    }

    /**
     * CNPJ derivado de um texto de rótulo/chave: run de 44 dígitos = chave de
     * acesso (CNPJ do emitente nas posições 7-20); run de 14 dígitos = o próprio.
     */
    private function documentoDoRotulo(?string $texto): ?string
    {
        if ($texto === null || $texto === '') {
            return null;
        }
        if (preg_match('/(?<!\d)(\d{44})(?!\d)/', $texto, $m)) {
            return substr($m[1], 6, 14);
        }
        if (preg_match('/(?<!\d)(\d{14})(?!\d)/', $texto, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Content-Type do preview inline por extensão; null = formato sem preview
     * (XLS/XLSX/ZIP etc. só baixam). XML/TXT/CSV saem como text/plain de
     * propósito — nunca renderizar/executar conteúdo estruturado no navegador.
     */
    public function previewContentType(string $extensao): ?string
    {
        return match (strtolower($extensao)) {
            'pdf' => 'application/pdf',
            'html' => 'text/html; charset=UTF-8',
            'xml', 'txt', 'csv' => 'text/plain; charset=UTF-8',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
    }

    /**
     * Resposta de VISUALIZAÇÃO inline de um arquivo do disco local. Devolve null quando o
     * formato não tem preview — o chamador cai no download.
     *
     * 🔴 `BinaryFileResponse`, nunca `Storage::response()` (que é `StreamedResponse`). O
     * visualizador de PDF do iOS Safari pede o arquivo por FAIXA (cabeçalho `Range`), e um
     * stream responde sempre `200` com o corpo inteiro, sem `Accept-Ranges`: o preview abria
     * EM BRANCO ou pela metade no iPhone/iPad. O BinaryFileResponse anuncia `Accept-Ranges`
     * e responde `206`, que é o que aquele viewer espera.
     *
     * O nome vai como `inline; filename=` com fallback ASCII — rótulo de comprovante tem
     * acento ("Certidão…") e `makeDisposition` recusa não-ASCII sem fallback.
     */
    public function previewResponse(string $path, string $nomeDownload, string $extensao): ?BinaryFileResponse
    {
        $contentType = $this->previewContentType($extensao);
        if ($contentType === null) {
            return null;
        }

        $headers = [
            'Content-Type' => $contentType,
            'X-Content-Type-Options' => 'nosniff',
        ];
        if (str_starts_with($contentType, 'text/html')) {
            // Comprovante HTML é a página inteira do órgão (conteúdo de terceiro) — origem
            // opaca via CSP sandbox: sem script, sem cookies, sem same-origin.
            $headers['Content-Security-Policy'] = 'sandbox';
        }

        return response()
            ->file(Storage::disk(self::DISK)->path($path), $headers)
            ->setContentDisposition('inline', $nomeDownload, str_replace('%', '', Str::ascii($nomeDownload)));
    }

    public function quotaBytes(User $user): ?int
    {
        $plano = $this->entitlements->planFor($user);
        $capabilities = is_array($plano->capabilities) ? $plano->capabilities : [];
        $quotaMb = array_key_exists('armazenamento_mb', $capabilities)
            ? $capabilities['armazenamento_mb']
            : config(
                "arquivos.quota_por_plano_mb.{$plano->codigo}",
                config('arquivos.quota_padrao_mb', 250),
            );

        if ($quotaMb === null) {
            return null; // plano ilimitado: pacotes extras não fazem sentido
        }

        // Add-on de espaço adicional: soma os pacotes contratados (mensal via saldo).
        $owner = $user->accountOwner();
        $sub = $owner->subscription()
            ->where('status', \App\Models\AccountSubscription::STATUS_ATIVA)
            ->first();
        $pacotes = $sub ? (int) $sub->espaco_extra_pacotes : 0;
        if ($pacotes > 0) {
            $quotaMb = (int) $quotaMb + $pacotes * app(\App\Services\Subscription\AddonService::class)->pacoteEspacoMb();
        }

        return max(0, (int) $quotaMb) * 1024 * 1024;
    }

    public function identificador(string $path): string
    {
        return rtrim(strtr(base64_encode($path), '+/', '-_'), '=');
    }

    public function formatarBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        $unidades = ['KB', 'MB', 'GB', 'TB'];
        $valor = $bytes / 1024;

        foreach ($unidades as $unidade) {
            if ($valor < 1024 || $unidade === 'TB') {
                $casas = $valor >= 100 ? 0 : ($valor >= 10 ? 1 : 2);

                return number_format($valor, $casas, ',', '.').' '.$unidade;
            }
            $valor /= 1024;
        }

        return number_format($valor, 2, ',', '.').' TB';
    }

    /** @return list<string> */
    private function judiciaisRestritos(User $user): array
    {
        $ator = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor() : (auth()->user() ?? $user);
        if ($ator?->is_admin) {
            return [];
        }

        return \App\Models\RelatorioPedido::where('user_id', $user->id)
            ->whereIn('tipo', array_map(\App\Services\Relatorios\DossieJudicial::tipo(...), array_keys(\App\Services\Relatorios\DossieJudicial::CLASSES)))
            ->get(['id', 'arquivo_path'])
            // Inclui o caminho de trabalho, mesmo se a transação de conclusão sofreu rollback.
            ->flatMap(fn ($pedido) => [$pedido->arquivo_path, 'arquivos/'.$user->id.'/dossie-judicial-'.$pedido->id.'.pdf'])
            ->filter()->unique()->values()->all();
    }

    /** @return array<string, string> */
    private function raizesDoUsuario(User $user): array
    {
        return [
            'upload' => "arquivos/{$user->id}",
            'comprovante' => "comprovantes/{$user->id}",
        ];
    }

    private function pathPermitido(string $path, User $user): bool
    {
        if (str_starts_with($path, 'arquivos/'.$user->id.'/mensagens-privadas/')) {
            return false;
        }
        if ($path === '' || str_contains($path, '..') || str_contains($path, '\\')) {
            return false;
        }

        foreach ($this->raizesDoUsuario($user) as $raiz) {
            if (str_starts_with($path, $raiz.'/')) {
                return true;
            }
        }

        return false;
    }

    private function pathDoIdentificador(string $id): ?string
    {
        if ($id === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
            return null;
        }

        $base64 = strtr($id, '-_', '+/');
        $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);
        $path = base64_decode($base64, true);

        return is_string($path) && $path !== '' ? $path : null;
    }

    private function sanitizarNome(string $nome): string
    {
        $nome = basename(str_replace('\\', '/', trim($nome)));
        $extensao = strtolower((string) pathinfo($nome, PATHINFO_EXTENSION));
        $base = (string) pathinfo($nome, PATHINFO_FILENAME);
        $base = preg_replace('/[^\pL\pN._ -]+/u', '_', $base) ?: 'arquivo';
        $base = trim(preg_replace('/\s+/u', ' ', $base) ?: 'arquivo', '. ');
        $base = Str::limit($base !== '' ? $base : 'arquivo', 140, '');

        return $extensao !== '' ? "{$base}.{$extensao}" : $base;
    }

    private function nomeComprovante(string $path, Carbon $data, string $extensao): string
    {
        // Arquivos novos carregam o rótulo descritivo no próprio nome ("{rotulo}__{ulid}.{ext}").
        $rotulo = ComprovanteArquivador::rotuloDePath($path);
        if ($rotulo !== null) {
            return preg_replace_callback(
                '/(?<!\d)(\d{14})(?!\d)/',
                fn (array $m) => Cnpj::formatar($m[1]),
                $rotulo,
            ) ?? $rotulo;
        }

        // Legado: só-ULID no nome, sem metadado recuperável.
        $codigo = strtoupper(substr((string) pathinfo($path, PATHINFO_FILENAME), -6));
        $tipo = $extensao !== '' ? strtoupper($extensao) : 'ARQUIVO';

        return "Comprovante {$tipo} · {$data->format('d/m/Y H:i')} · {$codigo}";
    }

    /**
     * Nome usado no Content-Disposition do download. Upload mantém o nome original
     * (já tem extensão); comprovante ganha extensão e troca chars inválidos em
     * filename ("/" da máscara de CNPJ e de datas legadas quebra o Symfony).
     */
    private function nomeDownload(string $nome, string $extensao, string $origem): string
    {
        if ($origem === 'upload') {
            return $nome;
        }

        $base = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $nome);
        $extensao = strtolower($extensao);

        return $extensao !== '' ? "{$base}.{$extensao}" : $base;
    }
}
