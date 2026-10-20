<?php

namespace App\Console\Commands;

use App\Models\AdminPendencia;
use App\Models\User;
use App\Notifications\CanarioTribunalQuebrouAdmin;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Consultas\Providers\EsajProvider;
use App\Services\Consultas\Saude\FonteSaudeService;
use App\Services\Consultas\Saude\ProvaDeVida;
use App\Services\Provedores\RegistroCustoProvedor;
use App\Support\HoraBr;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Canário das fontes de TRIBUNAL — faz a busca que o cliente faria, de graça, e tira a fonte da
 * venda antes de alguém pagar por ela.
 *
 * 🔴 **Por que existe.** Em 2026-09-12 o TJSP ficou DOIS DIAS sem entregar e nada no sistema soube:
 * a última consulta de cliente tinha sido em 10/09, e o desfecho honesto da fonte (`retry`, nunca
 * "nada consta") não vira alarme sozinho. O `rpa:canario` já vigiava ONR e CNDT; os tribunais não
 * tinham vigia nenhum. Spec: `docs/verticais/advocacia/conferencia-tribunais.md`, "Vivacidade".
 *
 * ## O que ele confere, e o que NÃO confere
 *
 * Roda a fonte de verdade — o mesmo provider e o mesmo parser do cliente, com o mesmo timeout —
 * contra alvos com acervo MEDIDO (`consultas.canario_tribunal.alvos`), e pergunta uma coisa só:
 * **"devolveu acervo?"**. Nunca quanto: número esperado apodrece (o TJAM caiu de 1.857 para 318 no
 * mesmo CNPJ em 8 dias), e um canário que asserta contagem acusa quebra onde há só acervo andando.
 *
 * ⚠️ Usa o timeout DO PRODUTO de propósito. Se o portal leva 45 s e o `esaj.timeout` é 30, o cliente
 * não recebe — e o canário tem de ver o que o cliente vê, não uma versão com mais paciência.
 *
 * ## Os três desfechos que acusam, e por que cada um reage diferente
 *
 * | código | o que a corrida viu | reação |
 * |---|---|---|
 * | `FORMA_INESPERADA` | o portal respondeu `2xx` e o leitor não reconheceu a página | fora da venda na 1ª |
 * | (origem ocupada) | `2xx` com o banner "Não foi possível executar esta operação" | conta como rede |
 * | `RELACAO_VAZIA_EM_TODOS` | "sem resultado" para TODOS os alvos com acervo provado | fora da venda na 1ª |
 * | `ORIGEM_SEM_RESPOSTA` | timeout, conexão recusada, `403`/`503` | fora só na 3ª SEGUIDA |
 *
 * A assimetria é a lição da CNDT (2026-09-07): rede é transitória, e nó ruim de proxy tirava a
 * fonte do catálogo com o portal intacto. Forma e vazio-em-todos não melhoram sozinhos.
 *
 * 🔴 **Basta UM alvo com acervo para passar.** O Bradesco sumiu do 2º grau de TJAL e TJMS enquanto o
 * Itaú respondia 364 e 459 nos MESMOS portais — um alvo só teria acusado quebra onde não havia. O
 * primeiro alvo que passa encerra a corrida, então o dia normal custa UMA busca por fonte.
 *
 * ## Custo, e por onde a corrida passa
 *
 * R$ 0 nos portais públicos. ⚠️ A exceção é o 1º grau do TJMS, que exige reCAPTCHA v3 e gasta
 * ~R$ 0,01 de solve por busca (`esaj.portais.tjms.custo_captcha`).
 *
 * Esse centavo ENTRA em `provedor_custos`, com `origem = 'canario'` — e desde 2026-09-13 o de
 * consulta de cliente também. O gate do ledger passou a ser preço > 0, não `billable`: o solve é
 * dinheiro nosso (CapSolver) numa chamada que o provedor não faturou, e virar `billable` para
 * registrá-lo estragaria o sinal primário do breaker ("a origem respondeu, não vote").
 *
 * 🔴 **O canário NÃO vota no breaker** — fala com o `EsajProvider` direto, sem o `ProviderObservado`
 * que o `ProviderResolver` põe em volta de toda consulta. O `fora` do breaker pede 3 alvos DISTINTOS
 * sem resposta em 10 min, e o canário tenta 3 alvos em ~90 s POR CONSTRUÇÃO: votando, toda corrida
 * de rede ruim derrubaria a fonte na primeira, e a regra das 3 corridas seguidas (decisão do Felipe)
 * seria código morto justamente no TJSP. Achado relendo o docblock depois do e-2-e, e travado em
 * teste. Quem decide pelo canário é o canário; o breaker segue ouvindo os clientes.
 *
 * O detalhamento é travado em UMA ficha por corrida: o motor abre 25 por relação, e fazer isso de
 * hora em hora em 12 portais públicos gratuitos seria a rajada que faz tribunal ganhar WAF.
 */
class CanarioTribunalCommand extends Command
{
    public const FORMA_INESPERADA = 'FORMA_INESPERADA';

    public const RELACAO_VAZIA = 'RELACAO_VAZIA_EM_TODOS';

    public const ORIGEM_SEM_RESPOSTA = 'ORIGEM_SEM_RESPOSTA';

    protected $signature = 'consulta:canario-tribunal
                            {--tribunal=* : só estes tribunais (ex.: tjsp)}
                            {--exceto=* : todos, menos estes tribunais}
                            {--sem-aviso : não abre pendência nem notifica, só reporta}';

    protected $description = 'Busca real, R$ 0, nas fontes e-SAJ: tira da venda o tribunal que parou de devolver acervo';

    private const CACHE_SEM_RESPOSTA = 'consultas:canario-tribunal:sem-resposta:';

    private const CACHE_AVISO = 'consultas:canario-tribunal:aviso:';

    public function handle(FonteRegistry $registry, EsajProvider $provider, FonteSaudeService $saude, RegistroCustoProvedor $custo): int
    {
        if (! config('consultas.canario_tribunal.ativo', true)) {
            $this->comment('Canário de tribunal desligado em config("consultas.canario_tribunal.ativo").');

            return self::SUCCESS;
        }

        // UMA ficha por relação, e uma página de movimentação por ficha: o suficiente para a
        // corrida passar pelo mesmo caminho do cliente sem virar rajada num portal público.
        // `config()->set` vale só para este processo — o worker não enxerga.
        config()->set('consultas.providers.esaj.max_fichas', 1);
        config()->set('consultas.providers.esaj.max_paginas_movimentacao', 1);

        // Sem lote: a corrida não é de cliente. A origem marcada distingue no ledger o centavo do
        // canário do centavo de uma consulta paga.
        $custo->contexto('canario');

        $pior = self::SUCCESS;

        foreach ($this->fontesVigiadas($registry) as $fonte) {
            $chave = $fonte->chave();
            $alvos = (array) config("consultas.canario_tribunal.alvos.{$chave}", []);

            if ($alvos === []) {
                // Não é silêncio: o teste de disciplina já barra fonte e-SAJ sem alvo. Isto só
                // aparece se alguém esvaziar a lista em produção — e aí o operador precisa saber.
                $this->warn("{$chave}: sem alvos em consultas.canario_tribunal.alvos — NÃO vigiada.");
                $pior = self::FAILURE;

                continue;
            }

            $tentativas = $this->aferir($fonte, $provider, $custo, $alvos);
            $codigo = $this->veredito($tentativas);
            $rotulo = $this->rotulo($fonte);

            $this->relatar($rotulo, $codigo, $tentativas);

            // 🔴 TODA corrida deixa rastro, não só a que falha: sem isto a corrida de 6 h é
            // indistinguível de uma que nunca aconteceu, e o total declarado — o instrumento para
            // medir a deriva da relação do TJSP ao longo dos dias — se perdia a cada hora.
            Log::info('Canário de tribunal', [
                'fonte' => $chave,
                'veredito' => $codigo ?? 'PASSOU',
                'total_declarado' => $tentativas[array_key_last($tentativas)]['total'] ?? null,
                'segundos' => array_sum(array_column($tentativas, 'segundos')),
                'alvos' => count($tentativas),
            ]);

            if ($codigo === null) {
                Cache::forget(self::CACHE_SEM_RESPOSTA.$chave);
                $saude->reabrirSeDerrubadaPeloCanario($chave);
                ProvaDeVida::registrarCanario($chave);

                continue;
            }

            Log::warning('Canário de tribunal acusou', ['fonte' => $chave, 'codigo' => $codigo, 'tentativas' => $tentativas]);

            // 🔴 Fonte que JÁ está fora de venda por decisão nossa: mede, registra e para aqui.
            //
            // `advocacia.fontes_em_manutencao` é o quarto jeito de "não vender" e o único que o
            // `FonteRegistry::indisponivel()` não enxerga — ele lê `fontes_pausadas` + breaker, e
            // manutenção comercial mora noutra lista. Sem esta parada o canário seguia "tirando da
            // venda" o que já não vende e abrindo pendência a cada queda: o TJSP 1º grau, posto em
            // manutenção em 2026-09-13 por ser intermitente, teria aberto 15 em 24 h.
            //
            // ⚠️ Ele CONTINUA medindo de propósito — o `Log::info` logo acima já passou, com
            // `veredito`, `segundos` e `total_declarado`. Essa série é o instrumento que diz quando
            // a origem estabilizou e a fonte pode voltar à venda; quem para de medir quem está em
            // manutenção nunca fica sabendo, e a fonte morre na lista.
            //
            // E não conta como falha do comando: a corrida está certa, a fonte é que não está à
            // venda. Marcar `FAILURE` de hora em hora por isso transformaria o código de saída em
            // alarme permanente — o mesmo ruído que a pendência repetida.
            if (CatalogoFontesAvulsas::emManutencao($chave)) {
                $this->comment('  Fora de venda (manutenção comercial): medido e registrado, sem derrubar nem avisar.');

                continue;
            }

            $pior = self::FAILURE;
            $vendiaAntes = ! $registry->indisponivel($chave);

            if (! $this->derruba($chave, $codigo)) {
                continue;
            }

            $saude->marcarFormaQuebrada($chave, $codigo.' — '.$this->resumo($tentativas));

            if ($this->option('sem-aviso') || ! $vendiaAntes || ! $registry->indisponivel($chave)) {
                continue;
            }

            $this->abrirPendencia($rotulo, $codigo, $tentativas);
            $this->avisar($chave, $rotulo, $codigo, $tentativas);
        }

        $custo->esquecerContexto();

        return $pior;
    }

    /**
     * As fontes e-SAJ que estão VENDENDO, recortadas por `--tribunal`/`--exceto`.
     *
     * Derivadas do registry, nunca de lista à mão: fonte e-SAJ nova nasce vigiada — e o teste de
     * disciplina cobra os alvos dela. Fonte que não está `pronta()` não vende, então não há o que
     * proteger. ⚠️ Fonte que o PRÓPRIO canário derrubou continua `pronta()` (o gate dele é o
     * `integracao_statuses`, não a config) e por isso segue vigiada — é assim que ela volta.
     *
     * @return list<EsajProcessosFonteBase>
     */
    private function fontesVigiadas(FonteRegistry $registry): array
    {
        $so = array_map('strtolower', (array) $this->option('tribunal'));
        $exceto = array_map('strtolower', (array) $this->option('exceto'));

        return array_values(array_filter(
            $registry->todas(),
            function ($fonte) use ($so, $exceto) {
                // `provider() === 'esaj'`, não só a classe base: o `trf6_eproc_processos` herda de
                // `EsajProcessosFonteBase` mas fala com o eproc, que cobra captcha de imagem a cada
                // busca (~R$ 0,09 medidos) — e ficou FORA do escopo por isso (2026-09-12).
                if (! $fonte instanceof EsajProcessosFonteBase || $fonte->provider() !== 'esaj' || ! $fonte->pronta()) {
                    return false;
                }

                $tribunal = $this->tribunalDe($fonte);

                return ($so === [] || in_array($tribunal, $so, true)) && ! in_array($tribunal, $exceto, true);
            },
        ));
    }

    /**
     * Roda a fonte contra os alvos, na ordem, até o primeiro que devolver acervo.
     *
     * @param  list<string>  $alvos
     * @return list<array{documento: string, desfecho: string, http: int, total: int|null, segundos: float, custo: float}>
     */
    private function aferir(EsajProcessosFonteBase $fonte, EsajProvider $provider, RegistroCustoProvedor $custo, array $alvos): array
    {
        $tentativas = [];

        foreach ($alvos as $documento) {
            $documento = (string) $documento;
            $alvo = [
                'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
                'documento' => $documento,
                'pagina' => 1,
            ];

            $inicio = microtime(true);

            try {
                $resposta = $provider->consultar($fonte->slugPara($alvo), $fonte->params($alvo));

                // 🔴 O canário pula o `ProviderObservado` para não votar no breaker — e com ele
                // pularia o ledger. O registro do gasto é chamado à mão, de propósito: o voto é que
                // era indesejado, não a contabilidade.
                $custo->registrar($provider->nome(), $fonte->slugPara($alvo), $fonte->chave(), $resposta);

                [$desfecho, $total] = $this->desfecho($resposta);
                $http = $resposta->httpCode;
                $gasto = (float) ($resposta->price ?? 0);
            } catch (\Throwable $e) {
                // Exceção no provider não é forma nem vazio: nada foi lido. Conta como rede.
                Log::warning('Canário de tribunal: exceção no provider', ['fonte' => $fonte->chave(), 'erro' => $e->getMessage()]);
                [$desfecho, $total, $http, $gasto] = ['sem_resposta', null, 0, 0.0];
            }

            $tentativas[] = [
                'documento' => $documento,
                'desfecho' => $desfecho,
                'http' => $http,
                'total' => $total,
                'segundos' => round(microtime(true) - $inicio, 1),
                'custo' => $gasto,
            ];

            if ($desfecho === 'acervo') {
                break;
            }
        }

        return $tentativas;
    }

    /**
     * O que UMA busca provou, lido do `RespostaProvider` do e-SAJ.
     *
     * 🔴 O eixo forma × rede já existe no provider e é o `httpCode` do `retry`: `naoReconhecida()`
     * guarda o status da resposta que chegou, e `pegar()` devolve `null` (→ `0`) para timeout,
     * conexão recusada e qualquer não-`2xx`. Então `retry` com `2xx` é "o portal respondeu e não
     * soubemos ler" — forma —, e `retry` com `0` é "nada foi lido" — rede.
     *
     * @return array{0: string, 1: int|null}
     */
    private function desfecho(RespostaProvider $resposta): array
    {
        $dados = (array) ($resposta->raw['data'][0] ?? []);
        $total = isset($dados['total_encontrado']) ? (int) $dados['total_encontrado'] : null;

        return match (true) {
            $resposta->status === 'sucesso' && count((array) ($dados['processos'] ?? [])) > 0 => ['acervo', $total],
            in_array($resposta->status, ['sucesso', 'nao_encontrado'], true) => ['vazio', $total],
            // 🔴 "Não foi possível executar esta operação" é a origem dizendo NÃO agora — chega com
            // `200`, e sem esta linha viraria "forma quebrada", tirando a fonte da venda na primeira.
            // Aconteceu em 2026-09-13 com o 2º grau do TJSP, provavelmente pelo nosso próprio tráfego.
            $resposta->mensagem === EsajProvider::ORIGEM_OCUPADA => ['sem_resposta', null],
            $resposta->status === 'retry' && $resposta->httpCode >= 200 && $resposta->httpCode < 300 => ['forma', null],
            default => ['sem_resposta', null],
        };
    }

    /**
     * O veredito da corrida, ou `null` quando ela passou.
     *
     * @param  list<array{desfecho: string}>  $tentativas
     */
    private function veredito(array $tentativas): ?string
    {
        $desfechos = array_column($tentativas, 'desfecho');

        return match (true) {
            in_array('acervo', $desfechos, true) => null,
            in_array('forma', $desfechos, true) => self::FORMA_INESPERADA,
            // TODOS vazios: basta um alvo sem resposta para não estar provado que o portal parou
            // de achar — e aí a corrida é rede, não forma.
            array_unique($desfechos) === ['vazio'] => self::RELACAO_VAZIA,
            default => self::ORIGEM_SEM_RESPOSTA,
        };
    }

    /**
     * Esta reprovação tira a fonte da venda AGORA?
     *
     * Forma e vazio-em-todos: sim, na primeira. Rede: só quando a contagem de corridas SEGUIDAS sem
     * resposta chega ao limite — e corrida verde zera a contagem (`handle()`).
     */
    private function derruba(string $chave, string $codigo): bool
    {
        if ($codigo !== self::ORIGEM_SEM_RESPOSTA) {
            return true;
        }

        $limite = max(1, (int) config('consultas.canario_tribunal.falhas_sem_resposta_para_derrubar', 3));

        // 7 dias cobre com folga 3 corridas da cadência mais lenta (6 h). Sem TTL longo, a contagem
        // da fonte de 6 h expiraria antes da terceira e ela nunca sairia da venda.
        $falhas = (int) Cache::get(self::CACHE_SEM_RESPOSTA.$chave, 0) + 1;
        Cache::put(self::CACHE_SEM_RESPOSTA.$chave, $falhas, now()->addDays(7));

        $this->comment("  rede: {$falhas} de {$limite} corridas seguidas sem resposta.");

        return $falhas >= $limite;
    }

    private function tribunalDe(EsajProcessosFonteBase $fonte): string
    {
        // `esaj/{tribunal}/{caderno}` — o slug é público e já carrega o tribunal.
        return strtolower(explode('/', $fonte->slug())[1] ?? '');
    }

    private function rotulo(EsajProcessosFonteBase $fonte): string
    {
        return strtoupper($this->tribunalDe($fonte)).' '.(str_ends_with($fonte->slug(), 'segundo-grau') ? '2º' : '1º').' grau (e-SAJ)';
    }

    /** @param list<array{documento: string, desfecho: string, http: int, total: int|null, segundos: float, custo: float}> $tentativas */
    private function relatar(string $rotulo, ?string $codigo, array $tentativas): void
    {
        $this->line("── {$rotulo} ──");

        $this->table(['alvo', 'desfecho', 'http', 'total declarado', 'segundos', 'custo'], array_map(fn ($t) => [
            $this->mascarar($t['documento']),
            $t['desfecho'],
            $t['http'],
            $t['total'] ?? '—',
            $t['segundos'],
            'R$ '.number_format($t['custo'], 2, ',', '.'),
        ], $tentativas));

        $codigo === null
            ? $this->info('  Devolveu acervo.')
            : $this->error("  Canário FALHOU ({$codigo}).");
    }

    /** @param list<array{documento: string, desfecho: string}> $tentativas */
    private function resumo(array $tentativas): string
    {
        return implode('; ', array_map(fn ($t) => $this->mascarar($t['documento']).': '.$t['desfecho'], $tentativas));
    }

    /** Alvo é CNPJ público de litigante, mas a trilha não precisa dele inteiro. */
    private function mascarar(string $documento): string
    {
        return substr($documento, 0, 4).'…'.substr($documento, -4);
    }

    /**
     * Uma linha no kanban quando a fonte SAI do catálogo — no molde do `rpa:canario`.
     *
     * UMA pendência aberta por fonte, atualizada em vez de duplicada. O código fica na nota, nunca
     * no título: com ele no título, a mesma fonte saindo hoje por rede e amanhã por forma abriria
     * duas linhas para uma fonte só parada.
     *
     * @param  list<array{documento: string, desfecho: string}>  $tentativas
     */
    private function abrirPendencia(string $rotulo, string $codigo, array $tentativas): void
    {
        try {
            $admin = User::where('is_admin', true)->orderBy('id')->first();

            if ($admin === null) {
                return;
            }

            $titulo = "Canário: {$rotulo} saiu do catálogo";
            $nota = implode("\n", [
                'Detectado pelo `consulta:canario-tribunal` em '.HoraBr::agora().". Código: {$codigo}. A fonte parou de vender.",
                'Alvos: '.$this->resumo($tentativas).'.',
                CanarioTribunalQuebrouAdmin::acaoPara($codigo),
                'Volta sozinha na primeira corrida do canário que devolver acervo.',
            ]);

            $aberta = AdminPendencia::abertas()->where('titulo', $titulo)->first();

            if ($aberta !== null) {
                $aberta->update(['nota' => $nota, 'lembrar_em' => now()]);

                return;
            }

            AdminPendencia::create([
                'titulo' => $titulo,
                'nota' => $nota,
                'lembrar_em' => now(),
                'status' => AdminPendencia::STATUS_ABERTA,
                'criado_por' => $admin->id,
            ]);

            $this->comment('  Pendência aberta em /app/admin/pendencias.');
        } catch (\Throwable $e) {
            // Registrar a pendência nunca pode derrubar o canário.
            Log::warning('Falha ao abrir pendência do canário de tribunal', ['erro' => $e->getMessage()]);
        }
    }

    /** @param list<array{documento: string, desfecho: string}> $tentativas */
    private function avisar(string $chave, string $rotulo, string $codigo, array $tentativas): void
    {
        $janela = (int) config('consultas.canario_tribunal.janela_aviso_minutos', 360);

        if ($janela > 0 && Cache::has(self::CACHE_AVISO.$chave)) {
            return;
        }

        try {
            $admins = User::where('is_admin', true)->get();

            if ($admins->isEmpty()) {
                return;
            }

            Notification::send($admins, new CanarioTribunalQuebrouAdmin($rotulo, $codigo, $this->resumo($tentativas)));

            if ($janela > 0) {
                Cache::put(self::CACHE_AVISO.$chave, true, $janela * 60);
            }
        } catch (\Throwable $e) {
            Log::warning('Falha ao avisar admin sobre o canário de tribunal', ['erro' => $e->getMessage()]);
        }
    }
}
