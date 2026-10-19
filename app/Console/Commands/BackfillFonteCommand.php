<?php

namespace App\Console\Commands;

use App\Models\ConsultaResultado;
use App\Services\Consultas\ComprovanteArquivador;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\ProviderResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Re-executa UMA fonte sobre resultados JÁ PAGOS cujo bloco ficou sem veredito, e substitui o
 * bloco no lugar — sem cobrar de novo, sem criar lote e sem mexer nas outras fontes da linha.
 *
 * Existe porque um defeito de LEITURA nossa não é falha da origem: a consulta foi paga, a origem
 * respondeu, e só o normalizador não soube ler. O cliente não tem o que reprocessar — do lado dele
 * a consulta "terminou". Nesses casos o conserto tem de ir até o dado que ele já comprou, senão o
 * fix só vale para quem consultar depois.
 *
 * Aconteceu duas vezes em 2026-09-02, na mesma família:
 *   - `ceis`/`cnep`: a relação é o `data[]` do topo, não uma chave do `data[0]`. Não gerou
 *     backfill porque as 33 consultas da base caíram todas em `612` (o ramo quebrado nunca rodou).
 *   - `improbidade`: `registros` é o CONTADOR e a relação é `registros_lista`. 16 consultas pagas,
 *     16 INDETERMINADO sobre um `200` que dizia `certidao_negativa: true`.
 *
 * 🔴 NUNCA piora o que está gravado. Se a re-execução voltar no mesmo status ruim (ou a origem
 * falhar), o bloco antigo fica como está e a linha entra no relatório. Substituir um veredito por
 * outro igualmente vazio só trocaria a data e queimaria dinheiro.
 *
 *   php artisan consultas:backfill-fonte improbidade --dry-run
 *   php artisan consultas:backfill-fonte improbidade --lote=516 --lote=517
 *
 * `--status=AUSENTE` cobre a OUTRA forma do mesmo estrago: a fonte foi VENDIDA e não deixou bloco
 * nenhum. Aí o defeito não foi de leitura e sim de ESCRITA (param recusado, fonte que o worker não
 * conhecia, origem fora do ar), mas a conclusão é a mesma — o cliente pagou, o conserto saiu depois
 * e o dado comprado continua faltando. Medido em 2026-09-03: o `ceat_trt` do lote 478 morreu em
 * `607` porque o TRT23 recusa `nome` junto do CNPJ, e o alvo tinha eleven ações trabalhistas que o
 * cliente nunca viu.
 */
class BackfillFonteCommand extends Command
{
    protected $signature = 'consultas:backfill-fonte
                            {chave : chave da fonte (ex.: improbidade)}
                            {--status=INDETERMINADO : status do bloco que qualifica a linha; AUSENTE = linhas sem bloco nenhum; SEM_PROCEDENCIA = bloco entregue sem prova de origem}
                            {--lote=* : restringe a estes lotes (default: todos)}
                            {--limite=200 : teto de linhas nesta passagem}
                            {--dry-run : lista o que seria re-executado, sem chamar a origem}
                            {--alvo-corrigido : libera as linhas paradas em 608 — use SÓ depois de corrigir o cadastro do alvo}
                            {--avisar-cliente : manda ao dono do lote o e-mail de entrega diferida (1 por lote, com o kit anexo)}';

    protected $description = 'Re-executa uma fonte em resultados já pagos que ficaram sem veredito, substituindo o bloco no lugar';

    /** Sentinela de `--status`: linhas em que a fonte vendida não deixou bloco nenhum. */
    private const SEM_BLOCO = 'AUSENTE';

    /**
     * Sentinela de `--status`: o bloco está lá, com veredito e tudo, e SEM prova de origem
     * (`origem_paginas`). É o terceiro estrago da mesma família — não é a leitura nem a escrita do
     * DADO, é o COMPROVANTE. Sem procedência o código de conferência regride para identificadores
     * fixos (usuário, fonte, documento) e sai IGUAL em duas consultas do mesmo alvo no mesmo dia:
     * o papel passa a provar "isto saiu da OficialData" em vez de "este comprovante é aquela
     * consulta". Medido em 2026-09-04 nos lotes 556 e 565, nas 4 fontes de sanção da CGU, entre a
     * migração para a API oficial e o fix `a9afcfeb`.
     *
     * 🔴 Só qualifica quem PODE ter procedência: fonte que emite documento da própria origem
     * (certidão em PDF) nunca teve `origem_paginas` e não está quebrada — varrer por ausência
     * pegaria a base inteira e re-executaria consulta paga para trocar papel que está certo.
     */
    private const SEM_PROCEDENCIA = 'SEM_PROCEDENCIA';

    public function handle(
        FonteRegistry $registry,
        ProviderResolver $resolver,
        ComprovanteArquivador $arquivador,
        \App\Services\Consultas\CaminhoDiretoResolver $caminhoDireto,
        \App\Services\Provedores\RegistroCustoProvedor $custoLedger,
    ): int {
        $chave = (string) $this->argument('chave');
        $statusAlvo = (string) $this->option('status');

        $fonte = $registry->get($chave);
        if ($fonte === null) {
            $this->error("Fonte desconhecida: {$chave}");

            return self::FAILURE;
        }

        // 🔴 O guard pergunta pela fonte que VAI RODAR, não pela vendida. Onde existe caminho
        // direto as duas divergem: `tjsp_segundo_grau` (InfoSimples) emite o documento da origem,
        // mas quem executa desde 2026-09-08 é `tjsp_esaj_segundo_grau`, cujo comprovante é
        // sintético — e o comando recusava a varredura da chave que o lote de fato vendeu, que é a
        // única por onde a linha é encontrada. O alvo ainda não existe aqui (a decisão do caminho
        // direto é POR ALVO), então basta que o par declarado tenha comprovante sintético: quem não
        // tiver cai no gate de sempre.
        $sinteticoPossivel = $fonte instanceof \App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;

        if (! $sinteticoPossivel
            && ($pareada = \App\Services\Consultas\CaminhoDiretoResolver::CAMINHOS_DIRETOS[$chave] ?? null) !== null) {
            $sinteticoPossivel = $registry->get($pareada)
                instanceof \App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
        }

        if ($statusAlvo === self::SEM_PROCEDENCIA && ! $sinteticoPossivel) {
            $this->error(
                "A fonte {$chave} emite o documento da PRÓPRIA origem — o comprovante é dela, não nosso, "
                .'e nunca teve `origem_paginas`. `--status=SEM_PROCEDENCIA` só vale para fonte cujo '
                .'comprovante é sintético.'
            );

            return self::FAILURE;
        }

        $alvos = $this->linhasElegiveis($chave, $statusAlvo, $registry, $caminhoDireto);

        if ($alvos === []) {
            $this->info("Nada a fazer: nenhum resultado com {$chave} em {$statusAlvo}.");

            return self::SUCCESS;
        }

        // 🔴 O custo é o do caminho que VAI RODAR, não o da chave pedida. Contar sempre como paga
        // mentia justamente onde o operador decide: em 2026-09-08 o backfill do `tjsp_segundo_grau`
        // no lote 570 anunciava "1 chamada paga" para uma re-execução que hoje sai pela leitura
        // própria do e-SAJ, a R$ 0,00 — um aviso que só serve para desencorajar quem ia consertar
        // o dado de um cliente. Contado por linha porque o caminho direto é decidido POR ALVO
        // (o município da CND, a UF do estadual): duas linhas da mesma fonte podem sair por
        // caminhos diferentes.
        $gratuitos = (array) config('consultas.providers_gratuitos', []);
        $pagas = 0;
        $efetivasVistas = [];

        foreach ($alvos as $item) {
            $efetivaDoAlvo = $caminhoDireto->efetiva($fonte, $item['contexto']);
            $efetivasVistas[$efetivaDoAlvo->chave()] = true;

            if (! in_array($efetivaDoAlvo->provider(), $gratuitos, true)) {
                $pagas++;
            }
        }

        $porOutroCaminho = array_keys(array_diff_key($efetivasVistas, [$chave => true]));

        $this->info(sprintf(
            '%d linha(s) elegíveis · fonte %s · custo estimado do provedor: %d chamada(s) paga(s)%s.',
            count($alvos), $chave, $pagas,
            $pagas === 0 ? ' (o caminho que roda é gratuito)' : '',
        ));

        if ($porOutroCaminho !== []) {
            $this->comment(sprintf(
                '  ↳ quem roda de verdade: %s (caminho direto — a chave vendida continua sendo %s).',
                implode(', ', $porOutroCaminho), $chave,
            ));
        }

        if ($this->option('dry-run')) {
            foreach ($alvos as $item) {
                $this->line("  res#{$item['id']} lote {$item['lote']} · {$item['documento']} ({$item['tipo_pessoa']})");
            }
            $this->comment('--dry-run: nenhuma chamada foi feita.');

            return self::SUCCESS;
        }

        // Confirmação explícita: isto gasta dinheiro real e reescreve resultado de cliente.
        if ($this->input->isInteractive() && ! $this->confirm(
            sprintf('Re-executar %s em %d linha(s) e substituir o bloco? (sem cobrar o cliente)', $chave, count($alvos)),
            false,
        )) {
            $this->comment('Abortado.');

            return self::SUCCESS;
        }

        $trocados = 0;
        $mantidos = 0;

        foreach ($alvos as $item) {
            $alvo = $item['contexto'];

            // MESMA decisão que o job toma antes de rodar a fonte: onde existe caminho DIRETO que
            // cobre o alvo, é ele quem roda. Sem isto o backfill de uma `cnd_estadual` de MG iria
            // para `sefaz/mg/certidao-debitos`, que lá exige credencial GOV.BR e devolve erro
            // BILLABLE — pagaríamos por linha para não entregar nada.
            $efetiva = $caminhoDireto->efetiva($fonte, $alvo);
            $provider = $resolver->resolver($efetiva->provider());

            // 🔴 Amarra o gasto DESTA chamada ao lote que a motivou, com a origem dizendo que foi
            // re-execução. Sem isto a linha nascia com `consulta_lote_id` e `origem` nulos: o lote
            // 622 (2026-09-10) queimou R$ 0,24 faturados na CEAT e a trilha mostrava "—" no custo
            // da fonte, num pedido já estornado — justamente onde o número diria que a casa pagou
            // duas vezes. É por LINHA, não uma vez pelo comando: a passagem cobre lotes diferentes,
            // e um contexto de fora do loop colaria o primeiro lote em todos os gastos seguintes.
            $custoLedger->contexto('backfill', $item['lote']);

            try {
                $resposta = $provider->consultar($efetiva->slugPara($alvo), $efetiva->params($alvo));
                $dadosNovos = $efetiva->normalizar($resposta->raw, $resposta->status);
            } catch (\Throwable $e) {
                $this->warn("  res#{$item['id']} · falhou: {$e->getMessage()}");
                $mantidos++;

                continue;
            } finally {
                // `finally` e não uma linha no fim do loop: o `continue` do catch pularia a limpeza,
                // e o registro é SINGLETON — o lote ficaria colado na chamada seguinte, atribuindo
                // gasto ao pedido errado. Errar a atribuição é pior que não atribuir.
                $custoLedger->esquecerContexto();
            }

            // 🔴 A chave de LEITURA é a de quem rodou, não a que foi vendida: o caminho direto
            // normaliza sob a própria chave (`cnd_estadual_direta_mg`), e procurar sob
            // `cnd_estadual` devolvia null — o backfill via `200` da origem e preservava o furo,
            // achando que a origem não tinha respondido.
            $chaveGravada = $efetiva->chave();
            $blocoNovo = $dadosNovos[$chaveGravada] ?? null;
            // Com `AUSENTE` qualquer bloco seria "melhor que nada" — menos um SEM VEREDITO, que
            // reintroduziria na linha exatamente o furo que o backfill existe para tapar.
            $vazio = $statusAlvo === self::SEM_BLOCO && $this->veredito($blocoNovo) === null;
            // 🔴 No ramo da procedência o critério NÃO é o status — ele já estava bom. O que
            // qualifica a troca é a origem ter devolvido página; sem isso trocaríamos um bloco
            // entregue por outro com o mesmo defeito, só que com data nova.
            $semProva = $statusAlvo === self::SEM_PROCEDENCIA && $resposta->paginas === [];
            if (! is_array($blocoNovo) || $vazio || $semProva
                || ($statusAlvo !== self::SEM_PROCEDENCIA && $this->veredito($blocoNovo) === $statusAlvo)) {
                $this->warn(sprintf(
                    '  res#%s · origem voltou %s (code %s) — bloco ANTIGO preservado.',
                    $item['id'], $this->veredito($blocoNovo) ?? 'sem bloco', $resposta->httpCode,
                ));
                $mantidos++;

                continue;
            }

            // 🔴 PDF que o robô GRAVOU no volume (MTE, CNDT, TJMG...): adotado como no
            // `ProcessarConsultaJob`, senão o veredito entra e o documento fica órfão em
            // `storage/app/rpa/` — foi o backfill do MTE dos lotes 997/1030 (19/10/2026).
            if ($resposta->status === 'sucesso' && method_exists($efetiva, 'arquivoDoRpa')) {
                $doRpa = $efetiva->arquivoDoRpa($blocoNovo);
                $adotado = filled($doRpa)
                    ? $arquivador->adotarArquivoDoRpa($item['user_id'], $chaveGravada, (string) $doRpa)
                    : null;
                if (filled($adotado['path'] ?? null)) {
                    $blocoNovo['arquivo_path'] = $adotado['path'];
                    if (empty($blocoNovo['comprovante_arquivo']) || ! empty($blocoNovo['comprovante_sintetico'])) {
                        $blocoNovo['comprovante_arquivo'] = $adotado['path'];
                        $blocoNovo['comprovante_arquivado_em'] = $adotado['arquivado_em'] ?? now()->toIso8601String();
                        unset($blocoNovo['comprovante_sintetico']);
                    }
                }
            }

            if (! empty($blocoNovo['comprovante'])) {
                $arquivo = $arquivador->arquivar(
                    (string) $blocoNovo['comprovante'],
                    $item['user_id'],
                    ComprovanteArquivador::rotuloFonte($chave, $item['documento']),
                    ComprovanteArquivador::tamanhoMaximoDe($chave),
                );
                if ($arquivo !== null) {
                    $blocoNovo['comprovante_arquivo'] = $arquivo['path'];
                    $blocoNovo['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
                }
            }

            // 🔴 Documento que chega em BYTES, não em URL: o portal serve o PDF dentro da SESSÃO
            // que o emitiu (SEFAZ-MG, WebCidadão, RFB direta), então a URL sozinha devolveria
            // "sessão expirada" depois. O job arquiva desde sempre; o backfill não arquivava, e o
            // efeito era pior que ficar sem peça: a certidão inteira em base64 ficava DENTRO do
            // `resultado_dados` (jsonb), inchando a linha em ~350 KB por bloco, e a tela seguia
            // sem PDF. Medido em 2026-09-03 nos res#1322/1323 (`cnd_estadual_direta_mg`).
            //
            // A chave sai do bloco SEMPRE, inclusive quando o arquivamento falha — mesma regra do
            // `ProcessarConsultaJob`.
            if (empty($blocoNovo['comprovante_arquivo']) && ! empty($blocoNovo['comprovante_bytes_base64'])) {
                $bytes = base64_decode((string) $blocoNovo['comprovante_bytes_base64'], true);

                if (is_string($bytes) && $bytes !== '') {
                    $arquivo = $arquivador->arquivarBytes(
                        $bytes,
                        $item['user_id'],
                        'pdf',
                        ComprovanteArquivador::rotuloFonte($chave, $item['documento']),
                        ComprovanteArquivador::tamanhoMaximoDe($chaveGravada),
                    );

                    if ($arquivo !== null) {
                        $blocoNovo['comprovante_arquivo'] = $arquivo['path'];
                        $blocoNovo['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
                    }
                }
            }

            unset($blocoNovo['comprovante_bytes_base64']);

            // 🔴 Comprovante SINTÉTICO: quem gerava era só o `ProcessarConsultaJob`, e o backfill
            // entregava o dado sem peça nenhuma. Medido em 2026-09-03 no lote 518: o
            // `tjal_esaj_segundo_grau` voltou Positiva com 5 processos e comprovante nenhum,
            // enquanto o 1º grau — que rodou pelo caminho normal — saiu com PDF. Quem paga não
            // deve receber uma peça diferente por causa de qual caminho executou a fonte, então o
            // critério aqui é o MESMO do job: origem que não emite documento (e-SAJ, CETESB,
            // SIAM) e "nada consta" cobrado.
            //
            // A IMAGEM da tela fica de fora de propósito: o `CapturarTelaOrigemJob` endereça o
            // card por lote+alvo e o backfill anda por linha de resultado. O PDF sai completo sem
            // ela — o mesmo desfecho de uma captura que falhou no caminho normal.
            // 🔴 O status canônico é o da RESPOSTA, não o `status_consulta` do bloco. Aquele campo é
            // de outra família (Direct Data e afins) e as e-SAJ nunca o escrevem: o gate só casava
            // pelo `nada_consta` do `||` abaixo, então a fonte que ACHOU processo saía sem peça
            // nenhuma. Medido em 2026-09-08 no res#1454: o `tjsp_esaj_primeiro_grau`, que rodou
            // pelo caminho normal, gravou `origem_paginas` + PDF sobre 18 processos, e o
            // `tjsp_esaj_segundo_grau`, backfillado, entregou o Agravo de Instrumento sem prova de
            // origem. É o mesmo defeito que o comentário acima registra sobre o lote 518 — a
            // correção de então cobriu só o "nada consta", e a metade positiva ficou de fora.
            $entregouResposta = in_array($resposta->status, ['sucesso', 'nao_encontrado'], true);
            $semDocumentoDaOrigem = $efetiva instanceof \App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem
                && $entregouResposta;

            if (empty($blocoNovo['comprovante_arquivo'])
                && empty($blocoNovo['comprovante'])
                && ($semDocumentoDaOrigem || ! empty($blocoNovo['nada_consta']))) {
                $rotulo = ComprovanteArquivador::rotuloFonte($chave, $item['documento']);
                $procedencia = $this->arquivarPaginasDaOrigem($resposta->paginas, $arquivador, $item['user_id'], $rotulo);

                if ($procedencia !== []) {
                    $blocoNovo['origem_paginas'] = $procedencia;
                }

                $arquivo = $arquivador->arquivarEvidenciaNadaConsta(
                    $item['user_id'],
                    $chaveGravada,
                    $rotulo,
                    [
                        'documento' => $item['documento'],
                        'alvo_nome' => (string) ($alvo['nome'] ?? $alvo['razao_social'] ?? ''),
                        'mensagem' => (string) ($blocoNovo['mensagem'] ?? ''),
                        'registros' => (array) ($blocoNovo['registros'] ?? []),
                        // `colunasComprovante()` mora na interface, não na Fonte base: no ramo
                        // do "nada consta" cobrado a fonte pode não implementá-la.
                        'colunas' => $semDocumentoDaOrigem ? $efetiva->colunasComprovante() : [],
                        'procedencia' => $procedencia,
                        'fichas' => $efetiva instanceof \App\Services\Consultas\Contracts\FonteComprovanteFicha
                            ? $efetiva->fichasComprovante($blocoNovo)
                            : [],
                        'codigo' => $resposta->httpCode ?: null,
                    ],
                );

                if ($arquivo !== null) {
                    $blocoNovo['comprovante_sintetico'] = true;
                    $blocoNovo['comprovante_arquivo'] = $arquivo['path'];
                    $blocoNovo['comprovante_arquivado_em'] = $arquivo['arquivado_em'];
                }
            }

            // Grava sob a chave de quem RODOU, igual ao job: é o que a tela e a dedup de retry
            // esperam encontrar. `$chave` continua sendo a vendida, e é ela que sai de
            // `_fontes_erro`.
            $this->gravar($item['id'], $chaveGravada, $blocoNovo, $resposta, $statusAlvo, $chave);

            $this->line(sprintf(
                '  res#%s · %s → %s%s',
                $item['id'], $statusAlvo.($chaveGravada !== $chave ? " (via {$chaveGravada})" : ''), $this->veredito($blocoNovo),
                isset($blocoNovo['total_registros']) ? " ({$blocoNovo['total_registros']} registro(s))" : '',
            ));
            $trocados++;

            // Um e-mail por LOTE, não por fonte: o cliente que teve três fontes consertadas no
            // mesmo pedido recebe uma mensagem com as três, como na entrega da pendura.
            $entregues[$item['lote']][] = [
                'fonte' => $chave,
                'documento' => $alvo['documento'] ?? null,
                'status' => $this->veredito($blocoNovo),
                'arquivo' => $blocoNovo['comprovante_arquivo'] ?? null,
            ];
        }

        $this->newLine();
        $this->info("Blocos substituídos: {$trocados} · preservados: {$mantidos}");

        if ($this->option('avisar-cliente')) {
            $this->avisarClientes($entregues ?? []);
        }

        return self::SUCCESS;
    }

    /**
     * Avisa quem consultou cada lote (o assento, não o dono da conta — {@see \App\Support\Mail\DestinatarioConsulta})
     * que a fonte que faltava foi entregue.
     *
     * 🔴 É OPT-IN e nasce desligada. Re-executar uma fonte é rotina de operação (o comando roda em
     * lote antigo, em linha já entregue por outro caminho, em SEM_PROCEDENCIA); mandar e-mail em
     * toda passagem encheria a caixa do cliente com avisos sobre consultas que ele nem lembra. Quem
     * opera decide se ESTE conserto merece um aviso.
     *
     * Best-effort, como todo envio: o bloco já está gravado e entregue: falhar o e-mail não pode
     * desfazer a entrega nem derrubar o comando no meio da passagem.
     *
     * @param  array<int, list<array{fonte: string, documento: ?string, status: ?string, arquivo: ?string}>>  $entregues
     */
    private function avisarClientes(array $entregues): void
    {
        foreach ($entregues as $loteId => $itens) {
            try {
                $lote = \App\Models\ConsultaLote::find($loteId);
                $destinatario = $lote !== null ? \App\Support\Mail\DestinatarioConsulta::doLote((int) $lote->id) : null;

                if ($destinatario === null) {
                    $this->warn("  lote {$loteId}: sem destinatário para avisar.");

                    continue;
                }

                // O estorno da tentativa que falhou entra no texto: o cliente viu o dinheiro voltar
                // e precisa saber que ele CONTINUA com ele — esta entrega é por nossa conta.
                $estornado = (float) abs((float) \App\Models\SaldoTransacao::where('source_type', \App\Models\ConsultaLote::class)
                    ->where('source_id', $loteId)
                    ->where('type', 'consulta_refund')
                    ->sum('amount'));

                $destinatario->notify(new \App\Notifications\ConsultaReexecutadaNotification($itens, (int) $loteId, $estornado ?: null));

                $this->line("  lote {$loteId}: aviso enviado a {$destinatario->email} (".count($itens).' fonte(s)).');
            } catch (\Throwable $e) {
                $this->warn("  lote {$loteId}: falha ao avisar — {$e->getMessage()}");
            }
        }
    }

    /**
     * Arquiva as páginas cruas que a origem devolveu e devolve a PROCEDÊNCIA de cada uma —
     * gêmeo do método de mesmo nome no `ProcessarConsultaJob`, e pelo mesmo motivo: o `html` vai
     * para o disco, o ponteiro e o hash é que ficam no `resultado_dados`.
     *
     * @param  list<array<string, mixed>>  $paginas
     * @return list<array<string, mixed>>
     */
    private function arquivarPaginasDaOrigem(array $paginas, ComprovanteArquivador $arquivador, int $userId, string $rotulo): array
    {
        $procedencia = [];

        foreach (array_values($paginas) as $i => $pagina) {
            if (! is_array($pagina)) {
                continue;
            }

            $html = $pagina['html'] ?? null;
            unset($pagina['html']);

            if (is_string($html) && trim($html) !== '') {
                $arquivo = $arquivador->arquivarPaginaOrigem($html, $userId, $rotulo.' pagina '.($i + 1));

                if ($arquivo !== null) {
                    $pagina['arquivo'] = $arquivo['path'];
                    $pagina['arquivado_em'] = $arquivo['arquivado_em'];
                }
            }

            $procedencia[] = $pagina;
        }

        return $procedencia;
    }

    /**
     * Linhas cujo bloco da fonte está no status alvo. O filtro roda em PHP, e não em SQL, porque
     * `resultado_dados` é jsonb com a fonte como chave de topo — um `->>` por chave dinâmica não
     * usa índice aqui e a base de resultados é pequena.
     *
     * @return list<array{id:int,lote:int,user_id:int,documento:string,tipo_pessoa:string,contexto:array}>
     */
    private function linhasElegiveis(
        string $chave,
        string $statusAlvo,
        FonteRegistry $registry,
        \App\Services\Consultas\CaminhoDiretoResolver $caminhoDireto,
    ): array {
        $fonte = $registry->get($chave);

        $lotes = array_filter((array) $this->option('lote'));
        $limite = (int) $this->option('limite');

        $query = ConsultaResultado::query()->orderBy('id');
        if ($lotes !== []) {
            $query->whereIn('consulta_lote_id', $lotes);
        }

        $elegiveis = [];
        foreach ($query->cursor() as $resultado) {
            if (count($elegiveis) >= $limite) {
                break;
            }

            $dados = (array) $resultado->resultado_dados;
            $contextoBruto = (array) ($dados['_alvo_contexto'] ?? []);

            if ($statusAlvo === self::SEM_PROCEDENCIA) {
                // O bloco pode ter sido gravado sob a chave do caminho direto, como no ramo
                // AUSENTE — procurar só a chave vendida deixaria a linha de fora.
                $direta = $caminhoDireto->efetiva($fonte, $contextoBruto)->chave();
                $bloco = $dados[$chave] ?? $dados[$direta] ?? null;

                if (! is_array($bloco)) {
                    continue;
                }

                // Já tem prova de origem: nada a consertar.
                if (($bloco['origem_paginas'] ?? []) !== []) {
                    continue;
                }

                // 🔴 Só o comprovante SINTÉTICO — o que NÓS emitimos, e cujo código de
                // conferência deriva do SHA-256 da origem. Quando a fonte roda pela revenda, o
                // comprovante é o `site_receipt` do provedor: nunca teve `origem_paginas`, não está
                // quebrado, e re-executar ali seria uma chamada PAGA para trocar papel que está
                // certo. Medido em 2026-09-04: das 42 linhas das 4 fontes da CGU sem procedência,
                // 37 são da revenda (lotes 511/516/517/547-550) e 5 são do caminho nativo.
                if (($bloco['comprovante_sintetico'] ?? false) !== true
                    || empty($bloco['comprovante_arquivo'])) {
                    continue;
                }
            } elseif ($statusAlvo === self::SEM_BLOCO) {
                // Só linhas em que a fonte foi REALMENTE vendida: sem este recorte toda consulta
                // casaria com toda fonte que ela não pediu, e o backfill sairia comprando dado que
                // ninguém encomendou.
                $pedidas = (array) ($resultado->lote->fontes_selecionadas ?? []);

                if (! in_array($chave, $pedidas, true)) {
                    continue;
                }

                // 🔴 "Sem bloco" tem de considerar a chave do CAMINHO DIRETO. Quando a troca de
                // instância acontece, o bloco é gravado sob a chave de quem RODOU
                // (`cnd_estadual_direta_mg`), e olhar só a chave vendida faz uma linha ENTREGUE
                // parecer um furo. Medido em 2026-09-03: res#1341 e res#1342 (`cnd_estadual`, MG)
                // estavam catalogadas como buraco silencioso no handoff e tinham sido entregues
                // pelo caminho direto o tempo todo. Re-executar ali não seria backfill — seria
                // emitir a certidão de novo, cobrada.
                $direta = $caminhoDireto->efetiva($fonte, $contextoBruto)->chave();

                if (array_key_exists($chave, $dados) || array_key_exists($direta, $dados)) {
                    continue;
                }

                // 🔴 `608` é o único erro billable que o backfill NÃO pode tentar de novo. Ele diz
                // que o dado do ALVO não confere na origem (nome, nascimento, filiação) — e o
                // backfill remonta o alvo a partir do MESMO `_alvo_contexto` que já foi recusado,
                // então a chamada falharia idêntica e seria cobrada de novo.
                //
                // A diferença para `606`/`607`/`620`, que ficam elegíveis: aqueles são sobre a
                // NOSSA requisição e se consertam no código (foi assim que o `607` do TRT23 e o
                // `620` do GOV.BR viraram backfill legítimo). O `608` só se resolve corrigindo o
                // cadastro do alvo, que é decisão humana e muda o contexto.
                // `--alvo-corrigido` é a saída que a própria mensagem abaixo manda tomar. Sem ela o
                // conselho não tinha caminho: corrigido o cadastro, a única forma de entregar era
                // o cliente comprar a consulta de novo — pagando pelo nosso dado errado. Com a
                // flag, quem opera afirma que o `_alvo_contexto` mudou; o teto de linhas e o
                // `--dry-run` continuam valendo. Medido em 2026-09-03: CPF 494…72 do lote 516
                // estava com dia e mês do nascimento trocados (27/07 no lugar de 27/09).
                if (! $this->option('alvo-corrigido')
                    && (int) ($dados['_fontes_erro'][$chave]['codigo'] ?? 0) === 608) {
                    $this->warn(
                        "  res#{$resultado->getKey()} · `608` (dado do alvo não confere na origem): "
                        .'o backfill repetiria o mesmo alvo e pagaria o mesmo erro. Corrija o '
                        .'cadastro e reconsulte.'
                    );

                    continue;
                }
            } elseif ($this->veredito($dados[$chave] ?? null) !== $statusAlvo) {
                continue;
            }

            $contexto = (array) ($dados['_alvo_contexto'] ?? []);
            $documento = (string) ($contexto['documento'] ?? '');
            if ($documento === '') {
                $this->warn("  res#{$resultado->getKey()} · sem `_alvo_contexto`: não dá para remontar o alvo, pulando.");

                continue;
            }

            $lote = $resultado->lote;
            $userId = (int) ($lote->user_id ?? 0);

            // 🔴 `_alvo_contexto` é uma ALLOWLIST e não guarda `cpf_solicitante`: ele não é dado do
            // alvo, é a identidade de QUEM PEDE. O `ProcessarConsultaJob` o injeta do dono da conta
            // no choke point do lote, e sem espelhar isso aqui o backfill mandaria o param vazio e
            // compraria um `606` ("CPF do solicitante é obrigatório") — cobrado, e sem certidão.
            // O mesmo vale para o NOME do solicitante, que o TRT18 exige como `nome_requerente`.
            $contexto = \App\Support\SolicitanteConta::injetar($contexto, (int) $userId);

            $elegiveis[] = [
                'id' => $resultado->getKey(),
                'lote' => (int) $resultado->consulta_lote_id,
                'user_id' => $userId,
                'documento' => $documento,
                'tipo_pessoa' => (string) ($contexto['tipo_pessoa'] ?? 'PJ'),
                'contexto' => $contexto,
            ];
        }

        return $elegiveis;
    }

    /**
     * Substitui SÓ o bloco da fonte e o seu metadado, relendo a linha na hora da escrita.
     *
     * A releitura não é zelo teórico: a árvore e o banco são compartilhados entre sessões, e entre
     * o `cursor()` da seleção e esta gravação outra fonte do MESMO resultado pode ter sido
     * persistida (o `cnd_federal` deste mesmo lote está em reteste automático). Reescrever o
     * `resultado_dados` inteiro a partir do que foi lido no começo apagaria essa gravação.
     */
    private function gravar(
        int $id,
        string $chave,
        array $bloco,
        $resposta,
        string $statusAntigo,
        ?string $chaveVendida = null,
    ): void {
        $resultado = ConsultaResultado::query()->find($id);
        if ($resultado === null) {
            return;
        }

        $dados = (array) $resultado->resultado_dados;

        // 🔴 O backfill re-arquiva o comprovante e trocava o ponteiro sem guardar o anterior: o
        // arquivo velho ficava no disco SEM dono — pesando na cota do cliente, visível na central
        // sem dizer de onde veio e sem caminho de volta para a consulta. Mesmo defeito de
        // [[project-comprovante-substituido-vira-orfao]], que os outros fluxos de troca já tratam.
        $bloco = ComprovanteArquivador::preservarComprovanteAnterior((array) ($dados[$chave] ?? []), $bloco);

        $dados[$chave] = $bloco;

        // 🔴 O código que FALHOU é lido antes da limpeza logo abaixo. `_fontes_erro` some quando a
        // fonte passa a entregar, e com ele sumiria a única prova de que a requisição saiu errada
        // daqui — no lote 622, o `607` de R$ 0,24 que não devolveu certidão. Fica no meta, que é o
        // que a trilha lê.
        $codigoAnterior = $this->codigoAnterior($dados, array_unique([$chave, $chaveVendida ?? $chave]));

        // A fonte ENTREGOU agora: deixar a entrada de erro faria a linha seguir contando como falha
        // (é o sinal que `ReprocessarPendenciasCommand::entregou()` e os relatórios leem) e o alvo
        // apareceria ao mesmo tempo entregue e quebrado.
        foreach (array_unique([$chave, $chaveVendida ?? $chave]) as $limpar) {
            unset($dados['_fontes_erro'][$limpar]);
        }

        $meta = (array) ($dados['_fontes_meta'] ?? []);
        $meta[$chave] = [
            'em' => now()->toIso8601String(),
            // Custo ZERO para o cliente: a consulta original já foi cobrada. O que este campo
            // registra é que a linha não deve ser debitada de novo, não que a chamada foi grátis
            // para nós.
            'custo' => 0,
            'codigo' => $resposta->httpCode,
            'status' => $resposta->status,
            'billable' => $resposta->billable,
            'backfill' => [
                'em' => now()->toIso8601String(),
                'status_anterior' => $statusAntigo,
                'codigo_anterior' => $codigoAnterior,
                'motivo' => 'defeito de leitura corrigido; consulta original já paga',
            ],
        ];
        $dados['_fontes_meta'] = $meta;

        $resultado->resultado_dados = $dados;

        // Linha que estava em erro SÓ por esta fonte passa a ter resposta: mesma regra do
        // `PersistenciaCnpj` no job. Sem isto a tela seguia "Não concluída" sobre o bloco já
        // entregue (lotes 1010/1027, 2026-10-19). Outra fonte ainda em erro mantém a linha.
        if ($resultado->status === ConsultaResultado::STATUS_ERRO
            && in_array($resposta->status, ['sucesso', 'nao_encontrado'], true)
            && empty($dados['_fontes_erro'])) {
            $resultado->status = ConsultaResultado::STATUS_SUCESSO;
            $resultado->error_message = null;
        }

        $resultado->save();

        Log::info('Backfill de fonte', [
            'resultado_id' => $id,
            'fonte' => $chave,
            'status_anterior' => $statusAntigo,
            'status_novo' => $this->veredito($bloco),
        ]);
    }

    /**
     * Código que a origem devolveu na tentativa que falhou — de `_fontes_erro` (onde o job grava a
     * falha) e, se lá não houver, do `_fontes_meta` da rodada anterior. Procura sob as duas chaves
     * do PAR vendida/direta, porque a falha pode ter sido registrada sob qualquer uma delas.
     *
     * @param  array<string, mixed>  $dados
     * @param  list<string>  $chaves
     */
    private function codigoAnterior(array $dados, array $chaves): ?int
    {
        foreach ($chaves as $chave) {
            foreach ([$dados['_fontes_erro'][$chave] ?? null, $dados['_fontes_meta'][$chave] ?? null] as $bloco) {
                $codigo = is_array($bloco) ? ($bloco['codigo'] ?? null) : null;

                if (is_numeric($codigo)) {
                    return (int) $codigo;
                }
            }
        }

        return null;
    }

    /**
     * O veredito do bloco: `status`, ou `status_consulta` quando a fonte só grava esse.
     *
     * 🔴 Parte das fontes (a JUCESP entre elas) não tem `status`. Ler só `status` fazia o
     * `--status=AUSENTE` tratar um 200 com as empresas do sócio como "sem veredito" e preservar o
     * furo — backfill dos lotes 754/755, 2026-09-24.
     */
    private function veredito(mixed $bloco): ?string
    {
        if (! is_array($bloco)) {
            return null;
        }

        $v = $bloco['status'] ?? $bloco['status_consulta'] ?? null;

        return is_string($v) && $v !== '' ? $v : null;
    }
}
